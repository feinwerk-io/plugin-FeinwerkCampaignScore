/*!
 * Matomo - free/libre analytics platform
 * @link https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

/*
 * The filter above the findings table of Campaign Score (Ui/FindingTexts::filter): a chip reloads the table with the
 * API parameter findingType (empty: all findings), from the first page. The table keeps the parameter while paging and
 * sorting; the reloaded table shows the pressed chip. Plain script without a build, for Matomo 5.0 to 6.x.
 */
(function () {
    'use strict';

    document.addEventListener('click', function (event) {
        var chip = event.target && event.target.closest ? event.target.closest('.fwcs-filter__chip') : null;
        if (!chip || !window.jQuery) {
            return;
        }
        var element = chip.closest('div.dataTable');
        var dataTable = element ? window.jQuery(element).data('uiControlObject') : null;
        if (!dataTable || !dataTable.param || typeof dataTable.reloadAjaxDataTable !== 'function') {
            return;
        }
        event.preventDefault();
        if (chip.getAttribute('aria-pressed') === 'true') {
            return;
        }
        // an empty value is left out of the request: all findings
        var type = chip.getAttribute('data-fwcs-type') || '';
        dataTable.param.findingType = type;
        dataTable.param.filter_offset = 0;
        // the keyboard focus stays on the chip of the same type in the reloaded table (UI review 2026-11-26 F5)
        dataTable.reloadAjaxDataTable(true, function (response) {
            dataTable.dataTableLoaded(response, dataTable.workingDivId);
            var root = document.getElementById(dataTable.workingDivId) || document;
            var chips = root.querySelectorAll('.fwcs-filter__chip');
            for (var i = 0; i < chips.length; i++) {
                if ((chips[i].getAttribute('data-fwcs-type') || '') === type) {
                    chips[i].focus();
                    break;
                }
            }
        });
    });
})();

/*
 * A findings table narrower than 600 px on a wide screen (a dashboard widget) gets the phone layout too: the class
 * fwcs-findings--narrow from the table's own width (stylesheets/campaignscore.css). Container queries would do this in CSS,
 * but Matomo 5's LESS compiler stops at them (UI review 2026-12-01 F3; Peter, 2026-12-01: "Jetzt mitbeheben").
 */
(function () {
    'use strict';

    var NARROW = 600;
    var observer = typeof window.ResizeObserver === 'function' ? new window.ResizeObserver(function (entries) {
        entries.forEach(function (entry) {
            apply(entry.target);
        });
    }) : null;

    function apply(element) {
        var width = element.clientWidth;
        // a hidden table (0 px) keeps its class until it is shown again
        if (width > 0) {
            element.classList.toggle('fwcs-findings--narrow', width < NARROW);
        }
    }

    var scheduled = false;

    function scan() {
        scheduled = false;
        var tables = document.querySelectorAll('.fwcs-findings:not([data-fwcs-width])');
        for (var i = 0; i < tables.length; i++) {
            tables[i].setAttribute('data-fwcs-width', '1');
            apply(tables[i]);
            if (observer) {
                observer.observe(tables[i]);
            }
        }
    }

    // tables arrive later (widgets, paging and sorting replace them): one scan per frame at most
    function schedule() {
        if (!scheduled) {
            scheduled = true;
            (window.requestAnimationFrame || window.setTimeout)(scan);
        }
    }

    if (typeof window.MutationObserver === 'function') {
        new window.MutationObserver(schedule).observe(document.documentElement, {childList: true, subtree: true});
    }
    if (!observer) {
        window.addEventListener('resize', function () {
            var tables = document.querySelectorAll('.fwcs-findings[data-fwcs-width]');
            for (var i = 0; i < tables.length; i++) {
                apply(tables[i]);
            }
        });
    }
    schedule();
})();
