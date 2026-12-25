<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Ui;

use Piwik\API\Request;
use Piwik\Common;
use Piwik\DataTable;
use Piwik\Date;
use Piwik\NumberFormatter;
use Piwik\Period;
use Piwik\Piwik;
use Piwik\Plugin\Manager as PluginManager;
use Piwik\Plugins\FeinwerkCampaignScore\Categories\CampaignScoreSubcategory;
use Piwik\Plugins\FeinwerkCampaignScore\ConnectorInstaller\ConnectorInstaller;
use Piwik\Plugins\FeinwerkCampaignScore\Data\CampaignReader;
use Piwik\Plugins\FeinwerkCampaignScore\Data\AnalysisRegistry;
use Piwik\Plugins\FeinwerkCampaignScore\Data\ConventionFactory;
use Piwik\Plugins\FeinwerkCampaignScore\Data\IdPatternState;
use Piwik\Plugins\FeinwerkCampaignScore\Data\PeriodGroups;
use Piwik\Plugins\FeinwerkCampaignScore\Data\PreviousPeriod;
use Piwik\Plugins\FeinwerkCampaignScore\Feedback\FeedbackBar;
use Piwik\Plugins\FeinwerkCampaignScore\MeasurableSettings;
use Piwik\Plugins\FeinwerkCampaignScore\Promo\CampaignsAccount;
use Piwik\Plugins\FeinwerkCampaignScore\Promo\GuideBanner;
use Piwik\Plugins\FeinwerkCampaignScore\Promo\PremiumPromo;
use Piwik\Plugins\FeinwerkCampaignScore\Promo\PromoCard;
use Piwik\Plugins\FeinwerkCampaignScore\Promo\PromoLine;
use Piwik\Site;
use Piwik\Url;
use Piwik\View;

/**
 * Renders templates/_scoreCard.twig for the current website, period and segment: on the report page the score with its
 * downloads (the findings table follows), and where promotions show the guide to Feinwerk Campaigns beside it
 * (templates/_scoreSplit.twig); in the dashboard widget the score, the three largest problems, a link to the report, the
 * card for Feinwerk Campaigns (Promo/PromoCard.php) and the feedback line (no tip line in the widget).
 */
final class ScoreWidget
{
    /** cuts the percentage out of the translated target line (a private-use character, never in a translation) */
    private const SCORE_MARK = "\u{E000}";

    public const TOP_PROBLEMS = 3;
    /** periods in the sparkline, the selected one included */
    public const SPARK_PERIODS = 8;

    /** Matomo's Campaign URL Builder (Acquisition), the next step where no period around the date has campaign visits */
    public const URL_BUILDER = 'Referrers_URLCampaignBuilder';

    public static function render(bool $asDashboardWidget): string
    {
        $idSite = Common::getRequestVar('idSite', 0, 'int');
        $period = Common::getRequestVar('period', 'day', 'string');
        $date = Common::getRequestVar('date', 'yesterday', 'string');
        $params = ['idSite' => $idSite, 'period' => $period, 'date' => $date, 'segment' => (string) Request::getRawSegmentFromRequest()];

        $score = self::lastTable(Request::processRequest('FeinwerkCampaignScore.getScore', $params + ['withArrival' => 0], []));
        $scoreRow = $score ? $score->getFirstRow() : false;

        // the widget lists the top findings, but whether all that costs points stopped arriving takes all of them; the
        // report page also sums their points per field. Both read the analysis the API keeps for the request, most points
        // first
        $all = [];
        $table = self::lastTable(Request::processRequest(
            'FeinwerkCampaignScore.getFindings',
            $params + ['filter_limit' => -1],
            []
        ));
        foreach ($table ? $table->getRows() : [] as $row) {
            $all[] = $row->getColumns() + (array) $row->getMetadata();
        }
        $findings = $asDashboardWidget ? array_slice($all, 0, self::TOP_PROBLEMS) : $all;

        $listed = $asDashboardWidget ? ScoreCard::topFindings($findings) : $findings;

        $formatter = NumberFormatter::getInstance();
        $embedded = FeedbackBar::isEmbedded(Piwik::getModule(), Common::getRequestVar('disableLink', 0, 'int'));
        $card = ScoreCard::variables(
            $scoreRow ? $scoreRow->getColumns() + (array) $scoreRow->getMetadata() : [],
            $listed,
            PluginManager::getInstance()->isPluginActivated(CampaignReader::MCR),
            static function (string $key, ...$args): string {
                return Piwik::translate($key, $args);
            },
            static function ($number) use ($formatter): string {
                return (string) $formatter->formatNumber($number);
            },
            static function ($percent) use ($formatter): string {
                return (string) $formatter->formatPercent($percent, 0);
            },
            static function ($number) use ($formatter): string {
                // one decimal where there is one: "+100 points", not "+100.0"
                return (string) $formatter->formatNumber($number, 1, 0);
            },
            $asDashboardWidget ? self::TOP_PROBLEMS : 0
        );
        // the link to the report under the widget's list says how many findings stand there
        $card['showAll'] = $asDashboardWidget ? ScoreCard::showAll(count($all), static function (string $key, ...$args): string {
            return Piwik::translate($key, $args);
        }, static function ($number) use ($formatter): string {
            return (string) $formatter->formatNumber($number);
        }) : '';
        // teams that name campaigns by ID and the values marked as correct: one decision
        // for the card on the report page and the dashboard widget (Ui/IdPatternUi)
        $idUi = self::idPatternUi($asDashboardWidget, $embedded, $idSite, $findings, $all, $formatter,
            ['period' => $period, 'date' => $date, 'segment' => $params['segment']]);
        // where the widget offers a way for IDs, its top findings read "Number only (...)" and the line under them carries
        // the offer; its button names the score the click reaches, so the points of the top findings above the list go
        // (one figure for the gain, as in the card on the report page)
        $offer = $asDashboardWidget ? IdPatternUi::idOffer([$idUi['kind']]) : '';
        $card = IdPatternUi::withOffer($card, $listed, $offer);
        // the note on Marketing Campaigns Reporting (one sentence with the checked field in the card on the report page,
        // after the findings in the dashboard widget) as escaped HTML: the plugin's name leads to where the current user
        // can get it; an embedded widget has no one who could act on it
        if ($card['fieldsHint'] !== null) {
            $card['fieldsHint'] = $embedded ? null : McrHint::noteHtml($card['fieldsHint'], self::mcrLink());
        }
        // nothing to download without campaign visits
        $downloads = $asDashboardWidget || empty($card['hasData'])
            ? []
            : self::downloads($idSite, $period, $date, $params['segment'], Piwik::isUserHasSomeAdminAccess(), [Piwik::class, 'translate']);
        // the report page with promotions: the guide to Feinwerk Campaigns beside the score card, then the paid plugins
        $guide = null;
        if (!$asDashboardWidget) {
            // where the card answers "Your 3 campaign names are IDs", the guide does not say that the missing points come
            // from values against the convention: its sentence without the gap
            $score = $scoreRow && !empty($card['hasData']) && is_numeric($scoreRow->getColumn('score')) && $idUi['kind'] !== 'answer'
                ? (float) $scoreRow->getColumn('score')
                : null;
            $guide = GuideBanner::variables(PromoLine::shownToCurrentUser(), $embedded, $score,
                $downloads[1]['url'] ?? null, PromoLine::language(), [Piwik::class, 'translate'],
                PromoLine::shownToCurrentUser() && PromoLine::demo(), CampaignsAccount::isConnected());
        }

        $view = new View($guide !== null ? '@FeinwerkCampaignScore/_scoreSplit' : '@FeinwerkCampaignScore/_scoreCard');
        $view->card = $card;
        $view->guide = $guide;
        $view->premium = $guide !== null ? PremiumPromo::plugins() : [];
        $view->askSuperUser = $view->premium !== [] ? PremiumPromo::askSuperUser() : '';
        $view->premiumDays = $guide !== null && $guide['demo'] ? 0 : GuideBanner::ITEM_DAYS;
        $view->premiumDemo = $guide !== null && $guide['demo'];
        $view->premiumLabel = Piwik::translate('FeinwerkCampaignScore_GuideLabel');
        $view->premiumCta = Piwik::translate('FeinwerkCampaignScore_GuideCta');
        $view->premiumDismiss = Piwik::translate('FeinwerkCampaignScore_GuideDismiss');
        $view->asDashboardWidget = $asDashboardWidget;
        $history = self::history($idSite, $period, $date, $params['segment']);
        $view->sparkline = $history !== null ? ScoreCard::sparkline($history['scores']) : null;
        // the line's name with its values for screen readers
        $scored = $history !== null ? array_values(array_filter($history['scores'], static function ($score): bool {
            return $score !== null;
        })) : [];
        $view->sparklineLabel = count($scored) > 1 ? Piwik::translate('FeinwerkCampaignScore_SparklineRange', [
            $formatter->formatPercent((int) round($scored[0]), 0),
            $formatter->formatPercent((int) round($scored[count($scored) - 1]), 0),
        ]) : null;
        $view->sparklineWidth = ScoreCard::SPARK_WIDTH;
        $view->sparklineHeight = ScoreCard::SPARK_HEIGHT;
        // an embedded widget (Widgetize, disableLink=1) links nowhere into Matomo
        $view->reportUrl = $embedded ? '' : self::reportUrl($idSite, $period, $date, $params['segment']);
        // what caused the change of the score, with links to these findings: on this page (javascripts/findings.js), else on the
        // report page, whose address carries the filter to the findings table
        $cause = ScoreCard::changeCause($card, $all, static function (string $key, ...$args): string {
            return Piwik::translate($key, $args);
        }, static function ($number) use ($formatter): string {
            return (string) $formatter->formatNumber($number);
        });
        foreach ($cause['parts'] ?? [] as $i => $part) {
            $cause['parts'][$i]['url'] = $view->reportUrl === '' || $part['type'] === null ? ''
                : $view->reportUrl . ($part['type'] !== '' ? '&findingType=' . $part['type'] : '');
        }
        // the lines that open below it with the names of what is fixed or gone
        $view->namesId = 'fwcs-names-' . bin2hex(random_bytes(4));
        // teams that name campaigns by ID and the values marked as correct: computed before the guide
        $view->idHint = $idUi['hint'];
        $view->idQuestion = $idUi['card'];
        // the next step on the report page where the card has nothing else to offer and no field bars (without Marketing
        // Campaigns Reporting): what the largest findings bring, and a button to them
        $view->nextStep = !$asDashboardWidget && !$embedded && $idUi['kind'] === null && !empty($card['hasData'])
            && empty($card['lostPoints'])
            // ScoreCard's texts take their values one by one (as for variables()), Piwik::translate() takes an array
            ? ScoreCard::nextStep($findings, static function (string $key, ...$args): string {
                return Piwik::translate($key, $args);
            }, static function ($number) use ($formatter): string {
                return (string) $formatter->formatNumber($number);
            }, static function ($number) use ($formatter): string {
                return (string) $formatter->formatNumber($number, 1, 0);
            })
            : null;
        // where all that costs points stopped arriving: that sentence instead, also above the field bars and under the
        // line that only offers the way back (the ID pattern in force, the values marked as correct). In the dashboard
        // widget, also embedded, always above its top findings (an offer for IDs stands under them) and without the
        // second sentence
        $view->stoppedNote = ($asDashboardWidget || (!$embedded && in_array($idUi['kind'], [null, 'trace', 'accepted'], true))) && !empty($card['hasData'])
            ? ScoreCard::stoppedNote($all, (float) $scoreRow->getColumn('score'), static function (string $key, ...$args): string {
                return Piwik::translate($key, $args);
            }, static function ($number) use ($formatter): string {
                return (string) $formatter->formatNumber($number);
            }, $asDashboardWidget)
            : null;
        // that sentence speaks of all of them: not once more in the line under the score
        foreach ($view->stoppedNote !== null ? array_keys($cause['parts'] ?? []) : [] as $i) {
            $cause['parts'][$i]['state'] = '';
        }
        $view->cause = $cause;
        // the rows the next step counts, tinted after the jump
        $view->nextStepRows = count(ScoreCard::nextFindings($findings));
        // its sentence describes its button for screen readers, as on the lines for IDs
        $view->nextStepId = $view->nextStep !== null ? IdPatternUi::lineId() : '';
        // no campaign visits: one click to a score. The latest of the periods before that has a score, else the month or
        // the year of the same date, each only when it has campaign visits; where neither has any, the latest period up
        // to today with a score, else this or last year with campaign visits, and only then a campaign link (Matomo's
        // Campaign URL Builder)
        $view->longerPeriodUrl = '';
        $view->longerPeriodLabel = '';
        // the period and date the link leads to (not for the URL builder): in a dashboard widget the link changes the
        // dashboard's period instead of leaving for the report page (javascripts/findings.js)
        $view->longerPeriodTarget = null;
        // the target's score where it is known ("November 2026: 67 %"), the percentage in its level's colour
        $view->longerPeriodScore = null;
        // under a segment that is the reason for the empty period: the sentence that says so, in place of the card's
        $view->segmentNoData = '';
        $emptyCard = !$embedded && empty($card['hasData']) && !($scoreRow && (int) $scoreRow->getColumn('campaign_visits') > 0);
        if ($emptyCard && strpos($date, ',') === false && !preg_match('/^(last|previous)\d+$/', $date)) {
            self::chooseOffer($view, $idSite, $period, $date, $params['segment'], $history);
        } elseif ($emptyCard && $period === 'range' && $params['segment'] !== '') {
            // a date range has none of the offers above (they look for one period), but under a segment the segment can
            // be the reason as for one period: the same range for all visits
            self::segmentReason($view, $idSite, 'range', $date, $date);
        }
        $view->emailReport = !$asDashboardWidget && !$embedded && !empty($card['hasData']) ? self::emailReport($idSite) : null;
        $view->downloads = $downloads;
        $view->feedback = $asDashboardWidget && !$embedded ? FeedbackBar::forPage(FeedbackBar::TOPIC_WIDGET, $idSite) : '';
        // the card for Feinwerk Campaigns in the dashboard widget (the shared design for dashboard widgets)
        $view->promoCard = $asDashboardWidget
            ? PromoCard::variables(PromoLine::shownToCurrentUser(), $embedded, PromoLine::language(), [Piwik::class, 'translate'],
                PromoLine::shownToCurrentUser() && PromoLine::demo(), CampaignsAccount::isConnected())
            : null;

        return $view->render();
    }

    /**
     * What the score card (report page) and the dashboard widget show for teams that name campaigns by ID: the answer,
     * the names to mark as correct (also in the widget, the names from all findings), the trace of the website's ID
     * pattern, or the values marked as correct with Take back (Ui/IdPatternUi::cardKind(), widgetKind(), cardLine()).
     * Only for admins, never embedded; the settings and the preview (from the analysis of this request) only where it
     * may show. Nothing on any error.
     *
     * @param list<array<string, mixed>> $findings the findings the card shows (all on the report page, the top ones in
     *                                            the widget)
     * @param list<array<string, mixed>> $all all findings of the period
     * @param array{period: string, date: string, segment: string} $pageQuery
     * @return array{kind: string|null, card: string, hint: string} hint: the widget's line under its top findings
     */
    private static function idPatternUi(bool $asDashboardWidget, bool $embedded, int $idSite, array $findings, array $all, NumberFormatter $formatter, array $pageQuery): array
    {
        $none = ['kind' => null, 'card' => '', 'hint' => ''];
        if ($embedded || $idSite <= 0) {
            return $none;
        }
        try {
            if (!Piwik::isUserHasAdminAccess($idSite)) {
                return $none;
            }
            $rules = ConventionFactory::rulesForSite($idSite);
            $translate = [Piwik::class, 'translate'];
            $percent = static function ($value) use ($formatter): string {
                return (string) $formatter->formatPercent((int) round((float) $value), 0);
            };
            $key = AnalysisRegistry::key($idSite, $pageQuery['period'], $pageQuery['date'], $pageQuery['segment']);
            $read = static function () use ($idSite, $pageQuery): ?array {
                return IdPatternState::read($idSite, $pageQuery['period'], $pageQuery['date'], $pageQuery['segment']);
            };
            $noPattern = IdPatternUi::noPattern($rules);
            $pattern = trim((string) ($rules['name_pattern']['value'] ?? ''));
            // the preview only where it may show: in the widget a number among its findings, on the report page where
            // numbers cause most of the missing points
            $inCard = !$asDashboardWidget && IdPatternUi::inCard(IdPatternUi::gainByType($findings));
            $scores = $noPattern && IdPatternUi::hasNumbers($findings) && ($asDashboardWidget || $inCard)
                ? IdPatternState::preview($key, $read)
                : null;

            $acceptedValues = array_values(array_map('strval', (array) ($rules['accepted_values'] ?? [])));
            $acceptRoom = MeasurableSettings::MAX_ACCEPTED - count($acceptedValues);
            $ownIdPattern = ($rules['name_pattern']['source'] ?? '') === 'website' && IdPatternUi::isIdPattern($pattern);
            // under a readable pattern "mark all" as above the findings
            $readable = IdPatternUi::readablePattern($pattern);

            if ($asDashboardWidget) {
                // a mixed website: the names of digits only from all findings (the widget shows its top ones), only where
                // the ID pattern would lower the score
                $idNames = [];
                $acceptScores = null;
                if (($scores !== null && !IdPatternUi::previewHelps($scores)) || ($readable && IdPatternUi::hasNumbers($findings))) {
                    $idNames = IdPatternUi::idNames($all);
                    if (IdPatternUi::markAllFits($idNames, $acceptRoom)) {
                        $acceptScores = IdPatternState::markAll($idSite, $key, $read, $idNames);
                    }
                }
                // after its own click the way back, as in the card
                $state = ['noPattern' => $noPattern, 'hasNumbers' => IdPatternUi::hasNumbers($findings), 'scores' => $scores,
                    'idNames' => $idNames, 'acceptRoom' => $acceptRoom, 'acceptScores' => $acceptScores,
                    'ownIdPattern' => $ownIdPattern, 'readablePattern' => $readable, 'pattern' => $pattern, 'accepted' => count($acceptedValues),
                    'acceptedIds' => IdPatternUi::allIds($acceptedValues), 'acceptedValues' => $acceptedValues];
                $kind = IdPatternUi::widgetKind($state);

                return ['kind' => $kind, 'card' => '', 'hint' => IdPatternUi::cardLine($kind, $state, 'hint', $translate, $percent, $pageQuery)];
            }

            $idNames = IdPatternUi::idNames($findings);
            $acceptScores = null;
            if ((($noPattern && $scores !== null && !IdPatternUi::previewHelps($scores)) || $readable) && $inCard
                && IdPatternUi::markAllFits($idNames, $acceptRoom)
            ) {
                // marking them all as correct, from the text that would be saved
                $acceptScores = IdPatternState::markAll($idSite, $key, $read, $idNames);
            }
            $state = [
                'pattern' => $pattern,
                'ownIdPattern' => $ownIdPattern,
                'readablePattern' => $readable,
                'noPattern' => $noPattern,
                'inCard' => $inCard,
                'scores' => $scores,
                'idNames' => $idNames,
                'acceptRoom' => $acceptRoom,
                'acceptScores' => $acceptScores,
                // after "mark all": the values marked as correct with Take back, where they are all IDs
                'accepted' => count($acceptedValues),
                'acceptedIds' => IdPatternUi::allIds($acceptedValues),
                'acceptedValues' => $acceptedValues,
            ];
            $kind = IdPatternUi::cardKind($state);
            if ($kind !== null) {
                return ['kind' => $kind, 'card' => IdPatternUi::cardLine($kind, $state, 'card', $translate, $percent, $pageQuery), 'hint' => ''];
            }
        } catch (\Throwable $e) {
            // nothing rather than a broken card
        }

        return $none;
    }

    /**
     * The scores of the selected period and the SPARK_PERIODS - 1 before it, oldest first, with the start date of each
     * period (YYYY-MM-DD), for a day, week, month or year (one request for all of them). Null for a date range, several
     * periods or on any error.
     *
     * @return array{scores: list<float|null>, dates: list<string>}|null
     */
    private static function history(int $idSite, string $period, string $date, string $segment): ?array
    {
        try {
            if (!in_array($period, ['day', 'week', 'month', 'year'], true) || strpos($date, ',') !== false
                || preg_match('/^(last|previous)\d+$/', $date)
            ) {
                return null;
            }
            $end = PreviousPeriod::date($date, (string) Site::getTimezoneFor($idSite));
            $start = $end->subPeriod(self::SPARK_PERIODS - 1, $period);
            $table = Request::processRequest('FeinwerkCampaignScore.getScore', [
                'idSite' => $idSite,
                'period' => $period,
                'date' => $start->toString() . ',' . $end->toString(),
                'segment' => $segment,
            ], []);
            if (!$table instanceof DataTable\Map) {
                return null;
            }
            $scores = [];
            $dates = [];
            foreach ($table->getDataTables() as $child) {
                $row = $child instanceof DataTable ? $child->getFirstRow() : false;
                $score = $row ? $row->getColumn('score') : false;
                $scores[] = $score === false ? null : (float) $score;
                $periodObject = $child instanceof DataTable ? $child->getMetadata('period') : null;
                $dates[] = $periodObject instanceof \Piwik\Period ? $periodObject->getDateStart()->toString() : '';
            }
            return ['scores' => $scores, 'dates' => $dates];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * The link "send by email" of the score card: to create the user's Campaign Score email report
     * (API addEmailReport), or to Matomo's page of email reports when the user has one; null for anonymous users,
     * without Matomo's email reports and on any error.
     *
     * @return array{exists: bool, manageUrl: string}|null
     */
    private static function emailReport(int $idSite): ?array
    {
        try {
            if (Piwik::isUserIsAnonymous() || !PluginManager::getInstance()->isPluginActivated('ScheduledReports')) {
                return null;
            }
            $existing = EmailReport::existing(
                (array) Request::processRequest('ScheduledReports.getReports', ['idSite' => $idSite], []),
                Piwik::getCurrentUserLogin()
            );

            return ['exists' => $existing !== null, 'manageUrl' => EmailReport::manageUrl($idSite)];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * The label of the empty card's link to one period: it names the period in the user's language ("Show November
     * 2026", "Show the week of Nov 16, 2026", "Show Nov 22, 2026", "Show the year 2026"), so the target is known before
     * the click; the general "Show the last period with campaign visits" where Matomo cannot name it.
     */
    private static function showPeriodLabel(string $period, string $date): string
    {
        $name = self::periodDate($period, $date);
        $keys = ['day' => 'ScoreShowDayOf', 'week' => 'ScoreShowWeekOf', 'month' => 'ScoreShowMonthOf', 'year' => 'ScoreShowYearOf'];

        return $name !== null && isset($keys[$period])
            ? Piwik::translate('FeinwerkCampaignScore_' . $keys[$period], [$name])
            : Piwik::translate('FeinwerkCampaignScore_ScoreShowLastPeriod');
    }

    /**
     * The date that names a period in the user's language: the day ("Nov 22, 2026"), the week's first day (Matomo's name
     * of a week is a range with a dash), the month ("November 2026"), the year; in one piece where the text wraps (no-break
     * spaces). Null where Matomo cannot build the period.
     */
    public static function periodDate(string $period, string $date): ?string
    {
        try {
            $start = Period\Factory::build($period, Date::factory($date))->getDateStart();
            switch ($period) {
                case 'day':
                case 'week':
                    return str_replace(' ', "\u{00A0}", $start->getLocalized(Date::DATE_FORMAT_SHORT, false));
                case 'month':
                    return str_replace(' ', "\u{00A0}", $start->getLocalized(Date::DATE_FORMAT_MONTH_LONG, false));
                case 'year':
                    return $start->toString('Y');
            }
        } catch (\Throwable $e) {
            // no name
        }

        return null;
    }

    /**
     * The line above the empty card's link with the target's score ("November 2026: 67 %", or the name given, "All
     * visits: 67 %"): the text before and after the percentage as the language orders them, the percentage, its level
     * for the colour (good, ok, poor, as the card's score), and an id by which the line describes the link for screen
     * readers. Null without a score.
     *
     * @return array{name: string, value: float, before: string, score: string, after: string, level: string, id: string}|null
     */
    private static function periodScore(string $period, string $date, ?float $score, string $name = ''): ?array
    {
        if ($score === null) {
            return null;
        }
        if ($name === '') {
            $name = self::periodDate($period, $date);
            if ($name === null) {
                return null;
            }
            // the name starts the line: a month written in lower case in a sentence ("novembre 2026") gets its capital
            // here; a week and a year are named as such ("Year 2026: 69 %", a bare year would read like a count)
            $kinds = ['week' => 'ScorePeriodWeekOf', 'year' => 'ScorePeriodYearOf'];
            $name = isset($kinds[$period]) ? Piwik::translate('FeinwerkCampaignScore_' . $kinds[$period], [$name]) : ScoreCard::lineStart($name);
        }

        return self::scoreLine($name, $score);
    }

    /**
     * The target line for a name and a score (see periodScore()), with the name and the score kept for a line built
     * anew from them.
     *
     * @return array{name: string, value: float, before: string, score: string, after: string, level: string, id: string}
     */
    private static function scoreLine(string $name, float $score): array
    {
        // the line as the language orders it, the percentage cut out of it, so only the percentage takes the colour
        $parts = explode(self::SCORE_MARK, Piwik::translate('FeinwerkCampaignScore_EmailLabelled', [$name, self::SCORE_MARK]), 2);

        return [
            'name' => $name,
            'value' => $score,
            'before' => $parts[0],
            'score' => (string) NumberFormatter::getInstance()->formatPercent((int) round($score), 0),
            'after' => $parts[1] ?? '',
            'level' => ScoreCard::level($score),
            'id' => IdPatternUi::lineId(),
        ];
    }

    /**
     * The empty card's one link to a report period: its address, label and target period and date, and the target's
     * score where it is known (the answer without a click, the link stays for the details), named by the period or by
     * $name.
     */
    private static function offer(View $view, int $idSite, string $period, string $date, string $segment, string $label, ?float $score = null, string $name = ''): void
    {
        $view->longerPeriodUrl = self::reportUrl($idSite, $period, $date, $segment);
        $view->longerPeriodLabel = $label;
        $view->longerPeriodTarget = ['period' => $period, 'date' => $date];
        $view->longerPeriodScore = self::periodScore($period, $date, $score, $name);
        // where the line above names the target with its score, the button says only "Show" (the line describes it for
        // screen readers); without that line the label names the target
        if ($view->longerPeriodScore !== null) {
            $view->longerPeriodLabel = Piwik::translate('FeinwerkCampaignScore_ScoreShowTarget');
        }
    }

    /**
     * The start date (Y-m-d) and the score of the latest period up to today that has a score, in the unit given; null
     * when none of the SPARK_PERIODS up to today has one. The periods up to today are not read again when the date shown
     * is in today's period: then they are $history, read above.
     *
     * @param array{scores: array<int, float|null>, dates: array<int, string>}|null $history the periods up to the date shown
     * @return array{date: string, score: float}|null
     */
    private static function latestUpToToday(int $idSite, string $period, string $segment, ?array $history, string $timezone): ?array
    {
        $later = $history !== null && $history['dates'] !== []
            && self::periodStart($period, 'today', $timezone) === $history['dates'][count($history['dates']) - 1]
            ? $history
            : self::history($idSite, $period, 'today', $segment);
        $latest = $later !== null ? ScoreCard::latestScored($later['scores']) : null;
        $start = $latest !== null ? ($later['dates'][$latest] ?? '') : '';
        $score = $latest !== null ? ($later['scores'][$latest] ?? null) : null;

        return $start !== '' && $score !== null ? ['date' => $start, 'score' => (float) $score] : null;
    }

    /** The year of the date in the website's timezone; 0 when the date cannot be read. */
    private static function yearOf(string $date, string $timezone): int
    {
        try {
            return (int) PreviousPeriod::date($date, $timezone)->toString('Y');
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** The first day of the period that contains the date, as Y-m-d; '' when Matomo cannot build it. */
    private static function periodStart(string $period, string $date, string $timezone): string
    {
        try {
            return Period\Factory::build($period, PreviousPeriod::date($date, $timezone))->getDateStart()->toString();
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * This or last year (ScoreCard::recentYears()), the first of them with campaign visits, as the first day of that
     * year; null when neither has any or on an error.
     */
    private static function recentYearWithVisits(int $idSite, string $date, string $timezone): ?string
    {
        try {
            $years = ScoreCard::recentYears(
                (int) PreviousPeriod::date('today', $timezone)->toString('Y'),
                (int) PreviousPeriod::date($date, $timezone)->toString('Y')
            );
            foreach ($years as $year) {
                if (self::hasCampaignVisits($idSite, 'year', $year, '')) {
                    return $year;
                }
            }
        } catch (\Throwable $e) {
            // no year to offer
        }

        return null;
    }

    /** The date as a day Y-m-d in the website's timezone ("today", "yesterday" resolved there); the date itself on an error. */
    private static function dayOf(string $date, string $timezone): string
    {
        try {
            return PreviousPeriod::date($date, $timezone)->toString();
        } catch (\Throwable $e) {
            return $date;
        }
    }

    /**
     * The empty card's one offer for a single period (see the comment where render() calls it): the latest earlier
     * period with a score, the month or year of the date shown, a later period, this or last year, or the Campaign URL
     * Builder; under a segment the segment as the reason, else what the card shows without the segment.
     *
     * @param array{scores: array<int, float|null>, dates: array<int, string>}|null $history the periods up to the date
     *        shown, under $segment
     */
    private static function chooseOffer(View $view, int $idSite, string $period, string $date, string $segment, ?array $history): void
    {
        $last = $history !== null ? ScoreCard::lastScoredBefore($history['scores']) : null;
        if ($last !== null && ($history['dates'][$last] ?? '') !== '') {
            self::offer($view, $idSite, $period, $history['dates'][$last], $segment, self::showPeriodLabel($period, $history['dates'][$last]), $history['scores'][$last] ?? null);
        } else {
            $timezone = (string) Site::getTimezoneFor($idSite);
            $longer = ScoreCard::longerPeriodWithVisits($period, static function (string $longer) use ($idSite, $date, $segment): bool {
                return self::hasCampaignVisits($idSite, $longer, $date, $segment);
            }, $segment !== '');
            // the latest period up to today with a score: for a year whose campaign visits come after the date shown
            // (the periods before it had none), and where neither the month nor the year has any
            $looksLater = $longer === 'year' || ($longer === null && $segment === '');
            $hit = $looksLater ? self::latestUpToToday($idSite, $period, $segment, $history, $timezone) : null;
            $later = $hit['date'] ?? null;
            $laterPeriod = $period;
            // where neither the month nor the year of the date shown has campaign visits: this or last year with
            // them (two small reads), the fallback after the periods up to today
            $year = $longer === null && $segment === '' && $later === null && $period !== 'year'
                ? self::recentYearWithVisits($idSite, $date, $timezone)
                : null;
            // a day view looks back only SPARK_PERIODS days: then the latest month with a score up to today, which
            // says more than the whole year (not read where neither the year shown nor this or last year has any)
            if ($looksLater && $later === null && $period === 'day' && ($longer === 'year' || $year !== null)) {
                $hit = self::latestUpToToday($idSite, 'month', $segment, null, $timezone);
                $later = $hit['date'] ?? null;
                $laterPeriod = 'month';
            }
            if ($longer === 'year' && ScoreCard::laterInSameYear($later, self::yearOf($date, $timezone))) {
                // the same unit as the period shown (or the month for a day) says more than the whole year
                self::offer($view, $idSite, $laterPeriod, (string) $later, $segment, self::showPeriodLabel($laterPeriod, (string) $later), $hit['score'] ?? null);
            } elseif ($longer !== null) {
                // the whole month or year of the date shown, with its score read once for this one link; the day in
                // the website's timezone, so the link, the score and its name are the same period ("today" can be
                // another day in UTC)
                $day = self::dayOf($date, $timezone);
                self::offer($view, $idSite, $longer, $day, $segment, Piwik::translate(
                    $longer === 'year' ? 'FeinwerkCampaignScore_ScoreShowYear' : 'FeinwerkCampaignScore_ScoreShowMonth'
                ), self::scoreOf($idSite, $longer, $day, $segment));
            } elseif ($segment === '') {
                // under a segment the segment may be the reason, not missing campaign links. A website with
                // campaign visits after the date shown (it started later) gets one click to its latest period with
                // them, else to this or last year when it has any; only a website without any in that time gets
                // the URL builder
                if ($later !== null) {
                    self::offer($view, $idSite, $laterPeriod, $later, '', self::showPeriodLabel($laterPeriod, $later), $hit['score'] ?? null);
                } elseif ($year !== null) {
                    // another year than the date shown: the label names it
                    self::offer($view, $idSite, 'year', $year, '', Piwik::translate('FeinwerkCampaignScore_ScoreShowYearOf', [substr($year, 0, 4)]),
                        self::scoreOf($idSite, 'year', $year, ''));
                } else {
                    $view->longerPeriodUrl = self::reportUrl($idSite, $period, $date, '', self::URL_BUILDER);
                    $view->longerPeriodLabel = Piwik::translate('FeinwerkCampaignScore_BuildCampaignLink');
                }
            } elseif (!self::segmentReason($view, $idSite, $period, $date, self::dayOf($date, $timezone))) {
                // a segment without campaign visits in the month either (the year is not read under a segment), where all
                // visits have none in the period shown: what the card shows without the segment, its link leaving it
                self::chooseOffer($view, $idSite, $period, $date, '', self::history($idSite, $period, $date, ''));
                if (is_array($view->longerPeriodTarget)) {
                    $view->longerPeriodTarget = $view->longerPeriodTarget + ['segment' => ''];
                }
                // the segment is still selected: the line says that its score is the one of all visits
                $line = $view->longerPeriodScore;
                if (is_array($line)) {
                    $view->longerPeriodScore = self::scoreLine(Piwik::translate('FeinwerkCampaignScore_ScoreAllVisitsOf', [$line['name']]), $line['value']);
                }
            }
        }
    }

    /**
     * Under a segment without campaign visits, where all visits of the period shown have them: the segment is the
     * reason, not the campaign links. The card's sentence says so, and one click shows the same period for all visits,
     * with its score; in a dashboard widget the click also leaves the segment (javascripts/findings.js). $target is the
     * date of the link and the score: the day in the website's timezone for one period, the range itself for a range.
     * False where all visits have no campaign visits in the period either (nothing set).
     */
    private static function segmentReason(View $view, int $idSite, string $period, string $date, string $target): bool
    {
        if (!self::hasCampaignVisits($idSite, $period, $date, '')) {
            return false;
        }
        $view->segmentNoData = Piwik::translate('FeinwerkCampaignScore_ScoreNoDataSegment');
        self::offer($view, $idSite, $period, $target, '', Piwik::translate('FeinwerkCampaignScore_ScoreShowAllVisits'),
            self::scoreOf($idSite, $period, $target, ''), Piwik::translate('SegmentEditor_DefaultAllVisits'));
        $view->longerPeriodTarget = ['period' => $period, 'date' => $target, 'segment' => ''];

        return true;
    }

    /**
     * The score of the one period that contains the day (Y-m-d), read as a range of one period (the score only: no
     * previous period, no findings); for a range the range itself ($day is then its date, a full read of that one
     * range). Null without checked campaign visits or on an error.
     */
    private static function scoreOf(int $idSite, string $period, string $day, string $segment): ?float
    {
        try {
            $table = self::lastTable(Request::processRequest('FeinwerkCampaignScore.getScore', [
                'idSite' => $idSite,
                'period' => $period,
                'date' => $period === 'range' ? $day : $day . ',' . $day,
                'segment' => $segment,
                'withArrival' => 0,
            ], []));
            $row = $table !== null ? $table->getFirstRow() : false;
            if (!$row || (int) $row->getColumn('checked_visits') <= 0 || !is_numeric($row->getColumn('score'))) {
                return null;
            }

            return (float) $row->getColumn('score');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Whether the period has campaign visits: only Matomo's small referrer type report of that one period (no campaign
     * tables, no previous period); true when it cannot be read, so the link stays.
     */
    private static function hasCampaignVisits(int $idSite, string $period, string $date, string $segment): bool
    {
        try {
            $table = self::lastTable(Request::processRequest('Referrers.getReferrerType', [
                'idSite' => $idSite,
                'period' => $period,
                'date' => $date,
                'segment' => $segment,
                'filter_limit' => -1,
                'disable_generic_filters' => 1,
                'format_metrics' => 0,
                'totals' => 0,
            ], []));

            return $table === null || CampaignReader::campaignVisitsIn($table) > 0;
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * The download links of the report page: the correction list (CSV) and, for admins, the starting convention for
     * Feinwerk Campaigns (JSON): who sees the guide to Feinwerk Campaigns, also where that guide is switched off. Only
     * for a single period.
     *
     * @return list<array{url: string, label: string}>
     */
    public static function downloads(int $idSite, string $period, string $date, string $segment, bool $isAdmin, callable $translate): array
    {
        if (PeriodGroups::isSeveral($period, $date)) {
            return [];
        }
        $query = ['module' => 'FeinwerkCampaignScore', 'idSite' => $idSite, 'period' => $period, 'date' => $date];
        // the raw segment is already URL-encoded as Matomo expects it in a query string: appended as it is
        $segmentQuery = $segment !== '' ? '&segment=' . $segment : '';
        $downloads = [
            [
                'url' => 'index.php?' . Url::getQueryStringFromParameters(['action' => 'downloadCorrections'] + $query) . $segmentQuery,
                'label' => $translate('FeinwerkCampaignScore_DownloadCorrections'),
            ],
        ];
        if ($isAdmin) {
            $downloads[] = [
                'url' => 'index.php?' . Url::getQueryStringFromParameters(['action' => 'downloadConvention'] + $query) . $segmentQuery,
                'label' => $translate('FeinwerkCampaignScore_DownloadConvention'),
            ];
        }

        return $downloads;
    }

    /**
     * Acquisition > Campaign Score (or another page of Acquisition, such as URL_BUILDER, or of another category) for the
     * same website, period, date and segment. The raw segment is already URL-encoded as Matomo expects it (as in downloads()): appended as it is
     * to both parts of the link.
     */
    public static function reportUrl(int $idSite, string $period, string $date, string $segment = '', string $subcategory = CampaignScoreSubcategory::ID, string $category = 'Referrers_Referrers'): string
    {
        $query = ['idSite' => $idSite, 'period' => $period, 'date' => $date];
        $segmentQuery = $segment !== '' ? '&segment=' . $segment : '';

        return 'index.php?' . Url::getQueryStringFromParameters(['module' => 'CoreHome', 'action' => 'index'] + $query)
            . $segmentQuery
            . '#?' . Url::getQueryStringFromParameters($query + [
                'category' => $category,
                'subcategory' => $subcategory,
            ]) . $segmentQuery;
    }

    /** The table of the (last) period: the API returns a Map for several periods. */
    private static function lastTable($table): ?DataTable
    {
        if ($table instanceof DataTable\Map) {
            $tables = $table->getDataTables();
            $table = $tables === [] ? null : end($tables);
        }
        return $table instanceof DataTable ? $table : null;
    }

    /**
     * Where Marketing Campaigns Reporting is reached from for the current user (McrHint::link()); null while the plugin
     * is active or where no one but a super user could act.
     *
     * @return array{url: string, external: bool}|null
     */
    private static function mcrLink(): ?array
    {
        try {
            $manager = PluginManager::getInstance();
            $state = McrHint::state($manager->isPluginInFilesystem(McrHint::PLUGIN), $manager->isPluginActivated(McrHint::PLUGIN));

            return $state === null ? null : McrHint::link(
                $state,
                Piwik::hasUserSuperUserAccess(),
                $manager->isPluginActivated('Marketplace'),
                PromoLine::isWordPress(),
                ConnectorInstaller::wordpressUrl()
            );
        } catch (\Throwable $e) {
            return null;
        }
    }
}
