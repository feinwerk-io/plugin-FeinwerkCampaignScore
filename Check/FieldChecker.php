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
    private const TYPO_MAX_FINDINGS = 50;

    /**
     * @param array<string|int, int> $values value => visits (PHP turns numeric keys into integers)
     * @return list<Finding>
     */
    public static function check(string $field, array $values, ?Convention $convention = null): array
    {
        $convention = $convention ?? Convention::defaults();
        $profile = self::PROFILES[$field] ?? [];
        $aliases = !empty($profile['aliases']) && $convention->sourceAliases;

        $groups = [];
        foreach ($values as $value => $visits) {
            $value = (string) $value;
            if ($value === '' || $convention->isAccepted($value)) {
                continue;
            }
            $canonical = $aliases ? SourceAliases::canonical($value) : null;
            $groups[ValueRules::normalize($canonical ?? $value)][$value] = (int) $visits;
        }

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
                $preferred[$key] = $first;
                continue;
            }
            $findings[] = $finding;
            if ($finding->suggestion !== null) {
                $preferred[$key] = $finding->suggestion;
            }
            // several spellings with a clean one can still be the rare half of a typo hint
            if ($finding->type !== Finding::VARIANTS) {
                $flagged += array_fill_keys($spellings, true);
            }
        }

        // keyword and content hold free text, where signs carry meaning ("C++", "[exact match]"): each group for itself
        if (!empty($profile['format'])) {
            $findings = self::aligned($findings, $preferred);
        }

        if (!empty($profile['typos']) && $convention->typoHints) {
            $findings = array_merge($findings, self::typoHints($field, $groups, $preferred, $flagged));
        }

        return Finding::sort($findings);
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
        if (!empty($profile['separator'])) {
            if ($convention->separatorFix($value) !== null) {
                return new Finding(Finding::SEPARATOR, $field, $group, $visits, self::cleanForm($field, $value, $convention), [], false, 0.0, $key);
            }
        }
        return null;
    }

    /**
     * The problem of a value that no other spelling solves: a campaign name of numbers only (Peter, 2026-11-26; where an
     * ID pattern applies it decides, 2026-11-29), a medium
     * outside the list, a campaign name outside the pattern. For several spellings of one value: only when it is the
     * problem of all of them.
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
            }
            $cleaned = ValueRules::cleanSpelling($value, $convention->separator);
            if ($cleaned !== '') {
                $forms[] = $cleaned;
            }
        }
        // where the pattern for campaign names allows only IDs, it decides about names of numbers (below): one that
        // matches is intended, one that does not is outside the pattern (Peter, 2026-11-29: "1. ja", then "Nur ID-Muster")
        if (!empty($profile['numeric']) && $convention->numericNames && !$convention->hasIdPattern()
            && self::all($spellings, [ValueRules::class, 'isNumericOnly'])
        ) {
            return Finding::NUMERIC;
        }
        if (!empty($profile['list']) && !self::any($forms, [$convention->mediums, 'contains'])) {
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
        return self::isCleanValue($field, $suggestion, $convention) ? $suggestion : null;
    }

    /**
     * Pairs of values that are close to each other (Levenshtein distance 1, or 2 from 12 characters), compared in
     * normalized form; values that differ only in digits ("sale-2025", "sale-2026") are not paired. Each value pairs
     * with the most visited match only.
     *
     * @param array<string, array<string, int>> $groups normalized key => value => visits
     * @param array<string, string> $preferred normalized key => the spelling to use (none: no clean value to point to,
     *        so it is unknown which of two similar values is the typo)
     * @param array<string, true> $flagged values that already have a finding: never the rare half of a pair
     * @return list<Finding>
     */
    private static function typoHints(string $field, array $groups, array $preferred, array $flagged): array
    {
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

        $findings = [];
        $paired = [];
        foreach ($candidates as $i => $common) {
            foreach ($candidates as $j => $rare) {
                if ($j <= $i || isset($paired[$j]) || isset($flagged[$rare['value']]) || count($findings) >= self::TYPO_MAX_FINDINGS) {
                    continue;
                }
                if (!self::isLikelyTypo($common['key'], $rare['key'])) {
                    continue;
                }
                // both have the same spelling to use: that is said already
                if (!isset($preferred[$common['key']]) || $preferred[$common['key']] === ($preferred[$rare['key']] ?? null)) {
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
            }
        }
        return $findings;
    }

    private static function isLikelyTypo(string $a, string $b): bool
    {
        $lengthA = mb_strlen($a, 'UTF-8');
        $lengthB = mb_strlen($b, 'UTF-8');
        $allowed = min($lengthA, $lengthB) >= 12 ? 2 : 1;
        if (abs($lengthA - $lengthB) > $allowed || $lengthA > 255 || $lengthB > 255) {
            return false;
        }
        if (preg_replace('/[0-9]+/', '', $a) === preg_replace('/[0-9]+/', '', $b)) {
            return false;
        }
        return self::distance($a, $b) <= $allowed;
    }

    /** Levenshtein distance in characters (PHP's levenshtein() counts bytes, so an umlaut would count twice). */
    public static function distance(string $a, string $b): int
    {
        if (!preg_match('/[^\x00-\x7F]/', $a . $b)) {
            return levenshtein($a, $b);
        }
        $x = preg_split('//u', $a, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $y = preg_split('//u', $b, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $previous = range(0, count($y));
        foreach ($x as $i => $charA) {
            $current = [$i + 1];
            foreach ($y as $j => $charB) {
                $current[$j + 1] = min($previous[$j + 1] + 1, $current[$j] + 1, $previous[$j] + ($charA === $charB ? 0 : 1));
            }
            $previous = $current;
        }
        return (int) $previous[count($y)];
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
