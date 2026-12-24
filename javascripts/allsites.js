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

    // the table on a click (many websites), and the trend per website on a second click (fwcs_compare)
    $(document).on('click', '.fwcs-allsites__load, .fwcs-allsites__compare', function (event) {
        var $button = $(this);
        // a mouse or touch click counts its clicks (detail), a key that presses the button does not
        var byPointer = !!(event && event.originalEvent ? event.originalEvent.detail : event && event.detail);
        var compare = $button.hasClass('fwcs-allsites__compare');
        var $box = $button.closest('.fwcs-allsites');
        var $status = $box.find('.fwcs-allsites__status');

        function fail() {
            $status.text($button.attr('data-error') || '');
            $button.prop('disabled', false);
            // a disabled button loses the keyboard focus: it goes back where the click was
            $button.trigger('focus');
        }

        function show(html) {
            // the widget's own markup (scripts are not run); found at the top or inside a wrapper
            var $nodes = $($.parseHTML(String(html || '').trim()));
            var $table = $nodes.filter('.fwcs-allsites').add($nodes.find('.fwcs-allsites')).first();
            if ($table.length !== 1 || $table.find('.fwcs-allsites__load').length > 0) {
                fail();
                return;
            }
            $box.replaceWith($table);
            // the keyboard focus moves to the new table instead of the start of the page; after a mouse click without
            // Matomo's frame (it marks every focus)
            $table.attr('tabindex', '-1');
            // named by what it is compared with, which a screen reader then says
            var note = $table.find('.fwcs-allsites__compared').text();
            if (note) {
                $table.attr({role: 'region', 'aria-label': note});
            }
            $table.toggleClass('fwcs-allsites--quiet-focus', byPointer);
            $table.trigger('focus');
        }

        $button.prop('disabled', true);
        $status.text($button.attr('data-loading') || '');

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
