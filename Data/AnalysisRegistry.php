<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Data;

use Piwik\DataTable;

/**
 * The analyses of single periods the API computed in this request (data, result and convention), so the previews of the
 * findings header and the score widget reuse them instead of reading the reports again. One key function for the API's
 * own cache and the readers; cleared wherever the API clears its cache (after a setting changed).
 */
final class AnalysisRegistry
{
    /** the table metadata with the key of the analysis a score or the findings were made from: Matomo's email reports keep it (Ui/ScoreAlert) */
    public const TABLE_METADATA = 'fwcs_analysis';

    /** @var array<string, array{data: \Piwik\Plugins\FeinwerkCampaignScore\Check\CampaignData, result: \Piwik\Plugins\FeinwerkCampaignScore\Check\Result, convention: \Piwik\Plugins\FeinwerkCampaignScore\Check\Convention, arrivals?: array<string, array{state: string, last_seen: string}>}> */
    private static $entries = [];

    /**
     * The key of an analysis: the website, period, date, segment (false and null as '') and whether only the score was
     * read. Pure.
     *
     * @param mixed $idSite
     * @param mixed $period
     * @param mixed $date
     * @param mixed $segment
     */
    public static function key($idSite, $period, $date, $segment, bool $scoreOnly = false): string
    {
        $segment = $segment === false || $segment === null ? '' : (string) $segment;

        return implode("\n", [(int) $idSite, (string) $period, (string) $date, $segment, (int) $scoreOnly]);
    }

    /** @param array{data: mixed, result: mixed, convention: mixed} $entry */
    public static function put(string $key, array $entry): void
    {
        self::$entries[$key] = $entry;
    }

    /**
     * Keeps whether the values of the findings still arrive with the analysis behind a table, once the API has read it.
     *
     * @param array<string, array{state: string, last_seen: string}> $arrivals Data/ArrivalReader::forFindings()
     */
    public static function keepArrivals(DataTable $table, array $arrivals): void
    {
        $key = $table->getMetadata(self::TABLE_METADATA);
        if (is_string($key) && isset(self::$entries[$key])) {
            self::$entries[$key]['arrivals'] = $arrivals;
        }
    }

    /** @return array{data: mixed, result: mixed, convention: mixed, arrivals?: array<string, array{state: string, last_seen: string}>}|null */
    public static function get(string $key): ?array
    {
        return self::$entries[$key] ?? null;
    }

    /**
     * The analysis behind a table that getScore or getFindings made in this request, also after Matomo built a processed
     * report of it; null for another table.
     *
     * @return array{data: mixed, result: mixed, convention: mixed, arrivals?: array<string, array{state: string, last_seen: string}>}|null
     */
    public static function ofTable(DataTable $table): ?array
    {
        $key = $table->getMetadata(self::TABLE_METADATA);

        return is_string($key) ? self::get($key) : null;
    }

    public static function clear(): void
    {
        self::$entries = [];
    }
}
