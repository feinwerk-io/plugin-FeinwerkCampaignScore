<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Data;

use Piwik\Plugins\FeinwerkCampaignScore\Check\Analyzer;
use Piwik\Plugins\FeinwerkCampaignScore\Check\IdPatternPreview;
use Piwik\Plugins\FeinwerkCampaignScore\MeasurableSettings;

/**
 * The preview of the ID pattern for the findings header and the score widget: from the analysis the API made in this
 * request (AnalysisRegistry), else from one read of the period. Callers are admins of the website.
 */
final class IdPatternState
{
    /**
     * @param string $key AnalysisRegistry::key() of the single period on screen
     * @param callable(): (array|null) $read the fallback, one read of the period (read())
     * @return array{score: float|null, score_with_id_pattern: float|null, outside_pattern: array|null}|null
     */
    public static function preview(string $key, callable $read): ?array
    {
        $entry = AnalysisRegistry::get($key);
        if ($entry === null) {
            $entry = $read();
        }

        return is_array($entry) ? self::fromEntry($entry) : null;
    }

    /**
     * The score of the period now and with another convention (the score card's preview of marking names as correct),
     * from the request's analysis, else one read. Null without one.
     *
     * @param callable(): (array|null) $read
     * @return array{score: float|null, score_after: float|null}|null
     */
    public static function compare(string $key, callable $read, \Piwik\Plugins\FeinwerkCampaignScore\Check\Convention $after): ?array
    {
        $entry = AnalysisRegistry::get($key);
        if ($entry === null) {
            $entry = $read();
        }

        return is_array($entry) ? IdPatternPreview::compare($entry['result'], $entry['data'], $after) : null;
    }

    /**
     * The score of the period now and after marking $names as correct, from the text that would be saved (the stored
     * values plus the names, MeasurableSettings::mergeAccepted()): the one preview of "mark all" for the score card, the
     * dashboard widget and the findings header. Null without an analysis.
     *
     * @param list<string> $names the values to mark, as getFindings lists them
     * @param callable(): (array|null) $read
     * @return array{score: float|null, score_after: float|null}|null
     */
    public static function markAll(int $idSite, string $key, callable $read, array $names): ?array
    {
        $merged = MeasurableSettings::mergeAccepted((string) (new MeasurableSettings($idSite))->accepted->getValue(), $names);

        return self::compare($key, $read, ConventionFactory::forSite($idSite, ['accepted' => $merged]));
    }

    /**
     * The preview of one analysis; null where a pattern of the team's own is in force (the click never replaces it).
     * Pure.
     *
     * @param array{data: \Piwik\Plugins\FeinwerkCampaignScore\Check\CampaignData, result: \Piwik\Plugins\FeinwerkCampaignScore\Check\Result, convention: \Piwik\Plugins\FeinwerkCampaignScore\Check\Convention} $entry
     */
    public static function fromEntry(array $entry): ?array
    {
        try {
            $plan = MeasurableSettings::idPatternPlan((string) $entry['convention']->namePattern);
        } catch (\DomainException $e) {
            return null;
        }

        return IdPatternPreview::scores($entry['result'], $entry['data'], $entry['convention'], $plan);
    }

    /**
     * One read of a single period, where the API has not analysed it in this request; null for several periods and on
     * any error.
     *
     * @return array{data: \Piwik\Plugins\FeinwerkCampaignScore\Check\CampaignData, result: \Piwik\Plugins\FeinwerkCampaignScore\Check\Result, convention: \Piwik\Plugins\FeinwerkCampaignScore\Check\Convention}|null
     */
    public static function read(int $idSite, string $period, string $date, string $segment): ?array
    {
        try {
            if (PeriodGroups::isSeveral($period, $date)) {
                return null;
            }
            $entries = CampaignReader::create()->read($idSite, $period, $date, $segment);
            if (count($entries) !== 1) {
                return null;
            }
            $entry = reset($entries);
            $convention = ConventionFactory::forSite($idSite);

            return ['data' => $entry['data'], 'result' => Analyzer::analyze($entry['data'], $convention), 'convention' => $convention];
        } catch (\Throwable $e) {
            return null;
        }
    }
}
