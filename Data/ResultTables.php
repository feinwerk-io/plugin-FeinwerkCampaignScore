<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Data;

use Piwik\DataTable;
use Piwik\DataTable\Row;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Arrival;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Finding;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Result;

/**
 * The tables of the API methods getScore and getFindings.
 */
final class ResultTables
{
    /** more than the points of any finding (at most 100) */
    private const OUT_OF_REACH = 1000;
    /** row metadata: the points of a finding while the table is sorted */
    private const POINTS = 'points';

    /**
     * The label of the score's one row. Matomo's comparison of periods finds a row of a plain table by its label (only
     * a DataTable\Simple, whose JSON is an object instead of a list, is matched without one): without a label every
     * compared period showed 0 %.
     */
    public const SCORE_LABEL = 'campaign_score';

    /**
     * One row: the label SCORE_LABEL, the score in percent (left out when there is none) and its basis.
     *
     * @param bool $withFindings false for several periods: they are read for the score only (findings of campaign
     *        name, source and medium alone would be a misleading count)
     * @param array<string, array{state: string, last_seen: string}>|null $arrivals whether the values still arrive, for the
     *        findings that cost points and those still open; null: these two columns are left out, as they are where
     *        nothing is known about any of them
     */
    public static function score(Result $result, bool $withFindings = true, ?array $arrivals = null): DataTable
    {
        $columns = ['label' => self::SCORE_LABEL];
        if ($result->score !== null) {
            $columns['score'] = round($result->score * 100, 1);
        }
        if ($result->previousScore !== null) {
            $columns['previous_score'] = round($result->previousScore * 100, 1);
        }
        $columns += [
            'clean_visits' => $result->cleanVisits,
            'checked_visits' => $result->checkedVisits,
            'campaign_visits' => $result->campaignVisits,
            'unchecked_visits' => $result->uncheckedVisits,
            'with_source_medium' => (int) $result->withSourceMedium,
        ];
        // the clean share of each scored field (percent): where the score is lost
        foreach ($result->fieldShares as $field => $share) {
            if ($share !== null) {
                $columns['score_' . $field] = round($share * 100, 1);
            }
        }
        if ($withFindings) {
            $columns['findings'] = count($result->findings);
            if ($result->fixedFindings !== null) {
                $columns['fixed_findings'] = $result->fixedFindings;
                $columns['fixed_findings_points'] = round((float) $result->fixedPoints, 4);
                $columns['gone_findings'] = (int) $result->goneFindings;
                $columns['gone_findings_points'] = round((float) $result->gonePoints, 4);
                // the email report's findings table is shortened, this row is not (Ui/ScoreAlert)
                $columns['new_findings'] = count(array_filter($result->findings, static function (Finding $finding): bool {
                    return $finding->isNew;
                }));
            }
            $counts = $arrivals !== null ? Arrival::counts($result->findings, $arrivals) : null;
            if ($counts !== null) {
                $columns['point_findings'] = $counts['points'];
                $columns['open_findings'] = $counts['open'];
            }
        }

        $table = new DataTable();
        // campaign values are texts: metadata, as in the table of the findings
        $table->addRow(new Row([Row::COLUMNS => $columns, Row::METADATA => array_filter([
            'fixed_value' => $withFindings ? $result->fixedValue : null,
            'gone_value' => $withFindings ? $result->goneValue : null,
            'fixed_list' => $withFindings ? self::listed($result->fixedList, true) : [],
            'gone_list' => $withFindings ? self::listed($result->goneList) : [],
        ], static function ($value): bool {
            return $value !== null && $value !== '' && $value !== [];
        })]));
        return $table;
    }

    /**
     * Findings of the previous period with what they were about, the values to correct as in the label of getFindings.
     *
     * @param list<Finding> $findings
     * @param bool $areFixed with suggestion, the clean spelling that is in use now ('' for a missing value)
     * @return list<array{type: string, field: string, values: list<string>, suggestion?: string}>
     */
    private static function listed(array $findings, bool $areFixed = false): array
    {
        return array_map(static function (Finding $finding) use ($areFixed): array {
            return ['type' => $finding->type, 'field' => $finding->field, 'values' => $finding->valuesToFix()]
                + ($areFixed ? ['suggestion' => (string) $finding->suggestion] : []);
        }, $findings);
    }

    /**
     * One row per finding, in the order of Arrival::order(). Columns label (the value, the variants separated by ", ", empty for a
     * missing value), nb_visits, nb_conversions (behind these visits; none for a missing value) and score_gain
     * (the score points the finding costs, four decimals); metadata type, field,
     * suggestion, values (value => visits), typos (those of them that may be typos, where there are any), contexts (where the
     * values occur), one_place (1: all spellings of a campaign name in one source and medium only), one_place_to_change (1:
     * those to change), new (1: not in the previous period), previous_score_gain (the points it cost then; not for a new
     * one), segment (the visits concerned), conversions_together (of all its
     * values: for a typo hint also of the more visited one) and, where known, arrival and last_seen (Check/Arrival), with
     * typos_arrival and typos_last_seen for the possible typos in the row of another finding.
     *
     * @param array<string, array{state: string, last_seen: string}> $arrivals
     * @param array<string, string> $countedTogether Finding::key() => the campaign all spellings of the finding count as in
     *        Campaign Manager (Data/CountedTogether), as metadata counted_together
     * @param array<string, true> $offered Finding::key() => its spellings can be put together there, as metadata
     *        can_count_together
     */
    public static function findings(Result $result, array $arrivals = [], array $countedTogether = [], array $offered = []): DataTable
    {
        $table = new DataTable();
        foreach (Arrival::order($result->findings, $arrivals) as $finding) {
            $arrival = $arrivals[$finding->key()] ?? null;
            $typosArrival = Arrival::ofTypos($finding, $arrivals);
            $values = [];
            foreach ($finding->values as $value => $visits) {
                $values[(string) $value] = $visits;
            }
            // the texts are metadata: Matomo sums every column of a table for its totals row
            $table->addRow(new Row([
                Row::COLUMNS => [
                    'label' => implode(', ', array_keys($values)),
                    'nb_visits' => $finding->visits,
                ] + ($finding->conversions !== null ? ['nb_conversions' => $finding->conversions] : []) + [
                    // the score points the finding costs: its share of the unclean visits (0 for typo hints and for
                    // fields that are not scored). Four decimals: the score card adds them up, and with one decimal
                    // many small findings had none (the surfaces round for display, FindingTexts::points)
                    'score_gain' => round($finding->scoreGain, 4),
                ],
                Row::METADATA => array_filter([
                    'type' => $finding->type,
                    'field' => $finding->field,
                    'suggestion' => (string) $finding->suggestion,
                    'values' => $finding->values,
                    'contexts' => $finding->contexts,
                    'one_place' => $finding->onePlace ? 1 : null,
                    'one_place_to_change' => $finding->onePlaceToChange ? 1 : null,
                    'new' => (int) $finding->isNew,
                    'previous_score_gain' => $finding->previousGain !== null ? round($finding->previousGain, 4) : null,
                    // the values the row's button marks as correct (none for a missing value)
                    'accept' => $finding->type === Finding::INCOMPLETE ? [] : $finding->valuesToChange(),
                    'typos' => $finding->typos() !== [] ? $finding->typos() : null,
                    // Matomo's segmented visitor log offers itself for rows with this metadata
                    'segment' => SegmentBuilder::forFinding($finding, $result->withSourceMedium),
                    'conversions_together' => $finding->conversionsTogether,
                    'arrival' => $arrival['state'] ?? null,
                    'last_seen' => $arrival['last_seen'] ?? null,
                    'typos_arrival' => $typosArrival['state'] ?? null,
                    'typos_last_seen' => $typosArrival['last_seen'] ?? null,
                    'counted_together' => $countedTogether[$finding->key()] ?? null,
                    'can_count_together' => isset($offered[$finding->key()]) ? 1 : null,
                ], static function ($value): bool {
                    return $value !== null;
                }),
            ]));
        }
        return $table;
    }

    /**
     * Keeps the findings of these types only: a row with possible typos belongs to its own type and to "similar", one that
     * was not there in the previous period also to "new".
     *
     * @param list<string> $types Finding::FILTERS; [] keeps all
     */
    public static function keepTypes(DataTable $table, array $types): void
    {
        foreach ($types === [] ? [] : $table->getRows() as $id => $row) {
            if (array_intersect(self::filtersOf($row), $types) === []) {
                $table->deleteRow($id);
            }
        }
    }

    /**
     * How many rows keepTypes() keeps for each type and for "new". One row can count for several of them, so the numbers can
     * add up to more than there are findings.
     *
     * @return array<string, int>
     */
    public static function typeCounts(DataTable $table): array
    {
        $counts = [];
        foreach ($table->getRows() as $row) {
            foreach (self::filtersOf($row) as $type) {
                $counts[$type] = ($counts[$type] ?? 0) + 1;
            }
        }
        return $counts;
    }

    /**
     * What the findings of these types bring together, for the sentence under the filter: how many rows there are, how many
     * of them still arrive and bring points, the sum of these points as shown, and how many cost points and stopped arriving.
     *
     * @param list<string> $types as for keepTypes()
     * @return array{rows: int, open: int, points: float, stopped: int}
     */
    public static function openPoints(DataTable $table, array $types): array
    {
        $sum = ['rows' => 0, 'open' => 0, 'points' => 0.0, 'stopped' => 0];
        foreach ($table->getRows() as $row) {
            if (array_intersect(self::filtersOf($row), $types) === []) {
                continue;
            }
            $points = (float) $row->getColumn('score_gain');
            $sum['rows']++;
            $place = Arrival::place($points, (string) $row->getMetadata('arrival'));
            $sum['stopped'] += $place === 1 ? 1 : 0;
            if ($place === 0) {
                $sum['open']++;
                // as the rows show them, with one decimal: the sentence is the sum someone gets by adding them up
                $sum['points'] += round($points, 1) > 0 ? round($points, 1) : $points;
            }
        }
        return $sum;
    }

    /** @return list<string> the values of findingType that find this row */
    private static function filtersOf(Row $row): array
    {
        $types = Finding::rowTypes((string) $row->getMetadata('type'), $row->getMetadata('typos'));

        return (int) $row->getMetadata('new') === 1 ? array_merge($types, [Finding::FILTER_NEW]) : $types;
    }

    /**
     * Before Matomo sorts findings by their points: changes the points so that the sort gives the order of Arrival::order()
     * (ascending: the reverse). restorePoints() gives them back.
     */
    public static function setPointsForSort(DataTable $table): void
    {
        foreach ($table->getRows() as $row) {
            $points = (float) $row->getColumn('score_gain');
            $place = Arrival::place($points, (string) $row->getMetadata('arrival'));
            $row->setMetadata(self::POINTS, $row->getColumn('score_gain'));
            $row->setColumn('score_gain', $place === 0 ? $points + self::OUT_OF_REACH : ($place === 3 ? -1.0 : $points));
        }
    }

    /** After the sort: the points as they were before setPointsForSort(). */
    public static function restorePoints(DataTable $table): void
    {
        foreach ($table->getRows() as $row) {
            if ($row->getMetadata(self::POINTS) !== false) {
                $row->setColumn('score_gain', $row->getMetadata(self::POINTS));
                $row->deleteMetadata(self::POINTS);
            }
        }
    }

    /**
     * The correction list: one row per value to fix, with its field, problem and suggestion (for the CSV download).
     */
    public static function corrections(Result $result): DataTable
    {
        $table = new DataTable();
        foreach ($result->findings as $finding) {
            $typos = $finding->typos();
            foreach ($finding->valuesToChange() as $value) {
                $table->addRow(new Row([
                    Row::COLUMNS => ['label' => $value, 'nb_visits' => (int) ($finding->values[$value] ?? 0)],
                    Row::METADATA => [
                        'field' => $finding->field,
                        // the problem of this value: a possible typo may stand in the row of another finding
                        'type' => in_array($value, $typos, true) ? Finding::SIMILAR : $finding->type,
                        'suggestion' => (string) $finding->suggestion,
                    ],
                ]));
            }
        }
        return $table;
    }

    /**
     * The findings of the period requested only, also where a request compares periods or segments (compare=1, as in
     * an export while comparing): a finding's label lists its spellings, which differ between periods, and Matomo
     * matches compared rows by label, so a compared period read 0 visits and points. Queued, the filter runs after
     * Matomo's comparison and removes what it added to the rows and the table. A request with disable_queued_filters=1
     * skips it and keeps the comparison; so do the periods Matomo appends where several periods are compared with a
     * range of more periods (it adds them as new tables, after the filter was queued on the tables there were).
     *
     * @param DataTable|DataTable\Map $table
     * @return DataTable|DataTable\Map the same table
     */
    public static function withoutComparison($table)
    {
        // on a Map every table of a period gets the filter
        $table->queueFilter(static function (DataTable $one): void {
            self::dropComparison($one);
        });

        return $table;
    }

    /** What Matomo's comparison adds to a table: the comparisons of its rows, its helper row and its metadata. */
    private static function dropComparison(DataTable $table): void
    {
        foreach ($table->getRows() as $id => $row) {
            // Matomo adds a row without a label to an empty period of several, to hang the comparison on
            if ($row->getColumn('label') === false) {
                $table->deleteRow($id);
                continue;
            }
            $row->deleteMetadata(Row::COMPARISONS_METADATA_NAME);
        }
        $totals = $table->getTotalsRow();
        if ($totals !== null) {
            $totals->deleteMetadata(Row::COMPARISONS_METADATA_NAME);
        }
        foreach (['compareSegments', 'comparePeriods', 'compareDates', 'comparisonSeries', 'comparisonTotals'] as $name) {
            $table->deleteMetadata($name);
        }
    }

    /**
     * @param array<string, array{metadata: array<string, mixed>, result: Result}> $periods keyed by period label, ''
     *        for a single period
     * @param callable(Result): DataTable $build
     * @return DataTable|DataTable\Map
     */
    public static function output(array $periods, callable $build)
    {
        $tables = [];
        foreach ($periods as $label => $period) {
            $table = $build($period['result']);
            $table->setAllTableMetadata($period['metadata'] + $table->getAllTableMetadata());
            $tables[(string) $label] = $table;
        }

        if (array_keys($tables) === ['']) {
            return $tables[''];
        }
        $map = new DataTable\Map();
        $map->setKeyName('date');
        foreach ($tables as $label => $table) {
            $map->addTable($table, $label);
        }
        return $map;
    }
}
