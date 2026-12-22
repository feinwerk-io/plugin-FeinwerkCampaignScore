<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Check;

/**
 * Whether the value behind a finding still arrives: the last day Matomo's daily campaign reports have it, looking back from
 * today, whatever period the finding was found in. A corrected link shows there within days, while the finding keeps its
 * points until its period ends. For campaign name, source and medium, the fields that cost points. Pure: the days come
 * from $read.
 *
 * Says nothing where a day of the last STOPPED_AFTER days cannot tell: its rare values are grouped as "Others", it shows
 * the value in another case or with other accents (Matomo's database groups those into one row per day), or its values come
 * from another report than those of the finding. Nor for a website without any campaign visits lately, which has nothing to
 * compare with (or no reports yet).
 */
final class Arrival
{
    /** seen today or yesterday */
    public const ARRIVING = 'arriving';
    /** not seen since yesterday, but within STOPPED_AFTER days */
    public const QUIET = 'quiet';
    /** not seen for STOPPED_AFTER days or more: probably corrected, or the campaign ended */
    public const STOPPED = 'stopped';

    /** how many days back the reports are read, in groups of STOPPED_AFTER days, the latest first */
    public const DAYS = 14;
    public const STOPPED_AFTER = 7;

    /** what a day says about a value */
    private const THERE = 1;
    private const NOT_THERE = 0;
    private const UNCERTAIN = -1;

    /**
     * @param list<Finding> $findings
     * @param bool $withSourceMedium whether the findings come from the reports of Marketing Campaigns Reporting
     * @param string $today YYYY-MM-DD in the website's timezone
     * @param callable(string, string): array<string, CampaignData> $read the campaign names, sources and mediums per day
     *        (YYYY-MM-DD) from one day to another
     * @return array<string, array{state: string, last_seen: string}> by Finding::key(); last_seen '' when no day with the
     *         value is known in the last DAYS days; without an entry nothing is known
     */
    public static function of(array $findings, bool $withSourceMedium, string $today, callable $read): array
    {
        $open = [];
        foreach (self::covered($findings) as $finding) {
            $open[$finding->key()] = $finding;
        }
        $arrivals = [];
        // the days since the latest day that cannot tell, by finding
        $uncertain = [];
        for ($offset = 0; $offset < self::DAYS && $open !== []; $offset += self::STOPPED_AFTER) {
            $days = $read(self::daysBefore($today, $offset + self::STOPPED_AFTER - 1), self::daysBefore($today, $offset));
            krsort($days);
            if ($offset === 0 && array_sum(array_map(static function (CampaignData $data): int {
                return $data->campaignVisits;
            }, $days)) <= 0) {
                return [];
            }
            foreach ($days as $day => $data) {
                $age = self::age((string) $day, $today);
                // the values of the day by field, folded: built where a finding asks for them
                $folded = [];
                foreach ($open as $key => $finding) {
                    $answer = $data->campaignVisits > 0 && $data->withSourceMedium !== $withSourceMedium
                        ? self::UNCERTAIN
                        : self::look($finding, $data, $folded);
                    if ($answer === self::UNCERTAIN) {
                        $uncertain[$key] = $uncertain[$key] ?? $age;
                    } elseif ($answer === self::THERE) {
                        if ($age <= 1 || !isset($uncertain[$key])) {
                            $arrivals[$key] = ['state' => self::state($age), 'last_seen' => (string) $day];
                            unset($open[$key]);
                        }
                        // else a later day may have hidden the value: its last day is not known, decided below
                    }
                }
            }
            // a day of the last week that cannot tell: older days add nothing
            $open = array_filter($open, static function (string $key) use ($uncertain): bool {
                return ($uncertain[$key] ?? self::STOPPED_AFTER) >= self::STOPPED_AFTER;
            }, ARRAY_FILTER_USE_KEY);
        }
        foreach (array_keys($open) as $key) {
            $arrivals[$key] = ['state' => self::STOPPED, 'last_seen' => ''];
        }
        return $arrivals;
    }

    /**
     * The findings an answer is given for: those on the fields that cost points. A keyword, content, group or placement can
     * hold thousands of values a day, and Matomo keeps only the largest of them. The possible typos in the row of another
     * finding get an answer of their own: they cost no points, so they never keep that finding open.
     *
     * @param list<Finding> $findings
     * @return list<Finding>
     */
    public static function covered(array $findings): array
    {
        $covered = [];
        foreach ($findings as $finding) {
            if (in_array($finding->field, Analyzer::SCORED_FIELDS, true)) {
                array_push($covered, $finding, ...($finding->type === Finding::SIMILAR ? [] : $finding->typoHints));
            }
        }
        return $covered;
    }

    /**
     * Whether the possible typos in the row of another finding still arrive: the state of the one that arrives most
     * recently with its last day, null without any or where it is not known.
     *
     * @param array<string, array{state: string, last_seen: string}> $arrivals
     * @return array{state: string, last_seen: string}|null
     */
    public static function ofTypos(Finding $finding, array $arrivals): ?array
    {
        if ($finding->type === Finding::SIMILAR || $finding->typoHints === []) {
            return null;
        }
        $days = [];
        foreach ($finding->typoHints as $hint) {
            $arrival = $arrivals[$hint->key()] ?? ['state' => '', 'last_seen' => ''];
            $days[$arrival['state']] = max($days[$arrival['state']] ?? '', $arrival['last_seen']);
        }
        foreach ([self::ARRIVING, self::QUIET, '', self::STOPPED] as $state) {
            if (isset($days[$state])) {
                return $state !== '' ? ['state' => $state, 'last_seen' => $days[$state]] : null;
            }
        }
        return null;
    }

    /**
     * The findings in the order to fix them: those that cost points first, the most points first, then those that cost points
     * but stopped arriving, then those without points (also there what stopped arriving last).
     *
     * @param list<Finding> $findings
     * @param array<string, array{state: string, last_seen: string}> $arrivals
     * @return list<Finding>
     */
    public static function order(array $findings, array $arrivals): array
    {
        $rank = static function (Finding $finding) use ($arrivals): array {
            return [self::place($finding->scoreGain, $arrivals[$finding->key()]['state'] ?? ''), -$finding->scoreGain, -$finding->visits];
        };
        usort($findings, static function (Finding $a, Finding $b) use ($rank): int {
            return $rank($a) <=> $rank($b);
        });
        return $findings;
    }

    /** The place of a finding in order(): 0 to fix, 1 stopped arriving, 2 without points, 3 without points and stopped. */
    public static function place(float $points, string $state): int
    {
        return ($points > 0 ? 0 : 2) + (self::hasStopped($state) ? 1 : 0);
    }

    /**
     * How many findings cost points and how many of those are still open: their value arrives, or it alone is not known
     * (the findings order() puts first). Null where nothing is known about any of them (no campaign visits lately, or the
     * daily reports could not be read): "all open" would be made up.
     *
     * @param list<Finding> $findings
     * @param array<string, array{state: string, last_seen: string}> $arrivals
     * @return array{points: int, open: int}|null
     */
    public static function counts(array $findings, array $arrivals): ?array
    {
        $counts = ['points' => 0, 'open' => 0];
        $known = false;
        foreach ($findings as $finding) {
            $state = $arrivals[$finding->key()]['state'] ?? '';
            // rounded as the API gives the points, so its rows and these counts agree
            $place = self::place(round($finding->scoreGain, 4), $state);
            if ($place >= 2) {
                continue;
            }
            $known = $known || $state !== '';
            $counts['points']++;
            $counts['open'] += $place === 0 ? 1 : 0;
        }
        return $counts['points'] === 0 || $known ? $counts : null;
    }

    /**
     * Whether a row whose own values stopped arriving has possible typos beside them that may still arrive: they cost no
     * points, but the row is not all done.
     *
     * @param array<string, mixed> $row type, typos, arrival and typos_arrival of the row (its metadata), as far as known
     */
    public static function onlyTyposOpen(array $row): bool
    {
        return self::hasStopped((string) ($row['arrival'] ?? '')) && !self::hasStopped((string) ($row['typos_arrival'] ?? ''))
            && count(Finding::rowTypes((string) ($row['type'] ?? ''), $row['typos'] ?? null)) > 1;
    }

    public static function hasStopped(string $state): bool
    {
        return $state === self::STOPPED;
    }

    private static function state(int $age): string
    {
        return $age <= 1 ? self::ARRIVING : ($age < self::STOPPED_AFTER ? self::QUIET : self::STOPPED);
    }

    /**
     * What a day says: whether it has visits with a value to fix (for a typo hint with any spelling of it), or visits
     * without the value that is missing.
     *
     * @param array<string, array<string, true>> $folded values of the day by field and kind of folding, completed here
     */
    private static function look(Finding $finding, CampaignData $data, array &$folded): int
    {
        $field = $finding->field;
        if ($finding->type === Finding::INCOMPLETE) {
            return Analyzer::missingVisits($data, $field) > 0 ? self::THERE : self::NOT_THERE;
        }
        $values = $data->fields[$field] ?? [];
        $typo = $finding->type === Finding::SIMILAR;
        if ($typo) {
            $spellings = $folded['any ' . $field] ?? ($folded['any ' . $field] = self::foldedSet($values, [ValueRules::class, 'normalize']));
        }
        foreach ($finding->valuesToFix() as $value) {
            if (($values[$value] ?? 0) > 0 || ($typo && isset($spellings[ValueRules::normalize((string) $value)]))) {
                return self::THERE;
            }
        }
        if (($data->fieldOthers[$field] ?? 0) > 0) {
            return self::UNCERTAIN;
        }
        $rows = $folded['row ' . $field] ?? ($folded['row ' . $field] = self::foldedSet($values, [ValueRules::class, 'databaseForm']));
        foreach ($finding->valuesToFix() as $value) {
            if (isset($rows[ValueRules::databaseForm((string) $value)])) {
                return self::UNCERTAIN;
            }
        }
        return self::NOT_THERE;
    }

    /**
     * @param array<string|int, int> $values value => visits
     * @param callable(string): string $fold
     * @return array<string, true>
     */
    private static function foldedSet(array $values, callable $fold): array
    {
        $set = [];
        foreach ($values as $value => $visits) {
            if ($visits > 0) {
                $set[$fold((string) $value)] = true;
            }
        }
        return $set;
    }

    private static function daysBefore(string $today, int $days): string
    {
        return (new \DateTimeImmutable($today . ' 12:00:00', new \DateTimeZone('UTC')))->modify('-' . $days . ' days')->format('Y-m-d');
    }

    private static function age(string $day, string $today): int
    {
        $utc = new \DateTimeZone('UTC');

        return (int) (new \DateTimeImmutable($day, $utc))->diff(new \DateTimeImmutable($today, $utc))->days;
    }
}
