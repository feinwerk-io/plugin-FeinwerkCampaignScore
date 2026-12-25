<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Ui;

use Piwik\Plugins\FeinwerkCampaignScore\Check\Arrival;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Finding;

/**
 * The variables of templates/_scoreCard.twig: the score with its basis, the fields checked, the visits that could not
 * be checked, a hint without Marketing Campaigns Reporting, and (dashboard widget) the largest problems.
 */
final class ScoreCard
{
    /** size of the sparkline in the card (SVG viewBox) */
    public const SPARK_WIDTH = 120;
    public const SPARK_HEIGHT = 28;
    /** the fewest scores the sparkline draws */
    public const SPARK_MIN_SCORES = 3;

    /** how many of the largest findings the card's next step counts */
    public const NEXT_STEP = 3;

    /** from this score on the card shows "good", below OK_FROM "poor" */
    public const GOOD_FROM = 90.0;
    public const OK_FROM = 70.0;

    /**
     * The level of a score for its colour and verdict: good, ok or poor, of the score as shown in whole percent, so a
     * 69.6 shown as "70 %" is not called poor.
     */
    public static function level(float $score): string
    {
        $shown = round($score);

        return $shown >= self::GOOD_FROM ? 'good' : ($shown >= self::OK_FROM ? 'ok' : 'poor');
    }

    /**
     * @param array<string, mixed> $score the columns of the API method getScore
     * @param list<array<string, mixed>> $findings rows of getFindings (columns plus the metadata "values")
     * @param bool $mcrActivated whether Marketing Campaigns Reporting is activated
     * @param callable(string, mixed...): string $translate
     * @param callable(int|float): string $formatNumber
     * @param callable(int|float): string $formatPercent
     * @param callable(int|float): string|null $formatOneDecimal points with one decimal (default: plain number_format)
     * @param int $topProblems how many findings the widget lists (0: the report page, which lists none)
     * @return array<string, mixed>
     */
    public static function variables(
        array $score,
        array $findings,
        bool $mcrActivated,
        callable $translate,
        callable $formatNumber,
        callable $formatPercent,
        ?callable $formatOneDecimal = null,
        int $topProblems = 3
    ): array {
        $formatOneDecimal = $formatOneDecimal ?? static function ($number): string {
            return number_format((float) $number, 1);
        };
        $withSourceMedium = !empty($score['with_source_medium']);
        $unchecked = (int) ($score['unchecked_visits'] ?? 0);
        $hasData = isset($score['score']);
        // without a score: no campaign visits at all, or campaign visits none of which could be checked (the second
        // case must not get the advice to add mtm_/utm_ parameters, which the links already carry)
        $campaignVisits = (int) ($score['campaign_visits'] ?? 0);
        $value = $hasData ? (float) $score['score'] : 0.0;

        // the texts of FindingTexts pass their values as a list
        $withList = static function (string $key, array $args = []) use ($translate): string {
            return $translate($key, ...$args);
        };
        $problems = [];
        $topPoints = 0.0;
        // the same sentence for the largest finding alone, which a narrow widget shows
        $firstPoints = 0.0;
        // the sentence above the list counts only the findings that bring points (a keyword variant brings none)
        $withPoints = 0;
        foreach (array_slice($findings, 0, $topProblems) as $finding) {
            $type = (string) ($finding['type'] ?? '');
            $gain = (float) ($finding['score_gain'] ?? 0);
            // one whose value stopped arriving needs no fix any more: it says so and brings no points in the sentences
            $stopped = Arrival::hasStopped((string) ($finding['arrival'] ?? ''));
            $toGain = $stopped ? 0.0 : $gain;
            $topPoints += $toGain;
            $firstPoints = $problems === [] ? $toGain : $firstPoints;
            $withPoints += $toGain > 0 ? 1 : 0;
            // where only a possible typo in the row is still to check: its state beside it, that of several behind the row's
            $typoState = FindingTexts::typoState($finding, $withList);
            $typosToCheck = $typoState === '' ? FindingTexts::typosToCheck($finding, $withList) : '';
            $problems[] = [
                'new' => (int) ($finding['new'] ?? 0) === 1,
                // the widget shows the points it is sorted by; none shows "-", as in Matomo's tables
                'points' => FindingTexts::points($gain, $formatOneDecimal),
                // a possible typo in the row is named beside its value
                'problem' => FindingTexts::type($type, $withList),
                // '' where it goes without saying, as in the findings table
                'field' => FindingTexts::saysField($type, (string) ($finding['field'] ?? ''))
                    ? FindingTexts::field((string) ($finding['field'] ?? ''), $translate)
                    : '',
                'value' => FindingTexts::valueToChange($type, (string) ($finding['label'] ?? ''), (array) ($finding['values'] ?? []), (string) ($finding['suggestion'] ?? ''), $withList, $formatNumber, $finding['typos'] ?? null, $typoState),
                // the fix right in the widget; '' where none can be given
                'suggestion' => (string) ($finding['suggestion'] ?? ''),
                // with its visits where it is one of the spellings in use, which the value then leaves out
                'suggestionVisits' => FindingTexts::showsClean((array) ($finding['values'] ?? []), (string) ($finding['suggestion'] ?? ''))
                    ? $formatNumber($finding['values'][(string) $finding['suggestion']])
                    : '',
                'stopped' => $stopped
                    ? FindingTexts::arrival($type, Arrival::STOPPED, (string) ($finding['last_seen'] ?? ''), $withList) . ($typosToCheck !== '' ? ' · ' . $typosToCheck : '')
                    : '',
                // and what to do where there is none, as in the table; nothing once the value stopped arriving
                'hint' => !$stopped && (string) ($finding['suggestion'] ?? '') === ''
                    ? FindingTexts::hint($type, (string) ($finding['field'] ?? ''), $translate)
                    : '',
            ];
        }

        $delta = null;
        $deltaPoints = null;
        $deltaDirection = null;
        if ($hasData && isset($score['previous_score'])) {
            $points = (int) round($value) - (int) round((float) $score['previous_score']);
            $deltaPoints = $points;
            $deltaDirection = $points > 0 ? 'up' : ($points < 0 ? 'down' : 'same');
            $delta = $points === 0
                ? $translate('FeinwerkCampaignScore_DeltaSame')
                : $translate(abs($points) === 1 ? 'FeinwerkCampaignScore_DeltaChangeOne' : 'FeinwerkCampaignScore_DeltaChange', ($points > 0 ? '+' : '-') . abs($points));
        }

        $level = self::level($value);
        // where the missing points are: the points of all findings per field, in the unit of the Points column; only
        // with source and medium, where there is more than the campaign name
        $lost = [];
        foreach ($findings as $finding) {
            $gain = (float) ($finding['score_gain'] ?? 0);
            if ($gain <= 0) {
                continue;
            }
            $field = (string) ($finding['field'] ?? '');
            $lost[$field] = [
                'points' => ($lost[$field]['points'] ?? 0.0) + $gain,
                'count' => ($lost[$field]['count'] ?? 0) + 1,
            ];
        }
        uasort($lost, static function (array $a, array $b): int {
            return $b['points'] <=> $a['points'];
        });
        $largest = $lost === [] ? 0.0 : max(array_column($lost, 'points'));
        $lostPoints = [];
        foreach ($lost as $field => $entry) {
            $lostPoints[] = [
                'field' => FindingTexts::field((string) $field, $translate),
                'points' => FindingTexts::points($entry['points'], $formatOneDecimal, ''),
                'width' => $largest > 0 ? max(4, (int) round($entry['points'] / $largest * 100)) : 0,
                'findings' => $entry['count'] === 1
                    ? $translate('FeinwerkCampaignScore_FindingsCountOne')
                    : $translate('FeinwerkCampaignScore_FindingsCountMany', $formatNumber($entry['count'])),
            ];
        }
        $fixed = (int) ($score['fixed_findings'] ?? 0);
        $fixedNames = $hasData ? self::names($score['fixed_list'] ?? [], $fixed, $translate, $formatNumber) : [];

        return [
            'hasData' => $hasData,
            // the verdict as a word, so the level does not hang on colour alone
            'verdict' => $hasData ? $translate('FeinwerkCampaignScore_Verdict' . ucfirst($level)) : '',
            'lostPoints' => $hasData && $withSourceMedium && $lostPoints !== [] ? $lostPoints : [],
            // one point or less (rounded like the score): no number in the sentence ("the missing 1 points")
            'lostTitle' => !$hasData ? '' : (100 - (int) round($value) > 1
                ? $translate('FeinwerkCampaignScore_LostPointsTitle', $formatNumber(100 - (int) round($value)))
                : $translate('FeinwerkCampaignScore_LostPointsTitleFew')),
            'topPointsOne' => round($firstPoints, 1) > 0
                ? $translate('FeinwerkCampaignScore_TopFindingsPointsOne', FindingTexts::points($firstPoints, $formatOneDecimal, ''))
                : null,
            // too little to name a number: no sentence ("up to +< 0.1 points")
            'topPoints' => round($topPoints, 1) > 0 && $withPoints > 0
                ? ($withPoints === 1
                    // one of several: the first, the others bring no points
                    ? $translate(count($problems) > 1 ? 'FeinwerkCampaignScore_TopFindingsPointsFirst' : 'FeinwerkCampaignScore_TopFindingsPointsOne',
                        FindingTexts::points($topPoints, $formatOneDecimal, ''))
                    : $translate('FeinwerkCampaignScore_TopFindingsPoints', $formatNumber($withPoints), FindingTexts::points($topPoints, $formatOneDecimal, '')))
                : null,
            'fixed' => $hasData && $fixed > 0
                ? ($fixed === 1 ? $translate('FeinwerkCampaignScore_FixedOne') : $translate('FeinwerkCampaignScore_FixedMany', $formatNumber($fixed)))
                : null,
            // the only one by its name, with what it became: no click is needed
            'fixedNamed' => $hasData && $fixed === 1 && (string) ($score['fixed_value'] ?? '') !== '' ? self::fixedNamed($fixedNames[0] ?? null, $translate) : null,
            // for changeCause(): how many and what they cost in the previous period
            'fixedCount' => $fixed,
            'fixedPoints' => (float) ($score['fixed_findings_points'] ?? 0),
            'goneCount' => (int) ($score['gone_findings'] ?? 0),
            'gonePoints' => (float) ($score['gone_findings_points'] ?? 0),
            'goneValue' => (string) ($score['gone_value'] ?? ''),
            // which ones, behind a click on their number
            'fixedNames' => $fixedNames,
            'goneNames' => $hasData ? self::names($score['gone_list'] ?? [], (int) ($score['gone_findings'] ?? 0), $translate, $formatNumber) : [],
            'delta' => $delta,
            'deltaPoints' => $deltaPoints,
            'deltaExact' => $deltaPoints !== null ? $value - (float) $score['previous_score'] : null,
            'deltaDirection' => $deltaDirection,
            'noData' => $translate($campaignVisits > 0 ? 'FeinwerkCampaignScore_ScoreNoneChecked' : 'FeinwerkCampaignScore_ScoreNoData'),
            'noDataHint' => $campaignVisits > 0
                ? $translate('FeinwerkCampaignScore_ScoreUnchecked', $formatNumber($unchecked > 0 ? $unchecked : $campaignVisits))
                : $translate('FeinwerkCampaignScore_ScoreNoDataHint'),
            'score' => $hasData ? $formatPercent((int) round($value)) : '',
            'level' => $level,
            'basis' => $translate(
                'FeinwerkCampaignScore_ScoreBasis',
                $formatNumber((int) ($score['clean_visits'] ?? 0)),
                $formatNumber((int) ($score['checked_visits'] ?? 0))
            ),
            'fields' => $translate($withSourceMedium ? 'FeinwerkCampaignScore_ScoreFieldsAll' : 'FeinwerkCampaignScore_ScoreFieldsName'),
            'unchecked' => $unchecked > 0 ? $translate('FeinwerkCampaignScore_ScoreUnchecked', $formatNumber($unchecked)) : null,
            // the checked field and what Marketing Campaigns Reporting adds, in one sentence
            'fieldsHint' => !$withSourceMedium && !$mcrActivated ? $translate('FeinwerkCampaignScore_ScoreFieldsHint') : null,
            'problems' => $problems,
            // all clean and nothing to list: the score says it, the widget needs no empty list
            'allClean' => $hasData && $findings === [] && (int) round($value) === 100,
        ];
    }

    /** how many fixed or gone findings the card names after a click; one more is named, too, instead of "and 1 more" */
    private const NAMES_MAX = 10;

    /**
     * The findings of the previous period that are fixed or gone, by the values that were to correct: "black friday deals!",
     * "e-mail (Campaign medium)", "Campaign medium (not set)" for a missing value, then "and 12 more"; the fixed ones with
     * what they became: "winter_sale → winter-sale".
     *
     * @param mixed $listed fixed_list or gone_list of getScore: type, field, values and suggestion, HTML-encoded as Matomo
     *        stores them
     * @param int $count how many there are in all
     * @param callable(string, mixed...): string $translate
     * @param callable(int|float): string $formatNumber
     * @return list<array{value: string, clean: string, field: string}> clean: the spelling in use now, '' where there is
     *         none; field: '' for a campaign name; value and clean HTML-encoded
     */
    private static function names($listed, int $count, callable $translate, callable $formatNumber): array
    {
        $names = [];
        foreach (is_array($listed) ? $listed : [] as $finding) {
            $type = (string) ($finding['type'] ?? '');
            $field = (string) ($finding['field'] ?? '');
            $values = implode(', ', array_map('strval', (array) ($finding['values'] ?? [])));
            $names[] = $type === Finding::INCOMPLETE
                ? ['value' => FindingTexts::field($field, $translate) . ' ' . $translate('FeinwerkCampaignScore_EmptyValue'), 'clean' => '', 'field' => '']
                // the problem, which can name the field elsewhere, does not stand here
                : ['value' => $values, 'clean' => (string) ($finding['suggestion'] ?? ''), 'field' => self::otherField($field, $translate)];
        }
        if ($names === [] || $count <= self::NAMES_MAX + 1) {
            return $names;
        }

        return array_merge(array_slice($names, 0, self::NAMES_MAX),
            [['value' => $translate('FeinwerkCampaignScore_CardListMore', $formatNumber($count - self::NAMES_MAX)), 'clean' => '', 'field' => '']]);
    }

    /**
     * The only fixed finding in the parts of its sentence, "winter_sale → winter-sale fixed", so what it became can stand out: a
     * language may put the names anywhere in it. Null where a name is too long for the line; the finding is counted then.
     *
     * @param array{value: string, clean: string, field: string}|null $name of names()
     * @param callable(string, mixed...): string $translate
     * @return array{before: string, value: string, clean: string, field: string, after: string}|null value and clean HTML-encoded
     */
    private static function fixedNamed(?array $name, callable $translate): ?array
    {
        if ($name === null || self::shortName($name['value']) === '' || ($name['clean'] !== '' && self::shortName($name['clean']) === '')) {
            return null;
        }
        $parts = explode("\0", $translate('FeinwerkCampaignScore_CardFixedNamed', "\0"), 2);

        return ['before' => $parts[0]] + $name + ['after' => $parts[1] ?? ''];
    }

    /**
     * What caused the change of the score, in the line under it. A lower score: the new findings ("5 new findings -13 · 2 fixed
     * +3 · the rest +1"), or where they are not the cause, the findings from before that cost more now ("1 finding costs
     * more points now -3 · the rest +1"). A higher one: the two largest of the findings that are fixed, those that are only gone,
     * those that cost less now and the new ones ("3 findings gone +13 · 2 new findings -7 · the rest +4"). The rest is the
     * change without them, in the same whole points, so the line adds up. A single finding is named ("winter sale →
     * winter-sale fixed +7 · 4711 costs fewer points +11", "crm (Campaign medium) is new -33"), without its points where it is the
     * whole change: they stand right above. Null without a change or without such findings.
     *
     * @param array<string, mixed> $card variables()
     * @param list<array<string, mixed>> $findings all findings of the period (columns plus metadata)
     * @param callable(string, mixed...): string $translate
     * @param callable(int|float): string $formatNumber
     * @return array{parts: list<array{text: string, points: string, direction: string, state: string, type: string|null, rows: string, last: int, names: list<array{value: string, clean: string, field: string}>, areFixed: bool, named: array{before: string, value: string, clean: string, field: string, after: string}|null}>, rest: array{before: string, points: string, after: string, direction: string}|null, fixed: bool}|null
     *         text: may hold a campaign value, HTML-encoded as Matomo stores it; points: '' where the text says it without;
     *         direction: down, up or same, for their colour; state: "no longer arriving" for the only new or worse one, else '';
     *         type: the value of findingType that shows these findings, '' for all, null where the table has none of them
     *         (fixed, gone); rows: more or less for the rows that cost more or less than in the previous period
     *         (FindingTexts::changeOf()), else ''; last: the place of the last of them among all findings, from 0; names: which findings a number counts that are in no table any more (fixed,
     *         gone), [] where the text has the name; areFixed: they are fixed; named: the only fixed one with what it became,
     *         in place of the text; rest: null where nothing is left; fixed: one part names the fixed findings
     */
    public static function changeCause(array $card, array $findings, callable $translate, callable $formatNumber): ?array
    {
        $change = (int) ($card['deltaPoints'] ?? 0);
        $parts = self::causes($change, $card, $findings);
        if ($parts === []) {
            return null;
        }
        $rest = $change;
        $exactRest = (float) ($card['deltaExact'] ?? INF);
        foreach ($parts as $i => $part) {
            $parts[$i]['shown'] = (int) round($part['points']);
            $rest -= $parts[$i]['shown'];
            $exactRest -= $part['points'];
        }
        // too little for a whole point: said in words, "-0" would be none, and the rest would repeat the change
        $little = $parts[0]['shown'] === 0;
        if (!$little && abs($exactRest) < 0.5) {
            // they are the whole change: a point left over comes from rounding only
            [$parts, $rest] = self::withoutRoundingRest($parts, $rest);
        }
        $rest = $little ? 0 : $rest;
        $alone = count($parts) === 1;
        $result = [];
        // "1 finding fixed · 2 cost fewer points": the second part does without the word where the first one has it
        $counted = false;
        foreach ($parts as $i => $part) {
            $name = $part['count'] === 1 ? self::shortName($part['value']) : '';
            $key = 'FeinwerkCampaignScore_Card' . $part['kind'];
            if ($name !== '') {
                // "crm (Campaign medium) is new": the problem, which can name the field elsewhere, does not stand here
                $field = $part['kind'] === 'Gone' ? (string) ($card['goneNames'][0]['field'] ?? '') : self::otherField($part['field'], $translate);
                $text = $translate(
                    $key . ($part['kind'] === 'Less' && !$alone ? 'ShortNamed' : 'Named'),
                    $name . ($field !== '' ? ' (' . htmlspecialchars($field, ENT_QUOTES, 'UTF-8') . ')' : '')
                );
            } else {
                $key .= $counted && $part['kind'] !== 'New' ? 'Short' : '';
                $text = $part['count'] === 1 ? $translate($key . 'One') : $translate($key, $formatNumber($part['count']));
                $counted = true;
            }
            $result[] = [
                'text' => $text,
                'points' => $little ? $translate('FeinwerkCampaignScore_CardNewLittle')
                    : ($name !== '' && $alone && $rest === 0 ? '' : self::signed($part['shown'], $formatNumber)),
                'direction' => $little ? 'same' : ($part['shown'] > 0 ? 'up' : 'down'),
                // the only new or worse one that no longer arrives: nothing is left to fix, said without a click
                'state' => $part['count'] === 1 && $part['stopped'] !== '' && in_array($part['kind'], ['New', 'Worse'], true)
                    ? FindingTexts::arrival($part['stopped'], Arrival::STOPPED, '', $translate) : '',
                'type' => $part['type'],
                'rows' => ['Worse' => 'more', 'Less' => 'less'][$part['kind']] ?? '',
                'last' => $part['last'],
                'names' => $name === '' ? ($card[['Fixed' => 'fixedNames', 'Gone' => 'goneNames'][$part['kind']] ?? ''] ?? []) : [],
                'areFixed' => $part['kind'] === 'Fixed',
                'named' => $part['kind'] === 'Fixed' && $name !== '' ? $card['fixedNamed'] : null,
            ];
        }

        return [
            'parts' => $result,
            'rest' => $rest === 0 ? null : self::changeRest($rest, $translate, $formatNumber),
            'fixed' => in_array('Fixed', array_column($parts, 'kind'), true),
        ];
    }

    /**
     * The findings that made the change, with their points (minus: they cost), as changeCause() names them.
     *
     * @param array<string, mixed> $card
     * @param list<array<string, mixed>> $findings
     * @return list<array{kind: string, count: int, points: float, type: string|null, value: string, field: string, stopped: string, last: int}> value,
     *         field and stopped (its type where its value no longer arrives, else ''): of the last one of the kind, for its name and
     *         state where it is the only one (field: '' for the fixed and gone ones, which are not among $findings); last: the place of the last one among $findings
     */
    private static function causes(int $change, array $card, array $findings): array
    {
        if ($change === 0) {
            return [];
        }
        $part = static function (string $kind, ?string $type): array {
            return ['kind' => $kind, 'count' => 0, 'points' => 0.0, 'type' => $type, 'value' => '', 'field' => '', 'stopped' => '', 'last' => 0];
        };
        $new = $part('New', Finding::FILTER_NEW);
        $worse = $part('Worse', '');
        $less = $part('Less', '');
        $add = static function (array $to, float $points, array $finding, int $place): array {
            return ['count' => $to['count'] + 1, 'points' => $to['points'] + $points, 'value' => self::valueOf($finding),
                'field' => (string) ($finding['field'] ?? ''),
                'stopped' => Arrival::hasStopped((string) ($finding['arrival'] ?? '')) && !Arrival::onlyTyposOpen($finding) ? (string) ($finding['type'] ?? '') : '',
                'last' => $place] + $to;
        };
        foreach (array_values($findings) as $place => $finding) {
            $gain = (float) ($finding['score_gain'] ?? 0);
            $more = FindingTexts::changeOf($gain, $finding['previous_score_gain'] ?? null);
            if ((int) ($finding['new'] ?? 0) === 1) {
                $new = $add($new, -$gain, $finding, $place);
            } elseif ($more > 0) {
                $worse = $add($worse, -$more, $finding, $place);
            } elseif ($more < 0) {
                $less = $add($less, -$more, $finding, $place);
            }
        }
        if ($new['count'] === count($findings)) {
            // all are new: the filter would find nothing else
            $new['type'] = '';
        }
        $fixed = ['count' => (int) ($card['fixedCount'] ?? 0), 'points' => (float) ($card['fixedPoints'] ?? 0), 'value' => (string) ($card['fixedNamed']['value'] ?? '')]
            + $part('Fixed', null);
        $gone = ['count' => (int) ($card['goneCount'] ?? 0), 'points' => (float) ($card['gonePoints'] ?? 0), 'value' => (string) ($card['goneValue'] ?? '')]
            + $part('Gone', null);
        $counts = static function (array $part): bool {
            return (int) round(abs($part['points'])) >= 1;
        };
        if ($change > 0) {
            $parts = array_filter([$fixed, $gone, $less, $new], $counts);
            // the two largest, in this order
            uasort($parts, static function (array $a, array $b): int {
                return abs($b['points']) <=> abs($a['points']);
            });
            $parts = array_slice($parts, 0, 2, true);
            ksort($parts);

            return array_values($parts);
        }
        $cause = $worse['count'] > 0 && !self::isCausedByNew($change, -$new['points']) ? $worse : $new;
        if (round(-$cause['points'], 1) <= 0) {
            return [];
        }

        // what was fixed or is gone belongs to it where it leaves less for the rest: "2 new findings -5 · 1 fixed +3" for -2
        // points; of the two the one that leaves the least
        $rest = $change - (int) round($cause['points']);
        $parts = [$cause];
        $least = abs($rest);
        foreach ($counts($cause) ? array_filter([$fixed, $gone], $counts) : [] as $other) {
            $left = abs($rest - (int) round($other['points']));
            if ($left < $least) {
                [$parts, $least] = [[$cause, $other], $left];
            }
        }

        return $parts;
    }

    /**
     * The parts take up what is left over from rounding: a point at a time, the part that is closest to it, never a whole
     * point beside what its findings account for.
     *
     * @param list<array<string, mixed>> $parts with points and shown
     * @return array{0: list<array<string, mixed>>, 1: int} the parts and what is left all the same
     */
    private static function withoutRoundingRest(array $parts, int $rest): array
    {
        while ($rest !== 0) {
            $step = $rest <=> 0;
            $best = null;
            $least = 1.0;
            foreach ($parts as $i => $part) {
                $off = abs($part['shown'] + $step - $part['points']);
                if ($part['shown'] + $step !== 0 && $off < $least) {
                    [$best, $least] = [$i, $off];
                }
            }
            if ($best === null) {
                break;
            }
            $parts[$best]['shown'] += $step;
            $rest -= $step;
        }

        return [$parts, $rest];
    }

    /**
     * The field a value belongs to, as people read it; '' for a campaign name, which goes without saying.
     *
     * @param callable(string, mixed...): string $translate
     */
    private static function otherField(string $field, callable $translate): string
    {
        return $field !== '' && $field !== 'name' ? FindingTexts::field($field, $translate) : '';
    }

    /** the longest campaign value the card's line names (characters): longer ones would take lines of their own */
    private const NAME_MAX = 24;

    /** The value as the line names it, '' for a long one. */
    private static function shortName(string $value): string
    {
        return mb_strlen(html_entity_decode($value, ENT_QUOTES, 'UTF-8'), 'UTF-8') <= self::NAME_MAX ? $value : '';
    }

    /**
     * The one value a finding is about, '' where it has several or none (a missing value).
     *
     * @param array<string, mixed> $finding columns plus metadata
     */
    private static function valueOf(array $finding): string
    {
        $values = array_map('strval', array_keys((array) ($finding['values'] ?? [])));
        $clean = (string) ($finding['type'] ?? '') === Finding::VARIANTS ? [(string) ($finding['suggestion'] ?? '')] : [];
        $values = array_values(array_diff($values, $clean, array_map('strval', (array) ($finding['typos'] ?? []))));

        return count($values) === 1 ? $values[0] : '';
    }

    /** @param callable(int|float): string $formatNumber */
    private static function signed(int $points, callable $formatNumber): string
    {
        return ($points > 0 ? '+' : '-') . $formatNumber(abs($points));
    }

    /** Whether new findings that cost this many points are what a fall of the score comes from: at least half of it. */
    public static function isCausedByNew(int $change, float $newCost): bool
    {
        return $newCost * 2 >= -$change;
    }

    /**
     * "the rest +2" in its parts, so the number alone can have a colour: a language may put it anywhere in the sentence.
     *
     * @return array{before: string, points: string, after: string, direction: string}
     */
    private static function changeRest(int $rest, callable $translate, callable $formatNumber): array
    {
        $parts = explode("\0", $translate('FeinwerkCampaignScore_CardAllElse', "\0"), 2);

        return [
            'before' => $parts[0],
            'points' => self::signed($rest, $formatNumber),
            'after' => $parts[1] ?? '',
            'direction' => $rest > 0 ? 'up' : 'down',
        ];
    }

    /**
     * The link under the widget's top findings: "Show all 7 findings"; for one "Show the finding in the report"; '' without.
     *
     * @param callable(string, mixed...): string $translate
     * @param callable(int|float): string $formatNumber
     */
    public static function showAll(int $findings, callable $translate, callable $formatNumber): string
    {
        if ($findings < 1) {
            return '';
        }

        return $findings === 1
            ? $translate('FeinwerkCampaignScore_ShowOneFinding')
            : $translate('FeinwerkCampaignScore_ShowAllFindings', $formatNumber($findings));
    }

    /**
     * The sparkline (SVG path data) for the scores of the last periods, oldest first, on a fixed scale from 0 to 100
     * percent. Every period keeps its place: "line" joins neighbouring scores, "gaps" bridges periods without a score
     * (drawn faint and dotted), and a score with no neighbour is a dot (a segment of length 0 with round line caps).
     * Null with fewer than SPARK_MIN_SCORES scores: two read as a lone dash beside the score, not as a trend. The line
     * starts at the first period with a score and spans the whole width, as the graph does: periods before it (a
     * website that started with campaigns lately) would push a few points into the right edge.
     *
     * @param list<float|null> $scores percent
     * @return array{line: string, gaps: string, dots: list<array{x: string, y: string}>}|null dots: every score, the
     *         last one (the selected period) last
     */
    public static function sparkline(array $scores): ?array
    {
        $scores = array_values($scores);
        while ($scores !== [] && $scores[0] === null) {
            array_shift($scores);
        }
        $count = count($scores);
        $points = [];
        foreach ($scores as $i => $score) {
            if ($score !== null) {
                $x = $i * self::SPARK_WIDTH / max(1, $count - 1);
                $y = self::SPARK_HEIGHT - max(0.0, min(100.0, (float) $score)) / 100 * self::SPARK_HEIGHT;
                $points[$i] = self::number($x) . ',' . self::number($y);
            }
        }
        if (count($points) < self::SPARK_MIN_SCORES) {
            return null;
        }
        $line = '';
        $gaps = '';
        $previous = null;
        foreach ($points as $i => $point) {
            if ($previous === null || $i - $previous > 1) {
                if ($previous !== null) {
                    $gaps .= 'M' . $points[$previous] . 'L' . $point;
                }
                $alone = !isset($points[$i + 1]);
                $line .= 'M' . $point . ($alone ? 'l0,0' : '');
            } else {
                $line .= 'L' . $point;
            }
            $previous = $i;
        }
        $dots = [];
        foreach ($points as $point) {
            [$x, $y] = explode(',', $point);
            $dots[] = ['x' => $x, 'y' => $y];
        }
        return ['line' => $line, 'gaps' => $gaps, 'dots' => $dots];
    }

    /**
     * The text with a capital first letter, for the start of a line ("novembre 2026" there reads "Novembre 2026"; inside
     * a sentence it stays as the language writes it). Pure, multibyte safe.
     */
    public static function lineStart(string $text): string
    {
        return $text === '' ? '' : mb_strtoupper(mb_substr($text, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($text, 1, null, 'UTF-8');
    }

    /**
     * Whether the latest period with a score up to today (its start date Y-m-d) lies in the year of the date shown: then
     * the empty card offers that period, in the unit shown, instead of the whole year. Pure.
     */
    public static function laterInSameYear(?string $laterStart, int $shownYear): bool
    {
        return $laterStart !== null && $shownYear > 0 && (int) substr($laterStart, 0, 4) === $shownYear;
    }

    /**
     * The years the empty card still looks at when no period up to today has a score: this year, then the last one,
     * each as the first day of the year, without the year of the date shown (the card has looked at it already). Pure.
     *
     * @return list<string>
     */
    public static function recentYears(int $thisYear, int $shownYear): array
    {
        $years = [];
        foreach ([$thisYear, $thisYear - 1] as $year) {
            if ($year !== $shownYear) {
                $years[] = sprintf('%04d-01-01', $year);
            }
        }

        return $years;
    }

    /**
     * The index of the latest period that has a score, the last one included; null when none has.
     *
     * @param array<int, float|null> $scores oldest first
     */
    public static function latestScored(array $scores): ?int
    {
        $scores = array_values($scores);
        for ($i = count($scores) - 1; $i >= 0; $i--) {
            if ($scores[$i] !== null) {
                return $i;
            }
        }
        return null;
    }

    /**
     * The index of the latest period before the last (the selected one) that has a score; null when none has.
     *
     * @param array<int, float|null> $scores oldest first, the selected period last
     */
    public static function lastScoredBefore(array $scores): ?int
    {
        $scores = array_values($scores);
        for ($i = count($scores) - 2; $i >= 0; $i--) {
            if ($scores[$i] !== null) {
                return $i;
            }
        }
        return null;
    }

    /**
     * The longer period the empty card offers: the month for a day or a week, else (or when the month has no campaign
     * visits either) the year; null when the year has none either, so the card's one action never leads to another empty
     * card. Pure: $hasCampaignVisits(period) reads the selected date's month or year.
     *
     * Under a segment only the month: Matomo processes a segment when a page asks for it, so asking for the year would
     * make one view of a day process every day of that year.
     *
     * @param string $period the selected period: day, week, month (year and ranges get null)
     * @param callable(string): bool $hasCampaignVisits whether the given longer period has campaign visits
     * @param bool $underSegment whether a segment is selected
     * @return string|null 'month', 'year' or null
     */
    public static function longerPeriodWithVisits(string $period, callable $hasCampaignVisits, bool $underSegment = false): ?string
    {
        $longer = self::longerPeriod($period);
        if ($longer === 'month' && !$hasCampaignVisits('month')) {
            $longer = 'year';
        }
        if ($longer === 'year' && ($underSegment || !$hasCampaignVisits('year'))) {
            return null;
        }

        return $longer;
    }

    /**
     * The next longer period to look at when the selected one has no campaign visits: the month for a day or a week,
     * the year for a month. Null for a year, a date range or anything else.
     */
    public static function longerPeriod(string $period): ?string
    {
        return ['day' => 'month', 'week' => 'month', 'month' => 'year'][$period] ?? null;
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }

    /**
     * The top findings to list: while there is one that costs points and still arrives, without those that stopped arriving.
     *
     * @param list<array<string, mixed>> $findings
     * @return list<array<string, mixed>>
     */
    public static function topFindings(array $findings): array
    {
        if (self::nextFindings($findings) === []) {
            return $findings;
        }
        return array_values(array_filter($findings, static function (array $finding): bool {
            return !Arrival::hasStopped((string) ($finding['arrival'] ?? ''));
        }));
    }

    /**
     * The findings the next step counts: the first NEXT_STEP that still are to be fixed and bring points.
     *
     * @param list<array<string, mixed>> $findings in getFindings' order
     * @return list<array<string, mixed>>
     */
    public static function nextFindings(array $findings): array
    {
        return array_slice(array_values(array_filter($findings, static function (array $finding): bool {
            return Arrival::place((float) ($finding['score_gain'] ?? 0), (string) ($finding['arrival'] ?? '')) === 0;
        })), 0, self::NEXT_STEP);
    }

    /**
     * In place of the next step where every finding that costs points stopped arriving: the score is a matter of the
     * past. That these findings leave nothing to fix only where none of them is open; other periods and segments can have
     * open ones. Null while there is something to gain, without points, and where the findings do not account for all missing
     * points (Matomo's reports do not name every value: an unnamed one may still arrive). Pure.
     *
     * @param list<array<string, mixed>> $findings all findings of the period
     * @param callable(string, mixed...): string $translate
     * @param bool $short the first sentence only (the dashboard widget has little room)
     */
    public static function stoppedNote(array $findings, float $score, callable $translate, callable $formatNumber, bool $short = false): ?string
    {
        $points = 0.0;
        $open = false;
        foreach ($findings as $finding) {
            $place = Arrival::place((float) ($finding['score_gain'] ?? 0), (string) ($finding['arrival'] ?? ''));
            if ($place === 0) {
                return null;
            }
            $points += (float) ($finding['score_gain'] ?? 0);
            $open = $open || $place === 2 || Arrival::onlyTyposOpen($finding);
        }
        if (round($points, 1) <= 0 || 100 - $score - $points >= 1) {
            return null;
        }

        return $translate('FeinwerkCampaignScore_CardStopped', $formatNumber(Arrival::STOPPED_AFTER))
            . ($open || $short ? '' : ' ' . $translate('FeinwerkCampaignScore_CardNothingLeft'));
    }

    /**
     * The next step in the score card on the report page: what fixing the NEXT_STEP largest
     * findings brings, in the widget's unit; a single one by its name (HTML-encoded as Matomo stores it) where that is
     * short; null without findings or points. The findings in getFindings' order (by
     * points). Pure.
     *
     * @param list<array<string, mixed>> $findings
     * @param callable(string, mixed...): string $translate
     * @return array{before: string, name: string, after: string}|null the sentence with the name (HTML-encoded) on its own, so
     *         it can stand out: a language may put it anywhere; without one all of it in before
     */
    public static function nextStep(array $findings, callable $translate, callable $formatNumber, callable $formatOneDecimal): ?array
    {
        $top = self::nextFindings($findings);
        $points = 0.0;
        foreach ($top as $finding) {
            $points += (float) ($finding['score_gain'] ?? 0);
        }
        if ($top === [] || round($points, 1) <= 0) {
            return null;
        }

        if (count($top) === 1) {
            $name = self::shortName(self::valueOf($top[0]));
            $gain = FindingTexts::points($points, $formatOneDecimal, '');

            $parts = explode("\0", $name !== ''
                ? $translate('FeinwerkCampaignScore_CardNextStepNamed', "\0", $gain)
                : $translate('FeinwerkCampaignScore_CardNextStepOne', $gain), 2);

            return ['before' => $parts[0], 'name' => $name, 'after' => $parts[1] ?? ''];
        }

        return ['before' => $translate('FeinwerkCampaignScore_CardNextStep', $formatNumber(count($top)), FindingTexts::points($points, $formatOneDecimal, '')),
            'name' => '', 'after' => ''];
    }
}
