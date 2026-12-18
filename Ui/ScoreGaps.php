<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Ui;

use Piwik\DataTable;
use Piwik\Plugins\FeinwerkCampaignScore\Data\CampaignReader;

/**
 * Campaign Score over time: a period without campaign visits has no score, so the graph shows no point there instead of
 * 0 %, so months without visits show as a gap. Matomo's evolution graph turns a missing value into 0;
 * Ui/ScoreEvolution.php hands its graph data through here. The graph library leaves a null point out and
 * keeps the others in place: nothing before the first period with a score, and a line from one score to the next
 * across periods without one (its option breakOnNull would draw such points at the top in Matomo's graph). Pure.
 */
final class ScoreGaps
{
    /** the column of the report */
    public const COLUMN = 'score';

    /** periods the graph keeps when it starts at the first campaign visits, so a single score still has a line to it */
    public const MIN_POINTS = 2;

    /**
     * The numbers of periods Matomo 5's limit control under an evolution graph offers (dataTable.js, the same from 5.0
     * to 5.14). It is a plain select that shows only these and shows the first one for any other number; Matomo 6
     * shows any number.
     */
    public const MATOMO5_LIMITS = [
        'day' => [8, 30, 60, 90, 180, 365, 500],
        'week' => [4, 12, 26, 52, 104, 500],
        'month' => [3, 6, 12, 24, 36, 120],
        'year' => [3, 5, 10],
    ];

    /**
     * Which points of the graph have no score: one entry per period of the Map, in its order.
     *
     * @param DataTable|DataTable\Map $table
     * @return list<bool>
     */
    public static function missing($table): array
    {
        if (!$table instanceof DataTable\Map) {
            return [];
        }
        $missing = [];
        foreach ($table->getDataTables() as $period) {
            $row = $period instanceof DataTable ? $period->getFirstRow() : false;
            $score = $row ? $row->getColumn(self::COLUMN) : false;
            $missing[] = !is_numeric($score);
        }

        return $missing;
    }

    /**
     * The graph data of Matomo's evolution graph (params.series, data: one list of values per series) with null in the
     * score series where a period has no score. Unchanged when the points do not match.
     *
     * @param string|null $scoreLabel the score series' label (the column's translation, as Matomo names the series);
     *        null: only a graph with a single series is changed
     *
     * @param array<string, mixed> $graph
     * @param list<bool> $missing
     * @return array<string, mixed>
     */
    public static function apply(array $graph, array $missing, ?string $scoreLabel = null): array
    {
        if (!in_array(true, $missing, true) || !isset($graph['data']) || !is_array($graph['data'])) {
            return $graph;
        }
        foreach ($graph['data'] as $index => $values) {
            if (!is_array($values) || count($values) !== count($missing)) {
                return $graph;
            }
        }
        foreach ($graph['data'] as $index => $values) {
            // only the score: another series (none today, the report shows one column) keeps its real zeros. Matomo names
            // a series by the column's translation; without it, a single series is the score
            $label = $graph['params']['series'][$index]['internalLabel'] ?? null;
            $isScore = $scoreLabel !== null && $scoreLabel !== '' ? $label === $scoreLabel : count($graph['data']) === 1;
            if (!$isScore) {
                continue;
            }
            foreach ($missing as $point => $isMissing) {
                if ($isMissing) {
                    $graph['data'][$index][$point] = null;
                }
            }
            // one score has no line, and Matomo 5.14 and 6 draw no point markers: the graph would be empty
            if (count(array_filter($missing)) === count($missing) - 1) {
                $graph['params']['seriesDefaults']['markerOptions']['show'] = true;
            }
        }

        return $graph;
    }

    /**
     * For a comparison: which points of each compared series have no score, keyed by the series' name as Matomo builds
     * it ("<score label> <compareSeriesPretty>", the score taken by position, see GetScore::configureView). Each period
     * of the Map carries one comparison row per series; a period one of the ranges lacks has no score either, so it gets
     * no point instead of 0 %: Matomo pads a shorter range shown with an empty row, and for a shorter compared range it
     * writes every number of the row as 0, so a score of 0 without checked visits is no score (a real 0 % always has
     * checked visits).
     *
     * @param DataTable|DataTable\Map $table
     * @return array<string, array<int, bool>> series name => period index => missing
     */
    public static function missingCompared($table, string $scoreLabel): array
    {
        if (!$table instanceof DataTable\Map) {
            return [];
        }
        $missing = [];
        $index = 0;
        foreach ($table->getDataTables() as $period) {
            $row = $period instanceof DataTable ? $period->getFirstRow() : false;
            $comparisons = $row ? $row->getComparisons() : null;
            if ($comparisons instanceof DataTable) {
                foreach ($comparisons->getRows() as $compared) {
                    $name = $scoreLabel . ' ' . (string) $compared->getMetadata('compareSeriesPretty');
                    $score = $compared->getColumn(self::COLUMN);
                    $missing[$name][$index] = !is_numeric($score) || !((float) $compared->getColumn('checked_visits') > 0);
                }
            }
            $index++;
        }

        return $missing;
    }

    /**
     * The graph data of a comparison with null where a compared series has no score (missingCompared()), matched by
     * the series' name, never by position. Unchanged for a series without an entry.
     *
     * @param array<string, mixed> $graph
     * @param array<string, array<int, bool>> $missing
     * @return array<string, mixed>
     */
    public static function applyCompared(array $graph, array $missing): array
    {
        if (!isset($graph['data']) || !is_array($graph['data'])) {
            return $graph;
        }
        foreach ($graph['data'] as $index => $values) {
            $name = $graph['params']['series'][$index]['internalLabel'] ?? null;
            if (!is_array($values) || !is_string($name) || !isset($missing[$name])) {
                continue;
            }
            foreach ($missing[$name] as $point => $isMissing) {
                if ($isMissing && array_key_exists($point, $values)) {
                    $graph['data'][$index][$point] = null;
                }
            }
            // one score has no line, and Matomo 5.14 and 6 draw no point markers: that series would be invisible. Its
            // own markers only, so the other lines stay plain
            if (count(array_filter($graph['data'][$index], static function ($value): bool {
                return $value !== null;
            })) === 1) {
                $graph['params']['series'][$index]['markerOptions']['show'] = true;
            }
        }

        return $graph;
    }

    /**
     * Whether no period of the graph has a score (missing()): then the graph is one line of Matomo's instead of an empty
     * grid. False for no periods at all, which stays Matomo's own case.
     *
     * @param list<bool> $missing
     */
    public static function noneScored(array $missing): bool
    {
        return $missing !== [] && !in_array(false, $missing, true);
    }

    /**
     * The index of the first period with campaign visits in a Map of Referrers.getReferrerType (oldest first); null
     * when none has any.
     */
    public static function firstWithVisits(DataTable\Map $types): ?int
    {
        $index = 0;
        foreach ($types->getDataTables() as $period) {
            if ($period instanceof DataTable && CampaignReader::campaignVisitsIn($period) > 0) {
                return $index;
            }
            $index++;
        }

        return null;
    }

    /**
     * How many periods the graph asks for so that it starts at the first period with campaign visits: a website that
     * started with campaigns lately draws its line across the width, not as a dash at the right edge. At least
     * MIN_POINTS; Matomo's default when none has campaign visits. With $choices (Matomo 5, MATOMO5_LIMITS) the number
     * is rounded up to the next choice, never above $lastN, so the limit control shows the number the graph draws.
     *
     * @param int $lastN Matomo's default number of periods
     * @param int|null $first firstWithVisits()
     * @param int[] $choices the numbers the limit control can show, [] for any
     */
    public static function shorterLastN(int $lastN, ?int $first, array $choices = []): int
    {
        $shorter = $first === null ? $lastN : max(self::MIN_POINTS, $lastN - $first);
        sort($choices);
        foreach ($choices as $choice) {
            if ($choice >= $shorter) {
                return min((int) $choice, $lastN);
            }
        }

        return $shorter;
    }

    /**
     * The footer icons of the graph without the extra button Matomo adds because this graph is not one of its own
     * (Manager::configureFooterIcons() lists a view from outside CoreVisualizations as a choice of itself): Matomo's
     * evolution graph has no such button, so the footer stays as Matomo shows it. Other buttons and groups stay.
     *
     * @param array<int, mixed> $groups the view's footer_icons
     * @return array<int, mixed>
     */
    public static function footerIcons(array $groups, string $viewId): array
    {
        $out = [];
        foreach ($groups as $group) {
            if (is_array($group) && ($group['class'] ?? '') === 'tableGraphViews' && isset($group['buttons']) && is_array($group['buttons'])) {
                $group['buttons'] = array_values(array_filter($group['buttons'], static function ($button) use ($viewId) {
                    return !is_array($button) || ($button['id'] ?? null) !== $viewId;
                }));
                if ($group['buttons'] === []) {
                    continue;
                }
            }
            $out[] = $group;
        }

        return $out;
    }
}
