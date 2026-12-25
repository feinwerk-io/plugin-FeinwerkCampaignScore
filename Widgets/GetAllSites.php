<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Widgets;

use Piwik\Access;
use Piwik\API\Request;
use Piwik\ArchiveProcessor\Rules;
use Piwik\Cache;
use Piwik\Common;
use Piwik\DataTable;
use Piwik\Http\BadRequestException;
use Piwik\NumberFormatter;
use Piwik\Piwik;
use Piwik\Plugins\FeinwerkCampaignScore\API;
use Piwik\Plugins\FeinwerkCampaignScore\Categories\CampaignScoreSubcategory;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Finding;
use Piwik\Plugins\FeinwerkCampaignScore\Data\AllSites;
use Piwik\Plugins\FeinwerkCampaignScore\Data\CampaignReader;
use Piwik\Plugins\FeinwerkCampaignScore\Data\PreviousPeriod;
use Piwik\Plugins\FeinwerkCampaignScore\Feedback\FeedbackBar;
use Piwik\Plugins\FeinwerkCampaignScore\Ui\ScoreCard;
use Piwik\Plugins\FeinwerkCampaignScore\Ui\ScoreWidget;
use Piwik\Url;
use Piwik\Widget\Widget;
use Piwik\Widget\WidgetConfig;

/**
 * The score of every website the user can view, for the selected period (at the end of Acquisition > Campaign Score
 * and as a dashboard widget). Only shown to users with access to more than one website.
 */
class GetAllSites extends Widget
{
    public static function configure(WidgetConfig $config)
    {
        $config->setCategoryId('Referrers_Referrers');
        $config->setSubcategoryId(CampaignScoreSubcategory::ID);
        $config->setName('FeinwerkCampaignScore_AllSites');
        // report widgets get 100 + the report order: after the findings (103)
        $config->setOrder(200);
        $config->setIsWide();
        try {
            $config->setIsEnabled(count(Access::getInstance()->getSitesIdWithAtLeastViewAccess()) > 1);
        } catch (\Throwable $e) {
            $config->setIsEnabled(false);
        }
    }

    public function render()
    {
        $period = Common::getRequestVar('period', 'day', 'string');
        $date = Common::getRequestVar('date', 'yesterday', 'string');
        $segment = (string) Request::getRawSegmentFromRequest();
        $formatter = NumberFormatter::getInstance();

        $problem = AllSites::periodProblem($period, $date);
        if ($problem !== null) {
            // a date range would be computed for every website; several periods do not fit one table
            return $this->renderTemplate('_allSites', ['error' => Piwik::translate(
                $problem === AllSites::RANGE ? 'FeinwerkCampaignScore_ErrorRangeAllSites' : 'FeinwerkCampaignScore_ErrorSinglePeriod'
            )]);
        }

        // an embedded widget (Widgetize, disableLink=1) links nowhere into Matomo, also after a click that loads its table
        $embedded = FeedbackBar::isEmbedded(Piwik::getModule(), Common::getRequestVar('disableLink', 0, 'int'));
        $idSites = array_map('intval', Access::getInstance()->getSitesIdWithAtLeastViewAccess());
        $count = count($idSites);
        // many websites: only on a click (not with every page view); an embedded widget has no session for the click
        if ($count > AllSites::LOAD_WITH_PAGE_UP_TO && Common::getRequestVar('fwcs_load', 0, 'int') !== 1 && Piwik::getModule() !== 'Widgetize') {
            $query = [
                'module' => 'FeinwerkCampaignScore',
                'action' => 'getAllSites',
                'idSite' => Common::getRequestVar('idSite', 0, 'int'),
                'period' => $period,
                'date' => $date,
                'fwcs_load' => 1,
            ] + ($embedded ? ['disableLink' => 1] : []);
            return $this->renderTemplate('_allSites', [
                // the raw segment is already URL-encoded as Matomo expects it in a query string: appended as it is
                'loadUrl' => 'index.php?' . Url::getQueryStringFromParameters($query) . ($segment !== '' ? '&segment=' . $segment : ''),
                'loadHint' => self::loadHint($count, [Piwik::class, 'translate'], [$formatter, 'formatNumber']),
                'loadLabel' => Piwik::translate('FeinwerkCampaignScore_AllSitesLoad'),
                'loadClass' => self::loadButtonClass(Common::getRequestVar('widget', 0, 'int') === 1),
            ]);
        }

        $sites = [];
        $error = null;
        $limited = null;
        $currentSite = Common::getRequestVar('idSite', 0, 'int');
        // the trend per website reads every website twice: at once where that is little, else on request (javascripts/allsites.js)
        $asked = Common::getRequestVar('fwcs_compare', 0, 'int') === 1;
        $compare = $asked;
        $hasScore = false;
        try {
            $compare = $asked || (self::mayCompareAtOnce($count, $segment, Rules::isBrowserTriggerEnabled()) && AllSites::comparesAtOnce(self::namesBefore($idSites, $period, $date)));
            $read = static function (bool $compare) use ($period, $date, $segment) {
                return Request::processRequest('FeinwerkCampaignScore.getScoresForAllSites', [
                    'period' => $period,
                    'date' => $date,
                    'segment' => $segment,
                    'withPreviousPeriod' => $compare ? 1 : 0,
                ], []);
            };
            try {
                $table = $read($compare);
            } catch (\Throwable $e) {
                if ($asked || !$compare) {
                    throw $e;
                }
                // nobody asked to compare: a previous period that cannot be read leaves the table with the link
                $compare = false;
                $table = $read(false);
            }
            if ($table instanceof DataTable && $table->getMetadata('fwcs_sites_total') > $table->getMetadata('fwcs_sites_shown')) {
                $limited = Piwik::translate(
                    $table->getMetadata('fwcs_sites_by_visits') ? 'FeinwerkCampaignScore_SitesLimited' : 'FeinwerkCampaignScore_SitesLimitedById',
                    [$formatter->formatNumber((int) $table->getMetadata('fwcs_sites_shown'))]
                );
            }
            foreach ($table instanceof DataTable ? $table->getRows() : [] as $row) {
                $score = $row->getColumn('score');
                $hasScore = $hasScore || $score !== false;
                $change = self::scoreChange($row->getColumns());
                $idSite = (int) $row->getMetadata('idsite');
                $url = $embedded ? '' : ScoreWidget::reportUrl($idSite, $period, $date, $segment);
                $cause = self::cause($change, $row->getColumn('new_findings_points'));
                $sites[] = [
                    'name' => (string) $row->getColumn('label'),
                    'url' => $url,
                    // a lower score leads to its cause: the new findings, or all of them, the most expensive ones first
                    'changeUrl' => $cause === null || $url === '' ? '' : $url . ($cause !== '' ? '&findingType=' . $cause : ''),
                    'changeType' => (string) $cause,
                    'isCurrent' => $idSite === $currentSite,
                    'score' => $score === false ? '' : $formatter->formatPercent((int) round((float) $score), 0),
                    'level' => $score === false ? '' : ScoreCard::level((float) $score),
                    'visits' => $formatter->formatNumber((int) $row->getColumn('campaign_visits')),
                    'campaignVisits' => (int) $row->getColumn('campaign_visits'),
                    'uncleanVisits' => (int) $row->getColumn('unclean_visits'),
                    // unknown where no visit could be checked
                    'unclean' => $score === false ? '' : $formatter->formatNumber((int) $row->getColumn('unclean_visits')),
                    'allClean' => self::allClean($row->getColumns()),
                    // what a click on a heading sorts by (javascripts/allsites.js), '' last
                    'scoreValue' => $score === false ? '' : (float) $score,
                    'changeValue' => $change ?? '',
                    'findings' => $formatter->formatNumber((int) $row->getColumn('findings')),
                    'findingsCount' => (int) $row->getColumn('findings'),
                    'change' => $change === null ? '' : self::change((float) $change, [$formatter, 'formatNumber']),
                    'changeText' => $change === null ? '' : self::changeText($change, [Piwik::class, 'translate'], [$formatter, 'formatNumber']),
                    'changeDirection' => $change === null ? '' : ($change > 0 ? 'up' : ($change < 0 ? 'down' : 'same')),
                ];
            }
        } catch (BadRequestException | \InvalidArgumentException $e) {
            $error = Piwik::translate('FeinwerkCampaignScore_ErrorSinglePeriod');
        } catch (\Exception $e) {
            $error = Piwik::translate('FeinwerkCampaignScore_ErrorLoading');
        }

        $compareUrl = null;
        if (!$compare && $hasScore && $error === null) {
            $query = [
                'module' => 'FeinwerkCampaignScore',
                'action' => 'getAllSites',
                'idSite' => Common::getRequestVar('idSite', 0, 'int'),
                'period' => $period,
                'date' => $date,
                'fwcs_load' => 1,
                'fwcs_compare' => 1,
            ] + ($embedded ? ['disableLink' => 1] : []);
            $compareUrl = 'index.php?' . Url::getQueryStringFromParameters($query) . ($segment !== '' ? '&segment=' . $segment : '');
        }

        // compared: with which period, or that there is nothing to compare (then no column without a number in it)
        $comparedNote = null;
        if ($compare && $hasScore && $error === null) {
            $compare = self::hasChange($sites);
            // nobody asked: a comparison without a result goes without saying
            $comparedNote = $compare ? self::comparedWith($period, $date, [ScoreWidget::class, 'periodDate'], [Piwik::class, 'translate'])
                : ($asked ? Piwik::translate('FeinwerkCampaignScore_AllSitesNothingToCompare') : null);
        }

        // the websites that need work first, as the API sorts them; those without campaign visits folded into one line
        [$sites, $emptySites] = self::splitByVisits($sites);

        return $this->renderTemplate('_allSites', [
            'sites' => $sites,
            'emptySites' => $emptySites,
            'emptyId' => 'fwcs-allsites-empty-' . bin2hex(random_bytes(4)),
            'showEmpty' => count($emptySites) === 1
                ? Piwik::translate('FeinwerkCampaignScore_AllSitesShowEmptyOne')
                : Piwik::translate('FeinwerkCampaignScore_AllSitesShowEmpty', [$formatter->formatNumber(count($emptySites))]),
            'hideEmpty' => Piwik::translate('FeinwerkCampaignScore_AllSitesHideEmpty'),
            'error' => $error,
            'limited' => $limited,
            'compare' => $compare,
            'compareUrl' => $compareUrl,
            'comparedNote' => $comparedNote,
            'isSorted' => self::isSorted($sites),
            'isSortable' => count($sites) > 1,
            'isChoosable' => count($sites) >= self::CHOICE_FROM,
        ]);
    }

    /** from how many websites on a narrow box offers a choice of the order above its list: fewer are read at a glance */
    private const CHOICE_FROM = 4;

    /**
     * Whether the table may show the change to the previous period with every page view, without the click: with few websites,
     * and only where the reports of that period are there already. Matomo would first have to create them for a segment, or
     * where it archives reports when they are viewed.
     */
    public static function mayCompareAtOnce(int $websites, string $segment, bool $archivesOnView): bool
    {
        return $websites <= AllSites::LOAD_WITH_PAGE_UP_TO && $segment === '' && !$archivesOnView;
    }

    /**
     * How many campaign names the websites had together in the previous period, from Matomo's small report without keywords;
     * kept as long as the table. Null without such a period or where it cannot be read.
     *
     * @param list<int> $idSites
     */
    private static function namesBefore(array $idSites, string $period, string $date): ?int
    {
        try {
            $previous = PreviousPeriod::of($period, $date, 'UTC');
            if ($previous === null || $idSites === []) {
                return null;
            }
            $cache = Cache::getLazyCache();
            $key = AllSites::cacheKey(Piwik::getCurrentUserLogin(), $idSites, $previous['period'], $previous['date'], '', gmdate('Y-m-d'), 'names');
            $names = $cache->fetch($key);
            if (!is_int($names)) {
                $names = array_sum(CampaignReader::create()->campaignNames($idSites, $previous['period'], $previous['date'], ''));
                $cache->save($key, $names, AllSites::CACHE_SECONDS);
            }

            return $names;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Whether any website has a score in both periods, so its change can be shown.
     *
     * @param list<array<string, mixed>> $sites with change, '' without one
     */
    public static function hasChange(array $sites): bool
    {
        return implode('', array_column($sites, 'change')) !== '';
    }

    /**
     * "Compared with October 2026": the previous period by its day, its week's first day, its month or year; null where
     * Matomo cannot name it.
     *
     * @param callable(string, string): ?string $nameOf the date that names a period (ScoreWidget::periodDate())
     * @param callable(string, array<int, string>): string $translate
     */
    public static function comparedWith(string $period, string $date, callable $nameOf, callable $translate): ?string
    {
        // the websites can have different timezones: UTC, as in FeinwerkCampaignScore.getScoresForAllSites
        $previous = PreviousPeriod::of($period, $date, 'UTC');
        $name = $previous !== null ? $nameOf($period, $previous['date']) : null;
        $keys = ['day' => 'AllSitesComparedWithDay', 'week' => 'AllSitesComparedWithWeek', 'year' => 'AllSitesComparedWithYear'];

        return $name !== null ? $translate('FeinwerkCampaignScore_' . ($keys[$period] ?? 'AllSitesComparedWith'), [$name]) : null;
    }

    /**
     * The websites with campaign visits, and those without, for one line that opens them (else 3 scores can stand among
     * 100 rows). Without any campaign visits all are folded below "No campaign visits" (instead of 100 rows of zeros).
     * Pure.
     *
     * @param list<array<string, mixed>> $sites with campaignVisits
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    public static function splitByVisits(array $sites): array
    {
        $with = [];
        $without = [];
        foreach ($sites as $site) {
            if ((int) ($site['campaignVisits'] ?? 0) > 0) {
                $with[] = $site;
            } else {
                $without[] = $site;
            }
        }
        return [$with, $without];
    }

    /**
     * Whether the table marks the column its order follows: several websites, one of them with visits to correct. Pure.
     *
     * @param list<array<string, mixed>> $sites with uncleanVisits
     */
    public static function isSorted(array $sites): bool
    {
        return count($sites) > 1 && array_sum(array_column($sites, 'uncleanVisits')) > 0;
    }

    /**
     * Whether every campaign visit of a website was checked and has clean values only. Pure.
     *
     * @param array<string, mixed> $columns a row of getScoresForAllSites
     */
    public static function allClean(array $columns): bool
    {
        $visits = (int) ($columns['campaign_visits'] ?? 0);

        return $visits > 0 && (int) ($columns['checked_visits'] ?? 0) === $visits && (int) ($columns['unclean_visits'] ?? 0) === 0;
    }

    /**
     * The look of "Show scores": filled on the dashboard, where it is the widget's only action; on the report page the
     * quiet outlined button of the score card, so the card's offer stays the action that raises the score. Matomo loads
     * dashboard widgets with widget=1, the widgets of a report page without it.
     *
     * @param bool $onDashboard the request comes from a dashboard (widget=1)
     * @return string the button's classes: 'btn fwcs-primary' or 'fwcs-row-btn'
     */
    public static function loadButtonClass(bool $onDashboard): string
    {
        return $onDashboard ? 'btn fwcs-primary' : 'fwcs-row-btn';
    }

    /**
     * How many websites the click reads: with more than the API reads, how many of how many.
     *
     * @param callable(string, array<int, string>): string $translate
     * @param callable(int|float): string $formatNumber
     */
    public static function loadHint(int $websites, callable $translate, callable $formatNumber): string
    {
        return $websites > API::MAX_SITES
            ? $translate('FeinwerkCampaignScore_AllSitesLoadHintLimited', [$formatNumber(API::MAX_SITES), $formatNumber($websites)])
            : $translate('FeinwerkCampaignScore_AllSitesLoadHint', [$formatNumber($websites)]);
    }

    /**
     * The change in whole points as the score card shows it: the difference of the rounded scores (not
     * "+70" here and "+71 points" on the card for 28.1 to 98.5); null without both scores. The API keeps its decimal.
     *
     * @param array<string, mixed> $columns a row of getScoresForAllSites
     */
    public static function scoreChange(array $columns): ?int
    {
        if (!isset($columns['score'], $columns['previous_score'])) {
            return null;
        }
        return (int) round((float) $columns['score']) - (int) round((float) $columns['previous_score']);
    }

    /**
     * What a lower score leads to, as the value of findingType: the new findings where they make up at least half of the
     * fall, else '' for all findings (those from before got worse, and the new ones would hide them). Null: no lower score.
     *
     * @param mixed $newFindingsPoints the column new_findings_points of getScoresForAllSites, false without one
     */
    public static function cause(?int $change, $newFindingsPoints): ?string
    {
        if ($change === null || $change >= 0) {
            return null;
        }

        return ScoreCard::isCausedByNew($change, (float) $newFindingsPoints) ? Finding::FILTER_NEW : '';
    }

    /** A change of the score in points: "+3", "-2" or "±0", rounded to whole points like the scores. */
    public static function change(float $points, callable $formatNumber): string
    {
        $rounded = (int) round($points);

        return ($rounded > 0 ? '+' : ($rounded < 0 ? '-' : '±')) . $formatNumber(abs($rounded));
    }

    /** The change in words, for the name of its link and the title of an unchanged score: "-11 points", "+1 point" or "unchanged". */
    public static function changeText(int $points, callable $translate, callable $formatNumber): string
    {
        return $points === 0
            ? $translate('FeinwerkCampaignScore_AllSitesUnchanged')
            : $translate(abs($points) === 1 ? 'FeinwerkCampaignScore_AllSitesChangeLineOne' : 'FeinwerkCampaignScore_AllSitesChangeLine', [self::change((float) $points, $formatNumber)]);
    }
}
