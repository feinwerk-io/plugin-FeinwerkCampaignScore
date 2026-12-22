<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Data;

use Piwik\Cache;
use Piwik\Container\StaticContainer;
use Piwik\DataTable\Manager;
use Piwik\Date;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Arrival;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Finding;
use Piwik\Site;
use Psr\Log\LoggerInterface;

/**
 * Reads the days Check/Arrival looks at from Matomo's daily campaign reports: at most Arrival::DAYS days, always of all
 * visits, also when the findings are those of a segment. The question is whether the link still sends the value; with the
 * archiving cron job Matomo has these reports already (without it, it processes days not opened yet, as for any daily
 * report), while a segment would mean processing every one of the days. The answer is kept for a few
 * minutes, because the score card and the findings table of a page ask the same.
 */
final class ArrivalReader
{
    private const CACHE_SECONDS = 300;

    /**
     * @param list<Finding> $findings
     * @param bool $withSourceMedium whether the findings come from the reports of Marketing Campaigns Reporting
     * @return array<string, array{state: string, last_seen: string}> Arrival::of(); empty without findings and on any error
     */
    public static function forFindings(int $idSite, array $findings, bool $withSourceMedium): array
    {
        $findings = Arrival::covered($findings);
        if ($findings === []) {
            return [];
        }
        try {
            $today = Date::factoryInTimezone('today', (string) Site::getTimezoneFor($idSite))->toString();
            $values = [];
            foreach ($findings as $finding) {
                $values[$finding->key()] = $finding->valuesToFix();
            }
            $cache = Cache::getLazyCache();
            $key = 'FeinwerkCampaignScoreArrival' . md5(serialize([$idSite, $today, $withSourceMedium, $values]));
            $arrivals = $cache->fetch($key);
            if (!is_array($arrivals)) {
                $arrivals = self::read($idSite, $findings, $withSourceMedium, $today);
                $cache->save($key, $arrivals, self::CACHE_SECONDS);
            }
            return $arrivals;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @param list<Finding> $findings
     * @return array<string, array{state: string, last_seen: string}> empty when the reports cannot be read (kept like an
     *         answer, so not every page view tries again)
     */
    private static function read(int $idSite, array $findings, bool $withSourceMedium, string $today): array
    {
        $reader = CampaignReader::create();
        $tables = Manager::getInstance();
        try {
            return Arrival::of($findings, $withSourceMedium, $today, static function (string $from, string $to) use ($reader, $tables, $idSite, $withSourceMedium): array {
                $before = $tables->getMostRecentTableId();
                $days = [];
                foreach ($reader->read($idSite, 'day', $from . ',' . $to, '', true, $withSourceMedium) as $entry) {
                    $days[$entry['metadata']['period']->getDateStart()->toString()] = $entry['data'];
                }
                // the report tables of these days are done with: the memory stays that of one group of days
                $tables->deleteAll($before);
                return $days;
            });
        } catch (\Throwable $e) {
            self::log($e->getMessage());
            return [];
        }
    }

    private static function log(string $message): void
    {
        try {
            StaticContainer::get(LoggerInterface::class)->info('FeinwerkCampaignScore: the daily campaign reports could not be read: ' . $message);
        } catch (\Throwable $e) {
            // no log: the findings show without the line
        }
    }
}
