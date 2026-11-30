<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Ui;

use Piwik\DataTable;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Finding;

/**
 * The alert on a score drop inside Matomo's email report (Peter, 2026-11-25, question dialog: "In the email report
 * (Recommended)"): when the score of the period fell by DROP_POINTS or more against the period before, the score's
 * section moves to the top of the email and its heading says so, with the number of new findings; new findings are
 * marked in the findings list. No mail of its own, no setting: only people who chose the Campaign Score email get it.
 * Called from the event ScheduledReports.processReports. Pure apart from the tables it is given.
 */
final class ScoreAlert
{
    /** from this drop on (points, compared like the score card: whole points) the email leads with the alert */
    public const DROP_POINTS = 5;

    /**
     * The alert heading, or null without a drop of DROP_POINTS or more (or without a previous score).
     *
     * @param callable(string, array=): string $translate like Piwik::translate(string $key, array $args = [])
     * @param callable(int|float): string $formatPercent
     * @param callable(int|float): string $formatNumber
     */
    public static function heading(?float $score, ?float $previous, int $newFindings, callable $translate, callable $formatPercent, callable $formatNumber): ?string
    {
        if ($score === null || $previous === null) {
            return null;
        }
        $drop = (int) round($previous) - (int) round($score);
        if ($drop < self::DROP_POINTS) {
            return null;
        }
        $heading = $translate('FeinwerkCampaignScore_AlertDrop', [
            $formatNumber($drop),
            $formatPercent((int) round($previous)),
            $formatPercent((int) round($score)),
        ]);
        if ($newFindings > 0) {
            $heading .= ' ' . ($newFindings === 1
                ? $translate('FeinwerkCampaignScore_AlertNewOne')
                : $translate('FeinwerkCampaignScore_AlertNewMany', [$formatNumber($newFindings)]));
        }
        return $heading;
    }

    /**
     * Changes the email's processed reports: the alert heading on the score's section, moved to the top; new findings
     * marked. Only the plugin's own sections are touched, the order of the others is kept.
     *
     * @param array<int, array<string, mixed>> $processedReports entries of API.getProcessedReport
     * @param callable(string, array=): string $translate
     * @param callable(int|float): string $formatPercent
     * @param callable(int|float): string $formatNumber
     * @return array<int, array<string, mixed>>
     */
    public static function apply(array $processedReports, callable $translate, callable $formatPercent, callable $formatNumber): array
    {
        $scoreIndex = null;
        $newFindings = 0;
        foreach ($processedReports as $index => $processed) {
            $metadata = $processed['metadata'] ?? [];
            if (($metadata['module'] ?? '') !== 'FeinwerkCampaignScore') {
                continue;
            }
            if (($metadata['action'] ?? '') === 'getScore') {
                $scoreIndex = $index;
            }
            if (($metadata['action'] ?? '') === 'getFindings') {
                self::nameMissing($processed, $translate);
                $newFindings = self::markNew($processed, $translate('FeinwerkCampaignScore_NewBadge'));
                self::roundPoints($processed);
            }
        }
        if ($scoreIndex === null) {
            return $processedReports;
        }
        $row = ($processedReports[$scoreIndex]['reportData'] ?? null) instanceof DataTable
            ? $processedReports[$scoreIndex]['reportData']->getFirstRow()
            : false;
        $number = static function ($value): ?float {
            return is_numeric($value) ? (float) $value : null;
        };
        // Matomo's processed reports show a missing metric as 0: without checked visits there is no score (not 0 %),
        // and a previous score of 0 is a missing one
        $checked = $row ? (int) $number($row->getColumn('checked_visits')) : 0;
        $score = $checked > 0 ? $number($row->getColumn('score')) : null;
        $previous = $row ? $number($row->getColumn('previous_score')) : null;
        // the score's own number: Matomo shortens the findings table of an email to 23 rows, so counting the marked rows
        // named too few (6.3.0 to 6.4.0); the marked rows only where the score has no number
        $counted = $row ? $number($row->getColumn('new_findings')) : null;
        $newFindings = $counted !== null ? (int) $counted : $newFindings;
        $missing = [];
        // 0 and no new finding: there was no previous period (Matomo fills both with 0); a previous score that really was
        // 0 comes with new findings or is not worth a line
        if (!$previous && !$counted) {
            $previous = null;
            $missing = ['previous_score', 'new_findings'];
        }
        if ($checked === 0) {
            $missing = array_merge($missing, ['score', 'score_name', 'score_source', 'score_medium']);
        }
        // out of the names and the row: Matomo prints every column of the row with its name from 'columns'
        foreach ($row ? $missing : [] as $column) {
            unset($processedReports[$scoreIndex]['columns'][$column]);
            $row->deleteColumn($column);
        }
        $heading = self::heading($score, $previous, $newFindings, $translate, $formatPercent, $formatNumber);
        if ($heading === null) {
            return $processedReports;
        }
        $section = $processedReports[$scoreIndex];
        $section['metadata']['name'] = $heading;
        unset($processedReports[$scoreIndex]);

        return array_merge([$section], array_values($processedReports));
    }

    /**
     * Puts "new" before the label of every finding that was not in the previous period; returns how many.
     *
     * @param array<string, mixed> $processed
     */
    private static function markNew(array $processed, string $badge): int
    {
        $data = $processed['reportData'] ?? null;
        $metadata = $processed['reportMetadata'] ?? null;
        if (!$data instanceof DataTable || !$metadata instanceof DataTable) {
            return 0;
        }
        // Matomo builds the metadata table row by row with the data: the same position is the same finding
        $rows = array_values($data->getRows());
        $marked = 0;
        foreach (array_values($metadata->getRows()) as $position => $row) {
            if ((int) $row->getColumn('new') === 1 && isset($rows[$position])) {
                $rows[$position]->setColumn('label', $badge . ': ' . (string) $rows[$position]->getColumn('label'));
                $marked++;
            }
        }
        return $marked;
    }

    /**
     * A missing value has an empty label in the API: the email says which field has none, "(not set): Campaign medium"
     * (the rows were empty until 6.4.0; the email has no columns for problem and field).
     *
     * @param array<string, mixed> $processed
     * @param callable(string, array=): string $translate
     */
    private static function nameMissing(array $processed, callable $translate): void
    {
        $data = $processed['reportData'] ?? null;
        $metadata = $processed['reportMetadata'] ?? null;
        if (!$data instanceof DataTable || !$metadata instanceof DataTable) {
            return;
        }
        $rows = array_values($data->getRows());
        foreach (array_values($metadata->getRows()) as $position => $row) {
            if ($row->getColumn('type') === Finding::INCOMPLETE && isset($rows[$position])) {
                $rows[$position]->setColumn('label', $translate('FeinwerkCampaignScore_EmptyValue') . ': '
                    . FindingTexts::field((string) $row->getColumn('field'), $translate));
            }
        }
    }

    /**
     * The points of the findings with one decimal, as in Matomo's report (the API has four); a small one keeps 0.1.
     *
     * @param array<string, mixed> $processed
     */
    private static function roundPoints(array $processed): void
    {
        $data = $processed['reportData'] ?? null;
        foreach ($data instanceof DataTable ? $data->getRows() : [] as $row) {
            $gain = $row->getColumn('score_gain');
            if (is_numeric($gain) && $gain > 0) {
                $row->setColumn('score_gain', max(FindingTexts::MIN_POINTS, round((float) $gain, 1)));
            }
        }
    }
}
