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
use Piwik\Period\Range;
use Piwik\Plugins\CoreVisualizations\Visualizations\JqplotGraph\Evolution;
use Piwik\Site;
use Piwik\Version;

/**
 * Matomo's evolution graph for "Campaign Score over time" (Reports/GetScore.php), with no point for a period without
 * campaign visits instead of 0 % (Ui/ScoreGaps.php). Everything else is Matomo's own graph, with its id graphEvolution.
 * It is not in the plugin's Visualizations folder, so Matomo never lists it as a visualization of its own (no footer
 * icon, no other report can choose it): the event ViewDataTable.filterViewDataTable puts it in place of Matomo's graph
 * for this report's requests only (FeinwerkCampaignScore::useScoreEvolution(), Ui/ScoreUnit::visualizations()), so
 * widgets and dashboards that ask for graphEvolution keep their ids and get it as well. If a later Matomo lists the
 * visualizations before that event, the report simply shows Matomo's graph again.
 */
class ScoreEvolution extends Evolution
{
    /**
     * Matomo reads these of every visualization outside CoreVisualizations; the same icon and title as its own evolution
     * graph, whose place this one takes
     */
    public const FOOTER_ICON = 'icon-evolution';
    public const FOOTER_ICON_TITLE = 'General_EvolutionOverPeriod';

    /**
     * @var bool whether the user's own limit (chosen under the graph, or remembered by Matomo) sets the number of
     *           periods: then the graph keeps its grid, because Matomo shows the limit control only under a graph
     */
    private $ownLimit = false;

    public function beforeRender()
    {
        parent::beforeRender();
        try {
            if (is_array($this->config->footer_icons)) {
                $this->config->footer_icons = ScoreGaps::footerIcons($this->config->footer_icons, static::getViewDataTableId());
            }
        } catch (\Throwable $e) {
            // Matomo's footer stays
        }
    }

    /**
     * The graph starts at the first period with campaign visits: Matomo asks for that many periods, so its labels, the
     * annotations and the limit under the graph agree. Only while the user has chosen no limit of their own, never for
     * a comparison or a range; Matomo's default on any error.
     */
    public function beforeLoadDataTable()
    {
        try {
            $period = (string) Common::getRequestVar('period', '', 'string');
            $param = self::getLastNParamName($period);
            $this->ownLimit = Common::getRequestVar($param, '', 'string') !== '' || isset($this->config->custom_parameters[$param]);
            if (!$this->isComparing() && in_array($period, ['day', 'week', 'month', 'year'], true) && !$this->ownLimit) {
                $idSite = (int) Common::getRequestVar('idSite', 0, 'int');
                $date = (string) Common::getRequestVar('date', 'today', 'string');
                if ($idSite > 0 && strpos($date, ',') === false && !preg_match('/^(last|previous)\d+$/', $date)) {
                    $lastN = self::getDefaultLastN($period);
                    $types = Request::processRequest('Referrers.getReferrerType', [
                        'idSite' => $idSite,
                        'period' => $period,
                        // @phpstan-ignore argument.type (Range needs the string "lastN", as Matomo's own Evolution passes it)
                        'date' => Range::getRelativeToEndDate($period, 'last' . $lastN, $date, new Site($idSite)),
                        'segment' => (string) Request::getRawSegmentFromRequest(),
                        'filter_limit' => -1,
                        'disable_generic_filters' => 1,
                        'format_metrics' => 0,
                        'totals' => 0,
                    ], []);
                    if ($types instanceof DataTable\Map) {
                        // Matomo 5's limit control shows only its own numbers
                        $choices = version_compare(Version::VERSION, '6.0.0-b1', '<') ? ScoreGaps::MATOMO5_LIMITS[$period] : [];
                        $this->config->custom_parameters[$param] = ScoreGaps::shorterLastN($lastN, ScoreGaps::firstWithVisits($types), $choices);
                    }
                }
            }
        } catch (\Throwable $e) {
            // Matomo's own number of periods
        }

        parent::beforeLoadDataTable();
    }

    /**
     * Where no period of the range has a score (no campaign visits that could be checked), Matomo's one line "There is
     * no data for this report." instead of a grid of empty periods. Only for Matomo's own number of periods: Matomo
     * shows the limit control only under a graph, so where the user has chosen a limit the grid stays and the range can
     * still be changed. A comparison keeps Matomo's graph.
     */
    protected function isThereDataToDisplay()
    {
        try {
            if (!$this->ownLimit && !$this->isComparing() && ScoreGaps::noneScored(ScoreGaps::missing($this->dataTable))) {
                return false;
            }
        } catch (\Throwable $e) {
            // Matomo's own decision
        }

        return parent::isThereDataToDisplay();
    }

    public function getGraphData($dataTable, $properties)
    {
        $graph = parent::getGraphData($dataTable, $properties);
        try {
            if (!is_array($graph)) {
                return $graph;
            }

            $label = $properties['translations'][ScoreGaps::COLUMN] ?? null;
            if ($this->isComparing()) {
                // each compared series without a point where its period has no score (Matomo would draw 0 %)
                return is_string($label) ? ScoreGaps::applyCompared($graph, ScoreGaps::missingCompared($dataTable, $label)) : $graph;
            }

            return ScoreGaps::apply($graph, ScoreGaps::missing($dataTable), is_string($label) ? $label : null);
        } catch (\Throwable $e) {
            return $graph;
        }
    }
}
