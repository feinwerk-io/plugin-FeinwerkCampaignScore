/*!
 * Matomo - free/libre analytics platform
 * @link https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

/*
 * "Campaign Score over time" on a fixed axis from 0 to 100 %: Matomo scales a graph's axis to its data, so a website at
 * 0 % drew its line on the axis itself and one at 67 % got an axis up to 90 %. With the whole scale, changes read in
 * proportion. Only the percent axes of this plugin's score graph change; any other graph, and a count shown in the same
 * graph, keep Matomo's axis. Matomo's evolution graph copies its methods when it is defined, so its own prototype is
 * the one to extend.
 */
(function () {
    'use strict';

    // the labels 0, 50 and 100 %; the plot runs a little past both ends (unlabelled ticks), so a line at 0 % or 100 %
    // lies inside the plot and not on its frame
    var TICKS = [-5, 0, 50, 100, 105];

    function isScoreGraph(graph) {
        var param = graph && graph.param;

        return !!param && param.module === 'FeinwerkCampaignScore' && param.action === 'getScore';
    }

    // Matomo's format of a percent axis in the user's language: "%s%", "%s %", "%%s" ...
    function isPercentAxis(axis) {
        var format = axis && axis.tickOptions && axis.tickOptions.formatString;

        return typeof format === 'string' && format.indexOf('%s') !== -1 && format.replace('%s', '').indexOf('%') !== -1;
    }

    // the margins get no label; the other ticks keep Matomo's formatter
    function labelInside(tickOptions) {
        if (tickOptions.fwcsInside) {
            return;
        }
        var base = tickOptions.formatter;
        tickOptions.formatter = function (format, value) {
            if (value < 0 || value > 100) {
                return '';
            }

            return typeof base === 'function' ? base(format, value) : String(format).replace('%s', value);
        };
        tickOptions.fwcsInside = true;
    }

    function extend() {
        var ui = typeof window.require === 'function' ? window.require('piwik/UI') : null;
        var Graph = ui && ui.JqplotEvolutionGraphDataTable;
        if (!Graph || !Graph.prototype || typeof Graph.prototype.setYTicksForAxis !== 'function') {
            return false;
        }
        if (Graph.prototype.fwcsFixedScoreAxis) {
            return true;
        }
        var original = Graph.prototype.setYTicksForAxis;
        Graph.prototype.setYTicksForAxis = function (axisName, axis) {
            original.apply(this, arguments);
            if (isScoreGraph(this) && isPercentAxis(axis)) {
                axis.ticks = TICKS.slice();
                axis.min = TICKS[0];
                axis.max = TICKS[TICKS.length - 1];
                labelInside(axis.tickOptions);
            }
        };
        Graph.prototype.fwcsFixedScoreAxis = true;

        return true;
    }

    // Matomo's graph scripts may come after this one in the page's script bundle
    if (!extend() && window.jQuery) {
        window.jQuery(extend);
    }
})();
