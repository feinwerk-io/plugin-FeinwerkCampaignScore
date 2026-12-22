/*!
 * Matomo - free/libre analytics platform
 * @link https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

/*
 * The banner place beside the Campaign Score card pauses through the kit since 6.2.0 / 5.7.0 (javascripts/promocard.js 5,
 * pausable place "fwcs-guide"). 6.1.0 and 5.6.0 kept the pause in localStorage fwcs:bannerplace:paused; this carries
 * such a pause over to the kit's key once, so a place closed before the update stays empty for the rest of its 30 days.
 * Runs at load, before the report arrives. Remove it once no supported version writes the old key (from 6.3.0 / 5.8.0).
 */
(function () {
    'use strict';

    var OLD = 'fwcs:bannerplace:paused';
    var KIT = 'fwpromo:place:fwcs-guide:paused';
    try {
        var since = window.localStorage.getItem(OLD);
        if (since) {
            if (!window.localStorage.getItem(KIT)) {
                window.localStorage.setItem(KIT, since);
            }
            window.localStorage.removeItem(OLD);
        }
    } catch (e) {
        // blocked storage: nothing was stored either
    }
})();

/*
 * Where the score card and the banner place stack (up to 1000px: phones, tablets, narrow windows) the findings come
 * before the place: it (the guide and the banners that follow it) moves from beside the score card to the end of the
 * findings widget, so the list of what to fix starts right under the score; on wider screens it goes back beside the
 * card. The place itself moves (not a copy), with its rotation and its x. Matomo announces every loaded widget
 * (widget:loaded); the findings and the score card arrive in either order.
 */
(function () {
    'use strict';

    // the width up to which the score card and the place stack (stylesheets/guide.css: max-width 1000px)
    var NARROW = '(max-width: 1000px)';
    var AFTER = 'fwcs-split__side--after';

    function findingsContent(split) {
        var page = split.closest('.reporting-page');
        var findings = page ? page.querySelector('.fwcs-findings') : null;

        return findings ? findings.closest('.theWidgetContent') : null;
    }

    function place(narrow) {
        var split = document.querySelector('.reporting-page .fwcs-split');
        var page = split ? split.closest('.reporting-page') : null;
        var side = page ? page.querySelector('.fwcs-split__side') : null;
        if (!side) {
            return;
        }
        if (narrow) {
            var content = findingsContent(split);
            if (content && side.parentNode !== content) {
                // a score card loaded again brings its own place: one place on the page
                Array.prototype.forEach.call(content.querySelectorAll('.' + AFTER), function (old) {
                    old.parentNode.removeChild(old);
                });
                side.classList.add(AFTER);
                content.appendChild(side);
            }
        } else if (side.parentNode !== split) {
            side.classList.remove(AFTER);
            split.appendChild(side);
        }
    }

    if (!window.matchMedia) {
        return;
    }
    var query = window.matchMedia(NARROW);
    var update = function () {
        try {
            place(query.matches);
        } catch (e) {
            // the page keeps the banner beside the score card
        }
    };
    if (query.addEventListener) {
        query.addEventListener('change', update);
    } else if (query.addListener) {
        query.addListener(update);
    }
    var listen = function () {
        if (window.piwik && typeof window.piwik.on === 'function') {
            window.piwik.on('widget:loaded', update);
        }
        update();
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', listen);
    } else {
        listen();
    }
})();

/*
 * After a mouse click on a banner's x the kit moves the focus to the next control after the place, often a heading, and
 * Matomo frames it with dots. Whoever closes with the mouse needs no frame; after the keyboard it stays. The kit answers
 * the click at the window, so this listens there too and looks once the focus has moved, before the page is painted.
 */
(function () {
    'use strict';

    // no outline while the element has the focus (stylesheets/campaignscore.css)
    var QUIET = 'fwcs-focus-target';

    window.addEventListener('click', function (event) {
        var button = event.target && event.target.closest ? event.target.closest('.fwcs-banner__close') : null;
        // a key press on the x has no click count
        if (!button || !event.detail || !window.requestAnimationFrame) {
            return;
        }
        window.requestAnimationFrame(function () {
            var target = document.activeElement;
            if (!target || target === document.body || target === button || target.classList.contains(QUIET)) {
                return;
            }
            target.classList.add(QUIET);
            target.addEventListener('blur', function quiet() {
                target.removeEventListener('blur', quiet);
                target.classList.remove(QUIET);
            });
        });
    }, true);
})();
