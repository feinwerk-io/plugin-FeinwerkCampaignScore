<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Check;

/**
 * Checks the values of one campaign field against a convention. Accepted values are left out. Each other value lands
 * in at most one finding, in this order: a known source alias, a value no spelling makes clean (a campaign name of
 * numbers only, a medium outside the list, a campaign name outside the pattern), a value that is not clean, the wrong
 * separator; several spellings of one value are one finding: spelling variants, or the value's own problem when no
 * spelling makes it clean. Typo hints (similar values) come on top and do not lower the score.
 *
 * A suggestion is always clean (cleanForm()): whoever follows it has no finding there any more.
 */
final class FieldChecker
{
    /** which rules apply to which field; keyword and content hold free text and get the variant check only */
    private const PROFILES = [
        'name' => ['format' => true, 'separator' => true, 'pattern' => true, 'typos' => true, 'numeric' => true],
        'source' => ['format' => true, 'separator' => true, 'aliases' => true, 'typos' => true],
        'medium' => ['format' => true, 'separator' => true, 'list' => true, 'typos' => true],
        'keyword' => [],
        'content' => [],
        'group' => ['format' => true, 'separator' => true],
        'placement' => ['format' => true, 'separator' => true],
    ];

    /** typo hints: only for normalized values of at least this length, and at most this many per field */
    private const TYPO_MIN_LENGTH = 8;
    /** the longer of the two words that differ */
    private const TYPO_MIN_WORD = 6;
    private const TYPO_MAX_FINDINGS = 50;
    /** typo hints look at the most visited values only: Matomo's campaign report keeps 1000 rows by default */
    private const TYPO_MAX_CANDIDATES = 1000;

    /**
     * @param array<string|int, int> $values value => visits (PHP turns numeric keys into integers)
     * @param bool $lowerCase whether the values come from Matomo's own campaign report, which holds them in lower case only
     * @return list<Finding>
     */
    public static function check(string $field, array $values, ?Convention $convention = null, bool $lowerCase = false): array
    {
        $convention = $convention ?? Convention::defaults();
        $profile = self::PROFILES[$field] ?? [];
        $aliases = !empty($profile['aliases']) && $convention->sourceAliases;

        $groups = [];
        // group => its spellings marked as correct that are in use here => visits
        $marked = [];
        foreach ($values as $value => $visits) {
            $value = (string) $value;
            if ($value === '') {
                continue;
            }
            if ($convention->isAccepted($value)) {
                $marked[self::groupKey($field, $value, $convention)][$value] = (int) $visits;
                continue;
            }
            $groups[self::groupKey($field, $value, $convention)][$value] = (int) $visits;
        }
        // and those that are not. A week suggests the same campaign name as its month; the other fields have usual names of
        // their own, and a mark counts in every field: there only spellings in use
        $elsewhere = self::markedElsewhere($field, $convention, $lowerCase);
        $known = $field === 'name' ? $marked + $elsewhere : $marked;

        $findings = [];
        $flagged = [];
        // group => the spelling to use: the suggestion of its finding, or its clean value
        $preferred = [];
        foreach ($groups as $key => $group) {
            $key = (string) $key;
            $group = self::byVisits($group);
            $spellings = array_map('strval', array_keys($group));
            $first = $spellings[0];
            $finding = count($group) > 1
                ? self::spellingsFinding($field, $group, $key, $aliases ? SourceAliases::canonical($first) : null, $convention)
                : self::singleValueFinding($field, $first, $group[$first], $convention, $key);
            if ($finding === null) {
                $spelling = self::mostVisited($marked[$key] ?? []);
                $preferred[$key] = $spelling !== null && $marked[$key][$spelling] > $group[$first] ? $spelling : $first;
                continue;
            }
            // several spellings with a clean one can still be the rare half of a typo hint
            if ($finding->type !== Finding::VARIANTS) {
                $flagged += array_fill_keys($spellings, true);
            }
            // an unusual medium stays one: it can be added to the usual mediums, whatever its spelling
            if (isset($known[$key]) && $finding->type !== Finding::UNUSUAL_MEDIUM) {
                $finding = self::besideMarked($finding, $known[$key]);
            }
            $findings[] = $finding;
            if ($finding->suggestion !== null) {
                $preferred[$key] = $finding->suggestion;
            }
        }
        foreach (array_diff_key($known, $groups) as $key => $spellings) {
            $preferred[(string) $key] = (string) self::mostVisited($spellings);
        }

        // keyword and content hold free text, where signs carry meaning ("C++", "[exact match]"): each group for itself
        if (!empty($profile['format'])) {
            $findings = self::aligned($findings, $preferred);
        }

        if (!empty($profile['typos']) && $convention->typoHints) {
            $findings = array_merge($findings, self::typoHints($field, $groups, $preferred, $flagged, $marked, $marked + $elsewhere));
        }

        return Finding::sort($findings);
    }

    /**
     * The finding of a value with a spelling marked as correct: its other spellings are to be written like that one, unless
     * the suggested spelling is in use and has as many visits. A clean spelling with fewer visits stays clean and leaves the
     * row: marking a value never costs points.
     *
     * @param array<string, int> $marked the spellings marked as correct => visits (0: not in use here)
     */
    private static function besideMarked(Finding $finding, array $marked): Finding
    {
        $spelling = (string) self::mostVisited($marked);
        $values = $finding->values;
        $inUse = $finding->suggestion !== null && isset($values[$finding->suggestion]) ? $finding->suggestion : null;
        if ($inUse !== null && $values[$inUse] >= $marked[$spelling]) {
            return $finding;
        }
        // in free text the suggestion is a spelling in use, clean or not
        if ($inUse !== null && (!empty(self::PROFILES[$finding->field]['format']) || ValueRules::isClean($inUse))) {
            unset($values[$inUse]);
        }
        if ($marked[$spelling] > 0) {
            $values[$spelling] = $marked[$spelling];
        }
        $values = self::byVisits($values);

        return new Finding(Finding::VARIANTS, $finding->field, $values, (int) array_sum($values), $spelling, [], false, 0.0, $finding->group);
    }

    /**
     * The spellings marked as correct by group, whether they are in use in the period or not.
     *
     * @return array<string, array<string, int>> group => spelling => 0
     */
    private static function markedElsewhere(string $field, Convention $convention, bool $lowerCase): array
    {
        $marked = [];
        foreach (array_keys($convention->accepted) as $value) {
            $value = (string) $value;
            // a spelling with capitals never arrives there
            if ($lowerCase && mb_strtolower($value, 'UTF-8') !== $value) {
                continue;
            }
            // as Matomo stores values
            $value = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
            $marked[self::groupKey($field, $value, $convention)][$value] = 0;
        }
        return $marked;
    }

    /** @param array<string|int, int> $spellings spelling => visits */
    private static function mostVisited(array $spellings): ?string
    {
        $first = array_key_first(self::byVisits($spellings));

        return $first === null ? null : (string) $first;
    }

    /** The value without its spelling: all spellings of one value, and the aliases of one source, have the same. */
    public static function groupKey(string $field, string $value, Convention $convention): string
    {
        $canonical = !empty(self::PROFILES[$field]['aliases']) && $convention->sourceAliases ? SourceAliases::canonical($value) : null;

        return ValueRules::normalize($canonical ?? $value);
    }

    /**
     * The suggestions of a table agree: one whose value is in use already ("Brand | DE" beside "brand_de") is spelled like
     * that value, and of two suggestions that are spellings of each other the one for more visits counts.
     *
     * @param list<Finding> $findings
     * @param array<string, string> $preferred group => the spelling to use; completed here
     * @return list<Finding>
     */
    private static function aligned(array $findings, array &$preferred): array
    {
        foreach (Finding::sort($findings) as $finding) {
            $key = $finding->suggestion === null ? '' : ValueRules::normalize($finding->suggestion);
            if ($key === '') {
                continue;
            }
            $preferred[$key] = $preferred[$key] ?? $finding->suggestion;
            $preferred[$finding->group] = $preferred[$key];
        }
        foreach ($findings as $i => $finding) {
            if ($finding->suggestion !== null && $preferred[$finding->group] !== $finding->suggestion) {
                $findings[$i] = $finding->withSuggestion($preferred[$finding->group]);
            }
        }
        return $findings;
    }

    /**
     * Several spellings of one value: the value's own problem when no spelling solves it, else spelling variants.
     *
     * @param array<string|int, int> $group spelling => visits, most visited first
     */
    private static function spellingsFinding(string $field, array $group, string $key, ?string $canonical, Convention $convention): Finding
    {
        $spellings = array_map('strval', array_keys($group));
        $visits = (int) array_sum($group);
        $problem = self::valueProblem($field, $spellings, $convention);
        if ($problem !== null) {
            return new Finding($problem, $field, $group, $visits, null, [], false, 0.0, $key);
        }
        $suggestion = $canonical ?? self::suggestion($field, $spellings, $convention);

        return new Finding(Finding::VARIANTS, $field, $group, $visits, $suggestion, [], false, 0.0, $key);
    }

    /**
     * Whether one value follows every single-value rule of its field (variants need the other values, see Analyzer).
     */
    public static function isCleanValue(string $field, string $value, Convention $convention): bool
    {
        if ($convention->isAccepted($value)) {
            return true;
        }
        return self::singleValueFinding($field, $value, 0, $convention) === null;
    }

    private static function singleValueFinding(string $field, string $value, int $visits, Convention $convention, string $key = ''): ?Finding
    {
        $profile = self::PROFILES[$field] ?? [];
        $group = [$value => $visits];

        if (!empty($profile['aliases']) && $convention->sourceAliases) {
            $canonical = SourceAliases::canonical($value);
            if ($canonical !== null && $canonical !== $value) {
                return new Finding(Finding::ALIAS, $field, $group, $visits, $canonical, [], false, 0.0, $key);
            }
        }
        if (empty($profile['format'])) {
            return null;
        }

        $problem = self::valueProblem($field, [$value], $convention);
        if ($problem !== null) {
            return new Finding($problem, $field, $group, $visits, null, [], false, 0.0, $key);
        }
        if (!ValueRules::isClean($value)) {
            return new Finding(Finding::FORMAT, $field, $group, $visits, self::cleanForm($field, $value, $convention), [], false, 0.0, $key);
        }
        // a listed medium in another spelling than the list's, which other tools do not know ("social_media")
        $listed = !empty($profile['list']) && !$convention->mediums->isUsual($value) ? $convention->listedMedium($value) : null;
        if ($listed !== null) {
            return new Finding(Finding::SEPARATOR, $field, $group, $visits, $listed, [], false, 0.0, $key);
        }
        // every field with the format check also checks the separator (PROFILES)
        if ($convention->separatorFix($value) !== null) {
            return new Finding(Finding::SEPARATOR, $field, $group, $visits, self::cleanForm($field, $value, $convention), [], false, 0.0, $key);
        }
        return null;
    }

    /**
     * The problem of a value that no other spelling solves: a campaign name of numbers only (where an ID pattern
     * applies it decides), a medium outside the list, a campaign name outside the pattern. For several spellings of one
     * value: only when it is the problem of all of them.
     *
     * @param list<string> $spellings
     * @return string|null a finding type
     */
    private static function valueProblem(string $field, array $spellings, Convention $convention): ?string
    {
        $profile = self::PROFILES[$field] ?? [];
        // each spelling as it is and in its clean form: what can become clean has a suggestion instead
        $forms = [];
        foreach ($spellings as $value) {
            $forms[] = $value;
            if (!empty($profile['list'])) {
                $forms[] = MediumList::form($value);
                $forms[] = $convention->listedMedium($value) ?? $value;
            }
            $cleaned = ValueRules::cleanSpelling($value, $convention->separator);
            if ($cleaned !== '') {
                $forms[] = $cleaned;
            }
        }
        // where the pattern for campaign names allows only IDs, it decides about names of numbers (below): one that
        // matches is intended, one that does not is outside the pattern
        if (!empty($profile['numeric']) && $convention->numericNames && !$convention->hasIdPattern()
            && self::all($spellings, [ValueRules::class, 'isNumericOnly'])
        ) {
            return Finding::NUMERIC;
        }
        if (!empty($profile['list']) && !self::any($forms, [$convention->mediums, 'isUsual'])) {
            return Finding::UNUSUAL_MEDIUM;
        }
        if (!empty($profile['pattern']) && !self::any($forms, [$convention, 'matchesNamePattern'])) {
            return Finding::PATTERN;
        }
        return null;
    }

    /** @param list<string> $values */
    private static function any(array $values, callable $test): bool
    {
        foreach ($values as $value) {
            if ($test($value)) {
                return true;
            }
        }
        return false;
    }

    /** @param list<string> $values */
    private static function all(array $values, callable $test): bool
    {
        foreach ($values as $value) {
            if (!$test($value)) {
                return false;
            }
        }
        return $values !== [];
    }

    /**
     * The clean form of a value as a suggestion (a source alias as its usual name), or null when it would be a finding
     * itself, is empty or drops letters of the value.
     */
    private static function cleanForm(string $field, string $value, Convention $convention): ?string
    {
        $suggestion = ValueRules::cleanSpelling($value, $convention->separator);
        if ($suggestion === '') {
            return null;
        }
        if (!empty(self::PROFILES[$field]['aliases']) && $convention->sourceAliases) {
            $suggestion = SourceAliases::canonical($suggestion) ?? $suggestion;
        }
        if (!empty(self::PROFILES[$field]['list']) && !$convention->mediums->isUsual($suggestion)) {
            $suggestion = $convention->listedMedium($suggestion) ?? $suggestion;
        }
        return self::isCleanValue($field, $suggestion, $convention) ? $suggestion : null;
    }

    /**
     * Pairs of values that are close to each other: the same words except one longer word with one letter wrong, missing
     * or too many, or with two neighbours swapped ("newsleter-november" beside "newsletter-november"). Values that differ
     * in digits, in a short word or in more than that ("sale-2025" and "sale-2026", "newsletter-juni" and
     * "newsletter-juli", "sale-de" and "sale-fr", "onboarding" and "offboarding") are different on purpose. Each value
     * pairs with the most visited match only.
     *
     * Only values that share all other words are compared with each other, so many names cost little.
     *
     * @param array<string, array<string, int>> $groups normalized key => value => visits
     * @param array<string, string> $preferred normalized key => the spelling to use (none: no clean value to point to,
     *        so it is unknown which of two similar values is the typo)
     * @param array<string, true> $flagged values that already have a finding: never the rare half of a pair
     * @param array<string, array<string, int>> $marked normalized key => spelling marked as correct => visits: they count
     *        for their value, which can be the common half
     * @param array<string, array<string, int>> $confirmed the same with those not in use here: somebody confirmed the
     *        letters of these values, so they are never the rare half
     * @return list<Finding>
     */
    private static function typoHints(string $field, array $groups, array $preferred, array $flagged, array $marked = [], array $confirmed = []): array
    {
        foreach ($marked as $key => $spellings) {
            $groups[$key] = ($groups[$key] ?? []) + $spellings;
        }
        $candidates = [];
        foreach ($groups as $key => $group) {
            $key = (string) $key;
            if (mb_strlen($key) >= self::TYPO_MIN_LENGTH) {
                $group = self::byVisits($group);
                $candidates[] = ['key' => $key, 'value' => (string) array_key_first($group), 'visits' => (int) array_sum($group)];
            }
        }
        usort($candidates, static function (array $a, array $b): int {
            return [$b['visits'], $a['value']] <=> [$a['visits'], $b['value']];
        });
        $candidates = array_slice($candidates, 0, self::TYPO_MAX_CANDIDATES);

        // a value by its other words, once for every word that is long enough to hold a typo: "*|november" for "newsletter"
        $words = [];
        $shared = [];
        foreach ($candidates as $i => $candidate) {
            $words[$i] = [];
            $all = self::words($candidate['value']);
            foreach ($all as $position => $word) {
                if (mb_strlen($word, 'UTF-8') < self::TYPO_MIN_WORD - 1 || preg_match('/\d/', $word) === 1) {
                    continue;
                }
                $others = $all;
                $others[$position] = '*';
                $others = implode('|', $others);
                $words[$i][$others] = self::letters($word);
                $shared[$others][] = $i;
            }
        }

        $findings = [];
        $paired = [];
        foreach ($candidates as $i => $common) {
            // a value without a spelling to point to is never the common half, nor is one that is a typo itself, nor a clean
            // spelling marked as correct: only its letters can have been the reason, so somebody told it apart from the others
            if (isset($paired[$i]) || !isset($preferred[$common['key']])
                || (isset($confirmed[$common['key']][$common['value']]) && ValueRules::isClean($common['value']))
            ) {
                continue;
            }
            $matches = [];
            foreach ($words[$i] as $others => $word) {
                foreach ($shared[$others] as $j) {
                    if ($j > $i && !isset($paired[$j]) && self::isOneSlip($word, $words[$j][$others])) {
                        $matches[$j] = true;
                    }
                }
            }
            ksort($matches);
            foreach (array_keys($matches) as $j) {
                $rare = $candidates[$j];
                // both have the same spelling to use: that is said already
                if (isset($flagged[$rare['value']]) || isset($confirmed[$rare['key']])
                    || $preferred[$common['key']] === ($preferred[$rare['key']] ?? null)
                ) {
                    continue;
                }
                $paired[$j] = true;
                $findings[] = new Finding(
                    Finding::SIMILAR,
                    $field,
                    [$common['value'] => $common['visits'], $rare['value'] => $rare['visits']],
                    $rare['visits'],
                    $preferred[$common['key']],
                    [],
                    false,
                    0.0,
                    min($common['key'], $rare['key']) . ' ' . max($common['key'], $rare['key'])
                );
                if (count($findings) >= self::TYPO_MAX_FINDINGS) {
                    return $findings;
                }
            }
        }
        return $findings;
    }

    /** @return list<string> the words and the numbers of a value, lowercase ("Summer-Sale2026": summer, sale, 2026) */
    private static function words(string $value): array
    {
        preg_match_all('/[\p{L}\p{M}]+|\p{N}+/u', mb_strtolower($value, 'UTF-8'), $matches);

        return $matches[0];
    }

    /** @return list<string> the letters of a word: an umlaut is one, not two bytes */
    private static function letters(string $word): array
    {
        return preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * Whether two words differ by one slip: one letter wrong, missing or too many, or two neighbours swapped; the longer
     * one has TYPO_MIN_WORD letters or more. Shorter words are months, languages, sizes and variants.
     *
     * @param list<string> $a
     * @param list<string> $b
     */
    private static function isOneSlip(array $a, array $b): bool
    {
        $lengthA = count($a);
        $lengthB = count($b);
        if (abs($lengthA - $lengthB) > 1 || max($lengthA, $lengthB) < self::TYPO_MIN_WORD) {
            return false;
        }
        // what is left between the letters both start and both end with
        $start = 0;
        while ($start < $lengthA && $start < $lengthB && $a[$start] === $b[$start]) {
            $start++;
        }
        while ($lengthA > $start && $lengthB > $start && $a[$lengthA - 1] === $b[$lengthB - 1]) {
            $lengthA--;
            $lengthB--;
        }
        $restA = $lengthA - $start;
        $restB = $lengthB - $start;
        if ($restA <= 1 && $restB <= 1) {
            return $restA + $restB > 0;
        }

        return $restA === 2 && $restB === 2 && $a[$start] === $b[$start + 1] && $a[$start + 1] === $b[$start];
    }

    /**
     * @param array<string|int, int> $group
     * @return array<string, int>
     */
    private static function byVisits(array $group): array
    {
        uksort($group, static function ($a, $b) use ($group): int {
            return [$group[$b], (string) $a] <=> [$group[$a], (string) $b];
        });
        $sorted = [];
        foreach ($group as $value => $visits) {
            $sorted[(string) $value] = $visits;
        }
        return $sorted;
    }

    /**
     * The most visited spelling that follows all single-value rules, else the clean form of the most visited one that has
     * such a form (in free text the most visited spelling).
     *
     * @param list<string> $spellings most visited first
     */
    private static function suggestion(string $field, array $spellings, Convention $convention): ?string
    {
        foreach ($spellings as $value) {
            if (ValueRules::isClean($value) && self::isCleanValue($field, $value, $convention)) {
                return $value;
            }
        }
        // free text: a spelling that is in use, never a made-up one
        if (empty(self::PROFILES[$field]['format'])) {
            return $spellings[0];
        }
        foreach ($spellings as $value) {
            $suggestion = self::cleanForm($field, $value, $convention);
            if ($suggestion !== null) {
                return $suggestion;
            }
        }
        return null;
    }
}
