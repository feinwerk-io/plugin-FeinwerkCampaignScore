<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Check;

/**
 * Turns the campaign values of a website and period into findings and the score.
 *
 * Score = visits whose scored fields are all clean / checked campaign visits. Scored fields: the campaign name, plus
 * source and medium when they are known. Keywords, content, group and placement are checked but not scored. A value
 * is clean when it is accepted, or follows every rule of the convention (FieldChecker::isCleanValue) and is not a
 * spelling to replace in a group of variants. Visits in "Others" rows and visits without any known value cannot be
 * checked and are left out of the basis.
 */
final class Analyzer
{
    public const SCORED_FIELDS = ['name', 'source', 'medium'];
    private const CONTEXTS = 3;

    /**
     * @param Result|null $previous the result of the previous period: marks new findings and keeps its score
     */
    public static function analyze(CampaignData $data, Convention $convention, ?Result $previous = null): Result
    {
        $fields = $data->withSourceMedium
            ? ['name', 'keyword', 'source', 'medium', 'content', 'group', 'placement']
            : ['name', 'keyword'];
        $findings = [];
        foreach ($fields as $field) {
            if (isset($data->fields[$field])) {
                $findings = array_merge($findings, FieldChecker::check($field, $data->fields[$field], $convention, !$data->withSourceMedium));
            }
        }

        if ($data->withSourceMedium) {
            foreach (self::SCORED_FIELDS as $field) {
                $missing = self::missingVisits($data, $field);
                if ($missing > 0) {
                    $findings[] = new Finding(Finding::INCOMPLETE, $field, [], $missing, null);
                }
            }
        }

        $unchecked = $data->uncheckedVisits + $data->unknownVisits;
        $checked = max(0, $data->campaignVisits - $unchecked);
        $replace = self::valuesToReplace($findings);
        $isClean = self::cleanCheck($convention, $replace);
        $clean = min($checked, self::cleanVisits($data, $isClean));
        $uncleanShares = self::uncleanShares($data, $isClean, $checked, self::valuesWithFinding($findings));

        // a previous period of which nothing could be checked is no comparison (else every finding would be "new")
        if ($previous !== null && $previous->checkedVisits <= 0) {
            $previous = null;
        }
        // key => the points it cost then; the points of a row are those of its own finding, a typo hint in it had none
        $previousGains = [];
        foreach ($previous !== null ? $previous->findings : [] as $finding) {
            foreach ($finding->keys() as $key) {
                $previousGains[$key] = max($previousGains[$key] ?? 0.0, $key === $finding->key() ? $finding->scoreGain : 0.0);
            }
        }
        $decorated = [];
        $currentKeys = [];
        $groups = [];
        foreach ($findings as $finding) {
            $currentKeys[$finding->key()] = true;
            $field = $finding->field;
            [$conversions, $together] = self::conversions($finding, $data->conversions[$field] ?? [],
                // once per field, for typo hints only
                static function () use (&$groups, $field, $data, $convention): array {
                    return $groups[$field] ?? ($groups[$field] = self::conversionsByGroup($field, $data->conversions[$field] ?? [], $convention));
                }, $convention);
            $decorated[] = $finding->with(
                $data->withSourceMedium ? self::contexts($finding, $data->units) : [],
                $previous !== null && !isset($previousGains[$finding->key()]),
                self::scoreGain($finding, $uncleanShares, $checked, $data->withSourceMedium),
                $conversions,
                $together,
                ...($data->withSourceMedium ? self::onePlace($finding, $data->units) : []),
                previousGain: $previousGains[$finding->key()] ?? null
            );
        }

        return new Result(
            $checked > 0 ? $clean / $checked : null,
            $clean,
            $checked,
            $data->campaignVisits,
            $unchecked,
            $data->withSourceMedium,
            Finding::sort(self::inOneRow($decorated, $data)),
            $previous !== null ? $previous->score : null,
            self::fieldShares($data, $isClean),
            ...($previous !== null && $checked > 0 ? self::goneFindings($previous, $currentKeys, $data) : [])
        );
    }

    /**
     * One row per value: a possible typo stands in the row of the finding on the value it is close to (its spelling
     * variants, its format) where both suggest the same spelling, and several possible typos of one value stand in one
     * row. The score and the points are counted before that; a typo hint has none.
     *
     * @param list<Finding> $findings
     * @return list<Finding>
     */
    private static function inOneRow(array $findings, CampaignData $data): array
    {
        // field => the value they are close to => typo hints, the most visited first
        $hints = [];
        foreach (Finding::sort($findings) as $finding) {
            if ($finding->type === Finding::SIMILAR) {
                $hints[$finding->field][(string) array_key_first($finding->values)][] = $finding;
            }
        }
        if ($hints === []) {
            return $findings;
        }
        $join = static function (Finding $finding, array $hints) use ($data): Finding {
            if ($hints === []) {
                return $finding;
            }
            $row = $finding->withTypoHints($hints);
            return $row->with($data->withSourceMedium ? self::contexts($row, $data->units) : [], $row->isNew, $row->scoreGain, $row->conversions, $row->conversionsTogether,
                ...($data->withSourceMedium ? self::onePlace($row, $data->units) : []), previousGain: $row->previousGain);
        };
        $rows = [];
        foreach ($findings as $finding) {
            if ($finding->type === Finding::SIMILAR) {
                continue;
            }
            $own = [];
            foreach (array_keys($finding->values) as $value) {
                $same = $hints[$finding->field][$value] ?? [];
                if ($same !== [] && $same[0]->suggestion === $finding->suggestion) {
                    $own = array_merge($own, $same);
                    unset($hints[$finding->field][$value]);
                }
            }
            $rows[] = $join($finding, $own);
        }
        foreach ($hints as $byValue) {
            foreach ($byValue as $same) {
                $rows[] = $join($same[0], array_slice($same, 1));
            }
        }
        return $rows;
    }

    /** The campaign visits without a value in a field (with Marketing Campaigns Reporting; unknown ones are not missing). */
    public static function missingVisits(CampaignData $data, string $field): int
    {
        return $data->campaignVisits - $data->unknownVisits
            - (int) array_sum($data->fields[$field] ?? []) - ($data->fieldOthers[$field] ?? 0);
    }

    /**
     * The conversions of a finding, those behind its visits and those of all its values together. They differ for a typo
     * hint only: its visits are those of the rarer value. Its two values stand for all their spellings, so do the numbers.
     * Null for a missing value: Matomo's reports have no row for it.
     *
     * @param array<string|int, int> $conversions value => conversions of the field
     * @param callable(): array<string, int> $byGroup the same by FieldChecker::groupKey()
     * @return array{0: ?int, 1: ?int}
     */
    private static function conversions(Finding $finding, array $conversions, callable $byGroup, Convention $convention): array
    {
        if ($finding->type === Finding::INCOMPLETE) {
            return [null, null];
        }
        if ($finding->type !== Finding::SIMILAR) {
            $sum = (int) array_sum(array_intersect_key($conversions, $finding->values));

            return [$sum, $sum];
        }
        $counts = array_map(static function ($value) use ($finding, $byGroup, $convention): int {
            return $byGroup()[FieldChecker::groupKey($finding->field, (string) $value, $convention)] ?? 0;
        }, array_keys($finding->values));

        return [(int) end($counts), (int) array_sum($counts)];
    }

    /**
     * @param array<string|int, int> $conversions value => conversions of a field
     * @return array<string, int> FieldChecker::groupKey() => conversions
     */
    private static function conversionsByGroup(string $field, array $conversions, Convention $convention): array
    {
        $groups = [];
        foreach ($conversions as $value => $count) {
            $key = FieldChecker::groupKey($field, (string) $value, $convention);
            $groups[$key] = ($groups[$key] ?? 0) + $count;
        }
        return $groups;
    }

    /**
     * Whether a value of a field is clean, each value checked once (the same few values occur in every unit).
     *
     * @param array<string, array<string, true>> $replace
     * @return callable(string, ?string): bool
     */
    private static function cleanCheck(Convention $convention, array $replace): callable
    {
        $known = [];
        return static function (string $field, ?string $value) use ($convention, $replace, &$known): bool {
            if ($value === null) {
                return false;
            }
            return $known[$field][$value] ?? ($known[$field][$value] = $convention->isAccepted($value)
                || (!isset($replace[$field][$value]) && FieldChecker::isCleanValue($field, $value, $convention)));
        };
    }

    /**
     * The values of the scored findings, '' for a missing value.
     *
     * @param list<Finding> $findings
     * @return array<string, array<string, true>> field => value => true
     */
    private static function valuesWithFinding(array $findings): array
    {
        $values = [];
        foreach ($findings as $finding) {
            if ($finding->type === Finding::INCOMPLETE) {
                $values[$finding->field][''] = true;
            } elseif (in_array($finding->type, Finding::SCORED, true)) {
                foreach ($finding->valuesToFix() as $value) {
                    $values[$finding->field][$value] = true;
                }
            }
        }
        return $values;
    }

    /**
     * The unclean visits shared out to the values that make them unclean: field => value ('' for no value) => visits. A
     * visit with one unclean field counts fully for its value, a visit with two counts half for each (counting
     * only the visits a fix alone makes clean showed 0 points for "e-mail", whose visits also had a wrong name). Only
     * values with a finding take part: where Matomo's report does not tell source and medium
     * apart, the field that really lacks a value has the finding. Visits without source and medium are in no unit; they
     * count as well, with the campaign name as far as it is known (until 6.4.0 they had no points). Shared out completely,
     * except for visits none of whose unclean values has a finding (reports cut off with "Others", values with " - ").
     *
     * @param callable(string, ?string): bool $isClean
     * @param array<string, array<string, true>> $withFinding
     * @return array<string, array<string, float>>
     */
    private static function uncleanShares(CampaignData $data, callable $isClean, int $checked, array $withFinding): array
    {
        $scored = $data->withSourceMedium ? self::SCORED_FIELDS : ['name'];
        $shares = [];
        foreach (array_merge($data->units, $data->withSourceMedium ? self::unitsOfNamesOnly($data, $checked) : []) as $unit) {
            $unclean = [];
            foreach ($scored as $field) {
                // a name of which nothing is known is not called unclean
                if ($field === 'name' && !empty($unit['nameUnknown'])) {
                    continue;
                }
                $value = (string) ($unit[$field] ?? '');
                if (isset($withFinding[$field][$value]) && !$isClean($field, $unit[$field] ?? null)) {
                    $unclean[$field] = $value;
                }
            }
            foreach ($unclean as $field => $value) {
                $shares[$field][$value] = ($shares[$field][$value] ?? 0.0) + (int) $unit['visits'] / count($unclean);
            }
        }
        return $shares;
    }

    /**
     * The checked visits with neither source nor medium: Marketing Campaigns Reporting lists them only in the report of
     * the campaign names, so a name's visits that are in no unit are theirs. A report cut off with "Others" leaves names
     * in more visits than these: never more than there are, the rest without a known name.
     *
     * @return list<array{name: ?string, source: null, medium: null, visits: int, nameUnknown?: bool}>
     */
    private static function unitsOfNamesOnly(CampaignData $data, int $checked): array
    {
        $inUnits = [];
        $left = $checked;
        foreach ($data->units as $unit) {
            $name = (string) ($unit['name'] ?? '');
            $inUnits[$name] = ($inUnits[$name] ?? 0) + (int) $unit['visits'];
            $left -= (int) $unit['visits'];
        }
        $units = [];
        foreach ($data->fields['name'] ?? [] as $name => $visits) {
            $visits = min($left, (int) $visits - ($inUnits[(string) $name] ?? 0));
            if ($visits > 0) {
                $units[] = ['name' => (string) $name, 'source' => null, 'medium' => null, 'visits' => $visits];
                $left -= $visits;
            }
        }
        if ($left > 0) {
            $units[] = ['name' => null, 'source' => null, 'medium' => null, 'visits' => $left, 'nameUnknown' => true];
        }
        return $units;
    }

    /**
     * Score points (0 to 100, not rounded: rounded ones do not add up) the finding accounts for: its share of the unclean
     * visits (uncleanShares). Findings that do not lower the score (typo hints, keyword, content, group, placement)
     * account for none.
     *
     * @param array<string, array<string, float>> $uncleanShares
     */
    private static function scoreGain(Finding $finding, array $uncleanShares, int $checked, bool $withSourceMedium): float
    {
        $scored = $withSourceMedium ? self::SCORED_FIELDS : ['name'];
        if ($checked <= 0 || !in_array($finding->field, $scored, true)
            || !in_array($finding->type, array_merge(Finding::SCORED, [Finding::INCOMPLETE]), true)
        ) {
            return 0.0;
        }
        $visits = 0.0;
        $values = $finding->type === Finding::INCOMPLETE ? [''] : $finding->valuesToFix();
        foreach ($values as $value) {
            $visits += $uncleanShares[$finding->field][(string) $value] ?? 0.0;
        }
        return min(100.0, $visits / $checked * 100);
    }

    /**
     * The share of each scored field's visits with a clean value: the values of the field's report (its "Others" rows
     * are not checkable), plus its missing values as not clean when source and medium are known.
     *
     * @param callable(string, ?string): bool $isClean
     * @return array<string, float|null>
     */
    private static function fieldShares(CampaignData $data, callable $isClean): array
    {
        $shares = [];
        foreach ($data->withSourceMedium ? self::SCORED_FIELDS : ['name'] as $field) {
            $clean = 0;
            $all = 0;
            foreach ($data->fields[$field] ?? [] as $value => $visits) {
                $all += (int) $visits;
                if ($isClean($field, (string) $value)) {
                    $clean += (int) $visits;
                }
            }
            if ($data->withSourceMedium) {
                $all += max(0, $data->campaignVisits - $data->unknownVisits - (int) array_sum($data->fields[$field] ?? [])
                    - ($data->fieldOthers[$field] ?? 0));
            }
            $shares[$field] = $all > 0 ? (float) ($clean / $all) : null;
        }
        return $shares;
    }

    /**
     * Findings of the previous period that this one does not have any more. Fixed: none of the values to fix has visits any
     * more, and the clean spelling (the suggestion) has some, or, for a missing value, the field is complete now; one
     * whose clean spelling was in use before counts, too (whether somebody changed the link or the campaign ended cannot be
     * told). Gone, as with a campaign that ended: the others that cost points and whose values to fix have no visits any
     * more. A value that still arrives in another finding, or as the only spelling left, is not gone, nor is one that may
     * be among the "Others" of Matomo's report.
     *
     * @param array<string, true> $currentKeys
     * @return array<string, mixed> the arguments of Result: how many, the points they cost in the previous period, the
     *         value of the only one and the findings with the most points
     */
    private static function goneFindings(Result $previous, array $currentKeys, CampaignData $data): array
    {
        $fixed = [];
        $gone = [];
        foreach ($previous->findings as $finding) {
            if (isset($currentKeys[$finding->key()])) {
                continue;
            }
            $now = $data->fields[$finding->field] ?? [];
            $values = $finding->valuesToFix();
            $arrives = array_intersect_key(array_fill_keys($values, true), $now) !== [];
            $isFixed = $finding->type === Finding::INCOMPLETE
                ? $data->withSourceMedium
                : $finding->suggestion !== null && isset($now[$finding->suggestion]) && !$arrives;
            if ($isFixed) {
                $fixed[] = $finding;
            } elseif ($finding->scoreGain > 0 && $values !== [] && !$arrives && ($data->fieldOthers[$finding->field] ?? 0) === 0) {
                $gone[] = $finding;
            }
        }
        $points = static function (Finding $finding): float {
            return $finding->scoreGain;
        };
        // the value to name where it is one finding with one value to fix
        $value = static function (array $findings): ?string {
            $values = count($findings) === 1 ? $findings[0]->valuesToFix() : [];
            return count($values) === 1 ? $values[0] : null;
        };

        $byPoints = static function (Finding $a, Finding $b): int {
            return $b->scoreGain <=> $a->scoreGain;
        };
        usort($fixed, $byPoints);
        usort($gone, $byPoints);

        return [
            'fixedFindings' => count($fixed),
            'fixedPoints' => (float) array_sum(array_map($points, $fixed)),
            'fixedValue' => $value($fixed),
            'goneFindings' => count($gone),
            'gonePoints' => (float) array_sum(array_map($points, $gone)),
            'goneValue' => $value($gone),
            'fixedList' => array_slice($fixed, 0, Result::LISTED_MAX),
            'goneList' => array_slice($gone, 0, Result::LISTED_MAX),
        ];
    }

    /**
     * @param list<Finding> $findings
     * @return array<string, array<string, true>> field => the spellings to replace in groups of variants
     */
    private static function valuesToReplace(array $findings): array
    {
        $replace = [];
        foreach ($findings as $finding) {
            if ($finding->type === Finding::VARIANTS) {
                foreach ($finding->valuesToFix() as $value) {
                    $replace[$finding->field][$value] = true;
                }
            }
        }
        return $replace;
    }

    /**
     * @param callable(string, ?string): bool $isClean
     */
    private static function cleanVisits(CampaignData $data, callable $isClean): int
    {
        $scored = $data->withSourceMedium ? self::SCORED_FIELDS : ['name'];
        $clean = 0;
        foreach ($data->units as $unit) {
            foreach ($scored as $field) {
                if (!$isClean($field, $unit[$field] ?? null)) {
                    continue 2;
                }
            }
            $clean += (int) $unit['visits'];
        }
        return $clean;
    }

    /**
     * Where the values to change occur: the combinations of campaign name, source and medium with the most visits.
     *
     * @param list<array{name: ?string, source: ?string, medium: ?string, visits: int}> $units
     * @return list<array{name: ?string, source: ?string, medium: ?string, visits: int}>
     */
    private static function contexts(Finding $finding, array $units): array
    {
        if (!in_array($finding->field, self::SCORED_FIELDS, true)) {
            return [];
        }
        $fix = $finding->type === Finding::INCOMPLETE ? null : array_fill_keys($finding->valuesToChange(), true);
        $matches = [];
        foreach ($units as $unit) {
            $value = $unit[$finding->field] ?? null;
            if ($fix === null ? $value === null : ($value !== null && isset($fix[$value]))) {
                $matches[] = $unit;
            }
        }
        usort($matches, static function (array $a, array $b): int {
            return [$b['visits'], (string) $a['name'], (string) $a['source']] <=> [$a['visits'], (string) $b['name'], (string) $b['source']];
        });
        return array_slice($matches, 0, self::CONTEXTS);
    }

    /**
     * Whether all spellings of a campaign name, the clean one among them, occur in one and the same source and medium only:
     * then the places need no names to tell the spellings apart; and whether those to change do. Looks at every visit, not at
     * the few places contexts() names; visits without a known place (links with a campaign name only, "Others") are another
     * place.
     *
     * @param list<array{name: ?string, source: ?string, medium: ?string, visits: int}> $units
     * @return array{0: bool, 1: bool} all of them, those to change (Finding::$onePlace, Finding::$onePlaceToChange)
     */
    private static function onePlace(Finding $finding, array $units): array
    {
        if ($finding->field !== 'name' || count($finding->values) < 2) {
            return [false, false];
        }
        // spelling => its only place, false with a second one
        $places = [];
        $missing = $finding->values;
        foreach ($units as $unit) {
            $name = $unit['name'];
            if ($name === null || !isset($missing[$name])) {
                continue;
            }
            $here = [$unit['source'], $unit['medium']];
            $places[$name] = !isset($places[$name]) || $places[$name] === $here ? $here : false;
            $missing[$name] -= $unit['visits'];
        }
        $shared = static function (array $names) use ($places, $missing): bool {
            $place = null;
            foreach ($names as $name) {
                $here = $missing[$name] <= 0 ? ($places[$name] ?? false) : false;
                if ($here === false || ($place !== null && $place !== $here)) {
                    return false;
                }
                $place = $here;
            }
            return $place !== null;
        };

        return [$shared(array_keys($finding->values)), $shared($finding->valuesToChange())];
    }
}
