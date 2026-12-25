/*!
 * Matomo - free/libre analytics platform
 * @link https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

/*
 * The filter above the findings table of Campaign Score (Ui/FindingTexts::filter): a chip reloads the table with the
 * API parameter findingType (empty: all findings), from the first page. The table keeps the parameter while paging and
 * sorting; the reloaded table shows the pressed chip. Plain script without a build, for Matomo 5.12 to 6.x.
 */
(function () {
    'use strict';

    var RELOAD_GUARD_MS = 30000;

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
        // one reload at a time: a second click while the table loads would be lost
        if (chip.getAttribute('aria-pressed') === 'true' || element.getAttribute('data-fwcs-reloading')) {
            return;
        }
        element.setAttribute('data-fwcs-reloading', '1');
        window.setTimeout(function () {
            element.removeAttribute('data-fwcs-reloading');
        }, RELOAD_GUARD_MS);
        // an empty value is left out of the request: all findings
        var type = chip.getAttribute('data-fwcs-type') || '';
        var keep = {findingType: dataTable.param.findingType, filter_offset: dataTable.param.filter_offset};
        // Matomo puts the reloaded table in the old one's place under a new id: found again through its parent
        var holder = element.parentNode;
        dataTable.param.findingType = type;
        dataTable.param.filter_offset = 0;
        // the keyboard focus stays on the chip of the same type in the reloaded table
        dataTable.reloadAjaxDataTable(true, function (response) {
            dataTable.dataTableLoaded(response, dataTable.workingDivId);
            var chips = (holder || document).querySelectorAll('.fwcs-filter__chip');
            for (var i = 0; i < chips.length; i++) {
                if ((chips[i].getAttribute('data-fwcs-type') || '') === type) {
                    chips[i].focus();
                    break;
                }
            }
        });
        // Matomo read the parameters when the request started; the table keeps its own until a new one replaces it, so a
        // failed request leaves it as it was
        Object.keys(keep).forEach(function (key) {
            if (keep[key] === undefined) {
                delete dataTable.param[key];
            } else {
                dataTable.param[key] = keep[key];
            }
        });
    });
})();

/*
 * A findings table narrower than 600 px on a wide screen (a dashboard widget) gets the phone layout too: the class
 * fwcs-findings--narrow from the table's own width (stylesheets/campaignscore.css). The same for All websites: with less
 * than 600 px of room for its table (a dashboard column, a phone) the class fwcs-allsites--narrow makes it a list of two
 * lines, with the visits and the findings under the website's name and the change under the score, with less than
 * 190 px (four columns at 1024 px) beside the findings (fwcs-allsites--tight); up to 760 px the names get more of the
 * room in the table (fwcs-allsites--snug). Narrower than 240 px (four columns at 1024 px) the score widget
 * shows its largest finding only (fwcs-card--narrow) and the findings table saves room so the points stay in view
 * (fwcs-findings--tight; what a finding cost before wraps from 300 px down, fwcs-findings--small). Container queries would do this in CSS, but Matomo 5's LESS compiler stops at them.
 */
(function () {
    'use strict';

    var NARROW = 600;
    var NARROW_SITES = 600;
    var SNUG_SITES = 760;
    var TIGHT_SITES = 190;
    var SMALL = 300;
    var TIGHT = 240;
    var observer = typeof window.ResizeObserver === 'function' ? new window.ResizeObserver(function (entries) {
        entries.forEach(function (entry) {
            apply(entry.target);
        });
    }) : null;

    function apply(element) {
        if (element.classList.contains('fwcs-allsites')) {
            // the room inside the box's padding (20px each side on the dashboard, none in the report card)
            var style = window.getComputedStyle(element);
            var room = element.clientWidth - parseFloat(style.paddingLeft || '0') - parseFloat(style.paddingRight || '0');
            if (room > 0) {
                // the same with and without the column of the change, so the click that compares does not change the layout
                element.classList.toggle('fwcs-allsites--narrow', room < NARROW_SITES);
                element.classList.toggle('fwcs-allsites--snug', room >= NARROW_SITES && room < SNUG_SITES);
                element.classList.toggle('fwcs-allsites--tight', room < TIGHT_SITES);
                // the small line under a website's name takes the whole width of the table; 1px less, because clientWidth is a
                // rounded number and the line must not reach past the table
                element.style.setProperty('--fwcs-room', (Math.floor(room) - 1) + 'px');
            }
            return;
        }
        var width = element.clientWidth;
        // a hidden table or widget (0 px) keeps its class until it is shown again
        if (width <= 0) {
            return;
        }
        if (element.classList.contains('fwcs-card--widget')) {
            element.classList.toggle('fwcs-card--narrow', width < TIGHT);
            return;
        }
        element.classList.toggle('fwcs-findings--narrow', width < NARROW);
        element.classList.toggle('fwcs-findings--small', width < SMALL);
        element.classList.toggle('fwcs-findings--tight', width < TIGHT);
        // the filter goes where it has nothing to do, but once it is in use (after a click on "All") it stays until the table
        // loads again, so the rows do not jump up later
        if (usesFilter(element)) {
            element.setAttribute('data-fwcs-filter-used', '1');
        }
        element.classList.toggle('fwcs-findings--complete', showsAll(element) && !element.hasAttribute('data-fwcs-filter-used'));
    }

    // every finding of the period on this page of the table, without a filter or a search: nothing to narrow down
    function showsAll(table) {
        var chips = table.querySelector('.fwcs-filter[data-fwcs-total]');
        return !!chips && !!chips.querySelector('.fwcs-filter__chip.is-active[data-fwcs-type=""]')
            && table.querySelectorAll('table.dataTable tbody > tr:not(.subDataTableContainer)').length === parseInt(chips.getAttribute('data-fwcs-total'), 10);
    }

    function usesFilter(table) {
        var chips = table.querySelector('.fwcs-filter');
        return !!chips && chips.contains(document.activeElement);
    }

    var WATCHED = '.fwcs-findings, .fwcs-allsites, .fwcs-card--widget';
    var scheduled = false;
    var observed = [];

    function scan() {
        scheduled = false;
        // tables that paging, sorting or a reload replaced are no longer watched
        observed = observed.filter(function (table) {
            if (document.documentElement.contains(table)) {
                return true;
            }
            if (observer) {
                observer.unobserve(table);
            }
            return false;
        });
        var tables = document.querySelectorAll('.fwcs-findings:not([data-fwcs-width]), .fwcs-allsites:not([data-fwcs-width]), .fwcs-card--widget:not([data-fwcs-width])');
        for (var i = 0; i < tables.length; i++) {
            tables[i].setAttribute('data-fwcs-width', '1');
            apply(tables[i]);
            if (observer) {
                observer.observe(tables[i]);
                observed.push(tables[i]);
            }
        }
    }

    // whether a change of the page added a findings table, an All websites box or a score widget (else the page is not
    // searched: Matomo changes its pages all the time, on every hover over a table row too)
    function addsWatched(mutations) {
        for (var i = 0; i < mutations.length; i++) {
            var added = mutations[i].addedNodes;
            for (var j = 0; j < added.length; j++) {
                var node = added[j];
                if (node.nodeType === 1 && ((node.matches && node.matches(WATCHED)) || (node.querySelector && node.querySelector(WATCHED)))) {
                    return true;
                }
            }
        }
        return false;
    }

    // tables arrive later (widgets, paging and sorting replace them): one scan per frame at most
    function schedule() {
        if (!scheduled) {
            scheduled = true;
            (window.requestAnimationFrame || window.setTimeout)(scan);
        }
    }

    if (typeof window.MutationObserver === 'function') {
        new window.MutationObserver(function (mutations) {
            if (addsWatched(mutations)) {
                schedule();
            }
        }).observe(document.documentElement, {childList: true, subtree: true});
    }
    if (!observer) {
        window.addEventListener('resize', function () {
            var tables = document.querySelectorAll('[data-fwcs-width]');
            for (var i = 0; i < tables.length; i++) {
                apply(tables[i]);
            }
        });
    }
    schedule();
})();

/*
 * The card's next step (Ui/ScoreCard::nextStep): its button scrolls to the findings table of the page and puts the
 * keyboard focus there; while the report page still loads that table, it waits for it. Without a findings table on the
 * page (an embedded card) nothing happens. Its line on what caused the change (Ui/ScoreCard::changeCause) is a link that does the same
 * and shows only these findings (data-fwcs-type); on a dashboard it opens the report page and does it there, once. So does a
 * lower score in the table of all websites (templates/_allSites.twig): another website is another page, which gets to know
 * of the click through sessionStorage.
 */
(function () {
    'use strict';

    var FLASH_MS = 2400;
    var RELOAD_GUARD_MS = 30000;
    var REPORT_PAGE = /[?&]subcategory=FeinwerkCampaignScore_CampaignScore(&|$)/;
    var WAIT_MS = 200;
    var WAIT_TRIES = 150;
    var CLICK_KEY = 'fwcs:shownew';
    var CLICK_MS = 60000;
    // Matomo's own numbers of rows for a table
    var ROWS = [10, 25, 50, 100];

    // the rows of a findings table the button or link is about, marked for FLASH_MS: the first ones (data-rows; subtable rows
    // do not count), or those that cost more or less than in the previous period (data-fwcs-rows, the row's class). Where
    // the first of them lies below the window's edge, it comes into view instead of the table's heading
    function mark(findings, button) {
        var changed = button.getAttribute('data-fwcs-rows');
        var rows = changed === 'more' || changed === 'less'
            ? Array.prototype.slice.call(findings.querySelectorAll('tbody tr.fwcs-row--' + changed))
            : Array.prototype.filter.call(findings.querySelectorAll('tbody tr'), function (tr) {
                return !tr.classList.contains('subDataTableContainer');
            }).slice(0, parseInt(button.getAttribute('data-rows') || '0', 10));
        if (changed && rows.length) {
            var card = findings.closest('.card') || findings.closest('.widget') || findings;
            if (rows[0].getBoundingClientRect().bottom - card.getBoundingClientRect().top > window.innerHeight) {
                rows[0].scrollIntoView({ behavior: isCalm() ? 'auto' : 'smooth', block: 'center' });
            }
        }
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

    // how many rows the table has to show for all rows the link names (data-fwcs-last: the place of the last of them, from 0,
    // by points), 100 at most; 0: it shows enough
    function rowsMissing(button, param) {
        var shown = parseInt(param.filter_limit || '0', 10);
        var last = parseInt(button.getAttribute('data-fwcs-last') || '0', 10);
        if (!button.getAttribute('data-fwcs-rows') || !(shown > 0) || !(last >= shown)) {
            return 0;
        }
        var needed = ROWS.filter(function (rows) {
            return rows > last;
        })[0] || ROWS[ROWS.length - 1];

        return needed > shown ? needed : 0;
    }

    function isCalm() {
        return !!window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    // the findings table once Matomo has set it up, as long as the button is on the page; opened: the button was a link to the
    // report page, so as long as that is the page, and with its score card above the table, which would push it down again
    function whenLoaded(button, tries, opened) {
        var findings = document.querySelector('.fwcs-findings');
        if (opened ? !isOpen(button) : !document.contains(button)) {
            findings = null;
            tries = 0;
        }
        if (findings && (!window.jQuery || window.jQuery(findings).data('uiControlObject'))
            && (!opened || document.querySelector('.fwcs-card:not(.fwcs-card--widget)'))
        ) {
            button.removeAttribute('data-fwcs-waiting');
            show(button, findings);
        } else if (tries > 0) {
            window.setTimeout(function () {
                whenLoaded(button, tries - 1, opened);
            }, WAIT_MS);
        } else {
            button.removeAttribute('data-fwcs-waiting');
        }
    }

    // the pressed filter chip, where the chips show: Matomo gives its headings a place of their own in the tab order, so from
    // the heading the next tab would leave the findings
    function focusChip(findings) {
        var chip = findings.querySelector('.fwcs-filter__chip[aria-pressed="true"]');
        if (chip && chip.offsetParent !== null) {
            chip.focus({ preventScroll: true });
        }
    }

    document.addEventListener('click', function (event) {
        var button = event.target && event.target.closest ? event.target.closest('.fwcs-show-findings, .fwcs-allsites__why') : null;
        if (!button) {
            return;
        }
        if (button.hasAttribute('href') && (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey)) {
            return;
        }
        if (!button.classList.contains('fwcs-show-findings')) {
            remember(button);
            return;
        }
        var findings = document.querySelector('.fwcs-findings');
        if (findings) {
            event.preventDefault();
            show(button, findings);
        } else if (REPORT_PAGE.test(window.location.hash)) {
            // a link to the page it is on would change nothing
            event.preventDefault();
            if (!button.hasAttribute('data-fwcs-waiting')) {
                button.setAttribute('data-fwcs-waiting', '1');
                whenLoaded(button, WAIT_TRIES, false);
            }
        } else if (opensInPlace(button)) {
            // as Matomo's own menu does: only the part after "#" changes, the page does not load anew
            event.preventDefault();
            window.location.hash = button.hash;
            whenLoaded(button, WAIT_TRIES, true);
        } else {
            remember(button);
        }
    });

    // a click on a link that loads the report page anew: that page does the jump, not a later visit or a reload
    function remember(link) {
        try {
            if (REPORT_PAGE.test(link.hash || '')) {
                window.sessionStorage.setItem(CLICK_KEY, [link.getAttribute('data-fwcs-type') || '', Date.now(),
                    link.getAttribute('data-fwcs-rows') || '', link.getAttribute('data-fwcs-last') || ''].join('|'));
            }
        } catch (e) {
            // no storage (private mode, blocked): the page simply starts at the top
        }
    }

    (function () {
        var clicked = null;
        try {
            clicked = (window.sessionStorage.getItem(CLICK_KEY) || '').split('|');
            window.sessionStorage.removeItem(CLICK_KEY);
        } catch (e) {
            return;
        }
        if (clicked.length === 4 && Math.abs(Date.now() - parseInt(clicked[1], 10)) < CLICK_MS) {
            var link = document.createElement('a');
            link.setAttribute('data-fwcs-type', clicked[0]);
            link.setAttribute('data-fwcs-rows', clicked[2]);
            link.setAttribute('data-fwcs-last', clicked[3]);
            whenLoaded(link, WAIT_TRIES, true);
        }
    })();

    // whether the page still is the one the link opened: another choice there takes the filter out of the address
    function isOpen(link) {
        var type = link.getAttribute('data-fwcs-type') || '';
        return REPORT_PAGE.test(window.location.hash) && (type === '' || window.location.hash.indexOf('findingType=' + type) >= 0);
    }

    // Matomo answers with and without index.php in its address
    function folder(path) {
        return path.replace(/index\.php$/, '');
    }

    // whether the link leads to the report page of the Matomo page it is on: a dashboard, no embedded widget
    function opensInPlace(link) {
        return !!link.hash && REPORT_PAGE.test(link.hash) && folder(link.pathname) === folder(window.location.pathname)
            && /[?&]module=CoreHome(&|$)/.test(window.location.search) && /[?&]category=/.test(window.location.hash);
    }

    function show(button, findings) {
        // the report's card with its heading in view, the focus on the heading (it reads the report's name); without a
        // card or heading the table itself, named for screen readers
        var card = findings.closest('.card') || findings.closest('.widget') || findings;
        var heading = card !== findings ? card.querySelector('.card-title, h2, .widgetName') : null;
        var target = heading || findings;
        card.scrollIntoView({ behavior: isCalm() ? 'auto' : 'smooth', block: 'start' });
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
        // the rows the sentence counts, marked for a moment. Sorted otherwise
        // or on another page, or with fewer rows than that takes, the table is shown by points from its first row first; with
        // a filter chip pressed the counted rows are not all there: nothing is marked rather than other rows
        var dataTable = window.jQuery ? window.jQuery(findings).data('uiControlObject') : null;
        var param = dataTable && dataTable.param ? dataTable.param : {};
        // a filter chip or a search narrows the rows: the reload shows all findings again, or those the link is about
        var type = button.getAttribute('data-fwcs-type') || '';
        var narrowed = (param.findingType || '') !== type || param.filter_pattern || param.filter_pattern_recursive;
        var count = parseInt(button.getAttribute('data-rows') || '0', 10);
        var shows = count > 0 || button.hasAttribute('data-fwcs-type');
        var byPoints = !narrowed
            && (!param.filter_sort_column || param.filter_sort_column === 'score_gain')
            && (!param.filter_sort_order || param.filter_sort_order === 'desc')
            && !(parseInt(param.filter_offset || '0', 10) > 0);
        var missing = rowsMissing(button, param);
        if (shows && byPoints && !missing) {
            focusChip(findings);
            mark(findings, button);
        } else if (shows && dataTable && typeof dataTable.reloadAjaxDataTable === 'function'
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
                filter_limit: dataTable.param.filter_limit,
                findingType: dataTable.param.findingType,
                filter_pattern: dataTable.param.filter_pattern,
                filter_pattern_recursive: dataTable.param.filter_pattern_recursive
            };
            // Matomo puts the reloaded table in the old one's place under a new id: found again through its parent
            var holder = findings.parentNode;
            dataTable.param.filter_sort_column = 'score_gain';
            dataTable.param.filter_sort_order = 'desc';
            dataTable.param.filter_offset = 0;
            if (missing) {
                dataTable.param.filter_limit = missing;
            }
            // Matomo leaves empty parameters out of the request: '' for all findings, without a search
            dataTable.param.findingType = type;
            dataTable.param.filter_pattern = '';
            dataTable.param.filter_pattern_recursive = '';
            dataTable.reloadAjaxDataTable(true, function (response) {
                // no scroll of Matomo's own: the heading already is in view
                dataTable.dataTableLoaded(response, dataTable.workingDivId, false);
                var reloaded = holder ? holder.querySelector('.fwcs-findings') : null;
                if (reloaded) {
                    focusChip(reloaded);
                    mark(reloaded, button);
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
    }
})();

/*
 * The number of findings that are fixed or gone in the score card opens a line with their names, and closes it again: they
 * are in no table any more (templates/_scoreCard.twig).
 */
(function () {
    'use strict';

    document.addEventListener('click', function (event) {
        var button = event.target && event.target.closest ? event.target.closest('.fwcs-names-btn') : null;
        var names = button ? document.getElementById(button.getAttribute('aria-controls') || '') : null;
        if (names) {
            names.hidden = !names.hidden;
            button.setAttribute('aria-expanded', names.hidden ? 'false' : 'true');
        }
    });
})();

/*
 * The link of the score card on a dashboard opens the report page with findingType in its address, and Matomo takes it from
 * there again whenever the period changes. Another choice on the page (a filter chip, the card's link or button) ends that:
 * the parameter leaves the address, without a new entry in the browser's history. Matomo's page compares website, period,
 * segment and report, so it loads nothing again.
 */
(function () {
    'use strict';

    document.addEventListener('click', function (event) {
        var choice = event.target && event.target.closest ? event.target.closest('.fwcs-filter__chip, .fwcs-show-findings') : null;
        var before = window.location.href;
        var at = before.indexOf('#');
        var named = at < 0 ? null : before.slice(at).match(/[?&]findingType=([^&]*)/);
        if (!choice || !named || !event.defaultPrevented || typeof window.HashChangeEvent !== 'function') {
            return;
        }
        // the same choice again changes nothing
        if (named[1] === (choice.getAttribute('data-fwcs-type') || '')) {
            return;
        }
        var hash = before.slice(at).replace(/([?&])findingType=[^&]*&?/, '$1').replace(/&$/, '');
        window.history.replaceState(window.history.state, '', before.slice(0, at) + hash);
        // replaceState tells nobody; Matomo reads the new address from this event
        window.dispatchEvent(new window.HashChangeEvent('hashchange', {oldURL: before, newURL: window.location.href}));
    });
})();

/*
 * The empty score card in a dashboard widget: its link to another period (data-fwcs-period, data-fwcs-date) changes the
 * dashboard's period as Matomo's period selector does, and its link to all visits (data-fwcs-segment, empty) leaves the
 * segment as Matomo's segment selector does (the page loads anew), so the user stays on the dashboard. A click with a modifier key
 * or the middle button, a widget outside a dashboard and a Matomo without its URL helper follow the link's address to
 * the report page. Plain script without a build, for Matomo 5.12 to 6.x.
 */
(function () {
    'use strict';

    var COMPARE_DATE_PARAMS = ['comparePeriods', 'comparePeriodType', 'compareDates'];

    document.addEventListener('click', function (event) {
        var link = event.target && event.target.closest ? event.target.closest('a.fwcs-card__longer[data-fwcs-period]') : null;
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        var url = window.CoreHome && window.CoreHome.MatomoUrl;
        if (!url || !url.hashParsed || typeof url.updateLocation !== 'function' || !link.closest('#dashboardWidgetsArea')
            || !window.piwikHelper || typeof window.piwikHelper.isReportingPage !== 'function' || !window.piwikHelper.isReportingPage()
        ) {
            return;
        }
        var hash = url.hashParsed.value || {};
        var params = {};
        Object.keys(hash).forEach(function (key) {
            if (COMPARE_DATE_PARAMS.indexOf(key) === -1) {
                params[key] = hash[key];
            }
        });
        params.period = link.getAttribute('data-fwcs-period');
        params.date = link.getAttribute('data-fwcs-date');
        if (!params.period || !params.date) {
            return;
        }
        if (link.hasAttribute('data-fwcs-segment')) {
            // a segment also sits in the address's query part, which a new hash does not change: Matomo's own way, as
            // its segment selector's "All visits", sets both and loads the page anew
            if (!window.broadcast || typeof window.broadcast.propagateNewPage !== 'function') {
                return;
            }
            var change = 'segment=' + encodeURIComponent(link.getAttribute('data-fwcs-segment'))
                + '&period=' + encodeURIComponent(params.period) + '&date=' + encodeURIComponent(params.date);
            event.preventDefault();
            window.broadcast.propagateNewPage(change, true, change, ['compareSegments', 'comparePeriods', 'compareDates']);
            return;
        }
        event.preventDefault();
        url.updateLocation(params);
    });
}());
