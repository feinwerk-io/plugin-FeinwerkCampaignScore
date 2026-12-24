<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Ui;

use Piwik\Plugins\FeinwerkCampaignScore\Check\Convention;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Finding;

/**
 * Where teams that name campaigns by ID meet the pattern for campaign names and the values marked as correct. One
 * decision for the findings header, the score card and the dashboard widget, each made of these lines:
 * - status: the pattern in force, the website's own with Remove (API removeNamePattern), else a link to set one;
 * - numbers: the campaign names of digits only, all marked as correct in one go (API acceptValues), on a mixed website
 *   where the ID pattern would lower the score, or under a readable pattern;
 * - answer: "Your 3 campaign names are IDs" with the score the click reaches (API useIdPattern), where it rises;
 * - question: the same click where the preview is unknown or equal;
 * - accepted: the values marked as correct, all taken back in one go (API removeAcceptedValues);
 * - trace (score card): the website's own ID pattern with Remove;
 * - accepted card (score card): without a pattern, the values marked as correct with Take back where there are two at
 *   least and all of them are IDs (what "mark all" marks; a single one marked in its row keeps its way back there).
 * One way back on the report page, decided by the
 * state, not by where the click was: where the card shows the trace or the values marked as correct, the line above
 * the findings keeps its sentence and the link to the website settings without a second button (stylesheets/
 * campaignscore.css, only on the page that has both, so a card without data or an error leaves the header's button).
 * Only for admins of the website, never in embedded widgets (the callers check). Pure.
 */
final class IdPatternUi
{
    /** the share of the missing points from "Number only" findings at which the score card carries the answer */
    public const CARD_SHARE = 0.5;

    /** at least this many campaign names of digits only for the line that marks them all as correct */
    public const ACCEPT_ALL_MIN = 2;

    /**
     * The kinds of the lines above the findings, in this order: status and numbers (under a readable pattern), else one
     * of numbers, answer and question, then accepted.
     *
     * @param array{canAccept: bool, rule: array|null, numbers: int, idNames: list<string>, acceptRoom: int|null,
     *     scores: array|null, accepted: int, hasForm: bool} $s numbers: "Number only" findings; idNames: their names of
     *     digits only (idNames()); acceptRoom: how many more values can be marked as correct (null: unknown); scores: the
     *     preview of the ID pattern (null: unknown); accepted: values marked as correct; hasForm: a website form to link to
     * @return list<string>
     */
    public static function headerKinds(array $s): array
    {
        if (empty($s['canAccept'])) {
            return [];
        }
        $kinds = [];
        $pattern = self::patternOf($s['rule'] ?? null);
        $fits = self::markAllFits($s['idNames'] ?? [], $s['acceptRoom'] ?? null);
        $numbers = (int) ($s['numbers'] ?? 0);
        $scores = $s['scores'] ?? null;
        if ($pattern !== '') {
            if (!empty($s['hasForm'])) {
                $kinds[] = 'status';
            }
            // under a readable pattern the names of digits only stay "Number only" findings
            if (!self::isIdPattern($pattern) && $numbers > 0 && $fits) {
                $kinds[] = 'numbers';
            }
        } elseif ($numbers > 0) {
            if ($scores !== null && !self::previewHelps($scores)) {
                if ($fits) {
                    $kinds[] = 'numbers';
                }
            } elseif (self::previewRises($scores) && (int) ($scores['id_names'] ?? 0) > 0) {
                $kinds[] = 'answer';
            } else {
                $kinds[] = 'question';
            }
        }
        if ((int) ($s['accepted'] ?? 0) > 0 && !empty($s['hasForm'])) {
            $kinds[] = 'accepted';
        }

        return $kinds;
    }

    /**
     * What the score card on the report page shows: the trace of the website's own ID pattern; else, where numbers cause
     * most of the missing points and no pattern is in force, the answer where the ID pattern raises the score, or the
     * names to mark as correct where that raises it (a mixed website); else, without a pattern, the
     * values marked as correct with Take back where there are ACCEPT_ALL_MIN at least and all of them are IDs (what the
     * card's "mark all" marks); else null.
     *
     * Under a readable pattern (not an ID pattern; the website's own or the one for all websites) the names of digits
     * only stay "Number only" findings: there the card offers to mark them as correct as the findings header does
     * where numbers cause most of the missing points and marking raises the score.
     *
     * @param array{ownIdPattern: bool, noPattern: bool, inCard: bool, scores: array|null, idNames: list<string>,
     *     acceptRoom: int|null, acceptScores: array|null, accepted?: int, acceptedIds?: bool, readablePattern?: bool} $s
     *     acceptScores: score and score_after of marking idNames; accepted: values marked as correct; acceptedIds: all of
     *     them digits only; readablePattern: a pattern in force that is not an ID pattern
     */
    public static function cardKind(array $s): ?string
    {
        if (!empty($s['ownIdPattern'])) {
            return 'trace';
        }
        if (!empty($s['readablePattern'])) {
            return !empty($s['inCard']) && self::markAllRises($s) ? 'numbers' : null;
        }
        if (empty($s['noPattern'])) {
            return null;
        }
        $scores = $s['scores'] ?? null;
        if (!empty($s['inCard']) && self::previewRises($scores) && (int) ($scores['id_names'] ?? 0) > 0) {
            return 'answer';
        }
        $accept = $s['acceptScores'] ?? null;
        if (!empty($s['inCard']) && $scores !== null && !self::previewHelps($scores) && self::markAllFits($s['idNames'], $s['acceptRoom'] ?? null)
            && self::rises($accept['score'] ?? null, $accept['score_after'] ?? null)
        ) {
            return 'numbers';
        }
        if ((int) ($s['accepted'] ?? 0) >= self::ACCEPT_ALL_MIN && !empty($s['acceptedIds'])) {
            return 'accepted';
        }

        return null;
    }

    /**
     * What the dashboard widget shows under its top findings, with or without a findings widget beside it: the trace of
     * the website's own ID pattern with Remove; else without a pattern, where a number is among its findings, the answer
     * where the ID pattern raises the score or on a mixed website the names of digits only to mark as correct where that
     * raises it (the names from all findings, not the widget's top ones); else the values marked as correct with Take
     * back where there are ACCEPT_ALL_MIN at least, all IDs (the way back after its own click); else null.
     *
     * Under a readable pattern it offers "mark all" as the findings header does, where a number is among its findings
     * (the two widgets of a dashboard never advise differently), and after that click the same way back.
     *
     * @param array{noPattern: bool, hasNumbers: bool, scores: array|null, idNames?: list<string>, acceptRoom?: int|null,
     *     acceptScores?: array|null, ownIdPattern?: bool, accepted?: int, acceptedIds?: bool, readablePattern?: bool} $s
     */
    public static function widgetKind(array $s): ?string
    {
        if (!empty($s['ownIdPattern'])) {
            return 'trace';
        }
        if (!empty($s['readablePattern'])) {
            if (!empty($s['hasNumbers']) && self::markAllRises($s)) {
                return 'numbers';
            }

            return self::acceptedBack($s) ? 'accepted' : null;
        }
        if (empty($s['noPattern'])) {
            return null;
        }
        $scores = $s['scores'] ?? null;
        if (!empty($s['hasNumbers'])) {
            if (self::previewRises($scores) && (int) ($scores['id_names'] ?? 0) > 0) {
                return 'answer';
            }
            $accept = $s['acceptScores'] ?? null;
            if ($scores !== null && !self::previewHelps($scores) && self::markAllFits($s['idNames'] ?? [], $s['acceptRoom'] ?? null)
                && self::rises($accept['score'] ?? null, $accept['score_after'] ?? null)
            ) {
                return 'numbers';
            }
        }

        return self::acceptedBack($s) ? 'accepted' : null;
    }

    /**
     * Whether the values marked as correct read as one "mark all" to take back: ACCEPT_ALL_MIN at least, all of them IDs.
     * Pure.
     *
     * @param array{accepted?: int, acceptedIds?: bool} $s
     */
    private static function acceptedBack(array $s): bool
    {
        return (int) ($s['accepted'] ?? 0) >= self::ACCEPT_ALL_MIN && !empty($s['acceptedIds']);
    }

    /** Whether "mark all" fits (two names at least, room) and raises the score in whole percent. Pure. */
    private static function markAllRises(array $s): bool
    {
        $accept = $s['acceptScores'] ?? null;

        return self::markAllFits($s['idNames'] ?? [], $s['acceptRoom'] ?? null)
            && self::rises($accept['score'] ?? null, $accept['score_after'] ?? null);
    }

    /** Whether a pattern is in force that allows more than IDs (the names of digits only stay findings there). Pure. */
    public static function readablePattern(string $pattern): bool
    {
        return $pattern !== '' && !self::isIdPattern($pattern);
    }

    /**
     * The offer for IDs on the page as a row's concern: "pattern" where the answer or the question offers the ID pattern,
     * "markAll" where "mark all" is offered, else '' (from the kinds of headerKinds() or widgetKind()). Pure.
     *
     * @param list<string|null> $kinds
     */
    public static function idOffer(array $kinds): string
    {
        if (array_intersect(['answer', 'question'], $kinds) !== []) {
            return 'pattern';
        }

        return in_array('numbers', $kinds, true) ? 'markAll' : '';
    }

    /**
     * Whether the page's offer for IDs covers a "Number only" finding: the ID pattern
     * covers findings whose values are all digits only; "mark all" a single spelling of digits only (idNames()). Such a
     * row carries the offer's button where the score card carries the offer, and neither the advice to rename nor a
     * loud button of its own elsewhere. Returns the offer ('pattern' or 'markAll'), or null where it does not cover the
     * finding. Pure.
     *
     * @param list<string> $values the finding's values to accept, as getFindings lists them
     * @param string $offer idOffer()
     */
    public static function rowHintKey(string $type, array $values, string $offer): ?string
    {
        if ($type !== Finding::NUMERIC || $offer === '' || $values === []) {
            return null;
        }
        if ($offer === 'markAll') {
            return count($values) === 1 && self::isId((string) $values[0]) ? 'markAll' : null;
        }
        foreach ($values as $value) {
            if (!self::isId((string) $value)) {
                return null;
            }
        }

        return 'pattern';
    }

    /**
     * Whether the button of the offer names the score it brings: known, and higher than now. Pure.
     *
     * @param string $offer idOffer()
     * @param array{acceptScores?: array|null, scores?: array|null} $s as for headerLine()
     */
    public static function offerNamesScore(string $offer, array $s): bool
    {
        if ($offer === 'markAll') {
            return self::rises($s['acceptScores']['score'] ?? null, $s['acceptScores']['score_after'] ?? null);
        }

        return $offer === 'pattern' && self::previewRises($s['scores'] ?? null) && (int) ($s['scores']['id_names'] ?? 0) > 0;
    }

    /**
     * The page's offer for IDs as the button of a row it covers: the same
     * button, label and confirmation as above the findings ("Mark all 3 as correct: 82%", "Count IDs as intended:
     * 100%"); the button beside it marks the single value. '' without an offer. Pure.
     *
     * @param string $offer idOffer()
     * @param array{idNames?: list<string>, acceptScores?: array|null, scores?: array|null} $s as for headerLine()
     * @param callable(string, array=): string $translate
     * @param callable(float): string $formatPercent
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     * @param bool $withValues false for a row: its "mark all" takes the names of the line above the findings or of the
     *     score card (javascripts/accept.js), so a page of rows does not carry the list in every row and its metadata
     */
    public static function offerButton(string $offer, array $s, callable $translate, callable $formatPercent, array $pageQuery = [], bool $withValues = true): string
    {
        if ($offer === 'markAll') {
            $names = array_values((array) ($s['idNames'] ?? []));
            $label = self::offerNamesScore($offer, $s)
                ? $translate('FeinwerkCampaignScore_AcceptAllCardButton', [count($names), $formatPercent((float) $s['acceptScores']['score_after'])])
                : $translate('FeinwerkCampaignScore_AcceptAllButton', [count($names)]);

            return '<button type="button" class="fwcs-accept-all-btn fwcs-row-btn"' . ($withValues ? self::valuesAttribute($names) : '')
                . self::dataAttributes($pageQuery) . '>' . htmlspecialchars($label, ENT_QUOTES) . '</button>';
        }
        if ($offer === 'pattern') {
            $label = self::offerNamesScore($offer, $s)
                ? $translate('FeinwerkCampaignScore_IdPatternCardButton', [$formatPercent((float) $s['scores']['score_with_id_pattern'])])
                : $translate('FeinwerkCampaignScore_IdPatternButton');

            return '<button type="button" class="fwcs-idpattern-btn fwcs-row-btn"' . self::dataAttributes($pageQuery) . '>'
                . htmlspecialchars($label, ENT_QUOTES) . '</button>';
        }

        return '';
    }

    /**
     * The widget's top findings (ScoreCard::variables() 'problems', in the order of $findings): where the offer covers a
     * finding (rowHintKey()) and the problem shows a hint (no suggestion), the hint goes, so the row reads "Number only
     * (Campaign name)"; the widget's line under them names the offer once. Pure.
     *
     * @param list<array<string, mixed>> $problems
     * @param list<array<string, mixed>> $findings getFindings rows, columns and metadata merged
     * @return list<array<string, mixed>>
     */
    public static function problemHints(array $problems, array $findings, string $offer): array
    {
        foreach ($problems as $i => $problem) {
            $covered = self::rowHintKey((string) ($findings[$i]['type'] ?? ''), array_map('strval', (array) ($findings[$i]['accept'] ?? [])), $offer);
            if ($covered !== null && (string) ($problem['hint'] ?? '') !== '') {
                $problems[$i]['hint'] = '';
            }
        }

        return $problems;
    }

    /**
     * The widget's score card where it shows an offer for IDs: the rows the offer covers lose their rename advice
     * (problemHints()), and the points of the top findings above the list go, because the offer's button names the score
     * the click reaches (one figure for the gain). Without an offer ('') the card stays as it is. Pure.
     *
     * @param array{problems?: list<array{hint?: string}>, topPoints?: string|null, topPointsOne?: string|null} $card the widget's score card
     *     (ScoreCard, with its top findings)
     * @param list<array{type?: string, accept?: list<string>}> $findings the findings behind those rows, in the same order
     * @param string $offer idOffer(): "pattern", "markAll" or '' for none
     * @return array the card with problems and topPoints adjusted
     */
    public static function withOffer(array $card, array $findings, string $offer): array
    {
        if ($offer === '') {
            return $card;
        }
        $card['problems'] = self::problemHints((array) ($card['problems'] ?? []), $findings, $offer);
        $card['topPoints'] = null;
        $card['topPointsOne'] = null;

        return $card;
    }

    /**
     * The line of the score card ($modifier "card") or of the dashboard widget ("hint") for a kind of cardKind() or
     * widgetKind(), as HTML; '' for null. The modifier decides what the stylesheet hides: the findings header hides its
     * own line where the card carries one (--card); the widget's line (--hint) always stays.
     *
     * @param string|null $kind 'trace', 'answer', 'numbers' or 'accepted' (cardKind(), widgetKind()), null for nothing
     * @param array{scores?: array|null, idNames?: list<string>, acceptScores?: array|null, pattern?: string,
     *     acceptedValues?: list<string>} $s as for cardKind() and widgetKind(), plus the pattern in force and getRules'
     *     accepted_values
     * @param string $modifier "card" (score card) or "hint" (dashboard widget), the line's class for the stylesheet
     * @param callable(string, array=): string $translate
     * @param callable(float): string $formatPercent a whole percent, as the score card shows it
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     */
    public static function cardLine(?string $kind, array $s, string $modifier, callable $translate, callable $formatPercent, array $pageQuery = []): string
    {
        $scores = (array) ($s['scores'] ?? []);
        switch ($kind) {
            case 'trace':
                return self::trace((string) ($s['pattern'] ?? ''), $translate, $pageQuery);
            case 'answer':
                return self::answer((int) ($scores['id_names'] ?? 0), $formatPercent((float) ($scores['score_with_id_pattern'] ?? 0)),
                    round((float) ($scores['score_with_id_pattern'] ?? 0)) >= 100, $modifier, $translate, $pageQuery);
            case 'numbers':
                return self::numbersCard((array) ($s['idNames'] ?? []), $formatPercent((float) ($s['acceptScores']['score_after'] ?? 0)),
                    $modifier, $translate, $pageQuery);
            case 'accepted':
                return self::acceptedCard((array) ($s['acceptedValues'] ?? []), $translate, $pageQuery);
        }

        return '';
    }

    /**
     * The lines above the findings (headerKinds()), as HTML.
     *
     * @param array{canAccept: bool, rule: array|null, numbers: int, idNames: list<string>, acceptRoom: int|null,
     *     scores: array|null, accepted: int, hasForm: bool} $s as headerKinds(), plus acceptedValues (list<string>) and
     *     acceptScores (score and score_after of marking idNames as correct, null: unknown) and withoutOffer (true: only
     *     the pattern in force and the values marked as correct, where the rows the offer is about are not in view)
     * @param callable(string, array=): string $translate
     * @param callable(float): string $formatPercent a whole percent, as the score card shows it
     * @param array{period?: string, date?: string, segment?: string} $pageQuery the period the dialogs' previews read
     */
    public static function headerLine(array $s, string $settingsUrl, callable $translate, callable $formatPercent, array $pageQuery = []): string
    {
        $s['hasForm'] = $settingsUrl !== '';
        $html = '';
        $scores = $s['scores'] ?? null;
        foreach (self::headerKinds($s) as $kind) {
            if (!empty($s['withoutOffer']) && self::idOffer([$kind]) !== '') {
                continue;
            }
            switch ($kind) {
                case 'status':
                    $rule = (array) $s['rule'];
                    $html .= self::statusLine(self::patternOf($rule), (string) ($rule['source'] ?? ''), $settingsUrl, $translate, $pageQuery);
                    break;
                case 'numbers':
                    // the score the click reaches on the button, where marking them raises it
                    $accept = $s['acceptScores'] ?? null;
                    $html .= self::acceptAllLine($s['idNames'], $translate, $pageQuery,
                        self::rises($accept['score'] ?? null, $accept['score_after'] ?? null) ? $formatPercent((float) ($accept['score_after'] ?? 0)) : null);
                    break;
                case 'answer':
                    // the modifier "question": where the score card of the page answers, the stylesheet hides this one
                    $html .= self::answer((int) $scores['id_names'], $formatPercent((float) $scores['score_with_id_pattern']),
                        round((float) $scores['score_with_id_pattern']) >= 100, 'question', $translate, $pageQuery);
                    break;
                case 'question':
                    $html .= self::question('question', $translate, $pageQuery);
                    break;
                case 'accepted':
                    $html .= self::acceptedLine((array) ($s['acceptedValues'] ?? []), $settingsUrl, $translate, $pageQuery);
                    break;
            }
        }

        return $html;
    }

    /** Whether the line that marks all names of digits only as correct fits: two at least, and room for them. Pure. */
    public static function markAllFits(array $idNames, ?int $acceptRoom): bool
    {
        $count = count($idNames);

        return $count >= self::ACCEPT_ALL_MIN && ($acceptRoom === null || $count <= $acceptRoom);
    }

    /** Whether a pattern allows only IDs (Convention::hasIdPattern()). Pure. */
    public static function isIdPattern(string $pattern): bool
    {
        return $pattern !== '' && Convention::defaults()->withNamePattern($pattern)->hasIdPattern();
    }

    /** @param array|null $rule the rule name_pattern of getRules */
    private static function patternOf(?array $rule): string
    {
        return $rule !== null ? trim((string) ($rule['value'] ?? '')) : '';
    }

    /**
     * The pattern in force and where it comes from: the website's own with a button that removes it after a confirmation
     * and the link to its form; the one for all websites with a link to set one for this website (the website's field is
     * empty there, so nothing to remove).
     *
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     */
    public static function statusLine(string $pattern, string $source, string $settingsUrl, callable $translate, array $pageQuery = []): string
    {
        $own = $source === 'website';

        $text = self::withCode($translate($own ? 'FeinwerkCampaignScore_PatternStatusSite' : 'FeinwerkCampaignScore_PatternStatusAll', ["\x01"]), $pattern);
        // only a website's own pattern has a button that the sentence describes
        [$sentence, $describedBy] = $own ? self::described($text) : [$text, ''];

        return '<p class="fwcs-idpattern fwcs-idpattern--status">' . $sentence
            . ($own
                ? ' <button type="button" class="fwcs-pattern-remove-btn fwcs-row-btn"' . $describedBy . self::dataAttributes($pageQuery) . '>'
                    . htmlspecialchars($translate('FeinwerkCampaignScore_PatternRemove'), ENT_QUOTES) . '</button>'
                : '')
            . ' <a class="fwcs-idpattern__link" href="' . htmlspecialchars($settingsUrl, ENT_QUOTES) . '">'
            . htmlspecialchars($translate($own ? 'FeinwerkCampaignScore_PatternChange' : 'FeinwerkCampaignScore_PatternSetOwn'), ENT_QUOTES)
            . '</a></p>';
    }

    /**
     * The score card after the click: the website's ID pattern, and Remove with the same
     * confirmation, where the user acted.
     *
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     */
    public static function trace(string $pattern, callable $translate, array $pageQuery = []): string
    {
        [$sentence, $describedBy] = self::described(self::withCode($translate('FeinwerkCampaignScore_IdPatternTrace', ["\x01"]), $pattern));

        return '<p class="fwcs-idpattern fwcs-idpattern--trace">' . $sentence
            . ' <button type="button" class="fwcs-pattern-remove-btn fwcs-row-btn"' . $describedBy . self::dataAttributes($pageQuery) . '>'
            . htmlspecialchars($translate('FeinwerkCampaignScore_PatternRemove'), ENT_QUOTES) . '</button></p>';
    }

    /**
     * A translated text with the pattern as code where the marker \x01 stands; the characters right before and after it
     * ("(", ").") stay on its line (no lone ")." in French).
     */
    private static function withCode(string $text, string $pattern): string
    {
        $code = '<code>' . htmlspecialchars($pattern, ENT_QUOTES) . '</code>';

        return (string) preg_replace_callback('/(\S*)\x01(\S*)/u', static function (array $m) use ($code): string {
            return '<span class="fwcs-nowrap">' . $m[1] . $code . $m[2] . '</span>';
        }, htmlspecialchars($text, ENT_QUOTES));
    }

    /**
     * The question with the button that sets the ID pattern after a confirmation, where the preview is unknown or equal.
     * The button carries the period of the page for the dry run, escaped.
     *
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     */
    public static function question(string $modifier, callable $translate, array $pageQuery = []): string
    {
        [$sentence, $describedBy] = self::described(htmlspecialchars($translate('FeinwerkCampaignScore_IdPatternQuestion'), ENT_QUOTES));

        return '<p class="fwcs-idpattern fwcs-idpattern--' . htmlspecialchars($modifier, ENT_QUOTES) . '">' . $sentence
            . ' <button type="button" class="fwcs-idpattern-btn fwcs-row-btn"' . $describedBy . self::dataAttributes($pageQuery) . '>'
            . htmlspecialchars($translate('FeinwerkCampaignScore_IdPatternButton'), ENT_QUOTES) . '</button></p>';
    }

    /**
     * The answer: how many campaign names are IDs, and the score the click reaches on the button that opens the
     * confirmation. $modifier "card" in the score card (the findings header then hides its line), "question" above the
     * findings, "hint" in the dashboard widget.
     *
     * @param int $idNames campaign names the ID pattern makes clean (the preview's id_names)
     * @param string $scoreAfter the score with the ID pattern, formatted (whole percent, as the card)
     * @param bool $all whether the click reaches 100 %: then all campaign names are IDs
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     */
    public static function answer(int $idNames, string $scoreAfter, bool $all, string $modifier, callable $translate, array $pageQuery = []): string
    {
        if ($all) {
            $answer = $idNames === 1
                ? $translate('FeinwerkCampaignScore_IdPatternCardAnswerAllOne')
                : $translate('FeinwerkCampaignScore_IdPatternCardAnswerAll', [$idNames]);
        } else {
            $answer = $idNames === 1
                ? $translate('FeinwerkCampaignScore_IdPatternCardAnswerOne')
                : $translate('FeinwerkCampaignScore_IdPatternCardAnswer', [$idNames]);
        }

        [$sentence, $describedBy] = self::described(htmlspecialchars($answer, ENT_QUOTES), 'fwcs-idpattern__answer');

        return '<p class="fwcs-idpattern fwcs-idpattern--' . htmlspecialchars($modifier, ENT_QUOTES) . '">' . $sentence
            . ' <button type="button" class="fwcs-idpattern-btn fwcs-row-btn"' . $describedBy . self::dataAttributes($pageQuery) . '>'
            . htmlspecialchars($translate('FeinwerkCampaignScore_IdPatternCardButton', [$scoreAfter]), ENT_QUOTES) . '</button></p>';
    }

    /**
     * The score card ($modifier "card") or the dashboard widget ("hint") of a mixed website: the names of digits only
     * and the score marking them all as correct reaches, on the button
     * of the confirmation that lists them.
     *
     * @param list<string> $names
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     */
    public static function numbersCard(array $names, string $scoreAfter, string $modifier, callable $translate, array $pageQuery = []): string
    {
        $count = count($names);

        [$sentence, $describedBy] = self::described(htmlspecialchars($translate('FeinwerkCampaignScore_NumbersLine', [$count]), ENT_QUOTES), 'fwcs-idpattern__answer');

        return '<p class="fwcs-idpattern fwcs-idpattern--' . htmlspecialchars($modifier, ENT_QUOTES) . '">' . $sentence
            . ' <button type="button" class="fwcs-accept-all-btn fwcs-row-btn"' . $describedBy . self::valuesAttribute($names) . self::dataAttributes($pageQuery) . '>'
            . htmlspecialchars($translate('FeinwerkCampaignScore_AcceptAllCardButton', [$count, $scoreAfter]), ENT_QUOTES) . '</button></p>';
    }

    /**
     * The names of digits only and one button that marks them all as correct after a confirmation listing them (API
     * acceptValues); the values as Matomo stores them, as JSON, escaped. With $scoreAfter the button names the score the
     * click reaches, as in the card.
     *
     * @param list<string> $names
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     * @param string|null $scoreAfter the score after marking them, formatted; null: unknown or no rise
     */
    public static function acceptAllLine(array $names, callable $translate, array $pageQuery = [], ?string $scoreAfter = null): string
    {
        $count = count($names);
        $label = $scoreAfter !== null
            ? $translate('FeinwerkCampaignScore_AcceptAllCardButton', [$count, $scoreAfter])
            : $translate('FeinwerkCampaignScore_AcceptAllButton', [$count]);

        [$sentence, $describedBy] = self::described(htmlspecialchars($translate('FeinwerkCampaignScore_NumbersLine', [$count]), ENT_QUOTES));

        return '<p class="fwcs-idpattern fwcs-idpattern--numbers">' . $sentence
            . ' <button type="button" class="fwcs-accept-all-btn fwcs-row-btn"' . $describedBy . self::valuesAttribute($names) . self::dataAttributes($pageQuery) . '>'
            . htmlspecialchars($label, ENT_QUOTES) . '</button></p>';
    }

    /**
     * The values marked as correct for the website: their number, a button that takes them all back
     * after a confirmation listing them (API removeAcceptedValues: also those marked one by one earlier), and the form.
     *
     * @param list<string> $values getRules' accepted_values
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     */
    public static function acceptedLine(array $values, string $settingsUrl, callable $translate, array $pageQuery = []): string
    {
        $count = count($values);

        [$sentence, $describedBy] = self::described(htmlspecialchars(
            $count === 1 ? $translate('FeinwerkCampaignScore_AcceptedLineOne') : $translate('FeinwerkCampaignScore_AcceptedLine', [$count]),
            ENT_QUOTES
        ));

        return '<p class="fwcs-idpattern fwcs-idpattern--accepted">' . $sentence
            . ' <button type="button" class="fwcs-accepted-undo-btn fwcs-row-btn"' . $describedBy . self::valuesAttribute($values) . self::dataAttributes($pageQuery) . '>'
            . htmlspecialchars($translate('FeinwerkCampaignScore_AcceptedUndo'), ENT_QUOTES) . '</button>'
            . ' <a class="fwcs-idpattern__link" href="' . htmlspecialchars($settingsUrl, ENT_QUOTES) . '">'
            . htmlspecialchars($translate('FeinwerkCampaignScore_PatternChange'), ENT_QUOTES) . '</a></p>';
    }

    /**
     * The score card where no pattern is in force and the values marked as correct are IDs, as after "mark all": their
     * number and Take back. The line above the findings keeps their sentence and the link
     * to the website settings (without its button there).
     *
     * @param list<string> $values getRules' accepted_values (all of them: Take back takes them all back)
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     */
    public static function acceptedCard(array $values, callable $translate, array $pageQuery = []): string
    {
        $count = count($values);

        [$sentence, $describedBy] = self::described(htmlspecialchars(
            $count === 1 ? $translate('FeinwerkCampaignScore_AcceptedLineOne') : $translate('FeinwerkCampaignScore_AcceptedLine', [$count]),
            ENT_QUOTES
        ));

        return '<p class="fwcs-idpattern fwcs-idpattern--accepted-card">' . $sentence
            . ' <button type="button" class="fwcs-accepted-undo-btn fwcs-row-btn"' . $describedBy . self::valuesAttribute($values) . self::dataAttributes($pageQuery) . '>'
            . htmlspecialchars($translate('FeinwerkCampaignScore_AcceptedUndo'), ENT_QUOTES) . '</button></p>';
    }

    /** A new id for a line's sentence (see described()), also for the card's next step. */
    public static function lineId(): string
    {
        return 'fwcs-line-' . bin2hex(random_bytes(5));
    }

    /**
     * A line's sentence in a span with an id of its own, and the attribute that names it as the description of the
     * line's button: a screen reader then reads the result where the focus lands ("Take back, 3 campaign values are
     * marked as correct"). The id is random, because widgets and reports load in requests of their own and a counter
     * would repeat on the same page.
     *
     * @param string $sentenceHtml the sentence, already escaped
     * @return array{0: string, 1: string} the span, and ' aria-describedby="..."' for the button
     */
    private static function described(string $sentenceHtml, string $class = ''): array
    {
        $id = self::lineId();

        return [
            '<span id="' . $id . '"' . ($class !== '' ? ' class="' . $class . '"' : '') . '>' . $sentenceHtml . '</span>',
            ' aria-describedby="' . $id . '"',
        ];
    }

    /** @param list<string> $values */
    private static function valuesAttribute(array $values): string
    {
        return ' data-values="' . htmlspecialchars((string) json_encode(array_values($values), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES) . '"';
    }

    /** @param array{period?: string, date?: string, segment?: string} $pageQuery */
    private static function dataAttributes(array $pageQuery): string
    {
        $data = '';
        foreach (['period', 'date', 'segment'] as $key) {
            if (isset($pageQuery[$key]) && $pageQuery[$key] !== '') {
                $data .= ' data-' . $key . '="' . htmlspecialchars((string) $pageQuery[$key], ENT_QUOTES) . '"';
            }
        }

        return $data;
    }

    /** Whether a score rises in whole percent, as the card and the dialogs compare. Pure. */
    public static function rises(?float $now, ?float $after): bool
    {
        return $now !== null && $after !== null && round($after) > round($now);
    }

    /**
     * Whether "Number only" findings cause at least CARD_SHARE of the missing points (the points of all findings add up
     * to what the score misses): then the score card may carry the question.
     *
     * @param array<string, float> $gainByType finding type => points
     */
    public static function inCard(array $gainByType): bool
    {
        $total = 0.0;
        foreach ($gainByType as $gain) {
            $total += max(0.0, (float) $gain);
        }
        $numbers = max(0.0, (float) ($gainByType[Finding::NUMERIC] ?? 0));

        return $numbers > 0 && $numbers >= $total * self::CARD_SHARE;
    }

    /**
     * The points per finding type of getFindings rows (columns and metadata merged, as Ui/ScoreWidget reads them).
     *
     * @param list<array<string, mixed>> $findings
     * @return array<string, float>
     */
    public static function gainByType(array $findings): array
    {
        $gains = [];
        foreach ($findings as $finding) {
            $type = (string) ($finding['type'] ?? '');
            if ($type !== '') {
                $gains[$type] = ($gains[$type] ?? 0.0) + (float) ($finding['score_gain'] ?? 0);
            }
        }

        return $gains;
    }

    /** @param list<array<string, mixed>> $findings whether one of them is a "Number only" finding */
    public static function hasNumbers(array $findings): bool
    {
        foreach ($findings as $finding) {
            if ((string) ($finding['type'] ?? '') === Finding::NUMERIC) {
                return true;
            }
        }

        return false;
    }

    /**
     * The campaign names of the "Number only" findings (their values to accept), each once, as Matomo stores them.
     *
     * @param list<array<string, mixed>> $findings getFindings rows, columns and metadata merged
     * @return list<string>
     */
    public static function numberNames(array $findings): array
    {
        $names = [];
        foreach ($findings as $finding) {
            if ((string) ($finding['type'] ?? '') !== Finding::NUMERIC || !is_array($finding['accept'] ?? null)) {
                continue;
            }
            foreach ($finding['accept'] as $value) {
                $names[(string) $value] = true;
            }
        }

        return array_map('strval', array_keys($names));
    }

    /**
     * The campaign names that "mark all" marks as correct: of the "Number only" findings with one spelling, those of
     * digits only. "2026-11" or "24/7" stay findings, so they are not counted as IDs; a finding with several spellings
     * ("2026-11" and "202611") keeps its own button, so no spelling of it is marked as correct on the side.
     *
     * @param list<array<string, mixed>> $findings
     * @return list<string>
     */
    public static function idNames(array $findings): array
    {
        $single = array_values(array_filter($findings, static function ($finding): bool {
            return is_array($finding['accept'] ?? null) && count($finding['accept']) === 1;
        }));

        return array_values(array_filter(self::numberNames($single), [self::class, 'isId']));
    }

    /** @var Convention|null the convention of the ID pattern, built once (it validates the pattern and builds lists) */
    private static $idConvention = null;

    /** Whether a value consists of digits only (Convention::ID_PATTERN). Pure. */
    public static function isId(string $value): bool
    {
        if (self::$idConvention === null) {
            self::$idConvention = Convention::defaults()->withNamePattern(Convention::ID_PATTERN);
        }

        return self::$idConvention->matchesNamePattern($value);
    }

    /** Whether values marked as correct are all IDs (what "mark all" marks); false for none. Pure. @param list<string> $values */
    public static function allIds(array $values): bool
    {
        foreach ($values as $value) {
            if (!self::isId((string) $value)) {
                return false;
            }
        }

        return $values !== [];
    }

    /** Whether getRules' rules have no pattern for campaign names in force. Pure. */
    public static function noPattern(array $rules): bool
    {
        $value = is_array($rules['name_pattern'] ?? null) ? ($rules['name_pattern']['value'] ?? null) : null;

        return $value === null || $value === '';
    }

    /**
     * Whether the preview of the ID pattern (Check/IdPatternPreview::scores()) shows no fall, in whole percent as the
     * score card and the dialog compare. Pure.
     *
     * @param array{score?: float|null, score_with_id_pattern?: float|null} $preview
     */
    public static function previewHelps(array $preview): bool
    {
        $now = $preview['score'] ?? null;
        $after = $preview['score_with_id_pattern'] ?? null;

        return $now !== null && $after !== null && round((float) $after) >= round((float) $now);
    }

    /**
     * Whether the preview shows a higher score in whole percent: the card and the widget offer the click only then. Pure.
     *
     * @param array{score?: float|null, score_with_id_pattern?: float|null}|null $preview
     */
    public static function previewRises(?array $preview): bool
    {
        $now = $preview['score'] ?? null;
        $after = $preview['score_with_id_pattern'] ?? null;

        return $now !== null && $after !== null && round((float) $after) > round((float) $now);
    }
}
