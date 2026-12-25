/*!
 * Matomo - free/libre analytics platform
 * @link https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

/*
 * "Campaign Score of all websites" with many websites: the table is read only on a click on its button (the reports of
 * up to 100 websites), then this box is replaced by the table the widget renders (templates/_allSites.twig). Plain
 * script without a build, for Matomo 5.12 to 6.x.
 */
(function ($) {
    'use strict';

    if (typeof $ === 'undefined') {
        return;
    }

    // the websites without campaign visits: one line that opens and closes them
    $(document).on('click', '.fwcs-allsites__more', function () {
        var $button = $(this);
        var $rows = $button.closest('.fwcs-allsites').find('.fwcs-allsites__empty');
        var open = $button.attr('aria-expanded') === 'true';
        $rows.prop('hidden', open);
        $button.attr('aria-expanded', open ? 'false' : 'true').text($button.attr(open ? 'data-show' : 'data-hide') || '');
    });

    // a click on a heading sorts the websites by it: first the ones that need work, the largest numbers or from A to Z
    // (data-first of the heading), a second click turns it round. Cells without a value stay at the end, equal ones keep
    // their order; the line that opens the websites without campaign visits stays where it is
    $(document).on('click', '.fwcs-allsites__sort', function () {
        var heading = $(this).closest('th')[0];
        var now = heading.getAttribute('aria-sort');
        sortBy(heading, now ? (now === 'ascending' ? 'descending' : 'ascending') : (heading.getAttribute('data-first') || 'descending'));
    });

    // the same choice above the list of a narrow box, which has no headings. The change to the previous period before it is
    // compared: the link above does that, then the websites come in this order (fwcsWanted), unless another one is chosen
    // while it loads
    $(document).on('change', '.fwcs-allsites__sortby select', function () {
        var $box = $(this).closest('.fwcs-allsites');
        var heading = $box.find('th[data-column="' + this.value + '"]')[0];
        $box.data('fwcsWanted', heading ? '' : this.value);
        if (heading) {
            sortBy(heading, heading.getAttribute('data-first') || 'descending');
        } else {
            nameChoice(this, this.options[this.selectedIndex].text);
            // nothing happens while it already loads: the button is disabled
            $box.find('.fwcs-allsites__compare').trigger('click');
        }
    });

    // the name of the order in the place of the list to choose from; without an option that is true (an order turned round
    // by a second click on the heading) it is the plain name of the column, and "Sort by:" stands before it
    function nameChoice(choice, name) {
        $(choice).siblings('.fwcs-allsites__chosen').text(name);
        var $label = $(choice).closest('label').children('span').first();
        var isOption = choice.selectedIndex >= 0;
        $label.toggleClass('fwcs-unseen', isOption);
        if (isOption) {
            $(choice).removeAttr('aria-label');
        } else {
            // the choice has no value then that a screen reader could say
            $(choice).attr('aria-label', $.trim($label.text()) + ' ' + name);
        }
    }

    // the choice says the order in which the websites stand
    function showOrder(heading, order) {
        var choice = $(heading).closest('.fwcs-allsites').find('.fwcs-allsites__sortby select')[0];
        if (choice) {
            // an option says what comes first ("Lowest score first"), which is not true for an order turned round
            choice.value = order === (heading.getAttribute('data-first') || 'descending') ? heading.getAttribute('data-column') : '';
            var option = choice.options[choice.selectedIndex];
            nameChoice(choice, option ? option.text : $.trim($(heading).text()));
        }
    }

    function sortBy(heading, order) {
        var table = $(heading).closest('table')[0];
        var turn = order === 'ascending' ? 1 : -1;
        var column = heading.cellIndex;

        function value(row) {
            var cell = row.cells[column];
            if (!cell) {
                return '';
            }
            // the website's name without the small line below it, which narrow lists show
            var name = cell.querySelector('a, span');
            return cell.hasAttribute('data-sort') ? cell.getAttribute('data-sort') : $.trim(name ? name.textContent : cell.textContent);
        }

        $(table).find('th[aria-sort]').removeAttr('aria-sort');
        heading.setAttribute('aria-sort', order);
        showOrder(heading, order);
        $(table).children('tbody').each(function () {
            var body = this;
            var fold = $(body).children('.fwcs-allsites__fold')[0] || null;
            $(body).children('tr').not('.fwcs-allsites__fold').get().map(function (row, place) {
                var cell = row.cells[column];
                var text = value(row);
                return {row: row, place: place, value: cell && cell.hasAttribute('data-sort') && text !== '' ? parseFloat(text) : text};
            }).sort(function (a, b) {
                if (a.value === '' || b.value === '') {
                    return (a.value === '' ? 1 : 0) - (b.value === '' ? 1 : 0) || a.place - b.place;
                }
                var by = typeof a.value === 'number' ? a.value - b.value
                    : a.value.localeCompare(b.value, document.documentElement.lang || undefined, {numeric: true, sensitivity: 'base'});
                return by * turn || a.place - b.place;
            }).forEach(function (entry) {
                body.insertBefore(entry.row, fold);
            });
        });
    }

    // the table on a click (many websites), and the trend per website on a second click (fwcs_compare)
    $(document).on('click', '.fwcs-allsites__load, .fwcs-allsites__compare', function (event) {
        var $button = $(this);
        // a mouse or touch click counts its clicks (detail), a key that presses the button does not
        var byPointer = !!(event && event.originalEvent ? event.originalEvent.detail : event && event.detail);
        var compare = $button.hasClass('fwcs-allsites__compare');
        var $box = $button.closest('.fwcs-allsites');
        var $status = $box.find('.fwcs-allsites__status');
        var label = $button.text();

        // whether the keyboard is in the choice of the order, which asks for the comparison, too
        function isInChoice() {
            return $(document.activeElement).closest('.fwcs-allsites__sortby').closest('.fwcs-allsites').is($box);
        }

        function fail() {
            if (compare) {
                $button.text(label).css({minWidth: '', minHeight: ''});
            }
            $status.removeClass('fwcs-unseen').text($button.attr('data-error') || '');
            $button.prop('disabled', false);
            if ($box.data('fwcsWanted')) {
                // the websites stand as before, and the choice says so again
                $box.data('fwcsWanted', '');
                var now = $box.find('th[aria-sort]')[0];
                var choice = $box.find('.fwcs-allsites__sortby select')[0];
                if (now) {
                    showOrder(now, now.getAttribute('aria-sort'));
                } else if (choice) {
                    // no heading is marked where no website has unclean visits: what the choice said with the page
                    choice.selectedIndex = Math.max(0, $(choice).children().get().findIndex(function (option) {
                        return option.defaultSelected;
                    }));
                    nameChoice(choice, choice.options[choice.selectedIndex].text);
                }
            }
            // a disabled button loses the keyboard focus: it goes back where the click was
            if (!isInChoice()) {
                $button.trigger('focus');
            }
        }

        function show(html) {
            // the widget's own markup (scripts are not run); found at the top or inside a wrapper
            var $nodes = $($.parseHTML(String(html || '').trim()));
            var $table = $nodes.filter('.fwcs-allsites').add($nodes.find('.fwcs-allsites')).first();
            // an answer that only says it could not be read must not take the place of the list that is there
            if ($table.length !== 1 || $table.find('.fwcs-allsites__load').length > 0 || (compare && $table.find('.fwcs-allsites__table').length === 0)) {
                fail();
                return;
            }
            // compared with the previous period the websites keep the order chosen before (the table has one more column then)
            var before = $box.find('th[aria-sort]')[0];
            // or the one that asked for the comparison
            var wanted = $box.data('fwcsWanted');
            var inChoice = isInChoice();
            // the layout for this room at once, before javascripts/findings.js measures the new table: the choice can take the
            // focus only where it shows
            ['narrow', 'snug', 'tight'].forEach(function (layout) {
                $table.toggleClass('fwcs-allsites--' + layout, $box.hasClass('fwcs-allsites--' + layout));
            });
            $table[0].style.setProperty('--fwcs-room', $box[0].style.getPropertyValue('--fwcs-room'));
            $box.replaceWith($table);
            var asked = wanted ? $table.find('th[data-column="' + wanted + '"]')[0] : null;
            var same = asked || (before ? $table.find('th[data-column="' + before.getAttribute('data-column') + '"]')[0] : null);
            if (same && $(same).children('.fwcs-allsites__sort').length > 0) {
                sortBy(same, asked ? asked.getAttribute('data-first') || 'descending' : before.getAttribute('aria-sort'));
            }
            // the keyboard focus moves to the new table instead of the start of the page; after a mouse click without
            // Matomo's frame (it marks every focus)
            $table.attr('tabindex', '-1');
            // named by what it is compared with, which a screen reader then says
            var note = $table.find('.fwcs-allsites__compared').text();
            if (note) {
                $table.attr({role: 'region', 'aria-label': note});
            }
            $table.toggleClass('fwcs-allsites--quiet-focus', byPointer || !!wanted);
            // from the choice back into the choice
            var $choice = inChoice ? $table.find('.fwcs-allsites__sortby select') : $();
            ($choice.length > 0 ? $choice : $table).trigger('focus');
        }

        if (compare) {
            // the link itself says that it loads, as wide and as high as before, so the list below stays where it is; the
            // line beside it says it to screen readers only
            $button.css({minWidth: $button.outerWidth() + 'px', minHeight: $button.outerHeight() + 'px'}).text($button.attr('data-loading') || label);
        }
        $button.prop('disabled', true);
        $status.toggleClass('fwcs-unseen', compare).text($button.attr('data-loading') || '');

        // Matomo's request helper adds website, period, date and segment of the page and, in an embedded dashboard
        // or framed page, the token (there is no session there)
        if (typeof window.ajaxHelper === 'function') {
            var request = new window.ajaxHelper();
            var params = {module: 'FeinwerkCampaignScore', action: 'getAllSites', fwcs_load: 1};
            if (compare) {
                params.fwcs_compare = 1;
            }
            // embedded in another page: the loaded table has no links into Matomo either
            if (/[?&]disableLink=1(&|$)/.test($button.attr('data-url') || '')) {
                params.disableLink = 1;
            }
            request.addParams(params, 'get');
            request.setFormat('html');
            request.setCallback(show);
            request.setErrorCallback(fail);
            var sent = request.send();
            if (sent && typeof sent.catch === 'function') {
                sent.catch(function () {});
            }
            return;
        }
        $.ajax({url: $button.attr('data-url'), dataType: 'html', cache: false}).done(show).fail(fail);
    });
})(window.jQuery);

/*
 * On a dashboard "Show scores" is filled as the widget's only action. While a widget there offers the click that raises
 * the score (the buttons for campaign names of digits only), it takes the quiet outlined look of the report page, so that
 * offer stands out. Widgets arrive one by one: checked before the browser draws them.
 */
(function () {
    'use strict';

    var OFFER = '.fwcs-idpattern-btn, .fwcs-accept-all-btn';
    // only a change that adds a button of the dashboard or an offer is looked at (Matomo changes its pages all the time)
    var WATCHED = OFFER + ', .fwcs-allsites__load';
    var scheduled = false;

    function quiet() {
        scheduled = false;
        var area = document.getElementById('dashboardWidgetsArea');
        if (!area || !area.querySelector(OFFER)) {
            return;
        }
        var buttons = area.querySelectorAll('.fwcs-allsites__load.fwcs-primary');
        for (var i = 0; i < buttons.length; i++) {
            buttons[i].classList.remove('btn');
            buttons[i].classList.remove('fwcs-primary');
            buttons[i].classList.add('fwcs-row-btn');
        }
    }

    function schedule() {
        if (!scheduled) {
            scheduled = true;
            (window.requestAnimationFrame || window.setTimeout)(quiet);
        }
    }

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

    if (typeof window.MutationObserver === 'function') {
        new window.MutationObserver(function (mutations) {
            if (addsWatched(mutations)) {
                schedule();
            }
        }).observe(document.documentElement, {childList: true, subtree: true});
    }
    schedule();
})();
