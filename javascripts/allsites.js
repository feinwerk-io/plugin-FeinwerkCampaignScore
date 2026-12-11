/*!
 * Matomo - free/libre analytics platform
 * @link https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

/*
 * "Campaign Score of all websites" with many websites: the table is read only on a click on its button (the reports of
 * up to 100 websites), then this box is replaced by the table the widget renders (templates/_allSites.twig). Plain
 * script without a build, for Matomo 5.0 to 6.x.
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
