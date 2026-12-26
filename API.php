<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore;

use Piwik\API\Request;
use Piwik\Cache;
use Piwik\Container\StaticContainer;
use Piwik\DataTable;
use Piwik\DataTable\Row;
use Piwik\Http\BadRequestException;
use Piwik\Plugins\FeinwerkCampaignScore\Http\ApiErrors;
use Piwik\Piwik;
use Piwik\Plugin\Manager as PluginManager;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Analyzer;
use Piwik\Plugins\FeinwerkCampaignScore\Check\CampaignData;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Convention;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Finding;
use Piwik\Plugins\FeinwerkCampaignScore\Check\IdPatternPreview;
use Piwik\Plugins\FeinwerkCampaignScore\Check\MediumList;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Result;
use Piwik\Plugins\FeinwerkCampaignScore\Check\ValueRules;
use Piwik\Plugins\FeinwerkCampaignScore\Data\AllSites;
use Piwik\Plugins\FeinwerkCampaignScore\Data\AnalysisRegistry;
use Piwik\Plugins\FeinwerkCampaignScore\Data\ArrivalReader;
use Piwik\Plugins\FeinwerkCampaignScore\Data\CampaignReader;
use Piwik\Plugins\FeinwerkCampaignScore\Data\ConventionExport;
use Piwik\Plugins\FeinwerkCampaignScore\Data\ConventionFactory;
use Piwik\Plugins\FeinwerkCampaignScore\Data\CountedTogether;
use Piwik\Plugins\FeinwerkCampaignScore\Data\PeriodGroups;
use Piwik\Plugins\FeinwerkCampaignScore\Data\PreviousPeriod;
use Piwik\Plugins\FeinwerkCampaignScore\Data\ResultTables;
use Piwik\Plugins\FeinwerkCampaignScore\Ui\EmailReport;
use Piwik\Plugins\FeinwerkCampaignScore\Feedback\FeedbackVotes;
use Piwik\Plugins\FeinwerkCampaignScore\Feedback\PluginFeedback;
use Piwik\Site;
use Piwik\Translation\Translator;
use Piwik\Version;

/**
 * How clean the campaign values of a website are: the score and the findings, computed from Matomo's archived
 * campaign reports for the requested period (nothing is stored but the accepted values of a website).
 *
 * @method static \Piwik\Plugins\FeinwerkCampaignScore\API getInstance()
 */
class API extends \Piwik\Plugin\API
{
    /** getScoresForAllSites reads at most this many websites (those with the most visits) */
    public const MAX_SITES = 100;

    /** @var array<string, array<string, array{metadata: array<string, mixed>, data: CampaignData, result: Result}>> */
    private $analyses = [];

    /**
     * Returns the Campaign Score of one website and period: the share of campaign visits with clean campaign values. Use
     * it for "how clean is our campaign tracking", and with date=lastN for the trend.
     *
     * Columns: label (always campaign_score, the row's name, by which Matomo's comparison of periods finds it), score
     * (percent 0 to 100, one decimal; missing when the period has no checkable campaign visits),
     * previous_score (the period before, for a single period), clean_visits, checked_visits, campaign_visits,
     * unchecked_visits (visits in rows grouped as "Others", masked values, visits Marketing Campaigns Reporting has no
     * values for), with_source_medium (1 when source and medium are checked, that is with Marketing Campaigns Reporting),
     * score_name, score_source and score_medium (the share of each field's visits with a clean value, percent 0 to 100;
     * source and medium only with Marketing Campaigns Reporting; missing without visits), findings (the number of
     * findings; for several periods not computed), fixed_findings (findings of the previous period that are fixed now:
     * none of their values has visits any more and the clean spelling is in use, or a missing value is filled),
     * fixed_findings_points (the score points these cost in the previous period, up to four decimals), gone_findings (the
     * other findings of the previous period that cost points and whose values have no visits any more, as with a campaign
     * that ended; none of a field with visits in rows grouped as "Others", which may hold the value), gone_findings_points
     * (as above) and new_findings (findings that were not there in the previous period); all five for a
     * single period with a previous period only. Row metadata: fixed_value and gone_value (the campaign value where it
     * is exactly one fixed or gone finding with one value to correct; else missing),
     * fixed_list and gone_list (which findings those are, most points in the previous period first, at most 100 each: type
     * and field as in getFindings, values: list of the values to correct, empty for a missing value; in fixed_list also
     * suggestion: the clean spelling that is in use now, empty for a missing value; missing without
     * such findings and always in the formats CSV and TSV). These values are plain text in JSON and XML and HTML-encoded, as in
     * Matomo's reports, for callers inside Matomo.
     * For a single period also point_findings (findings that cost points) and open_findings (those of them that are
     * still to be fixed: all but the ones whose value stopped arriving, arrival "stopped" in getFindings; 0 with
     * point_findings above 0 means that none of these findings arrives any more, while visits with values that Matomo's
     * reports do not name can still cost points); both are missing where nothing is known about
     * any of these values, for example on a website without campaign visits in the last 7 days.
     *
     * @param int $idSite the website to check: one website ID (view access needed)
     * @param string $period day, week, month, year or range
     * @param string $date YYYY-MM-DD, today or yesterday; for period=range a range YYYY-MM-DD,YYYY-MM-DD or lastN/previousN;
     *                     for several periods of the same kind lastN or previousN (then one result per period)
     * @param string|false $segment a Matomo segment definition (URL-encoded) to check only those visits; default false: all visits
     * @param bool $withArrival 1 or true (default): with point_findings and open_findings for a single period; 0 or false:
     *                          without them, which reads no daily reports. Another value answers with HTTP 400
     * @return DataTable|DataTable\Map one row for a single period; a Map keyed by period for several periods
     */
    public function getScore($idSite, $period, $date, $segment = false, $withArrival = true)
    {
        // access first, then the parameters; analyze() checks the website again
        Piwik::checkUserHasViewAccess($this->oneSite($idSite));
        $withArrival = self::withArrival($withArrival);
        // several periods (score over time, the small line): read a few at a time and only for the score
        $several = PeriodGroups::isSeveral((string) $period, (string) $date);
        $entries = $this->analyze($idSite, $period, $date, $segment, $several);
        $arrivals = !$several && $withArrival ? $this->arrivals($idSite, $entries) : null;

        $table = ResultTables::output($entries, static function (Result $result) use ($several, $arrivals): DataTable {
            return ResultTables::score($result, !$several, $arrivals);
        });
        if ($table instanceof DataTable) {
            // for the email report, which says why the score changed and whether the cause still arrives; not part of the answer
            $table->setMetadata(AnalysisRegistry::TABLE_METADATA, AnalysisRegistry::key($this->oneSite($idSite), $period, $date, $segment, $several));
            if ($arrivals !== null) {
                AnalysisRegistry::keepArrivals($table, $arrivals);
            }
        }

        return $table;
    }

    /**
     * Returns what keeps campaign values from being clean, the most score points first (score_gain), each with a
     * suggestion. Use it to find out which campaign values to fix first and how.
     *
     * Columns: label (the value, or the spelling variants with their visits separated by ", "; empty for a missing
     * value), nb_visits (visits with the value), nb_conversions (conversions of all goals and orders that Matomo's
     * campaign reports give these visits; not there for a missing value) and score_gain (score points 0 to 100, up to four decimals, the
     * finding accounts for: its share of the visits that are not clean, a visit with two problems counting half for
     * each; the score_gain of all findings together is 100 minus the score, apart from rounding and from visits whose
     * values Matomo's reports do not name ("Others", or a source or medium that cannot be told apart); 0 for typo
     * hints and for keyword, content, group and placement, which are not scored). Fix the findings with the highest
     * score_gain first. Row metadata: type (variants, alias, format, unusual_medium, separator, pattern, numeric,
     * incomplete, similar), field (name, keyword, source, medium, content, group, placement), suggestion (a clean
     * value, never a finding itself; for keyword and content a clean spelling that is in use, else the most visited
     * one; a spelling marked as correct counts as clean, too; empty where none can be given), values (value => visits), typos (those of the values that may be typos of the
     * others; there only for such rows: a possible typo stands in the row of the finding on the value it is close to, so
     * a row of type variants or format can have typos, too, and only a value without another finding of the same suggestion
     * gives a row of type similar; nb_visits and nb_conversions count them, score_gain does not), contexts (campaign name, source and medium where
     * the values to change occur, at most three, the most visited first), one_place (1: all values of a campaign name with several spellings
     * occur in one and the same source and medium only; not there otherwise), one_place_to_change (1: the same for its values to change, wherever
     * the clean spelling occurs), new (1: not in the previous period; a typo that joins a row that was there before does not make
     * it new), previous_score_gain (the score_gain of the same finding in the previous period, 0 to 100, up to four decimals: a
     * lower number than score_gain means it got worse; not there for a new finding and without a previous period to compare
     * with), accept (the values an admin can accept with acceptValues, the typos among them: send the typos alone to keep
     * the finding on the other values), segment (a segment for these visits, for the Visits Log; it names at most 20 values, and the one
     * for a missing value also matches visits Marketing Campaigns Reporting has no values for), conversions_together (the
     * conversions of all values: for a typo hint also those of the more visited value, whose visits nb_visits does not
     * count), and for a single period,
     * for name, source and medium and where it is known, arrival: whether the value still arrives (arriving: seen today or
     * yesterday; quiet: 2 to 6 days ago; stopped: 7 days ago or longer, so it is probably corrected already) with last_seen
     * (YYYY-MM-DD, the last day with the value, for a missing value the last day with visits without it; empty when no such
     * day is known in the last 14 days). Both come from Matomo's daily reports of all visits, whatever period or segment is
     * asked for. In a row of another type with typos they are about the values that cost points; typos_arrival (arriving,
     * quiet, stopped) and typos_last_seen are about the typos.
     * With the plugin Feinwerk Campaign Manager (5.7.0 or newer) also counted_together, for a finding on the campaign name
     * with several values: the campaign under which someone there put all these values together, so Campaign Manager counts
     * them as one; not there when they are not, or not all of them. Matomo's own reports, the score and the points still
     * tell the spellings apart, so the links are still worth correcting. For users with write access can_count_together is 1
     * where at least two of the values differ only in spaces, hyphens, underscores or dots, or in one letter (no digit, six
     * characters or more without separators), and do not count as one there yet (it knows no difference in case); not
     * there otherwise. FeinwerkCampaignManager.getQualityIssues for the same period suggests which value to keep
     * (variants, suggested), addCampaignSpellings adds the others to it, for past days too; it answers HTTP 400 for a value
     * that is a campaign with details of its own or of the connected workspace, that counts with another campaign already,
     * and for an archived campaign.
     *
     * Without filter_sort_column the findings that cost points come first, the most points first; those of them that stopped
     * arriving follow, then the findings without points.
     *
     * Over HTTP Matomo returns at most 100 rows unless the request says otherwise: filter_limit=-1 returns all rows,
     * filter_limit and filter_offset page through them.
     *
     * @param int $idSite the website to check: one website ID (view access needed)
     * @param string $period day, week, month, year or range
     * @param string $date YYYY-MM-DD, today or yesterday; for period=range a range YYYY-MM-DD,YYYY-MM-DD or lastN/previousN;
     *                     for several periods of the same kind lastN or previousN (then one result per period)
     * @param string|false $segment a Matomo segment definition (URL-encoded) to check only those visits; default false: all visits
     * @param string $findingType only findings of these types, separated by commas: variants, alias, format,
     *                            unusual_medium, separator, pattern, numeric, incomplete, similar (every row with
     *                            typos, whatever its type), new (every row that was not there in the previous
     *                            period, whatever its type; none where that period had no campaign visits that could
     *                            be checked, and none for several periods); default '': all findings.
     *                            Another value answers with HTTP 400
     * @param bool $withArrival 1 or true (default): with arrival and last_seen; 0 or false: without them, which reads no
     *                          daily reports. Another value answers with HTTP 400
     * @return DataTable|DataTable\Map one table for a single period; a Map keyed by period for several periods. A
     *         comparison of periods or segments (compare=1) is ignored: the findings of the period requested only
     *         (where several periods are compared with a range of more periods, Matomo still appends the extra
     *         periods with its comparison)
     */
    public function getFindings($idSite, $period, $date, $segment = false, $findingType = '', $withArrival = true)
    {
        // access first, then the parameters; analyze() checks the website again
        Piwik::checkUserHasViewAccess($this->oneSite($idSite));
        $types = self::findingTypes($findingType);
        $withArrival = self::withArrival($withArrival);
        $entries = $this->analyze($idSite, $period, $date, $segment);
        $arrivals = $withArrival ? $this->arrivals($idSite, $entries) : [];
        $counted = CountedTogether::forSite($this->oneSite($idSite));
        $canWrite = Piwik::isUserHasWriteAccess($this->oneSite($idSite));
        $build = static function (Result $result) use ($types, $arrivals, $counted, $canWrite): DataTable {
            $table = ResultTables::findings($result, $arrivals, $counted->of($result->findings), $canWrite ? $counted->offered($result->findings) : []);
            if ($types !== []) {
                $table->filter(static function (DataTable $table) use ($types): void {
                    ResultTables::keepTypes($table, $types);
                });
            }
            return $table;
        };

        $table = ResultTables::withoutComparison(ResultTables::output($entries, $build));
        if ($table instanceof DataTable) {
            // for an email report with the findings alone, which says when everything is clean; not part of the answer
            $table->setMetadata(AnalysisRegistry::TABLE_METADATA, AnalysisRegistry::key($this->oneSite($idSite), $period, $date, $segment));
        }

        return $table;
    }

    /**
     * Returns the correction list: one row per campaign value to fix, with its suggestion. Use it to hand the fixes to
     * whoever builds the campaign links (format=csv gives the list as a CSV file).
     *
     * Columns: label (the value to fix) and nb_visits; row metadata field (name, keyword, source, medium, content, group,
     * placement), type (as in getFindings) and suggestion (the clean value, empty where none can be given).
     *
     * Over HTTP Matomo returns at most 100 rows unless the request says otherwise: filter_limit=-1 returns all rows,
     * filter_limit and filter_offset page through them.
     *
     * @param int $idSite the website to check: one website ID (view access needed)
     * @param string $period day, week, month, year or range
     * @param string $date YYYY-MM-DD, today or yesterday; for period=range a range YYYY-MM-DD,YYYY-MM-DD or lastN/previousN;
     *                     for several periods of the same kind lastN or previousN (then one result per period)
     * @param string|false $segment a Matomo segment definition (URL-encoded) to check only those visits; default false: all visits
     * @return DataTable|DataTable\Map one table for a single period; a Map keyed by period for several periods
     */
    public function getCorrections($idSite, $period, $date, $segment = false)
    {
        return ResultTables::output($this->analyze($idSite, $period, $date, $segment), [ResultTables::class, 'corrections']);
    }

    /**
     * Returns the website's clean campaign values of one period as a starting naming convention for Feinwerk Campaigns.
     * Use it to set up a naming convention from the values the team already uses. Counts only, nothing about visitors.
     *
     * Bad input (several periods) answers with HTTP 400.
     *
     * @param int $idSite the website to check: one website ID (view access needed)
     * @param string $period day, week, month, year or range
     * @param string $date YYYY-MM-DD, today or yesterday; for period=range a range YYYY-MM-DD,YYYY-MM-DD. One period only:
     *                     lastN or previousN for several periods is refused
     * @param string|false $segment a Matomo segment definition (URL-encoded) to check only those visits; default false: all visits
     * @return array<string, mixed> format feinwerk-campaign-convention, version 1: format, version, generated_at (ISO 8601
     *                              UTC), source (product, plugin and Matomo version, site_id, site_name, site_urls, period
     *                              from and to as YYYY-MM-DD), parameter_style (null), separator (- or _, null when mixed),
     *                              case (lower, or null when unknown), allowed_mediums, and fields with the clean values
     *                              per field and their visits
     */
    public function getConvention($idSite, $period, $date, $segment = false)
    {
        // several periods are refused before anything is read
        if (PeriodGroups::isSeveral((string) $period, (string) $date)) {
            Piwik::checkUserHasViewAccess($this->oneSite($idSite));
            throw new BadRequestException(ApiErrors::onePeriod($date, [Piwik::class, 'translate']));
        }
        $periods = $this->analyze($idSite, $period, $date, $segment);
        if (count($periods) !== 1) {
            throw new BadRequestException(ApiErrors::onePeriod($date, [Piwik::class, 'translate']));
        }
        $entry = reset($periods);
        $idSite = (int) $idSite;
        // the period Matomo read (today and yesterday in the website's timezone), else built the same way
        $periodObject = $entry['metadata']['period'] ?? null;
        if (!$periodObject instanceof \Piwik\Period) {
            $periodObject = \Piwik\Period\Factory::makePeriodFromQueryParams(Site::getTimezoneFor($idSite), (string) $period, (string) $date);
        }

        return ConventionExport::build(
            $entry['data'],
            $entry['result'],
            ConventionFactory::forSite($idSite),
            [
                'plugin_version' => (string) PluginManager::getInstance()->getLoadedPlugin(PluginFeedback::PLUGIN)->getVersion(),
                'matomo_version' => Version::VERSION,
                'site_id' => $idSite,
                'site_name' => (string) Site::getNameFor($idSite),
                'site_urls' => array_map('strval', (array) Request::processRequest('SitesManager.getSiteUrlsFromId', ['idSite' => $idSite], [])),
                'period' => [
                    'from' => $periodObject->getDateStart()->toString(),
                    'to' => $periodObject->getDateEnd()->toString(),
                ],
            ],
            gmdate('Y-m-d\TH:i:s\Z')
        );
    }

    /**
     * Returns the Campaign Score of every website the user can view, for one day, week, month or year. Use it to compare
     * websites or to find the website whose campaign tracking needs work first.
     *
     * At most 100 websites (with more, the 100 with the most visits), read ten at a time; the result is kept for 15
     * minutes. A date range or several periods answer with HTTP 400. filter_limit and filter_offset page through the
     * rows, filter_limit=-1 returns all of them (over HTTP Matomo returns at most 100 without it).
     *
     * @param string $period day, week, month or year (no range)
     * @param string $date YYYY-MM-DD, today or yesterday: one period only
     * @param string|false $segment a Matomo segment definition (URL-encoded) to check only those visits; default false: all visits
     * @param int|bool|string $withPreviousPeriod 1 or true: also read the period before and add previous_score and
     *                                            score_change and new_findings_points (this reads every website twice and
     *                                            takes about twice as long); 0 or false: not; default 0. Any other value
     *                                            answers with HTTP 400. (Not "compare": Matomo uses that name for its own
     *                                            comparisons.)
     * @return DataTable one row per website, the one with the most unclean_visits first: label (website name), score
     *                   (percent, missing without checkable campaign visits), campaign_visits, checked_visits, unclean_visits
     *                   (those of them with a value to correct), findings; with withPreviousPeriod also previous_score (percent),
     *                   score_change (points, one decimal) and new_findings_points (the points, one decimal, that the
     *                   findings cost that were not there in the previous period, the 1,000 most expensive findings of a
     *                   website counted: close to a lower score_change, they are its cause; 0: the findings from before
     *                   got more visits), all missing where a period has no score; row metadata idsite
     */
    public function getScoresForAllSites($period, $date, $segment = false, $withPreviousPeriod = 0)
    {
        Piwik::checkUserHasSomeViewAccess();
        $period = (string) $period;
        $date = (string) $date;
        $problem = AllSites::periodProblem($period, $date);
        if ($problem !== null) {
            throw new BadRequestException($problem === AllSites::RANGE
                ? ApiErrors::periodNotHere($period, ApiErrors::SINGLE_PERIODS, [Piwik::class, 'translate'])
                : ApiErrors::onePeriod($date, [Piwik::class, 'translate'], false));
        }
        $segment = $segment === false || $segment === null ? '' : (string) $segment;
        // today and yesterday as one plain date (UTC, as Matomo reads them for several websites): a batch of one website
        // would read them in its own timezone, and the period before must be counted from the same day
        $date = PreviousPeriod::date($date, 'UTC')->toString();
        $compare = ApiErrors::flag($withPreviousPeriod);
        if ($compare === null) {
            throw new BadRequestException(ApiErrors::badValue('withPreviousPeriod', $withPreviousPeriod, ApiErrors::FLAG_VALUES, [Piwik::class, 'translate']));
        }

        $names = [];
        foreach ((array) Request::processRequest('SitesManager.getSitesWithAtLeastViewAccess', [], []) as $site) {
            $names[(int) $site['idsite']] = (string) $site['name'];
        }
        $idSites = array_keys($names);
        $byVisits = false;
        $cache = Cache::getLazyCache();
        if (count($idSites) > self::MAX_SITES) {
            // the choice is kept as long as the table, so a cached table reads no visits overview of all websites
            $pickKey = AllSites::cacheKey(Piwik::getCurrentUserLogin(), $idSites, $period, $date, '', gmdate('Y-m-d'), 'pick');
            $picked = $cache->fetch($pickKey);
            if (!is_array($picked) || !isset($picked['ids'], $picked['byVisits'])) {
                $visits = self::visitsBySite($period, $date);
                // without visits (the visits overview failed) the websites are chosen by ID
                $picked = ['ids' => AllSites::pick($idSites, $visits, self::MAX_SITES), 'byVisits' => $visits !== []];
                // a choice by ID (the visits overview failed) is not kept: the next call tries the overview again
                if ($visits !== []) {
                    $cache->save($pickKey, $picked, AllSites::CACHE_SECONDS);
                }
            }
            $idSites = array_map('intval', (array) $picked['ids']);
            $byVisits = (bool) $picked['byVisits'];
        }
        $conventions = ConventionFactory::forSites($idSites);

        $key = AllSites::cacheKey(
            Piwik::getCurrentUserLogin(),
            $idSites,
            $period,
            $date,
            $segment,
            gmdate('Y-m-d'),
            md5(serialize([$conventions, $compare]))
        );
        $rows = $cache->fetch($key);
        if (!is_array($rows)) {
            // the plain table (also the first part of the compared one, so a compare after the first load reads only
            // the period before)
            $plainKey = AllSites::cacheKey(
                Piwik::getCurrentUserLogin(),
                $idSites,
                $period,
                $date,
                $segment,
                gmdate('Y-m-d'),
                md5(serialize([$conventions, false]))
            );
            $rows = $compare ? $cache->fetch($plainKey) : false;
            if (!is_array($rows)) {
                $rows = $this->scoreRows($idSites, $conventions, $period, $date, $segment, AllSites::KEEP_POINTS);
                $cache->save($plainKey, $rows, AllSites::CACHE_SECONDS);
            }
            // the trend per website: the period before, read the same way
            $previous = $compare ? PreviousPeriod::of($period, $date, 'UTC') : null;
            if ($previous !== null) {
                // only the score of the period before and which findings it had are used: no typo hints there, they cost nothing
                $withoutHints = array_map(static function (Convention $convention): Convention {
                    return $convention->withoutTypoHints();
                }, $conventions);
                $rows = array_map([AllSites::class, 'columns'], AllSites::withPrevious($rows, $this->scoreRows($idSites, $withoutHints, $previous['period'], $previous['date'], $segment)));
                $cache->save($key, $rows, AllSites::CACHE_SECONDS);
            }
        }

        $table = new DataTable();
        foreach (AllSites::mostToFixFirst($rows) as $idSite => $columns) {
            $columns = ['label' => $names[$idSite] ?? (string) $idSite] + AllSites::columns($columns);
            $table->addRow(new Row([Row::COLUMNS => $columns, Row::METADATA => ['idsite' => (int) $idSite]]));
        }
        $table->setMetadata('fwcs_sites_total', count($names));
        $table->setMetadata('fwcs_sites_shown', count($idSites));
        $table->setMetadata('fwcs_sites_by_visits', $byVisits);

        return $table;
    }

    /**
     * The score columns by website, read in groups of at most AllSites::NAME_BUDGET campaign names and
     * AllSites::GROUP_SIZE websites: the report tables of a group are released before the next.
     *
     * @param list<int> $idSites
     * @param array<int, Convention> $conventions
     * @param int|null $keepPoints AllSites::points()
     * @return array<int, array<string, mixed>>
     */
    private function scoreRows(array $idSites, array $conventions, string $period, string $date, string $segment, ?int $keepPoints = null): array
    {
        $reader = CampaignReader::create();
        $tables = DataTable\Manager::getInstance();
        // how large each website's reports are (campaign names), from the small report without keywords
        $names = [];
        foreach (AllSites::groups($idSites) as $group) {
            $before = $tables->getMostRecentTableId();
            $names += $reader->campaignNames($group, $period, $date, $segment);
            $tables->deleteAll($before);
        }
        $rows = [];
        foreach (AllSites::batches($idSites, $names) as $group) {
            $before = $tables->getMostRecentTableId();
            foreach ($reader->readSites($group, $period, $date, $segment) as $idSite => $data) {
                $result = Analyzer::analyze($data, $conventions[$idSite] ?? Convention::defaults());
                $columns = [];
                if ($result->score !== null) {
                    $columns['score'] = round($result->score * 100, 1);
                }
                $rows[$idSite] = $columns + [
                    'campaign_visits' => $result->campaignVisits,
                    'checked_visits' => $result->checkedVisits,
                    'unclean_visits' => $result->checkedVisits - $result->cleanVisits,
                    'findings' => count($result->findings),
                    AllSites::POINTS => AllSites::points($result->findings, $keepPoints),
                ];
            }
            $tables->deleteAll($before);
        }
        return $rows;
    }

    /**
     * Visits of every website the user can view, from Matomo's visits overview (small numeric archives, as in Matomo's
     * own overview of all websites); without segment, to choose the websites of the overview.
     *
     * @return array<int, int>
     */
    private static function visitsBySite(string $period, string $date): array
    {
        $visits = [];
        try {
            $result = Request::processRequest('VisitsSummary.get', [
                'idSite' => 'all',
                'period' => $period,
                'date' => $date,
                'columns' => 'nb_visits',
                'format_metrics' => 0,
            ], []);
            if ($result instanceof DataTable\Map) {
                foreach ($result->getDataTables() as $idSite => $child) {
                    $row = $child instanceof DataTable ? $child->getFirstRow() : false;
                    $visits[(int) $idSite] = $row ? (int) $row->getColumn('nb_visits') : 0;
                }
            }
        } catch (\Exception $e) {
            // without visits the websites are chosen by ID
        }
        return $visits;
    }

    /**
     * Marks campaign values as accepted for one website: they count as clean from now on and are no longer findings (the
     * website setting "Campaign values marked as correct"), and the other spellings of such a value get it as their
     * suggestion, unless a clean spelling in use has as many visits. Use it when a value that looks wrong is right for this
     * website; take one back with removeAcceptedValues.
     *
     * Admins of the website only; POST only. At most 500 accepted values per website; bad input answers with HTTP 400.
     *
     * @param int $idSite the website: one website ID (admin access needed)
     * @param string|string[] $values the values exactly as they appear in the findings: one value, several separated by
     *                                line breaks, or an array
     * @param int|bool|string $dryRun 1 or true: only report what would change, save nothing; 0 or false: save; default 0.
     *                              Any other value answers with HTTP 400
     * @param string|false $period for the preview of the score: day, week, month, year or range, as in getScore; default
     *                             false (no preview). Any other value answers with HTTP 400
     * @param string|false $date for the preview: the date of the period, as in getScore; default false (no preview). A
     *                           date Matomo cannot read answers with HTTP 400
     * @param string|false $segment for the preview: a Matomo segment definition (URL-encoded); default false (all visits)
     * @return array{accepted: int, added: list<string>, already: list<string>, dry_run: bool, score: float|null,
     *         score_after: float|null} accepted: the number of accepted values of the website afterwards; added: the
     *         values that are new; already: the values that were accepted before; dry_run: whether nothing was saved;
     *         score: the Campaign Score of the period now (0 to 100), score_after: with these values marked as correct;
     *         both null without a period and date, for several periods, or without a score
     */
    public function acceptValues($idSite, $values, $dryRun = 0, $period = false, $date = false, $segment = false)
    {
        $idSite = $this->oneSite($idSite);
        Piwik::checkUserHasAdminAccess($idSite);
        if (!PluginFeedback::isAllowedMethod((string) ($_SERVER['REQUEST_METHOD'] ?? ''))) {
            throw new BadRequestException('FeinwerkCampaignScore.acceptValues only accepts POST requests.');
        }
        $list = self::valueList($values);
        if ($list === []) {
            throw new BadRequestException(Piwik::translate('FeinwerkCampaignScore_ErrorNoValue'));
        }
        $dryRun = self::dryRun($dryRun);

        $settings = new MeasurableSettings($idSite);
        try {
            // the score afterwards from the text that would be saved (values as stored and as typed compare alike there)
            $merged = MeasurableSettings::mergeAccepted((string) $settings->accepted->getValue(), $list);
            $preview = $this->scorePreview($idSite, ['accepted' => $merged], $period, $date, $segment);
            $answer = $settings->accept($list, $dryRun);
        } catch (\LengthException $e) {
            // more accepted values than a website can keep: the translated limit
            throw new BadRequestException(Piwik::translate('FeinwerkCampaignScore_ErrorTooManyAccepted', [MeasurableSettings::MAX_ACCEPTED]));
        }
        $this->resetAnalyses();

        return $answer + ['dry_run' => $dryRun] + $preview;
    }

    /**
     * The score of one period now and with other settings of the website, from the same report data (acceptValues,
     * removeAcceptedValues, addUsualMediums). Nulls without a period and date, for several periods, or without a score.
     *
     * @param array<string, mixed> $siteOverride the settings that would be saved, as ConventionFactory::forSite takes them
     * @param mixed $period
     * @param mixed $date
     * @param mixed $segment
     * @return array{score: float|null, score_after: float|null}
     */
    private function scorePreview(int $idSite, array $siteOverride, $period, $date, $segment): array
    {
        $entry = $this->previewEntry($idSite, $period, $date, $segment);

        return $entry === null
            ? ['score' => null, 'score_after' => null]
            : IdPatternPreview::compare($entry['result'], $entry['data'], ConventionFactory::forSite($idSite, $siteOverride));
    }

    /**
     * Takes accepted campaign values back for one website: they are checked again and appear as findings where they do
     * not fit the rules. Use it to undo acceptValues.
     *
     * Admins of the website only; POST only. Values that are not accepted are reported, not refused; bad input (no
     * value) answers with HTTP 400.
     *
     * @param int $idSite the website: one website ID (admin access needed)
     * @param string|string[] $values the accepted values to take back: one value, several separated by line breaks, or an
     *                                array (as getRules lists them in accepted_values)
     * @param int|bool|string $dryRun 1 or true: only report what would change, save nothing; 0 or false: save; default 0.
     *                              Any other value answers with HTTP 400
     * @param string|false $period for the preview of the score: day, week, month, year or range, as in getScore; default
     *                             false (no preview). Any other value answers with HTTP 400
     * @param string|false $date for the preview: the date of the period, as in getScore; default false (no preview). A
     *                           date Matomo cannot read answers with HTTP 400
     * @param string|false $segment for the preview: a Matomo segment definition (URL-encoded); default false (all visits)
     * @return array{accepted: int, removed: list<string>, not_found: list<string>, dry_run: bool, score: float|null,
     *         score_after: float|null} accepted: the number of accepted values afterwards; removed: the values taken
     *         back; not_found: values that were not accepted; dry_run: whether nothing was saved; score: the Campaign
     *         Score of the period now (0 to 100), score_after: with these values taken back; both null without a period
     *         and date, for several periods, or without a score
     */
    public function removeAcceptedValues($idSite, $values, $dryRun = 0, $period = false, $date = false, $segment = false)
    {
        $idSite = $this->oneSite($idSite);
        Piwik::checkUserHasAdminAccess($idSite);
        if (!PluginFeedback::isAllowedMethod((string) ($_SERVER['REQUEST_METHOD'] ?? ''))) {
            throw new BadRequestException('FeinwerkCampaignScore.removeAcceptedValues only accepts POST requests.');
        }
        $list = self::valueList($values);
        if ($list === []) {
            throw new BadRequestException(Piwik::translate('FeinwerkCampaignScore_ErrorNoValue'));
        }
        $dryRun = self::dryRun($dryRun);

        $settings = new MeasurableSettings($idSite);
        [$remaining] = MeasurableSettings::withoutAccepted((string) $settings->accepted->getValue(), $list);
        $preview = $this->scorePreview($idSite, ['accepted' => $remaining], $period, $date, $segment);
        $answer = $settings->removeAccepted($list, $dryRun);
        $this->resetAnalyses();

        return $answer + ['dry_run' => $dryRun] + $preview;
    }

    /**
     * Adds mediums to the usual mediums of one website, on top of the list in force (the website's own list or the list
     * for all websites): campaign visits with these mediums no longer count as "unusual medium". Use it when a medium
     * that Campaign Score reports as unusual is right for this website; take one back with removeUsualMediums.
     *
     * Admins of the website only; POST only. Stored in the website setting "Additional usual campaign mediums" (at most 100);
     * bad input answers with HTTP 400.
     *
     * @param int $idSite the website: one website ID (admin access needed)
     * @param string|string[] $values the mediums: one, several separated by line breaks or commas, or an array; stored
     *                                in the clean spelling the check compares (Facebook Ads becomes facebook-ads, with
     *                                the website's separator)
     * @param int|bool|string $dryRun 1 or true: only report what would change, save nothing; 0 or false: save; default 0.
     *                              Any other value answers with HTTP 400
     * @param string|false $period for the preview of the score: day, week, month, year or range, as in getScore; default
     *                             false (no preview). Any other value answers with HTTP 400
     * @param string|false $date for the preview: the date of the period, as in getScore; default false (no preview). A
     *                           date Matomo cannot read answers with HTTP 400
     * @param string|false $segment for the preview: a Matomo segment definition (URL-encoded); default false (all visits)
     * @return array{additional_mediums: int, added: list<string>, already: list<string>, dry_run: bool, score: float|null,
     *         score_after: float|null} additional_mediums: the number of the website's additional mediums afterwards;
     *         added: the mediums that are new; already: mediums that were usual before (in the list in force); dry_run:
     *         whether nothing was saved; score: the Campaign Score of the period now (0 to 100), score_after: with these
     *         mediums as usual ones; both null without a period and date, for several periods, or without a score
     */
    public function addUsualMediums($idSite, $values, $dryRun = 0, $period = false, $date = false, $segment = false)
    {
        $idSite = $this->oneSite($idSite);
        Piwik::checkUserHasAdminAccess($idSite);
        if (!PluginFeedback::isAllowedMethod((string) ($_SERVER['REQUEST_METHOD'] ?? ''))) {
            throw new BadRequestException('FeinwerkCampaignScore.addUsualMediums only accepts POST requests.');
        }
        $list = self::mediumList($values);
        if ($list === []) {
            throw new BadRequestException(Piwik::translate('FeinwerkCampaignScore_ErrorNoValue'));
        }
        $dryRun = self::dryRun($dryRun);
        $convention = ConventionFactory::forSite($idSite);

        $settings = new MeasurableSettings($idSite);
        $list = self::cleanMediums($list, $convention->separator);
        // what counts already: the list in force and, with the default list, its kinds ("paid_social")
        $inForce = array_merge($convention->mediums->values(), array_values(array_filter($list, [$convention->mediums, 'isUsual'])));
        // the score afterwards from the list that would be saved
        [$mediums] = MeasurableSettings::withMediums((string) $settings->extraMediums->getValue(), $inForce, $list);
        // a full list is refused before any report is read
        if (count(MediumList::parse($mediums)) > MeasurableSettings::MAX_EXTRA_MEDIUMS) {
            throw new BadRequestException(Piwik::translate('FeinwerkCampaignScore_ErrorTooManyMediums', [MeasurableSettings::MAX_EXTRA_MEDIUMS]));
        }
        $preview = $this->scorePreview($idSite, ['extraMediums' => $mediums], $period, $date, $segment);
        $answer = $settings->addMediums($list, $inForce, $dryRun);
        $this->resetAnalyses();

        return $answer + ['dry_run' => $dryRun] + $preview;
    }

    /**
     * Takes mediums back out of the additional usual mediums of one website (those added with addUsualMediums or in the
     * website setting "Additional usual campaign mediums"). The website's own list and the list for all websites stay as they are.
     *
     * Admins of the website only; POST only. Mediums that are not additional ones are reported, not refused; bad input
     * (no value) answers with HTTP 400.
     *
     * @param int $idSite the website: one website ID (admin access needed)
     * @param string|string[] $values the mediums to take back: one, several separated by line breaks or commas, or an
     *                                array (as getRules lists them in additional_mediums); compared in the clean
     *                                spelling, so "Facebook Ads" takes back facebook-ads
     * @param int|bool|string $dryRun 1 or true: only report what would change, save nothing; 0 or false: save; default 0.
     *                              Any other value answers with HTTP 400
     * @return array{additional_mediums: int, removed: list<string>, not_found: list<string>, dry_run: bool}
     *         additional_mediums: the number afterwards; removed: the mediums taken back; not_found: mediums that were
     *         no additional ones; dry_run: whether nothing was saved
     */
    public function removeUsualMediums($idSite, $values, $dryRun = 0)
    {
        $idSite = $this->oneSite($idSite);
        Piwik::checkUserHasAdminAccess($idSite);
        if (!PluginFeedback::isAllowedMethod((string) ($_SERVER['REQUEST_METHOD'] ?? ''))) {
            throw new BadRequestException('FeinwerkCampaignScore.removeUsualMediums only accepts POST requests.');
        }
        if (self::mediumList($values) === []) {
            throw new BadRequestException(Piwik::translate('FeinwerkCampaignScore_ErrorNoValue'));
        }
        $dryRun = self::dryRun($dryRun);

        $this->resetAnalyses();
        $settings = new MeasurableSettings($idSite);

        return $settings->removeMediums(
            self::mediumsToRemove($values, MediumList::parse((string) $settings->extraMediums->getValue()), ConventionFactory::forSite($idSite)->separator),
            $dryRun
        ) + ['dry_run' => $dryRun];
    }

    /**
     * Sets the pattern for campaign names of one website to ^[0-9]+$, for teams that name every campaign by ID (numbers
     * from an ad platform, for example): campaign names of digits only then count as intended and no longer lower the
     * score, and every other campaign name (with letters, or numbers with separators such as 2026-11) counts as
     * "Outside the pattern". Use the dry run with a period first to see the score before and after. Undo it with
     * removeNamePattern (or empty the website setting "Pattern for campaign names").
     *
     * Admins of the website only; POST only. Where a pattern of the team's own is in force for the website (the
     * website's, or the one for all websites when the website has none), nothing changes and the request answers with
     * HTTP 400 naming that pattern; where an ID pattern is in force already, nothing changes (changed: false). Bad input
     * answers with HTTP 400 too.
     *
     * @param int $idSite the website: one website ID (admin access needed)
     * @param int|bool|string $dryRun 1 or true: only report what would change, save nothing; 0 or false: save; default 0.
     *                              Any other value answers with HTTP 400
     * @param string|false $period for the preview: day, week, month, year or range, as in getScore; default false (no
     *                             preview). Any other value answers with HTTP 400
     * @param string|false $date for the preview: the date of the period, as in getScore (YYYY-MM-DD, today, yesterday,
     *                           or for a range YYYY-MM-DD,YYYY-MM-DD; lastN or previousN give no preview); default false
     *                           (no preview). A date Matomo cannot read answers with HTTP 400
     * @param string|false $segment for the preview: a Matomo segment definition (URL-encoded), as in getScore; default
     *                              false (all visits)
     * @return array{name_pattern: string, changed: bool, dry_run: bool, score: float|null, score_with_id_pattern: float|null,
     *         outside_pattern: array{names: int, visits: int, campaign_visits: int, examples: list<array{name: string, visits: int}>}|null,
     *         id_names: int|null}
     *         name_pattern: the pattern in force afterwards; changed: whether the website's pattern was set (or would be,
     *         with dryRun); dry_run: whether nothing was saved; score: the Campaign Score of the period now (0 to 100),
     *         score_with_id_pattern: with the ID pattern; outside_pattern: the campaign names that are clean now and would
     *         be "Outside the pattern" (their number, their visits in the period, the checked campaign visits of the
     *         period as the base, and the three most visited, on equal visits by name, as Matomo stores them,
     *         HTML-encoded); id_names: how many campaign names the ID pattern makes clean; all null without a
     *         period and date, for several periods, for a period without campaign visits that can be checked, and
     *         (outside_pattern, id_names) where an ID pattern is in force
     */
    public function useIdPattern($idSite, $dryRun = 0, $period = false, $date = false, $segment = false)
    {
        $idSite = $this->oneSite($idSite);
        Piwik::checkUserHasAdminAccess($idSite);
        if (!PluginFeedback::isAllowedMethod((string) ($_SERVER['REQUEST_METHOD'] ?? ''))) {
            throw new BadRequestException('FeinwerkCampaignScore.useIdPattern only accepts POST requests.');
        }
        $dryRun = self::dryRun($dryRun);
        // the pattern in force: the website's own, else the one for all websites (a click never replaces either)
        $convention = ConventionFactory::forSite($idSite);
        try {
            $plan = MeasurableSettings::idPatternPlan((string) $convention->namePattern);
        } catch (\DomainException $e) {
            throw new BadRequestException(Piwik::translate('FeinwerkCampaignScore_ErrorOwnPattern', [$e->getMessage()]));
        }
        $preview = $this->idPatternPreview($idSite, $convention, $plan, $period, $date, $segment);

        $answer = (new MeasurableSettings($idSite))->useIdPattern((string) $convention->namePattern, $dryRun);
        $this->resetAnalyses();

        return $answer + ['dry_run' => $dryRun] + $preview;
    }

    /**
     * Removes the website's own pattern for campaign names, the way back from useIdPattern: the website's names are then
     * checked without a pattern, or with the pattern for all websites where there is one. Use the dry run with a period
     * first to see the score before and after (it falls where numbers count as findings again).
     *
     * Admins of the website only; POST only. A website without a pattern of its own answers with HTTP 400 naming idSite
     * (a pattern for all websites is changed in the general settings of Campaign Score); bad input answers with HTTP 400
     * too.
     *
     * @param int $idSite the website: one website ID (admin access needed)
     * @param int|bool|string $dryRun 1 or true: only report what would change, save nothing; 0 or false: save; default 0.
     *                              Any other value answers with HTTP 400
     * @param string|false $period for the preview: day, week, month, year or range, as in getScore; default false (no
     *                             preview). Any other value answers with HTTP 400
     * @param string|false $date for the preview: the date of the period, as in getScore (YYYY-MM-DD, today, yesterday,
     *                           or for a range YYYY-MM-DD,YYYY-MM-DD; lastN or previousN give no preview); default false
     *                           (no preview). A date Matomo cannot read answers with HTTP 400
     * @param string|false $segment for the preview: a Matomo segment definition (URL-encoded), as in getScore; default
     *                              false (all visits)
     * @return array{name_pattern: string|null, removed: string, changed: bool, dry_run: bool, score: float|null,
     *         score_without_pattern: float|null}
     *         name_pattern: the pattern in force afterwards (the one for all websites, or null); removed: the website's
     *         pattern that was (or would be, with dryRun) removed; changed: true; dry_run: whether nothing was saved;
     *         score: the Campaign Score of the period now (0 to 100), score_without_pattern: without the website's
     *         pattern; both null without a period and date, for several periods, or without a score
     */
    public function removeNamePattern($idSite, $dryRun = 0, $period = false, $date = false, $segment = false)
    {
        $idSite = $this->oneSite($idSite);
        Piwik::checkUserHasAdminAccess($idSite);
        if (!PluginFeedback::isAllowedMethod((string) ($_SERVER['REQUEST_METHOD'] ?? ''))) {
            throw new BadRequestException('FeinwerkCampaignScore.removeNamePattern only accepts POST requests.');
        }
        $dryRun = self::dryRun($dryRun);
        $settings = new MeasurableSettings($idSite);
        try {
            $own = MeasurableSettings::removePlan((string) $settings->namePattern->getValue());
        } catch (\DomainException $e) {
            throw new BadRequestException(Piwik::translate('FeinwerkCampaignScore_ErrorNoOwnPattern', [$idSite]));
        }
        // the convention afterwards: the website without its own pattern (the one for all websites then applies)
        $after = ConventionFactory::forSite($idSite, ['namePattern' => '']);
        $entry = $this->previewEntry($idSite, $period, $date, $segment);
        $preview = $entry === null
            ? ['score' => null, 'score_after' => null]
            : IdPatternPreview::compare($entry['result'], $entry['data'], $after);

        $settings->removeOwnPattern($dryRun);
        $this->resetAnalyses();

        return [
            'name_pattern' => $after->namePattern,
            'removed' => $own,
            'changed' => true,
            'dry_run' => $dryRun,
            'score' => $preview['score'],
            'score_without_pattern' => $preview['score_after'],
        ];
    }

    /** the periods the preview of useIdPattern reads (getScore's) */
    private const PREVIEW_PERIODS = ['day', 'week', 'month', 'year', 'range'];

    /**
     * The score of one period now and with Convention::ID_PATTERN, from the same report data (analyze(), so no second
     * read). Nulls without a period and date, for several periods, or without a score.
     *
     * @param mixed $period
     * @param mixed $date
     * @param mixed $segment
     * @return array{score: float|null, score_with_id_pattern: float|null, outside_pattern: array<string, mixed>|null, id_names: int|null}
     */
    private function idPatternPreview(int $idSite, Convention $convention, ?string $plan, $period, $date, $segment): array
    {
        $entry = $this->previewEntry($idSite, $period, $date, $segment);

        return $entry === null
            ? ['score' => null, 'score_with_id_pattern' => null, 'outside_pattern' => null, 'id_names' => null]
            : IdPatternPreview::scores($entry['result'], $entry['data'], $convention, $plan);
    }

    /**
     * The analysis of the single period a preview reads (analyze(), so no second read); null without a period and date
     * and for several periods. A period or date Matomo cannot read answers with HTTP 400 naming the parameter.
     *
     * @param mixed $period
     * @param mixed $date
     * @param mixed $segment
     * @return array{data: CampaignData, result: Result}|null
     */
    private function previewEntry(int $idSite, $period, $date, $segment): ?array
    {
        $hasPeriod = !($period === false || $period === null || $period === '');
        // a period that is no period is refused also without a date
        if ($hasPeriod && !in_array((string) $period, self::PREVIEW_PERIODS, true)) {
            throw new BadRequestException(ApiErrors::badValue('period', (string) $period, implode(', ', self::PREVIEW_PERIODS), [Piwik::class, 'translate']));
        }
        if (!$hasPeriod || $date === false || $date === null || $date === '') {
            return null;
        }
        $period = (string) $period;
        $date = (string) $date;
        if (PeriodGroups::isSeveral($period, $date)) {
            return null;
        }
        try {
            \Piwik\Period\Factory::build($period, $date);
        } catch (\Throwable $e) {
            throw new BadRequestException(ApiErrors::badValue('date', $date, 'YYYY-MM-DD, today, yesterday; for period=range YYYY-MM-DD,YYYY-MM-DD', [Piwik::class, 'translate']));
        }
        $periods = $this->analyze($idSite, $period, $date, $segment);

        return count($periods) === 1 ? reset($periods) : null;
    }

    /**
     * Sends the Campaign Score of one website to the current user by email, every day, week or month: creates a Matomo
     * email report with the score (getScore) and the findings (getFindings). Use it when someone wants to follow the
     * score without opening Matomo. When the user already has such a report for the website, nothing new is created.
     *
     * Logged-in users with view access; POST only; needs Matomo's plugin "Email reports" (ScheduledReports). Change
     * or delete the report on Matomo's page of email reports (ScheduledReports.updateReport, deleteReport).
     *
     * @param int $idSite the website: one website ID (view access needed)
     * @param string $period how often: day, week or month; default week (sent every Monday for the week before)
     * @return array{idreport: int, created: bool, url: string} idreport: the email report's ID; created: false when the
     *         user had one already; url: Matomo's page of email reports, relative to Matomo's address
     */
    public function addEmailReport($idSite, $period = 'week')
    {
        $idSite = $this->oneSite($idSite);
        Piwik::checkUserIsNotAnonymous();
        Piwik::checkUserHasViewAccess($idSite);
        if (!PluginFeedback::isAllowedMethod((string) ($_SERVER['REQUEST_METHOD'] ?? ''))) {
            throw new BadRequestException('FeinwerkCampaignScore.addEmailReport only accepts POST requests.');
        }
        $period = (string) $period;
        if (!in_array($period, EmailReport::PERIODS, true)) {
            throw new BadRequestException(ApiErrors::badValue('period', $period, implode(', ', EmailReport::PERIODS), [Piwik::class, 'translate']));
        }
        if (!PluginManager::getInstance()->isPluginActivated('ScheduledReports')) {
            throw new BadRequestException(Piwik::translate('FeinwerkCampaignScore_ErrorNoEmailReports'));
        }

        $existing = EmailReport::existing(
            (array) Request::processRequest('ScheduledReports.getReports', ['idSite' => $idSite], []),
            Piwik::getCurrentUserLogin()
        );
        if ($existing !== null) {
            return ['idreport' => (int) $existing['idreport'], 'created' => false, 'url' => EmailReport::manageUrl($idSite)];
        }
        $idReport = Request::processRequest('ScheduledReports.addReport', EmailReport::addReportParameters(
            $idSite,
            $period,
            Piwik::translate('FeinwerkCampaignScore_EmailReportDescription')
        ), []);

        return ['idreport' => (int) $idReport, 'created' => true, 'url' => EmailReport::manageUrl($idSite)];
    }

    /**
     * Returns the rules Campaign Score checks one website by, and where each rule comes from. Use it before changing a
     * rule, or to explain a finding (for example why a medium counts as unusual).
     *
     * Change the rules in the website settings or the settings for all websites (Matomo's SitesManager and
     * CorePluginsAdmin settings APIs, plugin FeinwerkCampaignScore), accepted values with acceptValues and
     * removeAcceptedValues, the website's usual mediums with addUsualMediums and removeUsualMediums, and the pattern for
     * campaign names with useIdPattern and removeNamePattern.
     *
     * SitesManager.updateSite empties six of the website's own settings when the call leaves them out: excludedIps,
     * excludedQueryParameters, excludedUserAgents, excludedReferrers, searchKeywordParameters and
     * searchCategoryParameters. Read them with SitesManager.getSiteFromId first and send them back unchanged.
     *
     * @param int $idSite the website: one website ID (view access needed)
     * @return array<string, mixed> separator {value: any, hyphen or underscore; source}, name_pattern {value: a regular
     *         expression without delimiters, or null; source}, mediums {value: the usual mediums in force, lowercase, the
     *         additional ones included; source: of the base list; kinds: true while the list holds the whole default list, then mediums
     *         that start with "paid", contain "cp", "video", "mobile" or "notification", or end with "push" count as
     *         usual without being in the list}, additional_mediums (list, website only, see addUsualMediums), accepted_values (list, website only), source_aliases, typo_hints and numeric_names (true
     *         or false, all websites; numeric_names: campaign names without letters are findings,
     *         unless name_pattern allows only IDs and decides).
     *         source is website, all_websites or default
     */
    public function getRules($idSite)
    {
        $idSite = $this->oneSite($idSite);
        Piwik::checkUserHasViewAccess($idSite);

        return ConventionFactory::rulesForSite($idSite);
    }

    /**
     * The website of a request that works on one website: a positive website ID, else HTTP 400 naming idSite (before
     * the access check, so the message tells nothing about access).
     *
     * @param mixed $idSite
     */
    private function oneSite($idSite): int
    {
        if (!is_scalar($idSite) || !preg_match('/^\d+$/', trim((string) $idSite)) || (int) $idSite <= 0) {
            throw new BadRequestException(ApiErrors::oneSite($idSite, [Piwik::class, 'translate']));
        }

        return (int) $idSite;
    }

    /**
     * The dryRun parameter: 1/true or 0/false (ApiErrors::flag), else HTTP 400 naming dryRun and the allowed values.
     *
     * @param mixed $dryRun
     */
    private static function dryRun($dryRun): bool
    {
        $flag = ApiErrors::flag($dryRun);
        if ($flag === null) {
            throw new BadRequestException(ApiErrors::badValue('dryRun', $dryRun, ApiErrors::FLAG_VALUES, [Piwik::class, 'translate']));
        }

        return $flag;
    }

    /**
     * The mediums of a request: like valueList(), and each item also split at commas (the docblocks promise both).
     *
     * @param mixed $values
     * @return list<string>
     */
    private static function mediumList($values): array
    {
        $list = [];
        foreach (self::valueList($values) as $value) {
            foreach (explode(',', $value) as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $list[] = $part;
                }
            }
        }
        return $list;
    }

    /**
     * The mediums a request takes back, in the spelling addUsualMediums stored ("Facebook Ads" finds facebook-ads). A
     * value whose list form is stored as one medium stays one, although it has a comma ("夏 Sale, 2026", stored by the
     * button as "夏 sale 2026"); other values are split at commas and line breaks.
     *
     * @param string|string[] $values
     * @param list<string> $stored the website's additional mediums
     * @return list<string>
     */
    private static function mediumsToRemove($values, array $stored, string $separator): array
    {
        $stored = array_fill_keys($stored, true);
        $whole = [];
        $rest = [];
        foreach (self::valueList($values) as $value) {
            if (isset($stored[MediumList::form($value)])) {
                $whole[] = MediumList::form($value);
            } else {
                $rest[] = $value;
            }
        }
        return array_merge($whole, self::cleanMediums(self::mediumList($rest), $separator));
    }

    /**
     * Mediums in the clean spelling the check compares (FieldChecker: lowercase, words joined by the separator).
     *
     * @param list<string> $values
     * @return list<string>
     */
    private static function cleanMediums(array $values, string $separator): array
    {
        $clean = [];
        foreach ($values as $value) {
            $cleaned = ValueRules::cleanSpelling((string) $value, $separator);
            $clean[] = $cleaned !== '' ? $cleaned : MediumList::form((string) $value);
        }
        return $clean;
    }

    /**
     * The findingType parameter: finding types separated by commas (Finding::FILTERS), '' for all; else HTTP 400 naming
     * findingType and the allowed values.
     *
     * @param mixed $findingType
     * @param callable|null $translate like Piwik::translate (test seam; default Piwik::translate)
     * @return list<string>
     */
    private static function findingTypes($findingType, ?callable $translate = null): array
    {
        $translate = $translate ?? [Piwik::class, 'translate'];
        if (!is_scalar($findingType) && $findingType !== null) {
            throw new BadRequestException(ApiErrors::badValue('findingType', '', implode(', ', Finding::FILTERS), $translate));
        }
        $types = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $findingType)), [self::class, 'notEmpty'])));
        foreach ($types as $type) {
            if (!in_array($type, Finding::FILTERS, true)) {
                throw new BadRequestException(ApiErrors::badValue('findingType', $type, implode(', ', Finding::FILTERS), $translate));
            }
        }
        return $types;
    }

    /**
     * The values of a request: one value, several separated by line breaks, or an array; trimmed, empty ones dropped.
     *
     * @param mixed $values
     * @return list<string>
     */
    private static function valueList($values): array
    {
        $list = is_array($values) ? $values : preg_split('/\r\n|\r|\n/', (string) $values);

        return array_values(array_filter(array_map('trim', array_map('strval', $list ?: [])), [self::class, 'notEmpty']));
    }

    /**
     * Thumbs up or down under the Campaign Score report or in its dashboard widget (Feinwerk feedback kit): the Matomo
     * server sends the vote to Feinwerk, never the browser. Only the plugin's own questions, one vote per user and
     * question every 10 seconds, nothing when feedback is switched off; store errors never reach the user.
     *
     * Not needed for working with campaign data; POST only; unknown topics or votes answer with HTTP 400.
     *
     * @param int $idSite the website the report was shown for (view access needed)
     * @param string $topic report (under the Campaign Score report) or widget (in the dashboard widget)
     * @param string $vote up or down
     * @return array{sent: bool} sent: whether the vote went to Feinwerk (false when feedback is switched off or throttled)
     */
    public function sendFeedback($idSite, $topic, $vote)
    {
        Piwik::checkUserIsNotAnonymous();
        Piwik::checkUserHasViewAccess((int) $idSite);
        if (!PluginFeedback::isAllowedMethod((string) ($_SERVER['REQUEST_METHOD'] ?? ''))) {
            throw new BadRequestException('FeinwerkCampaignScore.sendFeedback only accepts POST requests.');
        }
        try {
            $payload = PluginFeedback::payload(
                (string) $topic,
                (string) $vote,
                (string) PluginManager::getInstance()->getLoadedPlugin(PluginFeedback::PLUGIN)->getVersion(),
                Version::VERSION,
                (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''),
                (string) StaticContainer::get(Translator::class)->getCurrentLanguage()
            );
        } catch (\InvalidArgumentException $e) {
            throw new BadRequestException(Piwik::translate('FeinwerkCampaignScore_ErrorFeedback'));
        }

        return ['sent' => FeedbackVotes::create()->cast(Piwik::getCurrentUserLogin(), $payload, PluginFeedback::enabled())];
    }

    /**
     * Score and findings per period, computed once per request for the same website, period, date and segment. A
     * single period is compared with the one before it (new findings, previous score).
     *
     * @param mixed $idSite
     * @param mixed $segment
     * @param bool $scoreOnly for several periods: read only what the score needs (no findings of keyword, content,
     *        group and placement, no typo hints)
     * @return array<string, array{metadata: array<string, mixed>, data: CampaignData, result: Result}>
     */
    private function analyze($idSite, $period, $date, $segment, bool $scoreOnly = false): array
    {
        $idSite = $this->oneSite($idSite);
        Piwik::checkUserHasViewAccess($idSite);

        $period = (string) $period;
        $date = (string) $date;
        $segment = $segment === false || $segment === null ? '' : (string) $segment;
        $key = AnalysisRegistry::key($idSite, $period, $date, $segment, $scoreOnly);
        if (isset($this->analyses[$key])) {
            return $this->analyses[$key];
        }

        $convention = ConventionFactory::forSite($idSite);
        $reader = CampaignReader::create();
        $entries = PeriodGroups::isSeveral($period, $date)
            ? self::readInGroups($reader, $idSite, $period, $date, $segment, $scoreOnly)
            : $reader->read($idSite, $period, $date, $segment);

        $previous = null;
        if (count($entries) === 1) {
            $previousPeriod = PreviousPeriod::of($period, $date, (string) Site::getTimezoneFor($idSite));
            if ($previousPeriod !== null) {
                $before = $reader->read($idSite, $previousPeriod['period'], $previousPeriod['date'], $segment);
                if (count($before) === 1) {
                    $previous = Analyzer::analyze(reset($before)['data'], $convention);
                }
            }
        }

        $periods = [];
        // several periods are read for their score only (the score over time): no typo hints, which never lower it
        $periodConvention = $scoreOnly ? $convention->withoutTypoHints() : $convention;
        foreach ($entries as $label => $entry) {
            $periods[$label] = [
                'metadata' => $entry['metadata'],
                'data' => $entry['data'],
                'result' => Analyzer::analyze($entry['data'], $periodConvention, $previous),
            ];
        }
        // a single period for the previews of the findings header and the score widget in this request
        if (count($periods) === 1) {
            $only = reset($periods);
            AnalysisRegistry::put($key, ['data' => $only['data'], 'result' => $only['result'], 'convention' => $convention]);
        }

        return $this->analyses[$key] = $periods;
    }

    /**
     * Whether the values of a single period's findings still arrive; [] for several periods.
     *
     * @param mixed $idSite
     * @param array<string, array{metadata: array<string, mixed>, data: CampaignData, result: Result}> $entries
     * @return array<string, array{state: string, last_seen: string}>
     */
    private function arrivals($idSite, array $entries): array
    {
        $only = count($entries) === 1 ? reset($entries)['result'] : null;

        return $only !== null ? ArrivalReader::forFindings($this->oneSite($idSite), $only->findings, $only->withSourceMedium) : [];
    }

    /**
     * The parameter withArrival as a flag.
     *
     * @param mixed $value
     * @param (callable(string, array=): string)|null $translate test seam
     * @throws BadRequestException for another value (HTTP 400)
     */
    private static function withArrival($value, ?callable $translate = null): bool
    {
        $flag = ApiErrors::flag($value);
        if ($flag === null) {
            throw new BadRequestException(ApiErrors::badValue('withArrival', $value, ApiErrors::FLAG_VALUES, $translate ?? [Piwik::class, 'translate']));
        }

        return $flag;
    }

    /** Forgets the analyses of this request, also those kept for the previews (after a setting changed). */
    private function resetAnalyses(): void
    {
        $this->analyses = [];
        AnalysisRegistry::clear();
    }

    /**
     * Several periods, PeriodGroups::SIZE at a time: the report tables of a group are released before the next one, so
     * the memory stays that of one group however many periods there are. The periods come from Matomo's small referrer
     * type report of the whole range (one table per period, with the period in its metadata).
     *
     * @return array<string, array{metadata: array<string, mixed>, data: CampaignData}>
     */
    private static function readInGroups(CampaignReader $reader, int $idSite, string $period, string $date, string $segment, bool $scoreOnly): array
    {
        $starts = [];
        $types = Request::processRequest('Referrers.getReferrerType', [
            'idSite' => $idSite,
            'period' => $period,
            'date' => $date,
            'segment' => $segment,
            'filter_limit' => -1,
            'disable_generic_filters' => 1,
            'format_metrics' => 0,
            'totals' => 0,
        ], []);
        if ($types instanceof DataTable\Map) {
            foreach ($types->getDataTables() as $child) {
                $periodOfTable = $child instanceof DataTable ? $child->getMetadata('period') : null;
                if ($periodOfTable instanceof \Piwik\Period) {
                    $starts[] = $periodOfTable->getDateStart()->toString();
                }
            }
        }
        if ($starts === []) {
            return $reader->read($idSite, $period, $date, $segment, $scoreOnly);
        }

        $tables = DataTable\Manager::getInstance();
        $entries = [];
        foreach (PeriodGroups::dates($starts) as $groupDate) {
            $before = $tables->getMostRecentTableId();
            $entries += $reader->read($idSite, $period, $groupDate, $segment, $scoreOnly);
            $tables->deleteAll($before);
        }
        return $entries;
    }

    /** For array_filter: a value that is not the empty string ("0" stays). */
    private static function notEmpty(string $item): bool
    {
        return $item !== '';
    }
}
