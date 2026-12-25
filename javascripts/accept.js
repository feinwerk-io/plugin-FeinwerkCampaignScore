/*!
 * Matomo - free/libre analytics platform
 * @link https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

/*
 * The buttons "Mark as correct" and "Not a typo" in the findings table of Campaign Score: admins of the website mark the values of a
 * finding as correct (API method acceptValues, website setting "Campaign values marked as correct"); they then count as clean.
 * The visible button of an unusual medium adds it to the website's usual mediums instead (API addUsualMediums). The
 * report draws the buttons (Reports/GetFindings.php), the values come with the row (row metadata "accept").
 * The button above the table sets the ID pattern for teams that name campaigns by ID (API useIdPattern), after a
 * confirmation with the score before and after.
 * Plain script without a build, for Matomo 5.12 to 6.x.
 */
(function () {
    'use strict';

    var PLUGIN = 'FeinwerkCampaignScore';

    function translate(key, args) {
        return typeof window._pk_translate === 'function' ? window._pk_translate(PLUGIN + '_' + key, args || []) : key;
    }

    function metadataOfRow(tr) {
        try {
            return JSON.parse($(tr).attr('data-row-metadata') || '{}') || {};
        } catch (e) {
            return {};
        }
    }

    function valuesOfRow(tr) {
        var values = metadataOfRow(tr).accept;
        return Array.isArray(values) ? values : [];
    }

    // what "Mark as correct" offers of a row, each value with its visits. A possible typo beside other spellings is the
    // guess in the row: it comes first and is ticked alone, else all are ticked. note: why they are all there, where the
    // reason is the same for each
    function choicesOfRow(tr) {
        var metadata = metadataOfRow(tr);
        var visits = metadata.values || {};
        var typos = (Array.isArray(metadata.typos) ? metadata.typos : []).map(String);
        var isTypo = function (value) {
            return typos.indexOf(value) !== -1;
        };
        var values = valuesOfRow(tr).map(String);
        var others = values.filter(function (value) {
            return !isTypo(value);
        });
        var mixed = others.length > 0 && others.length < values.length;
        var notes = metadata.accept_notes || {};
        var choices = values.filter(isTypo).concat(others).map(function (value) {
            return {
                value: value,
                visits: Object.prototype.hasOwnProperty.call(visits, value) ? visits[value] : null,
                why: Object.prototype.hasOwnProperty.call(notes, value) ? String(notes[value]) : '',
                checked: !mixed || isTypo(value)
            };
        });
        choices.note = String(notes[''] || '');
        choices.onlyTypos = values.length > 0 && others.length === 0;
        return choices;
    }

    function decode(text) {
        // Matomo stores tracked values HTML-encoded; show them as people wrote them (DOMParser runs no scripts, and the
        // result is only used as plain text in the confirmation dialog)
        try {
            return new window.DOMParser().parseFromString(String(text), 'text/html').documentElement.textContent || '';
        } catch (e) {
            return String(text);
        }
    }

    // one request at a time (a second click while the first runs does nothing)
    var busy = false;

    function translateCore(key) {
        var text = typeof window._pk_translate === 'function' ? window._pk_translate(key) : key;
        return text && text !== key ? text : key.replace(/^General_/, '');
    }

    // Matomo's own dialog (piwikHelper.modalConfirm follows Matomo's theme, also dark mode; the browser's dialog does
    // not), built once; the text is set as plain text. buttons: [[role, label], ...]
    // where the keyboard focus goes back to when a dialog closes: the element that opened it,
    // else the row's visible button or link; never the start of the page
    var openerRow = null;
    var opener = null;

    function restoreFocus() {
        // a row has a button in two places, one of them hidden (wide or narrow table): the first that shows
        var candidates = [opener].concat(openerRow && document.body.contains(openerRow)
            ? Array.prototype.slice.call(openerRow.querySelectorAll('.fwcs-row-btn'))
                .concat(Array.prototype.slice.call(openerRow.querySelectorAll('.fwcs-context a[href]'))) : []);
        for (var i = 0; i < candidates.length; i++) {
            var element = candidates[i];
            if (element && document.body.contains(element) && element.offsetParent !== null && typeof element.focus === 'function') {
                element.focus();
                return;
            }
        }
    }

    // the explanation of a dialog: a text, or a list of texts and {text, className} (a warning first)
    function paragraphs(detail) {
        var list = Array.isArray(detail) ? detail : (detail ? [detail] : []);
        return list.filter(Boolean).map(function (item) {
            return typeof item === 'string' ? {text: item, className: ''} : {text: String(item.text || ''), className: item.className || ''};
        });
    }

    // the values of a row as check boxes; without a tick the dialog's action is off. A fieldset needs no role attribute
    // (modalConfirm makes a button of every element with one)
    function choiceList(choices, headingId) {
        var list = document.createElement('fieldset');
        list.className = 'fwcs-choices';
        list.setAttribute('aria-labelledby', headingId);
        choices.forEach(function (choice) {
            var label = document.createElement('label');
            var input = document.createElement('input');
            input.type = 'checkbox';
            input.checked = choice.checked;
            input.addEventListener('change', function () {
                choice.checked = input.checked;
            });
            var text = document.createElement('span');
            var name = document.createElement('strong');
            name.textContent = decode(choice.value);
            text.appendChild(name);
            // its visits behind it, and below why it is in the row
            [['', choice.visits === null ? '' : ' ' + number(Number(choice.visits))], [' fwcs-choices__why', choice.why]].forEach(function (part) {
                if (part[1] !== '') {
                    var note = document.createElement('span');
                    note.className = 'fwcs-choices__note' + part[0];
                    note.textContent = part[1];
                    text.appendChild(note);
                }
            });
            label.appendChild(input);
            label.appendChild(text);
            list.appendChild(label);
        });
        return list;
    }

    // the dialog's action is off while nothing is ticked: Matomo's button is a link, so its click is stopped before
    // Matomo's own handlers see it
    function needsChoice(modal, action, choices) {
        var update = function () {
            var none = !choices.some(function (choice) {
                return choice.checked;
            });
            action.classList.toggle('fwcs-primary--off', none);
            action.setAttribute('aria-disabled', none ? 'true' : 'false');
        };
        modal.addEventListener('change', update);
        modal.addEventListener('click', function (event) {
            if (action.getAttribute('aria-disabled') === 'true' && action.contains(event.target)) {
                event.preventDefault();
                event.stopPropagation();
            }
        }, true);
        update();
    }

    // choices: check boxes under the question (choicesOfRow()), their ticks in choice.checked
    function dialog(className, text, buttons, callbacks, detail, choices) {
        var parts = paragraphs(detail);
        if (!window.piwikHelper || typeof window.piwikHelper.modalConfirm !== 'function') {
            var plain = parts.map(function (part) {
                return part.text;
            }).join('\n\n');
            if (callbacks.yes && buttons.length > 1) {
                if (window.confirm(text + (plain ? '\n\n' + plain : ''))) {
                    callbacks.yes();
                }
            } else {
                window.alert(text);
            }
            return;
        }
        var box = document.querySelector('.' + className);
        if (!box) {
            box = document.createElement('div');
            box.className = 'ui-confirm ' + className;
            box.style.display = 'none';
            var heading = document.createElement('h2');
            box.appendChild(heading);
            var paragraph = document.createElement('p');
            box.appendChild(paragraph);
            buttons.forEach(function (button) {
                var input = document.createElement('input');
                input.type = 'button';
                input.setAttribute('role', button[0]);
                input.value = button[1];
                box.appendChild(input);
            });
            document.body.appendChild(box);
        }
        var heading = box.querySelector('h2');
        heading.textContent = text;
        heading.id = className + '-title';
        // the paragraphs anew for each opening (no role attribute inside the box: modalConfirm makes those buttons)
        Array.prototype.slice.call(box.querySelectorAll('p, .fwcs-choices')).forEach(function (old) {
            old.parentNode.removeChild(old);
        });
        var anchor = heading;
        var ids = [];
        var below = function (element) {
            anchor.parentNode.insertBefore(element, anchor.nextSibling);
            anchor = element;
        };
        var addText = function (text, name, id) {
            var p = document.createElement('p');
            p.textContent = text;
            p.id = className + id;
            if (name) {
                p.className = name;
            }
            below(p);
            ids.push(p.id);
        };
        if (choices) {
            if (choices.note) {
                addText(choices.note, 'fwcs-choices__all', '-note');
            }
            below(choiceList(choices, heading.id));
        }
        parts.forEach(function (part, i) {
            addText(part.text, part.className, '-text-' + i);
        });
        var options = {onCloseEnd: restoreFocus};
        if (choices) {
            // the first check box has the focus
            options.focusSelector = '.modal.open .fwcs-choices input:first';
        }
        window.piwikHelper.modalConfirm(box, callbacks, options);
        // Matomo's modal has no role and no name, so a screen reader would only announce the focused button:
        // on the modal around the box, not on the box (its buttons are outside it)
        var modal = box.closest ? box.closest('.modal') : null;
        if (modal) {
            // the plugin's own class: on phones the footer grows with its buttons
            modal.classList.add('fwcs-modal');
            // the action as the filled button, Cancel outlined beside it (Matomo makes both flat links)
            var links = modal.querySelectorAll('.modal-footer a');
            if (links.length > 1) {
                links[0].classList.remove('btn-flat');
                links[0].classList.add('btn', 'fwcs-primary');
                if (choices) {
                    needsChoice(modal, links[0], choices);
                }
            }
            modal.setAttribute('role', 'dialog');
            modal.setAttribute('aria-modal', 'true');
            modal.setAttribute('aria-labelledby', heading.id);
            if (ids.length) {
                modal.setAttribute('aria-describedby', ids.join(' '));
            } else {
                modal.removeAttribute('aria-describedby');
            }
        }
    }

    function showError(message, failedKey) {
        dialog('fwcs-accept-error', message || translate(failedKey || 'AcceptFailed'), [['yes', translateCore('General_Ok')]], {});
    }

    // one value: whether it is correct, with the score the click reaches; several: which of them are
    function acceptRow(tr, button) {
        var choices = choicesOfRow(tr);
        if (!choices.length || busy) {
            return;
        }
        openerRow = tr;
        opener = button;
        var ticked = function () {
            return choices.filter(function (choice) {
                return choice.checked;
            }).map(function (choice) {
                return choice.value;
            });
        };
        // without Matomo's dialog the browser's own question names the values
        var choose = choices.length > 1 && window.piwikHelper && typeof window.piwikHelper.modalConfirm === 'function';
        // a row of possible typos only: the row's button says "Not a typo", the dialog's says the same. Beside other
        // spellings to tick the dialog keeps "Mark as correct"
        var typo = choices.onlyTypos;
        // the question as the heading, the explanation as a paragraph, like Matomo's own confirmations; the buttons say
        // what they do (a dialog keeps the labels of its class)
        var ask = function (text) {
            dialog(typo ? 'fwcs-accept-typo-confirm' : 'fwcs-accept-confirm',
                choose ? translate('AcceptChoose') : translate(typo ? 'TypoConfirm' : 'AcceptConfirm', [ticked().map(decode).join(', ')]),
                [['yes', translate(typo ? 'TypoAccept' : 'AcceptRowAction')], ['no', translateCore('General_Cancel')]], {
                    yes: function () {
                        send('acceptValues', ticked(), 'AcceptFailed');
                    }
                }, text, choose ? choices : null);
        };
        // what the click does and the way back, in one paragraph. "Take back" in the report takes back all values marked
        // as correct: the way back for this one only while it is the only one, else the website settings
        var consequence = function (only) {
            return translate(typo ? 'TypoConfirmText' : 'AcceptConfirmText') + ' ' + translate(only ? 'AcceptUndoReport' : 'AcceptUndoSettings');
        };
        if (choices.length > 1) {
            ask(choose ? translate('AcceptChooseText') : consequence(false));
            return;
        }
        withPreview(tr, button, 'acceptValues', ticked(), 'AcceptFailed', function (answer) {
            ask(withScore(answer, consequence(answer !== null && answer.accepted === 1)));
        });
    }

    // a question that names the score the click reaches: the dry run for the period on screen first (the button is busy
    // meanwhile), then ask(answer); ask(null) without an answer (a proxy's time limit): the click works all the same
    function withPreview(tr, button, method, values, failedKey, ask) {
        var ready = waiting(button);
        openerRow = tr;
        post(method, values, dryRunOf(button)).then(function (answer) {
            ready();
            if (!answer || answer.result === 'error') {
                showError(answer && answer.message ? decode(answer.message) : '', failedKey);
                return;
            }
            ask(answer);
        }, function () {
            ready();
            ask(null);
        });
    }

    // the text of a question with the score sentence above it; none where the score stays in whole percent, such as for a
    // possible typo or a keyword
    function withScore(answer, text) {
        var score = answer && Math.round(answer.score) !== Math.round(answer.score_after)
            ? scoreSentence(answer.score, answer.score_after, '')
            : null;
        return score ? [score, text] : [text];
    }

    // an unusual medium that is right for this website: into its additional usual mediums (API addUsualMediums)
    function usualMediumOfRow(tr) {
        try {
            var metadata = JSON.parse($(tr).attr('data-row-metadata') || '{}');
            return Array.isArray(metadata.usual_medium) && metadata.usual_medium.length ? metadata.usual_medium : valuesOfRow(tr);
        } catch (e) {
            return valuesOfRow(tr);
        }
    }

    // whether the added medium stays a finding until the campaign links use its clean spelling
    function needsRespelling(tr) {
        try {
            return JSON.parse($(tr).attr('data-row-metadata') || '{}').usual_medium_respell === true;
        } catch (e) {
            return false;
        }
    }

    function mediumRow(tr, button) {
        // the clean spelling that goes into the list (Reports/GetFindings.php, metadata usual_medium)
        var values = usualMediumOfRow(tr);
        if (!values.length || busy) {
            return;
        }
        var shown = values.map(decode).join(', ');
        // the row's spelling and the one that goes into the list, when they differ
        var written = valuesOfRow(tr).map(decode).join(', ');
        var question = written && written !== shown
            ? translate('AddMediumConfirmAs', [written, shown])
            : translate('AddMediumConfirm', [shown]);
        withPreview(tr, button, 'addUsualMediums', values, 'AddMediumFailed', function (answer) {
            var text = withScore(answer, translate(values.length === 1 ? 'AddMediumConfirmText' : 'AddMediumConfirmTextMany'));
            if (text.length === 1 && needsRespelling(tr)) {
                // usual then, but still not in the clean spelling: a finding until the links change
                text.push(translate('AddMediumSpelling', [written, shown]));
            }
            dialog('fwcs-medium-confirm', question,
                [['yes', translate('AddMediumAction')], ['no', translateCore('General_Cancel')]], {
                    yes: function () {
                        send('addUsualMediums', values, 'AddMediumFailed');
                    }
                }, text);
        });
    }

    // the buttons in the rows (Reports/GetFindings.php).
    // Capture phase: the click stops here, before Matomo's row handler, which on touch devices opens the row actions.
    document.addEventListener('click', function (event) {
        // the buttons of Ui/IdPatternUi: in the header, the score card, the dashboard widget and, as the page's offer, in
        // the rows it covers (Reports/GetFindings)
        var idButton = event.target && event.target.closest ? event.target.closest('.fwcs-idpattern-btn') : null;
        if (idButton) {
            event.preventDefault();
            event.stopPropagation();
            idPattern(idButton);
            return;
        }
        var allButton = event.target && event.target.closest ? event.target.closest('.fwcs-accept-all-btn') : null;
        if (allButton) {
            event.preventDefault();
            event.stopPropagation();
            acceptAll(allButton);
            return;
        }
        var undoButton = event.target && event.target.closest ? event.target.closest('.fwcs-accepted-undo-btn') : null;
        if (undoButton) {
            event.preventDefault();
            event.stopPropagation();
            takeBackAll(undoButton);
            return;
        }
        var mediumButton = event.target && event.target.closest ? event.target.closest('.fwcs-medium-undo-btn') : null;
        if (mediumButton) {
            event.preventDefault();
            event.stopPropagation();
            takeBackMedium(mediumButton);
            return;
        }
        var removeButton = event.target && event.target.closest ? event.target.closest('.fwcs-pattern-remove-btn') : null;
        if (removeButton) {
            event.preventDefault();
            event.stopPropagation();
            removePattern(removeButton);
            return;
        }
        var button = event.target && event.target.closest ? event.target.closest('.fwcs-accept-btn, .fwcs-medium-btn') : null;
        var tr = button ? button.closest('tr') : null;
        if (!tr) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        if (button.classList.contains('fwcs-medium-btn')) {
            mediumRow(tr, button);
        } else {
            acceptRow(tr, button);
        }
    }, true);

    // POST to the plugin's API; the answer as JSON (the API's message also comes with an error status, HTTP 400 for
    // bad input). extra: further parameters, such as the dry run of the preview
    function post(method, values, extra) {
        var matomo = window.piwik || {};
        var body = new URLSearchParams();
        body.append('token_auth', matomo.token_auth || '');
        body.append('force_api_session', '1');
        body.append('idSite', String(matomo.idSite || ''));
        // each value of its own: one that holds a line break stays one value
        values.forEach(function (value) {
            body.append('values[]', String(value));
        });
        Object.keys(extra || {}).forEach(function (key) {
            body.append(key, String(extra[key]));
        });

        return window.fetch('index.php?module=API&format=json&method=' + PLUGIN + '.' + method, {
            method: 'POST',
            body: body,
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json();
        });
    }

    // whole percent in Matomo's own number format, as the score card shows the score (so "now" is the number on the
    // card): window.NumberFormatter of Matomo 5.12 to 6.x (the language of the page, which <html lang> is not on
    // Matomo 5); the browser's format only where it is missing
    function percent(score) {
        var whole = Math.round(score);
        var matomo = window.NumberFormatter;
        if (matomo && typeof matomo.formatPercent === 'function') {
            try {
                return String(matomo.formatPercent(whole, 0, 0));
            } catch (e) {
                // the browser's format below
            }
        }
        try {
            return new Intl.NumberFormat(document.documentElement.getAttribute('lang') || undefined, {style: 'percent'}).format(whole / 100);
        } catch (e) {
            return String(whole) + ' %';
        }
    }

    // a number in Matomo's own format (window.NumberFormatter of Matomo 5.12 to 6.x), the browser's where it is missing
    function number(value) {
        var matomo = window.NumberFormatter;
        if (matomo && typeof matomo.formatNumber === 'function') {
            try {
                return String(matomo.formatNumber(value));
            } catch (e) {
                // the browser's format below
            }
        }
        try {
            return new Intl.NumberFormat(document.documentElement.getAttribute('lang') || undefined).format(value);
        } catch (e) {
            return String(value);
        }
    }

    // the campaign names that turn into findings (dry run "outside_pattern"): the three most visited as written, "+n"
    // for the rest, with their visits; the general sentence where the dry run does not name them
    function outsideNames(outside) {
        if (!outside || !Array.isArray(outside.examples) || !outside.examples.length || !(outside.names > 0)) {
            return translate('IdPatternConfirmNamesGeneric');
        }
        var shown = outside.examples.map(function (example) {
            return decode(example.name);
        }).join(', ');
        if (outside.names > outside.examples.length) {
            shown += ' +' + (outside.names - outside.examples.length);
        }
        return translate(outside.names === 1 ? 'IdPatternConfirmNamesOne' : 'IdPatternConfirmNames',
            [shown, number(outside.visits), number(outside.campaign_visits)]);
    }

    // teams that name campaigns by ID: first the dry run for the period on screen, so the confirmation can say what the
    // click does to the score (names with letters then count as outside the pattern), then the request itself
    // a dry run reads the period's reports: the button says it is busy until the answer;
    // returns the function that makes it ready again
    function waiting(button) {
        busy = true;
        openerRow = null;
        opener = button;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        return function () {
            busy = false;
            button.disabled = false;
            button.removeAttribute('aria-busy');
        };
    }

    // the dry run of the period on screen (the button's data attributes, Ui/IdPatternUi)
    function dryRunOf(button) {
        var extra = {dryRun: 1};
        ['period', 'date', 'segment'].forEach(function (key) {
            var value = button.getAttribute('data-' + key);
            if (value) {
                extra[key] = value;
            }
        });
        return extra;
    }

    // the score sentence of a confirmation: a warning paragraph of its own where it falls
    function scoreSentence(now, after, warningSuffix) {
        if (typeof now !== 'number' || typeof after !== 'number') {
            return null;
        }
        if (Math.round(after) < Math.round(now)) {
            return {
                text: translate('IdPatternConfirmDrop', [percent(now), percent(after)]) + (warningSuffix ? ' ' + warningSuffix : ''),
                className: 'fwcs-dialog__warning'
            };
        }
        return translate('IdPatternConfirmScore', [percent(after), percent(now)]);
    }

    // a mixed website: all campaign names without letters as correct. The dry run first: the list of
    // values marked as correct has a limit, and nobody should confirm into it
    var LISTED = 10;

    function valuesOf(button) {
        try {
            var values = JSON.parse(button.getAttribute('data-values') || '[]');
            return Array.isArray(values) ? values : [];
        } catch (e) {
            return [];
        }
    }

    // the first LISTED values as written, the rest as "+n"; tracked values are stored HTML-encoded (decoded here), the
    // values marked as correct come as typed ($plain: shown as they are)
    function listed(values, plain) {
        return values.slice(0, LISTED).map(plain ? String : decode).join(', ')
            + (values.length > LISTED ? ' +' + (values.length - LISTED) : '');
    }

    // a row's copy of "mark all" (Reports/GetFindings) carries no list: the names of the line above the findings, which
    // stays in the page where the stylesheet hides it, or under a filter without that line those of the score card
    function offerValues(button) {
        var values = valuesOf(button);
        if (values.length) {
            return values;
        }
        // the report's div (the table inside it is a .dataTable too), as findings.js finds it
        var table = button.closest ? button.closest('div.dataTable') : null;
        var source = (table && table.querySelector('.fwcs-idpattern--numbers .fwcs-accept-all-btn[data-values]'))
            || document.querySelector('.fwcs-accept-all-btn[data-values]');
        return source ? valuesOf(source) : [];
    }

    function acceptAll(button) {
        if (busy) {
            return;
        }
        var values = offerValues(button);
        if (!values.length) {
            return;
        }
        var ready = waiting(button);
        post('acceptValues', values, dryRunOf(button)).then(function (answer) {
            ready();
            if (!answer || answer.result === 'error') {
                showError(answer && answer.message ? decode(answer.message) : '', 'AcceptFailed');
                return;
            }
            // the score before and after, then the names with a lead-in
            var text = [translate('AcceptAllConfirmList', [listed(values)]), translate('AcceptAllConfirmText')];
            var score = scoreSentence(answer.score, answer.score_after, '');
            if (score) {
                text.unshift(score);
            }
            dialog('fwcs-accept-all-confirm', translate('AcceptAllConfirm', [values.length]),
                [['yes', translate('AcceptAllConfirmButton')], ['no', translateCore('General_Cancel')]], {
                    yes: function () {
                        send('acceptValues', values, 'AcceptFailed');
                    }
                }, text);
        }).catch(function () {
            ready();
            showError('', 'AcceptFailed');
        });
    }

    // the values marked as correct, all taken back: also those marked one by one
    // earlier, which the confirmation says
    function takeBackAll(button) {
        if (busy) {
            return;
        }
        var values = valuesOf(button);
        if (!values.length) {
            return;
        }
        var ready = waiting(button);
        post('removeAcceptedValues', values, dryRunOf(button)).then(function (answer) {
            ready();
            if (!answer || answer.result === 'error') {
                showError(answer && answer.message ? decode(answer.message) : '', 'AcceptedUndoFailed');
                return;
            }
            // one value: its own words and button ("Take back", not "Take back all"); a dialog keeps the labels of its class
            var one = values.length === 1;
            var text = [translate(one ? 'AcceptedUndoListOne' : 'AcceptedUndoList', [listed(values, true)]),
                translate(one ? 'AcceptedUndoConfirmTextOne' : 'AcceptedUndoConfirmText')];
            var score = scoreSentence(answer.score, answer.score_after, '');
            if (score) {
                text.unshift(score);
            }
            dialog(one ? 'fwcs-accepted-undo-one-confirm' : 'fwcs-accepted-undo-confirm',
                one ? translate('AcceptedUndoConfirmOne') : translate('AcceptedUndoConfirm', [values.length]),
                [['yes', translate(one ? 'AcceptedUndo' : 'AcceptedUndoButton')], ['no', translateCore('General_Cancel')]], {
                    yes: function () {
                        send('removeAcceptedValues', values, 'AcceptedUndoFailed');
                    }
                }, text);
        }).catch(function () {
            ready();
            showError('', 'AcceptedUndoFailed');
        });
    }

    // the way back from the ID pattern: the website's own pattern, with the score before and after and
    // what applies then (the pattern for all websites, or none)
    function removePattern(button) {
        if (busy) {
            return;
        }
        var ready = waiting(button);
        post('removeNamePattern', [], dryRunOf(button)).then(function (answer) {
            ready();
            if (!answer || answer.result === 'error') {
                showError(answer && answer.message ? decode(answer.message) : '', 'PatternRemoveFailed');
                return;
            }
            var text = [answer.name_pattern
                ? translate('PatternRemoveConfirmTextAll', [decode(answer.name_pattern)])
                : translate('PatternRemoveConfirmText')];
            var score = scoreSentence(answer.score, answer.score_without_pattern, '');
            if (score) {
                text.unshift(score);
            }
            // the heading names the pattern in full: it is the only record of a pattern typed by hand
            dialog('fwcs-remove-confirm', translate('PatternRemoveConfirm', [decode(answer.removed || '')]),
                [['yes', translate('PatternRemoveButton')], ['no', translateCore('General_Cancel')]], {
                    yes: function () {
                        send('removeNamePattern', [], 'PatternRemoveFailed');
                    }
                }, text);
        }).catch(function () {
            ready();
            showError('', 'PatternRemoveFailed');
        });
    }

    function idPattern(button) {
        if (busy) {
            return;
        }
        var ready = waiting(button);
        post('useIdPattern', [], dryRunOf(button)).then(function (answer) {
            ready();
            if (!answer || answer.result === 'error') {
                // Matomo sends the message HTML-escaped; shown as plain text, as written
                showError(answer && answer.message ? decode(answer.message) : '', 'IdPatternFailed');
                return;
            }
            // the score first. Where it falls (a website that mixes IDs with readable names), a warning of its own
            // that says so
            var scored = typeof answer.score === 'number' && typeof answer.score_with_id_pattern === 'number';
            var falls = scored && Math.round(answer.score_with_id_pattern) < Math.round(answer.score);
            // where the warning names this website's own names, the explanation leaves out its general examples;
            // only there: a rising score shows no names
            var named = falls && !!answer.outside_pattern && answer.outside_pattern.names > 0;
            var text = [translate(named ? 'IdPatternConfirmTextNamed' : 'IdPatternConfirmText')];
            if (scored) {
                if (falls) {
                    // with this website's own names that turn into findings
                    text.unshift({
                        text: translate('IdPatternConfirmDrop', [percent(answer.score), percent(answer.score_with_id_pattern)])
                            + ' ' + outsideNames(answer.outside_pattern),
                        className: 'fwcs-dialog__warning'
                    });
                } else {
                    text.unshift(translate('IdPatternConfirmScore', [percent(answer.score_with_id_pattern), percent(answer.score)]));
                }
            }
            dialog('fwcs-idpattern-confirm', translate('IdPatternConfirm'),
                [['yes', translate('IdPatternButton')], ['no', translateCore('General_Cancel')]], {
                    yes: function () {
                        send('useIdPattern', [], 'IdPatternFailed');
                    }
                }, text);
        }).catch(function () {
            ready();
            showError('', 'IdPatternFailed');
        });
    }

    // button: the one that sends without a dialog before it, waiting until the page loads again or the save fails
    function send(method, values, failedKey, button) {
        if (busy) {
            return;
        }
        var ready = button ? waiting(button) : function () {
            busy = false;
        };
        busy = true;
        post(method, values).then(function (answer) {
            if (!answer || answer.result === 'error') {
                ready();
                showError(answer && answer.message ? decode(answer.message) : '', failedKey);
                return;
            }
            // score card and findings change together: load the page again, the focus then goes back to the line
            // where the click was (its way back, or the offer again)
            rememberPlace(opener, method);
            if (method === 'addUsualMediums') {
                rememberMedium(answer.added);
            }
            window.location.reload();
        }).catch(function () {
            ready();
            showError('', failedKey);
        });
    }

    // the mediums a click just added: the page loaded after it says so in a line above the findings, with the way back.
    // That page only: later the website settings list them
    var MEDIUM_KEY = 'fwcs:mediumadded';

    function rememberMedium(values) {
        if (!Array.isArray(values) || !values.length) {
            return;
        }
        try {
            window.sessionStorage.setItem(MEDIUM_KEY, JSON.stringify({
                idSite: String((window.piwik || {}).idSite || ''),
                values: values
            }));
        } catch (e) {
            // no storage (private mode, blocked): no line, the website settings list the medium
        }
    }

    // takes back what the click before added, at once: it was asked for a moment ago, and the row offers it again
    function takeBackMedium(button) {
        if (busy) {
            return;
        }
        var values = valuesOf(button);
        if (!values.length) {
            return;
        }
        send('removeUsualMediums', values, 'AddMediumUndoFailed', button);
    }

    function mediumLine(values, id) {
        var line = document.createElement('p');
        line.className = 'fwcs-idpattern fwcs-idpattern--medium';
        var sentence = document.createElement('span');
        sentence.id = id;
        sentence.textContent = translate(values.length === 1 ? 'AddMediumDoneOne' : 'AddMediumDone', [listed(values, true)]);
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'fwcs-medium-undo-btn fwcs-row-btn';
        button.setAttribute('aria-describedby', id);
        button.setAttribute('data-values', JSON.stringify(values));
        button.textContent = translate('AddMediumUndo');
        line.appendChild(sentence);
        line.appendChild(document.createTextNode(' '));
        line.appendChild(button);
        return line;
    }

    function showMedium() {
        var stored = null;
        try {
            stored = JSON.parse(window.sessionStorage.getItem(MEDIUM_KEY) || 'null');
            window.sessionStorage.removeItem(MEDIUM_KEY);
        } catch (e) {
            return;
        }
        if (!stored || !Array.isArray(stored.values) || !stored.values.length) {
            return;
        }
        var count = 0;
        var scheduled = false;
        // first among the lines above the findings; where all findings are of one type, or none are left, there may be no
        // header yet: then above the table, outside of the box that scrolls it
        function insert() {
            scheduled = false;
            if (String((window.piwik || {}).idSite || '') !== stored.idSite) {
                return;
            }
            var tables = document.querySelectorAll('div.dataTable.fwcs-findings');
            for (var i = 0; i < tables.length; i++) {
                if (tables[i].querySelector('.fwcs-idpattern--medium')) {
                    continue;
                }
                var header = tables[i].querySelector('.datatableHeaderMessage');
                if (!header) {
                    var below = tables[i].querySelector('.pk-emptyDataTable, .dataTableScroller, table.dataTable');
                    if (!below) {
                        continue;
                    }
                    header = document.createElement('div');
                    header.className = 'datatableHeaderMessage';
                    below.parentNode.insertBefore(header, below);
                }
                header.insertBefore(mediumLine(stored.values, 'fwcs-medium-line-' + (++count)), header.querySelector('.fwcs-idpattern'));
            }
        }
        insert();
        // the report arrives after the page, and a filter, a search or sorting replaces it
        if (typeof window.MutationObserver === 'function') {
            new window.MutationObserver(function () {
                if (!scheduled) {
                    scheduled = true;
                    (window.requestAnimationFrame || window.setTimeout)(insert);
                }
            }).observe(document.documentElement, {childList: true, subtree: true});
        }
    }

    // the lines for teams that name campaigns by ID, by place: the dashboard widget, the score card on the report page,
    // the line above the findings
    var PLACES = {
        widget: '.fwcs-card--widget .fwcs-card__idhint button',
        card: '.fwcs-card:not(.fwcs-card--widget) .fwcs-idpattern:not(.fwcs-idpattern--next) button',
        header: '.fwcs-findings .fwcs-idpattern button'
    };
    var PLACE_KEY = 'fwcs:focusplace';

    function placeOf(element) {
        if (!element || typeof element.closest !== 'function') {
            return null;
        }
        if (element.closest('.fwcs-card--widget .fwcs-card__idhint')) {
            return 'widget';
        }
        if (element.closest('.fwcs-card .fwcs-idpattern')) {
            return 'card';
        }
        if (element.closest('.fwcs-findings .fwcs-idpattern')) {
            return 'header';
        }
        // a row's button that marks its value as correct or adds its medium, and a row's copy of the offer: the way back
        // stands where the line's would, in the score card or above the findings
        if (element.closest('.fwcs-findings tr') && element.classList
            && (element.classList.contains('fwcs-accept-btn') || element.classList.contains('fwcs-medium-btn')
                || element.classList.contains('fwcs-accept-all-btn') || element.classList.contains('fwcs-idpattern-btn'))) {
            return 'header';
        }
        return null;
    }

    // the button that follows a save, by its method: the way back after an offer, the offer again after the way back
    // (a line can hold more than one button, such as the website's own pattern beside the values marked as correct)
    var NEXT = {
        acceptValues: ['fwcs-accepted-undo-btn'],
        removeAcceptedValues: ['fwcs-accept-all-btn', 'fwcs-idpattern-btn'],
        useIdPattern: ['fwcs-pattern-remove-btn'],
        removeNamePattern: ['fwcs-idpattern-btn', 'fwcs-accept-all-btn'],
        addUsualMediums: ['fwcs-medium-undo-btn'],
        removeUsualMediums: []
    };
    // after a way back without an offer that follows: the first button in the rows of the findings, where the values are
    // back; after a medium its own kind first
    var ROWS = {
        removeAcceptedValues: ['.fwcs-row-btn'],
        removeNamePattern: ['.fwcs-row-btn'],
        removeUsualMediums: ['.fwcs-medium-btn', '.fwcs-row-btn']
    };

    function rememberPlace(element, method) {
        var place = placeOf(element);
        try {
            if (place) {
                window.sessionStorage.setItem(PLACE_KEY, place + '|' + (NEXT.hasOwnProperty(method) ? method : ''));
            }
        } catch (e) {
            // no storage (private mode, blocked): the page simply starts at the top
        }
    }

    // where the button can stand after the reload, in order: on the report page the score card takes over the way back
    // from the line above the findings (the stylesheet then hides the line's own button); where the card has no way back
    // of its own (under a website's readable pattern) it stands in the line above the findings
    var TARGETS = { widget: ['widget'], card: ['card', 'header'], header: ['card', 'header'] };
    // what the person does meanwhile ends the wait: the focus never moves under someone who already went on
    var GONE_ON = ['keydown', 'mousedown', 'touchstart', 'wheel'];

    // the button that follows the save in view (the stylesheet hides a line where another carries it); never another
    // action in its place; the first one in view only where the save is not known
    function nextButton(place, next) {
        var visible = [];
        for (var t = 0; t < TARGETS[place].length; t++) {
            var buttons = document.querySelectorAll(PLACES[TARGETS[place][t]]);
            for (var i = 0; i < buttons.length; i++) {
                if (buttons[i].offsetParent !== null && typeof buttons[i].focus === 'function') {
                    visible.push(buttons[i]);
                }
            }
        }
        if (!next.length) {
            return visible.length ? visible[0] : null;
        }
        for (var n = 0; n < next.length; n++) {
            for (var v = 0; v < visible.length; v++) {
                if (visible[v].classList && visible[v].classList.contains(next[n])) {
                    return visible[v];
                }
            }
        }
        return null;
    }

    function rowButton(place, kinds) {
        // the dashboard's score widget: the findings can be anywhere on the page, or on none
        for (var k = 0; place !== 'widget' && k < kinds.length; k++) {
            var buttons = document.querySelectorAll('.fwcs-findings tbody ' + kinds[k]);
            for (var i = 0; i < buttons.length; i++) {
                if (buttons[i].offsetParent !== null) {
                    return buttons[i];
                }
            }
        }
        return null;
    }

    function inView(element) {
        var box = element.getBoundingClientRect();
        return box.top >= 0 && box.bottom <= window.innerHeight;
    }

    // after the reload: the button that follows the save, once Matomo has loaded the widget or report; for 20 s it
    // also follows a line that a later report hides, replaces or takes over, unless something else has the focus
    function focusPlace() {
        var stored = null;
        try {
            stored = window.sessionStorage.getItem(PLACE_KEY);
            window.sessionStorage.removeItem(PLACE_KEY);
        } catch (e) {
            return;
        }
        var parts = String(stored || '').split('|');
        var place = parts[0];
        var next = NEXT.hasOwnProperty(parts[1] || '') ? NEXT[parts[1]] : [];
        var rows = ROWS.hasOwnProperty(parts[1] || '') ? ROWS[parts[1]] : [];
        if (!place || !TARGETS.hasOwnProperty(place)) {
            return;
        }
        var focused = null;
        var pulls = 0;
        var tries = 0;
        var timer = null;
        var i;
        function stop() {
            window.clearInterval(timer);
            for (var j = 0; j < GONE_ON.length; j++) {
                window.removeEventListener(GONE_ON[j], stop, true);
            }
        }
        for (i = 0; i < GONE_ON.length; i++) {
            window.addEventListener(GONE_ON[i], stop, { capture: true, passive: true });
        }
        timer = window.setInterval(function () {
            if (++tries > 80) {
                stop();
                return;
            }
            // what a script focused meanwhile (a dialog that opens on load) keeps the focus
            var active = document.activeElement;
            if (active && active !== focused && active !== document.body && active !== document.documentElement) {
                stop();
                return;
            }
            // a card that comes after the findings takes over, a hidden button hands on
            var button = (next.length || !rows.length ? nextButton(place, next) : null) || rowButton(place, rows);
            if (button && button !== active) {
                focused = button;
                pulls = 0;
                button.focus();
            } else if (button && !inView(button) && pulls < 2) {
                // the browser put the page back to where it was before the reload, or something above it loaded later.
                // Twice at most: a screen reader or voice control scrolls without any of the events above
                pulls++;
                button.scrollIntoView({block: 'nearest'});
            }
        }, 250);
    }

    showMedium();
    focusPlace();
})();
