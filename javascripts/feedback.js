/*!
 * Matomo - free/libre analytics platform
 * @link https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

/*
 * Feedback question under the Campaign Score report and in its dashboard widget (Feinwerk feedback kit;
 * markup in templates/_feedback.twig): thumbs up or down go to the API
 * method sendFeedback, the Matomo server talks to Feinwerk, never the browser. Plain script without a build and
 * without jQuery (only Matomo's own tooltip is closed through it). Reports arrive and reload after the page (widgets,
 * sorting, goal views), so new bars are prepared through a MutationObserver and clicks are caught at the document.
 */
(function () {
    'use strict';

    var PLUGIN = 'FeinwerkCampaignScore';

    /** localStorage: this browser's vote per question and plugin version (a convenience only) */
    function storageKey(topic) {
        return 'fwcs.feedback.' + topic;
    }

    function storedVote(topic, version) {
        try {
            var stored = JSON.parse(window.localStorage.getItem(storageKey(topic)) || '{}');
            return stored.version === version && (stored.vote === 'up' || stored.vote === 'down') ? stored.vote : '';
        } catch (e) {
            return '';
        }
    }

    // Matomo's tooltip (jQuery UI) closes when the pointer or the focus leaves the thumb; a disabled button reports
    // neither, and the tooltip stayed over the row. Told to the thumb alone: for the widget around it the pointer is still
    // inside. The name for screen readers is the aria-label.
    function closeTooltip(thumb) {
        if (window.jQuery) {
            window.jQuery(thumb).triggerHandler('mouseleave');
            window.jQuery(thumb).triggerHandler('focusout');
        }
        thumb.removeAttribute('title');
    }

    function show(bar, vote) {
        Array.prototype.forEach.call(bar.querySelectorAll('.fwcs-feedback__thumb'), function (thumb) {
            var chosen = thumb.getAttribute('data-vote') === vote;
            closeTooltip(thumb);
            thumb.disabled = true;
            thumb.classList.toggle('is-chosen', chosen);
            thumb.setAttribute('aria-pressed', chosen ? 'true' : 'false');
        });
        var thanks = bar.querySelector('.fwcs-feedback__thanks');
        bar.classList.remove('has-write-link');
        if (thanks) {
            thanks.textContent = bar.getAttribute(vote === 'up' ? 'data-thanks-up' : 'data-thanks-down') || '';
            if (vote === 'down') {
                writeLink(bar, thanks);
            }
        }
        // one line: the thanks takes the place of question and thumbs (stylesheets/feedback.css)
        bar.classList.add('is-voted');
        fit(bar);
    }

    // after a thumb down the thanks ends with the link to the support, in place of the support link beside it
    function writeLink(bar, thanks) {
        var support = bar.querySelector('.fwcs-feedback__support');
        var text = bar.getAttribute('data-thanks-link');
        if (!support || !text) {
            return;
        }
        var lead = document.createElement('span');
        lead.className = 'fwcs-feedback__lead';
        lead.textContent = thanks.textContent + ' ';
        var link = document.createElement('a');
        link.className = 'fwcs-feedback__write';
        link.href = support.href;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        link.title = support.title;
        link.textContent = text;
        thanks.textContent = '';
        thanks.appendChild(lead);
        thanks.appendChild(link);
        bar.classList.add('has-write-link');
    }

    // A row that leaves the question less than ROOM px and cuts it shows the short question and the support link as its icon
    // (is-narrow, stylesheets/feedback.css). After a vote the icon makes room as soon as the thanks is cut; after
    // a thumb down the link in it stays alone. Measured without the class; a hidden row has no width at
    // all and is measured when it appears.
    var ROOM = 160;
    function fit(bar) {
        bar.classList.remove('is-narrow');
        var voted = bar.classList.contains('is-voted');
        var text = bar.querySelector(voted ? '.fwcs-feedback__thanks' : '.fwcs-feedback__question');
        var cut = Boolean(text) && text.scrollWidth > text.clientWidth + 1;
        if (text && voted) {
            text.title = cut ? text.textContent : ''; // the whole thanks where the row cuts it
        }
        if (cut && (voted || text.clientWidth < ROOM)) {
            bar.classList.add('is-narrow');
        }
    }

    var resizeObserver = typeof window.ResizeObserver === 'function'
        ? new window.ResizeObserver(function (entries) {
            entries.forEach(function (entry) {
                // a row that left the page (its widget reloaded) is no longer watched
                if (entry.target.isConnected === false) {
                    resizeObserver.unobserve(entry.target);
                    return;
                }
                fit(entry.target);
            });
        })
        : null;

    function prepare() {
        Array.prototype.forEach.call(document.querySelectorAll('.fwcs-feedback:not([data-fwcs-ready])'), function (bar) {
            bar.setAttribute('data-fwcs-ready', '1');
            var vote = storedVote(bar.getAttribute('data-topic'), bar.getAttribute('data-version'));
            if (vote) {
                show(bar, vote);
            }
            fit(bar);
            if (resizeObserver) {
                resizeObserver.observe(bar);
            }
        });
    }

    function send(bar, vote, byKeyboard) {
        var topic = bar.getAttribute('data-topic');
        // every bar with this question on the page (e.g. the same report on a dashboard twice)
        Array.prototype.forEach.call(document.querySelectorAll('.fwcs-feedback[data-topic="' + topic + '"]'), function (other) {
            show(other, vote);
        });
        // the thumb is gone: whoever voted by keyboard goes on at the link to the support, not at the top of the page
        var support = bar.querySelector('.fwcs-feedback__write') || bar.querySelector('.fwcs-feedback__support');
        if (byKeyboard && support) {
            support.focus({preventScroll: true});
        }
        try {
            window.localStorage.setItem(storageKey(topic), JSON.stringify({version: bar.getAttribute('data-version'), vote: vote}));
        } catch (e) {
            // private mode or blocked storage: the thanks is shown anyway
        }
        var matomo = window.piwik || {};
        var body = new URLSearchParams();
        body.append('token_auth', matomo.token_auth || '');
        body.append('force_api_session', '1');
        body.append('idSite', bar.getAttribute('data-id-site') || '');
        body.append('topic', topic);
        body.append('vote', vote);
        // Best effort: the vote is a hint for Feinwerk, a failed request needs no error message.
        window.fetch('index.php?module=API&format=json&method=' + PLUGIN + '.sendFeedback', {
            method: 'POST',
            body: body,
            credentials: 'same-origin'
        }).catch(function () {});
    }

    document.addEventListener('click', function (event) {
        var thumb = event.target && event.target.closest ? event.target.closest('.fwcs-feedback__thumb') : null;
        if (!thumb || thumb.disabled) {
            return;
        }
        var bar = thumb.closest('.fwcs-feedback');
        if (bar) {
            event.preventDefault();
            // a click by keyboard counts no mouse clicks, one by a screen reader names no pointer
            send(bar, thumb.getAttribute('data-vote'), event.detail === 0 || event.pointerType === '');
        }
    });

    function start() {
        prepare();
        if (!window.MutationObserver) {
            return;
        }
        var scheduled = false;
        new window.MutationObserver(function () {
            if (scheduled) {
                return;
            }
            scheduled = true;
            window.requestAnimationFrame(function () {
                scheduled = false;
                prepare();
            });
        }).observe(document.body, {childList: true, subtree: true});
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
