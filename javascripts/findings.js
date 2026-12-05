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

/*
 * The card's next step (Ui/ScoreCard::nextStep): its button scrolls to the findings table of the page and puts the
 * keyboard focus there (Peter, 2026-12-02, item 6). Without a findings table on the page (an embedded card) nothing happens.
 */
(function () {
    'use strict';

    var FLASH_MS = 2400;
    var RELOAD_GUARD_MS = 30000;

    // the first rows of a findings table (subtable rows do not count), marked for FLASH_MS
    function mark(findings, count) {
        var rows = Array.prototype.filter.call(findings.querySelectorAll('tbody tr'), function (tr) {
            return !tr.classList.contains('subDataTableContainer');
        }).slice(0, count);
        rows.forEach(function (tr) {
            tr.classList.remove('fwcs-flash');
            void tr.offsetWidth;
            tr.classList.add('fwcs-flash');
        });
        window.setTimeout(function () {
            rows.forEach(function (tr) {
                tr.classList.remove('fwcs-flash');
            });
        }, FLASH_MS);
    }

    document.addEventListener('click', function (event) {
        var button = event.target && event.target.closest ? event.target.closest('.fwcs-show-findings') : null;
        if (!button) {
            return;
        }
        var findings = document.querySelector('.fwcs-findings');
        if (!findings) {
            return;
        }
        event.preventDefault();
        var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        // the report's card with its heading in view, the focus on the heading (it reads the report's name); without a
        // card or heading the table itself, named for screen readers (UI review 2026-12-02 11:24 F2)
        var card = findings.closest('.card') || findings.closest('.widget') || findings;
        var heading = card !== findings ? card.querySelector('.card-title, h2, .widgetName') : null;
        var target = heading || findings;
        card.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'start' });
        if (!target.hasAttribute('tabindex')) {
            target.setAttribute('tabindex', '-1');
        }
        target.classList.add('fwcs-focus-target');
        if (!heading) {
            if (!findings.hasAttribute('role')) {
                findings.setAttribute('role', 'region');
            }
            if (!findings.hasAttribute('aria-label') && button.getAttribute('data-label')) {
                findings.setAttribute('aria-label', button.getAttribute('data-label'));
            }
        }
        target.focus({ preventScroll: true });
        // the rows the sentence counts, marked for a moment (Peter, 2026-12-02: "go auch für d2 - d4", D2). Sorted otherwise
        // or on another page, the table is shown by points from its first row first ("4-6 go", D4); with a filter chip
        // pressed the counted rows are not all there: nothing is marked rather than other rows
        var dataTable = window.jQuery ? window.jQuery(findings).data('uiControlObject') : null;
        var param = dataTable && dataTable.param ? dataTable.param : {};
        // a filter chip or a search narrows the rows: the reload shows all findings again (Peter, 2026-12-02: "4 und 5
        // auch go", UI review 17:15 D3)
        var narrowed = param.findingType || param.filter_pattern || param.filter_pattern_recursive;
        var count = parseInt(button.getAttribute('data-rows') || '0', 10);
        var byPoints = !narrowed
            && (!param.filter_sort_column || param.filter_sort_column === 'score_gain')
            && (!param.filter_sort_order || param.filter_sort_order === 'desc')
            && !(parseInt(param.filter_offset || '0', 10) > 0);
        if (count > 0 && byPoints) {
            mark(findings, count);
        } else if (count > 0 && dataTable && typeof dataTable.reloadAjaxDataTable === 'function'
            && !findings.hasAttribute('data-fwcs-reloading')
        ) {
            // one reload at a time (a second click while it loads does nothing); the request takes the sort by points,
            // the table object keeps its own until Matomo replaces the table, so a failed request leaves it as it was
            // (Matomo reads the parameters when it starts the request)
            findings.setAttribute('data-fwcs-reloading', '1');
            window.setTimeout(function () {
                findings.removeAttribute('data-fwcs-reloading');
            }, RELOAD_GUARD_MS);
            var keep = {
                filter_sort_column: dataTable.param.filter_sort_column,
                filter_sort_order: dataTable.param.filter_sort_order,
                filter_offset: dataTable.param.filter_offset,
                findingType: dataTable.param.findingType,
                filter_pattern: dataTable.param.filter_pattern,
                filter_pattern_recursive: dataTable.param.filter_pattern_recursive
            };
            // Matomo puts the reloaded table in the old one's place under a new id: found again through its parent
            var holder = findings.parentNode;
            dataTable.param.filter_sort_column = 'score_gain';
            dataTable.param.filter_sort_order = 'desc';
            dataTable.param.filter_offset = 0;
            // Matomo leaves empty parameters out of the request: all findings, without a search
            dataTable.param.findingType = '';
            dataTable.param.filter_pattern = '';
            dataTable.param.filter_pattern_recursive = '';
            dataTable.reloadAjaxDataTable(true, function (response) {
                // no scroll of Matomo's own: the heading already is in view
                dataTable.dataTableLoaded(response, dataTable.workingDivId, false);
                var reloaded = holder ? holder.querySelector('.fwcs-findings') : null;
                if (reloaded) {
                    mark(reloaded, count);
                }
            });
            Object.keys(keep).forEach(function (key) {
                if (keep[key] === undefined) {
                    delete dataTable.param[key];
                } else {
                    dataTable.param[key] = keep[key];
                }
            });
        }
    });
})();

/*
 * The score widget's pointer (Ui/IdPatternUi::offerPointer, shown only where the findings widget beside carries the
 * offer): its button leads to that offer's button and puts the keyboard focus there (UI review 2026-12-02 17:15 D1).
 */
(function () {
    'use strict';

    var POINTED_MS = 2400;

    var TARGETS = {
        markAll: '.fwcs-findings .fwcs-idpattern--numbers .fwcs-accept-all-btn',
        pattern: '.fwcs-findings .fwcs-idpattern--question .fwcs-idpattern-btn'
    };

    document.addEventListener('click', function (event) {
        var button = event.target && event.target.closest ? event.target.closest('.fwcs-pointer-btn') : null;
        if (!button) {
            return;
        }
        var selector = TARGETS[button.getAttribute('data-offer') || ''];
        // a findings widget that is not minimised first, as the stylesheet decides where the pointer shows
        var target = selector
            ? (document.querySelector('.widget:not(.hiddenContent) ' + selector) || document.querySelector(selector))
            : null;
        if (!target) {
            return;
        }
        event.preventDefault();
        var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        target.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'center' });
        target.focus({ preventScroll: true });
        // a focus moved by script shows no ring after a mouse click: the target is marked for a moment
        target.classList.add('fwcs-pointed');
        // a second click starts the moment again
        window.clearTimeout(target.fwcsPointed);
        target.fwcsPointed = window.setTimeout(function () {
            target.classList.remove('fwcs-pointed');
        }, POINTED_MS);
    });
})();
