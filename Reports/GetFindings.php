<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Reports;

use Piwik\Common;
use Piwik\DataTable;
use Piwik\NumberFormatter;
use Piwik\Piwik;
use Piwik\Plugin\Report;
use Piwik\Plugin\ViewDataTable;
use Piwik\Plugins\CoreVisualizations\Visualizations\HtmlTable;
use Piwik\Plugins\FeinwerkCampaignScore\Categories\CampaignScoreSubcategory;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Arrival;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Convention;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Finding;
use Piwik\Plugins\FeinwerkCampaignScore\Check\MediumList;
use Piwik\Plugins\FeinwerkCampaignScore\Check\ValueRules;
use Piwik\Plugins\FeinwerkCampaignScore\Columns\FindingValue;
use Piwik\Plugins\FeinwerkCampaignScore\Data\AnalysisRegistry;
use Piwik\Plugins\FeinwerkCampaignScore\Data\ConventionFactory;
use Piwik\Plugins\FeinwerkCampaignScore\Data\CountedTogether;
use Piwik\Plugins\FeinwerkCampaignScore\Data\IdPatternState;
use Piwik\Plugins\FeinwerkCampaignScore\Data\PeriodGroups;
use Piwik\Plugins\FeinwerkCampaignScore\Feedback\FeedbackBar;
use Piwik\Plugins\FeinwerkCampaignScore\Data\ResultTables;
use Piwik\Plugins\FeinwerkCampaignScore\MeasurableSettings;
use Piwik\Plugins\FeinwerkCampaignScore\Promo\FooterLink;
use Piwik\Plugins\FeinwerkCampaignScore\Ui\FindingTexts;
use Piwik\Plugins\FeinwerkCampaignScore\Ui\IdPatternUi;
use Piwik\Plugins\FeinwerkCampaignScore\Ui\ScoreWidget;
use Piwik\Report\ReportWidgetFactory;
use Piwik\Widget\WidgetsList;

/**
 * The findings table on Acquisition > Campaign Score, with the feedback question and the link to Feinwerk Campaigns below it.
 */
class GetFindings extends Report
{
    protected function init()
    {
        $this->categoryId = 'Referrers_Referrers';
        $this->subcategoryId = CampaignScoreSubcategory::ID;
        $this->name = Piwik::translate('FeinwerkCampaignScore_FindingsReport');
        $this->documentation = Piwik::translate('FeinwerkCampaignScore_FindingsDocumentation');
        $this->dimension = new FindingValue();
        $this->metrics = ['nb_visits', 'score_gain'];
        $this->processedMetrics = [];
        // what to fix first: the API's own order (Check/Arrival::order())
        $this->defaultSortColumn = '';
        $this->order = 3;
    }

    public function getMetrics()
    {
        return [
            'nb_visits' => Piwik::translate('General_ColumnNbVisits'),
            'score_gain' => Piwik::translate('FeinwerkCampaignScore_ColumnScoreGain'),
        ];
    }

    protected function getMetricsDocumentation()
    {
        return parent::getMetricsDocumentation() + [
            'score_gain' => Piwik::translate('FeinwerkCampaignScore_ScoreGainDocumentation'),
        ];
    }

    /** Full width below the score card: the table has five columns. */
    public function configureWidgets(WidgetsList $widgetsList, ReportWidgetFactory $factory)
    {
        $widgetsList->addWidgetConfig($factory->createWidget()->setIsWide());
    }

    public function getDefaultTypeViewDataTable()
    {
        return HtmlTable::ID;
    }

    public function alwaysUseDefaultViewDataTable()
    {
        return true;
    }

    public function configureView(ViewDataTable $view)
    {
        // the findings of the period shown only: a finding's label lists its spellings and differs between periods, and
        // Matomo's comparison matches rows by label, so a compared period read 0 visits and points with a "0" as its
        // suggestion. Matomo's own note says the table does not compare (it adds that note only for views that cannot)
        $view->config->disable_comparison = true;
        // the fix right beside the value: Value | Suggestion | Visits; problem and field are a small line under the
        // value; exports and the API keep every column plus the score points of each fix, the table sorted by them
        $view->config->columns_to_display = ['label', 'suggestion', 'score_gain', 'nb_visits'];
        $view->config->addTranslations([
            'label' => Piwik::translate('FeinwerkCampaignScore_ColumnValue'),
            'score_gain' => Piwik::translate('FeinwerkCampaignScore_ColumnScoreGain'),
            'type' => Piwik::translate('FeinwerkCampaignScore_ColumnProblem'),
            'field' => Piwik::translate('FeinwerkCampaignScore_ColumnField'),
            'suggestion' => Piwik::translate('FeinwerkCampaignScore_ColumnSuggestion'),
        ]);
        // an empty table means "clean" only when there were campaign visits to check
        // on the report page the score card above says it and offers a longer period: the findings do not repeat it
        $besideTheCard = Common::getRequestVar('widget', 0, 'int') !== 1 && Piwik::getModule() !== 'Widgetize';
        // and a search without a hit says nothing about the data
        $searched = Common::getRequestVar('filter_pattern', '', 'string') . Common::getRequestVar('filter_pattern_recursive', '', 'string') !== '';
        $view->config->no_data_message = Piwik::translate($searched ? 'FeinwerkCampaignScore_FindingsNoMatch' : self::emptyMessageKey(self::checkBasis(), $besideTheCard));
        $view->config->datatable_css_class = 'fwcs-findings';
        // what to fix first: the most points first (Matomo's view falls back to visits otherwise); a click on a column
        // header still sorts by that column
        $view->requestConfig->filter_sort_column = 'score_gain';
        $view->requestConfig->filter_sort_order = 'desc';
        // Matomo sorts the table by a column it shows: the points are changed for the sort, so it gives the same order
        $view->config->filters[] = [static function (DataTable $table) use ($view): void {
            if ($view->requestConfig->filter_sort_column === 'score_gain') {
                ResultTables::setPointsForSort($table);
            }
        }, [], true];
        $view->config->show_all_views_icons = false;
        $view->config->show_table_all_columns = false;
        $view->config->show_exclude_low_population = false;
        $view->config->show_flatten_table = false;
        $view->config->show_pivot_by_subtable = false;
        $view->config->show_insights = false;
        $view->config->show_goals = false;
        $view->config->show_related_reports = false;
        $view->config->show_export_as_rss_feed = false;
        // row actions: Matomo's segmented visitor log (rows carry a segment); row evolution makes no sense for findings
        // only the table has these switches (another view would get them as undeclared properties)
        if ($view->config instanceof \Piwik\Plugins\CoreVisualizations\Visualizations\HtmlTable\Config) {
            $view->config->disable_row_evolution = true;
            $view->config->disable_row_actions = false;
        }
        $idSite = Common::getRequestVar('idSite', 0, 'int');
        // embedded tables (Widgetize, disableLink) have no session to save with: no buttons there
        $embedded = FeedbackBar::isEmbedded(Piwik::getModule(), Common::getRequestVar('disableLink', 0, 'int'));
        $canAccept = $idSite > 0 && Piwik::isUserHasAdminAccess($idSite) && !$embedded;
        // the page on which Campaign Manager puts spellings together, for the lines on them
        $qualityUrl = $idSite > 0 && !$embedded ? ScoreWidget::reportUrl(
            $idSite,
            Common::getRequestVar('period', 'day', 'string'),
            Common::getRequestVar('date', 'yesterday', 'string'),
            (string) (\Piwik\API\Request::getRawSegmentFromRequest() ?: ''),
            CountedTogether::PAGE,
            CountedTogether::PAGE_CATEGORY
        ) : '';
        // the arrow before a suggestion says nothing to a screen reader
        $suggestionLabel = '<span class="fwcs-unseen">' . htmlspecialchars(Piwik::translate('FeinwerkCampaignScore_ColumnSuggestion'), ENT_QUOTES) . ' </span>';
        $acceptLabel = Piwik::translate('FeinwerkCampaignScore_AcceptRowAction');
        $acceptTitle = Piwik::translate('FeinwerkCampaignScore_AcceptRowActionTooltip');
        // an unusual medium goes into the list in the clean spelling the check compares (API addUsualMediums)
        $separator = $canAccept ? self::separator($idSite) : Convention::SEPARATOR_ANY;
        $mediumLabel = Piwik::translate('FeinwerkCampaignScore_AddMediumAction');
        $mediumTitle = Piwik::translate('FeinwerkCampaignScore_AddMediumActionTooltip');

        // the filter by type above the table; the table keeps it while paging and sorting
        $types = self::requestedTypes();
        $idNames = [];
        $total = 0;
        $open = null;
        $counts = self::typeCounts($idNames, $total, $types, $open);
        if ($types === [Finding::FILTER_NEW] && ($counts[Finding::FILTER_NEW] ?? 0) === 0) {
            // the page's address keeps the filter when its period changes: where nothing is new, all findings
            $types = [];
            $view->requestConfig->request_parameters_to_modify['findingType'] = '';
        }
        if ($types !== []) {
            $view->config->custom_parameters['findingType'] = implode(',', $types);
        }
        // for admins: the pattern for campaign names in force with the way to remove or change it, else for teams that
        // name campaigns by ID the question once above the table, on a mixed website, where the ID pattern would lower
        // the score, one button for all names without letters. The pattern in force decides: the website's, else the
        // one for all websites. Not in embedded widgets (Widgetize, disableLink=1): they link nowhere into Matomo.
        // The offer for IDs above the findings, as the button of the "Number only" rows it covers
        $idOffer = '';
        $idLine = '';
        $withoutOffer = false;
        $offerNamesScore = false;
        $offerButton = '';
        $pageQuery = [];
        $onlyLabel = Piwik::translate('FeinwerkCampaignScore_AcceptOnlyThis');
        if ($canAccept) {
            $period = Common::getRequestVar('period', 'day', 'string');
            $date = Common::getRequestVar('date', 'yesterday', 'string');
            $acceptRoom = null;
            $acceptedValues = [];
            try {
                // value null without a pattern (an invalid one is none: the check ignores it)
                $rules = ConventionFactory::rulesForSite($idSite);
                $rule = $rules['name_pattern'] ?? null;
                // the values marked as correct: their line, and the room left for "mark all"
                $acceptedValues = array_values(array_map('strval', (array) ($rules['accepted_values'] ?? [])));
                $acceptRoom = MeasurableSettings::MAX_ACCEPTED - count($acceptedValues);
            } catch (\Throwable $e) {
                // unknown: no line, never a button that could replace a pattern
                $rule = false;
            }
            $segment = (string) (\Piwik\API\Request::getRawSegmentFromRequest() ?: '');
            $numbers = (int) ($counts[Finding::NUMERIC] ?? 0);
            // the preview only where the question may show: from the analysis typeCounts() made, so no second read
            $key = AnalysisRegistry::key($idSite, $period, $date, $segment);
            $read = static function () use ($idSite, $period, $date, $segment): ?array {
                return IdPatternState::read($idSite, $period, $date, $segment);
            };
            $scores = $rule !== false && $numbers > 0 && IdPatternUi::noPattern(['name_pattern' => $rule])
                ? IdPatternState::preview($key, $read)
                : null;
            $state = [
                'canAccept' => $canAccept,
                'rule' => is_array($rule) ? $rule : null,
                'numbers' => $numbers,
                'idNames' => $idNames,
                'acceptRoom' => $acceptRoom,
                'scores' => $scores,
                'accepted' => count($acceptedValues),
                'acceptedValues' => $acceptedValues,
                'hasForm' => true,
            ];
            // the score "mark all" reaches, on its button: only where the line shows
            $kinds = $rule !== false ? IdPatternUi::headerKinds($state) : [];
            if (in_array('numbers', $kinds, true)) {
                $state['acceptScores'] = IdPatternState::markAll($idSite, $key, $read, $idNames);
            }
            $idOffer = IdPatternUi::idOffer($kinds);
            $formatPercent = static function (float $percent): string {
                return (string) NumberFormatter::getInstance()->formatPercent((int) round($percent), 0);
            };
            $pageQuery = ['period' => $period, 'date' => $date, 'segment' => $segment];
            // the rows the offer covers carry its button
            $offerButton = IdPatternUi::offerButton($idOffer, $state, [Piwik::class, 'translate'], $formatPercent, $pageQuery, false);
            $offerNamesScore = IdPatternUi::offerNamesScore($idOffer, $state);
            // the offer only with all findings or "Number only"; the way back stays
            $withoutOffer = $types !== [] && !in_array(Finding::NUMERIC, $types, true);
            $idLine = $rule === false ? '' : IdPatternUi::headerLine(
                $state + ['withoutOffer' => $withoutOffer],
                self::settingsUrl($idSite, $period, $date),
                [Piwik::class, 'translate'],
                $formatPercent,
                $pageQuery
            );
        }

        $formatNumber = static function ($number): string {
            return (string) NumberFormatter::getInstance()->formatNumber($number);
        };
        $view->config->show_header_message = FindingTexts::filter($counts, $total, $types, [Piwik::class, 'translate'], $formatNumber)
            . FindingTexts::filterSum(
                // a search leaves fewer rows than the sum counts
                $types !== [] && !$searched ? $open : null,
                [Piwik::class, 'translate'],
                $formatNumber,
                static function ($number): string {
                    return (string) NumberFormatter::getInstance()->formatNumber($number, 1, 0);
                },
                // "Number only" with the offer for all these rows below, which names the score: one of the two is enough
                $offerNamesScore && $types === [Finding::NUMERIC] && count($idNames) >= ($open['rows'] ?? 0)
            )
            . $idLine;

        // readable texts only in the HTML table (as columns there); the API keeps the codes as metadata and the plain label
        // with the filter "New" pressed every row is one: the mark would say it again in each of them
        $markNew = $types !== [Finding::FILTER_NEW];
        $view->config->filters[] = static function (DataTable $table) use ($markNew, $canAccept, $suggestionLabel, $acceptLabel, $acceptTitle, $mediumLabel, $mediumTitle, $separator, $idOffer, $offerButton, $withoutOffer, $onlyLabel, $pageQuery, $qualityUrl, $idSite) {
            $formatter = NumberFormatter::getInstance();
            $formatNumber = static function ($number) use ($formatter): string {
                return (string) $formatter->formatNumber($number);
            };
            $formatOneDecimal = static function ($number) use ($formatter): string {
                return (string) $formatter->formatNumber($number, 1, 0);
            };
            $translate = [Piwik::class, 'translate'];
            ResultTables::restorePoints($table);
            foreach ($table->getRows() as $row) {
                $type = (string) $row->getMetadata('type');
                $values = $row->getMetadata('values');
                $typos = $row->getMetadata('typos');
                $row->setColumn('label', FindingTexts::value($type, (string) $row->getColumn('label'), is_array($values) ? $values : [], $translate, $formatNumber, $typos));
                $typosToCheck = FindingTexts::typosToCheck($row->getMetadata(), $translate);
                $row->setColumn('type', FindingTexts::type($type, $translate, $typosToCheck === '' ? $typos : null));
                $row->setColumn('field', FindingTexts::field((string) $row->getMetadata('field'), $translate));
                // one decimal here (the API has four); Matomo formats the metric after these filters: the sign as the
                // cell's prefix
                $gain = (float) $row->getColumn('score_gain');
                $stopped = Arrival::hasStopped((string) $row->getMetadata('arrival'));
                // points of the past: quiet, so the column does not read as sorted wrongly
                $classes = $stopped ? ['fwcs-row--stopped'] : [];
                // the rows a click on "1 finding costs fewer points now" in the score card marks (javascripts/findings.js)
                $change = FindingTexts::changeOf($gain, $row->getMetadata('previous_score_gain'));
                if ($change !== 0.0) {
                    $classes[] = $change > 0 ? 'fwcs-row--more' : 'fwcs-row--less';
                }
                if ($gain > 0) {
                    $row->setMetadata('html_column_score_gain_prefix', round($gain, 1) > 0 ? '+' : '&lt; ');
                    $row->setColumn('score_gain', max(FindingTexts::MIN_POINTS, round($gain, 1)));
                    $before = FindingTexts::before($gain, $row->getMetadata('previous_score_gain'), $translate, $formatOneDecimal);
                    if ($before !== '') {
                        $row->setMetadata('html_column_score_gain_suffix', '<span class="fwcs-before"> ' . htmlspecialchars($before, ENT_QUOTES, 'UTF-8') . '</span>');
                        $classes[] = 'fwcs-row--before';
                    }
                }
                if ($classes !== []) {
                    $row->setMetadata('css_class', implode(' ', $classes));
                }
                // no suggestion: for admins a button (an unusual medium goes into the usual mediums), else what to do.
                $accept = $row->getMetadata('accept');
                // on phones and in narrow tables, which hide the column, what to do stands under the value (labelSuffix())
                $inlineFix = '';
                // Matomo shows a cell's HTML only next to a value: a plain space, which takes no line of its own below a suggestion as
                // wide as the column and stays out of a suggestion someone copies
                $row->setColumn('suggestion', ' ');
                if ((string) $row->getMetadata('suggestion') !== '') {
                    $inlineFix = $suggestionLabel . '<span aria-hidden="true">&rarr;</span>&nbsp;' . FindingTexts::breakable((string) $row->getMetadata('suggestion'));
                    $row->setMetadata('html_column_suggestion_prefix', FindingTexts::suggestionHtml(
                        is_array($values) ? $values : [],
                        (string) $row->getMetadata('suggestion'),
                        $formatNumber
                    ));
                } else {
                    if ($canAccept && is_array($accept) && $accept !== []) {
                        // campaign values are stored HTML-encoded by Matomo: decoded here, escaped once by acceptButton
                        $shown = implode(', ', array_map(static function ($value): string {
                            return html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8');
                        }, $accept));
                        $medium = $type === Finding::UNUSUAL_MEDIUM;
                        if ($medium) {
                            $usual = self::usualMediums($accept, $separator);
                            // the dialog names and the request sends the spelling that goes into the list
                            $row->setMetadata('usual_medium', $usual);
                            $row->setMetadata('usual_medium_respell', !$stopped && self::linksNeedRespelling($accept, $separator));
                            $shown = implode(', ', $usual);
                        }
                        // a row the page's offer for IDs covers: its button, and this one value alone with a small
                        // button, also by keyboard (Matomo's row actions open on hover or tap only)
                        $covered = $offerButton !== '' && IdPatternUi::rowHintKey($type, array_map('strval', $accept), $idOffer) !== null;
                        $plain = self::adminFix($type, (string) $row->getMetadata('field'), self::acceptButton(
                            $medium ? $mediumLabel : $acceptLabel,
                            $medium ? $mediumTitle : $acceptTitle,
                            Piwik::translate($medium ? 'FeinwerkCampaignScore_AddMediumActionFor' : 'FeinwerkCampaignScore_AcceptRowActionFor', [$shown]),
                            ($medium ? 'fwcs-medium-btn' : 'fwcs-accept-btn') . ($stopped ? ' fwcs-only-btn' : ''),
                            $pageQuery
                        ), $translate, $stopped);
                        $inlineFix = $plain;
                        if ($covered) {
                            // beside the offer a quiet text button, so each row has one main action: "Only this value"
                            // beside "Mark all", "Mark as correct" beside the ID pattern; its name starts with what it
                            // shows. The stylesheet shows these only where the card carries the offer, else the row
                            // keeps its own
                            $only = $idOffer === 'markAll';
                            $single = self::acceptButton(
                                $only ? $onlyLabel : $acceptLabel,
                                $acceptTitle,
                                Piwik::translate($only ? 'FeinwerkCampaignScore_AcceptOnlyThisFor' : 'FeinwerkCampaignScore_AcceptRowActionFor', [$shown]),
                                'fwcs-accept-btn fwcs-only-btn',
                                $pageQuery
                            );
                            // where the line above the table carries the offer (a dashboard's findings widget): no advice
                            // to rename what that line calls IDs, and "Mark as correct" quiet beside it
                            // (under a filter without that line the row's own button)
                            $quiet = $withoutOffer ? $plain : self::acceptButton($acceptLabel, $acceptTitle,
                                Piwik::translate('FeinwerkCampaignScore_AcceptRowActionFor', [$shown]), 'fwcs-accept-btn fwcs-only-btn', $pageQuery);
                            $inlineFix = '<span class="fwcs-row-offer">' . $offerButton . ' ' . $single . '</span>'
                                . '<span class="fwcs-row-single">' . $quiet . '</span>';
                        }
                    } elseif (!$stopped) {
                        $inlineFix = '<span class="fwcs-hint">'
                            . htmlspecialchars(FindingTexts::hint($type, (string) $row->getMetadata('field'), $translate), ENT_QUOTES) . '</span>';
                    }
                    if ($inlineFix !== '') {
                        $row->setMetadata('html_column_suggestion_prefix', $inlineFix);
                    }
                    if (self::isAdvice($inlineFix)) {
                        $inlineFix = $suggestionLabel . '<span aria-hidden="true">&rarr;</span>&nbsp;' . $inlineFix;
                    }
                }
                $prefix = '';
                if ($markNew && $row->getMetadata('new')) {
                    $prefix .= '<span class="fwcs-new" title="'
                        . htmlspecialchars(Piwik::translate('FeinwerkCampaignScore_NewBadgeTitle'), ENT_QUOTES)
                        . '">' . htmlspecialchars(Piwik::translate('FeinwerkCampaignScore_NewBadge'), ENT_QUOTES) . '</span>';
                }
                // spelling variants as chips with their visits; the plain label stays for screen readers
                if (is_array($values) && count($values) > 1) {
                    $prefix .= FindingTexts::chips($values, (string) $row->getMetadata('suggestion'), $formatNumber, $typos,
                        Piwik::translate('FeinwerkCampaignScore_TypoChipTitle'));
                } else {
                    $prefix .= FindingTexts::nameHtml((string) $row->getColumn('label'));
                }
                if ($prefix !== '') {
                    $row->setMetadata('html_label_prefix', $prefix);
                }
                $arrival = FindingTexts::arrivalHtml($type, (string) $row->getMetadata('arrival'), (string) $row->getMetadata('last_seen'), $translate);
                $together = FindingTexts::togetherHtml($typosToCheck)
                    // several spellings: what the campaign brought in all of them, which Matomo's report shows split
                    . FindingTexts::togetherHtml(FindingTexts::together(
                        is_array($values) ? $values : [],
                        (int) $row->getMetadata('conversions_together'),
                        $translate,
                        $formatNumber
                    ));
                $kind = FindingTexts::kindHtml(
                    $type,
                    (string) $row->getColumn('type'),
                    (string) $row->getMetadata('field'),
                    (string) $row->getColumn('field'),
                    $arrival,
                    $together
                );
                // on narrow tables these stand on lines of their own, below the problem and its button
                $more = ($stopped ? $arrival : '') . $together;
                // and whether Campaign Manager counts them as one already
                $campaign = (string) $row->getMetadata('counted_together');
                $open = (bool) $row->getMetadata('can_count_together');
                $groupUrl = $qualityUrl !== '' && is_array($values) && ($open || $campaign !== '')
                    ? CountedTogether::forSite($idSite)->groupUrl($qualityUrl, $values, (string) $row->getMetadata('suggestion'), $campaign) : '';
                $notes = FindingTexts::spellingsHtml($campaign, $translate, $groupUrl);
                // what to do in one place: under the suggestion, on narrow tables (no such column) under the value
                $actions = [$open ? FindingTexts::countTogetherLink($groupUrl, $translate) : ''];
                if ($canAccept && is_array($accept) && $accept !== [] && (string) $row->getMetadata('suggestion') !== '') {
                    // rows without a suggestion have their button in its place. Only possible typos left to decide on, in
                    // the row of another finding or in one of their own: the button is about them
                    $typosOnly = is_array($typos) && ($typosToCheck !== '' || $type === Finding::SIMILAR);
                    $actions[] = self::acceptButton(
                        $typosOnly ? Piwik::translate('FeinwerkCampaignScore_TypoAccept') : $acceptLabel,
                        $acceptTitle,
                        Piwik::translate($typosOnly ? 'FeinwerkCampaignScore_TypoAcceptFor' : 'FeinwerkCampaignScore_AcceptRowActionFor', [
                            implode(', ', array_map(static function ($value): string {
                                return html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8');
                            }, $typosOnly ? $typos : $accept)),
                        ]),
                        'fwcs-accept-btn fwcs-only-btn' . ($typosToCheck !== '' ? ' fwcs-typo-btn' : ''),
                        $pageQuery
                    );
                }
                $actions = implode(' ', array_filter($actions));
                if ($actions !== '') {
                    $row->setMetadata('html_column_suggestion_suffix', '<span class="fwcs-context fwcs-actions">' . $actions . '</span>');
                }
                if ($canAccept && is_array($accept) && count($accept) > 1) {
                    // the dialog says why the values are there
                    $row->setMetadata('accept_notes', FindingTexts::choiceNotes($type, $accept, $typos, (string) $row->getMetadata('suggestion'), $translate));
                }
                $contexts = $row->getMetadata('contexts');
                if (is_array($contexts) && $contexts !== []) {
                    $notes .= '<span class="fwcs-context">'
                        . str_replace('_', '_<wbr>', htmlspecialchars(FindingTexts::places(
                            $contexts,
                            (string) $row->getMetadata('field'),
                            is_array($values) ? count($values) : 1,
                            is_array($accept) ? count($accept) : 1,
                            (bool) $row->getMetadata('one_place'),
                            (bool) $row->getMetadata('one_place_to_change'),
                            $translate
                        ), ENT_QUOTES))
                        . '</span>';
                }
                $suggestion = (string) $row->getMetadata('suggestion');
                $row->setMetadata('html_label_suffix', self::labelSuffix($kind, $inlineFix, $actions, $more, $notes, $suggestion !== '',
                    FindingTexts::showsClean(is_array($values) ? $values : [], $suggestion)));
            }
        };

        if ($view instanceof HtmlTable) {
            if ($view->config instanceof \Piwik\Plugins\CoreVisualizations\Visualizations\HtmlTable\Config) {
                $view->config->show_totals_row = false;
            }
            // the link with the mark of Feinwerk Campaigns in place of the tip line
            $view->config->show_footer_message = self::comparisonNote()
                . FeedbackBar::forReport(FeedbackBar::TOPIC_REPORT, $view, $idSite)
                . FooterLink::forReport($view);
        }
    }

    /** Matomo's note that this table does not compare periods or segments, while a comparison is on; '' otherwise. */
    private static function comparisonNote(): string
    {
        try {
            return \Piwik\Plugins\API\Filter\DataComparisonFilter::isCompareParamsPresent()
                ? '<p class="fwcs-compare-note">' . Piwik::translate('General_VisualizationDoesNotSupportComparison') . '</p>'
                : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * The spellings in which mediums go into the list: the clean one, or the list's form of the value where that would
     * drop letters.
     *
     * @param list<string> $values
     * @return list<string>
     */
    public static function usualMediums(array $values, string $separator): array
    {
        return array_values(array_unique(array_map(static function ($value) use ($separator): string {
            $clean = ValueRules::cleanSpelling((string) $value, $separator);
            return $clean !== '' ? $clean : MediumList::form((string) $value);
        }, $values)));
    }

    /**
     * Whether an unusual medium, once added in its clean spelling, stays a finding until the campaign links use that
     * spelling ("Facebook Ads" for facebook-ads). Not for several spellings in one row, of which one can be the clean
     * one, nor for a value without a clean spelling (other scripts). Pure.
     *
     * @param array<mixed> $values the row's values as stored
     */
    public static function linksNeedRespelling(array $values, string $separator): bool
    {
        if (count($values) !== 1) {
            return false;
        }
        $value = (string) reset($values);
        $clean = ValueRules::cleanSpelling($value, $separator);

        return $clean !== '' && $clean !== html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * What admins see for a finding without a suggestion: the button, and for a campaign name without letters first what
     * to do, because renaming it is the fix and marking it as correct the exception. HTML: the
     * hint escaped, the button as acceptButton() built it. Pure.
     *
     * The way out for teams that name campaigns by ID is the line above the table (Ui/IdPatternUi), not a link in every
     * row; the rows that line's offer covers carry its button instead (configureView()).
     *
     * @param callable(string): string $translate
     * @param bool $stopped the value stopped arriving: no advice, there is no link left to change
     */
    public static function adminFix(string $type, string $field, string $button, callable $translate, bool $stopped = false): string
    {
        if ($type !== Finding::NUMERIC || $stopped) {
            return $button;
        }
        return '<span class="fwcs-hint fwcs-hint--before">'
            . htmlspecialchars(FindingTexts::hint($type, $field, $translate), ENT_QUOTES) . '</span>' . $button;
    }

    /**
     * What stands under a value: its problem and the notes, and on narrow tables, which have no suggestion column, what to
     * do. There the suggestion comes right under the value (only for screen readers where the clean spelling above shows
     * it), the buttons beside the problem where both fit, and a hint with its button last. HTML from escaped parts. Pure.
     *
     * @param string $kind the problem's line (FindingTexts::kindHtml())
     * @param string $fix the suggestion, or without one the row's buttons or the hint what to do
     * @param string $actions the buttons and links of a row with a suggestion
     * @param string $more the parts of the problem's line that stand below it on narrow tables
     * @param string $notes the lines below: how the spellings are counted, where the value occurs
     */
    public static function labelSuffix(
        string $kind,
        string $fix,
        string $actions,
        string $more,
        string $notes,
        bool $hasSuggestion,
        bool $shown = false
    ): string {
        $fix = '<span class="fwcs-fix-inline' . ($shown ? ' fwcs-fix-inline--shown' : '') . '">' . $fix . '</span>';
        $actions = $actions === '' ? '' : '<span class="fwcs-context fwcs-context--narrow fwcs-actions">' . $actions . '</span>';
        $more = $more === '' ? '' : '<span class="fwcs-context fwcs-context--narrow fwcs-kindmore">' . $more . '</span>';
        // campaign values in the buttons are escaped: only a hint of the plugin starts like this
        $advice = !$hasSuggestion && self::isAdvice($fix);
        $hint = !$hasSuggestion && !$advice && strpos($fix, '<span class="fwcs-hint') !== false;
        $line = '<span class="fwcs-kindline' . ($advice ? ' fwcs-kindline--advice' : '') . '">' . $kind . ($hasSuggestion || $hint ? '' : $fix) . $actions . $more . '</span>';

        return ($hasSuggestion ? $fix : '') . $line . $notes . ($hint ? $fix : '');
    }

    /** Whether a row's fix is the advice what to do alone, without a button (a hint with its button stands on lines of its own). */
    private static function isAdvice(string $fix): bool
    {
        return strpos($fix, '<span class="fwcs-hint">') !== false;
    }

    /** The edit form of the website in Matomo's website management; '' without a website. Pure. */
    public static function settingsUrl(int $idSite, string $period, string $date): string
    {
        if ($idSite <= 0) {
            return '';
        }
        return 'index.php?' . http_build_query(['module' => 'SitesManager', 'action' => 'index', 'idSite' => $idSite, 'period' => $period, 'date' => $date])
            . '#/editsiteid=' . $idSite;
    }

    /**
     * The button that marks the values of a finding as correct (javascripts/accept.js opens the dialog). Texts escaped.
     * Pure.
     *
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     */
    public static function acceptButton(string $label, string $title, string $name = '', string $class = 'fwcs-accept-btn', array $pageQuery = []): string
    {
        // $name: the button's name for screen readers with the row's value; $class:
        // fwcs-accept-btn (mark as correct) or fwcs-medium-btn (add to the usual mediums); $pageQuery: the period on
        // screen, whose score the dialog shows
        return '<button type="button" class="' . htmlspecialchars($class, ENT_QUOTES) . ' fwcs-row-btn" title="' . htmlspecialchars($title, ENT_QUOTES) . '"'
            . ($name !== '' ? ' aria-label="' . htmlspecialchars($name, ENT_QUOTES) . '"' : '') . IdPatternUi::dataAttributes($pageQuery) . '>'
            . htmlspecialchars($label, ENT_QUOTES) . '</button>';
    }

    /** The separator of the website's convention ('any' on any error). */
    private static function separator(int $idSite): string
    {
        try {
            return ConventionFactory::forSite($idSite)->separator;
        } catch (\Throwable $e) {
            return Convention::SEPARATOR_ANY;
        }
    }

    /**
     * The finding types the request filters for (parameter findingType, comma separated); [] for all and for anything
     * that is no type (the API would refuse it).
     *
     * @return list<string>
     */
    private static function requestedTypes(): array
    {
        $types = array_values(array_unique(array_filter(array_map(
            'trim',
            explode(',', (string) Common::getRequestVar('findingType', '', 'string'))
        ), [self::class, 'notEmpty'])));
        foreach ($types as $type) {
            if (!in_array($type, Finding::FILTERS, true)) {
                return [];
            }
        }
        return $types;
    }

    /**
     * How many findings of each type the period has, and how many new ones (for the filter); [] for several periods and on any error. The
     * analysis is the one the table reads next (the API keeps it for the request).
     *
     * @param list<string> $idNames set to the campaign names of digits only (IDs) of the "Number only" findings, for
     *                              "mark all" (2026-11 or 24/7 are no IDs: their rows keep their own buttons)
     * @param int $total set to the number of all findings: one with a possible typo in its row counts for two types
     * @param list<string> $types the types filtered for, [] for all
     * @param array{rows: int, open: int, points: float, stopped: int}|null $open with a filter set to what its findings bring together
     * @return array<string, int>
     */
    private static function typeCounts(array &$idNames = [], int &$total = 0, array $types = [], ?array &$open = null): array
    {
        try {
            $period = Common::getRequestVar('period', '', 'string');
            $date = Common::getRequestVar('date', '', 'string');
            if (PeriodGroups::isSeveral($period, $date)) {
                return [];
            }
            $table = \Piwik\API\Request::processRequest('FeinwerkCampaignScore.getFindings', [
                'idSite' => Common::getRequestVar('idSite', 0, 'int'),
                'period' => $period,
                'date' => $date,
                'segment' => (string) (\Piwik\API\Request::getRawSegmentFromRequest() ?: ''),
                'filter_limit' => -1,
                // only the filter's sum needs to know which findings no longer arrive (the table reads it next anyway)
                'withArrival' => $types !== [] ? 1 : 0,
                'format' => 'original',
            ], []);
            if (!$table instanceof DataTable) {
                return [];
            }
            $open = $types !== [] ? ResultTables::openPoints($table, $types) : null;
            $rows = [];
            foreach ($table->getRows() as $row) {
                $rows[] = ['type' => (string) $row->getMetadata('type'), 'accept' => $row->getMetadata('accept')];
            }
            $idNames = IdPatternUi::idNames($rows);
            $total = count($rows);
            return ResultTables::typeCounts($table);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * The empty table's message for the basis of the score (checkBasis()): "no campaign visits", "none could be checked"
     * or, when there were checked visits or the basis is unknown, "no problems found". Beside the score card (the report
     * page) a period without campaign visits only says "no findings": the card above says why and offers a longer
     * period. Pure.
     *
     * @param array{campaign: int, checked: int}|null $basis
     * @param bool $besideTheCard the table is on the report page, under the score card (not a dashboard or embedded widget)
     */
    public static function emptyMessageKey(?array $basis, bool $besideTheCard = false): string
    {
        if ($basis === null || $basis['checked'] > 0) {
            return 'FeinwerkCampaignScore_NoProblems';
        }
        if ($basis['campaign'] > 0) {
            return 'FeinwerkCampaignScore_ScoreNoneChecked';
        }

        return $besideTheCard ? 'FeinwerkCampaignScore_FindingsNoDataPeriod' : 'FeinwerkCampaignScore_ScoreNoData';
    }

    /**
     * Campaign and checked visits of the requested website and period, null when unknown (several periods, an error).
     * Reads the score through the API with the same raw segment as the report's own request, so the analysis of this
     * request is shared (API keeps it per website, period, date and segment) instead of run twice.
     *
     * @return array{campaign: int, checked: int}|null
     */
    private static function checkBasis(): ?array
    {
        try {
            $period = Common::getRequestVar('period', '', 'string');
            $date = Common::getRequestVar('date', '', 'string');
            if (PeriodGroups::isSeveral($period, $date)) {
                return null;
            }
            $score = \Piwik\API\Request::processRequest('FeinwerkCampaignScore.getScore', [
                'idSite' => Common::getRequestVar('idSite', 0, 'int'),
                'period' => $period,
                'date' => $date,
                'segment' => (string) (\Piwik\API\Request::getRawSegmentFromRequest() ?: ''),
                'withArrival' => 0,
                'format' => 'original',
            ], []);
            if (!$score instanceof DataTable || $score->getRowsCount() !== 1) {
                return null;
            }
            $row = $score->getFirstRow();

            return ['campaign' => (int) $row->getColumn('campaign_visits'), 'checked' => (int) $row->getColumn('checked_visits')];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** For array_filter: a value that is not the empty string ("0" stays). */
    private static function notEmpty(string $item): bool
    {
        return $item !== '';
    }
}
