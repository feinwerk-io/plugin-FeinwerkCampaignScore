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
 * Where teams that name campaigns by ID meet the pattern for campaign names and the values marked as correct (the UI
 * reviews of 2026-12-01; Peter: all proposals chosen, "go den empfehlungen folgen", then "offene punkte go"). One decision
 * for the findings header, the score card and the dashboard widget, each made of these lines:
 * - status: the pattern in force, the website's own with Remove (API removeNamePattern), else a link to set one;
 * - numbers: the campaign names of digits only, all marked as correct in one go (API acceptValues), on a mixed website
 *   where the ID pattern would lower the score, or under a readable pattern;
 * - answer: "Your 3 campaign names are IDs" with the score the click reaches (API useIdPattern), where it rises;
 * - question: the same click where the preview is unknown or equal;
 * - accepted: the values marked as correct, all taken back in one go (API removeAcceptedValues);
 * - trace (score card): after the click, the ID pattern of the website with Remove.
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
     *     digits only; acceptRoom: how many more values can be marked as correct (null: unknown); scores: the preview of
     *     the ID pattern (null: unknown); accepted: values marked as correct; hasForm: a website form to link to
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
            // under a readable pattern the names of digits only stay "Number only" findings (UI review 22:28 W4)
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
     * names to mark as correct where that raises it (a mixed website, UI review 22:28 D2); else null.
     *
     * @param array{ownIdPattern: bool, noPattern: bool, inCard: bool, scores: array|null, idNames: list<string>,
     *     acceptRoom: int|null, acceptScores: array|null} $s acceptScores: score and score_after of marking idNames
     */
    public static function cardKind(array $s): ?string
    {
        if (!empty($s['ownIdPattern'])) {
            return 'trace';
        }
        if (empty($s['noPattern']) || empty($s['inCard'])) {
            return null;
        }
        $scores = $s['scores'] ?? null;
        if (self::previewRises($scores) && (int) ($scores['id_names'] ?? 0) > 0) {
            return 'answer';
        }
        $accept = $s['acceptScores'] ?? null;
        if ($scores !== null && !self::previewHelps($scores) && self::markAllFits($s['idNames'] ?? [], $s['acceptRoom'] ?? null)
            && self::rises($accept['score'] ?? null, $accept['score_after'] ?? null)
        ) {
            return 'numbers';
        }

        return null;
    }

    /**
     * What the dashboard widget shows above its findings: the answer where a number is among them, no pattern is in force
     * and the ID pattern raises the score (UI review 22:28 D3: the same words as the card); else null.
     *
     * @param array{noPattern: bool, hasNumbers: bool, scores: array|null} $s
     */
    public static function widgetKind(array $s): ?string
    {
        $scores = $s['scores'] ?? null;

        return !empty($s['noPattern']) && !empty($s['hasNumbers']) && self::previewRises($scores) && (int) ($scores['id_names'] ?? 0) > 0
            ? 'answer'
            : null;
    }

    /**
     * The lines above the findings (headerKinds()), as HTML.
     *
     * @param array{canAccept: bool, rule: array|null, numbers: int, idNames: list<string>, acceptRoom: int|null,
     *     scores: array|null, accepted: int, hasForm: bool} $s as headerKinds(), plus acceptedValues (list<string>)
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
            switch ($kind) {
                case 'status':
                    $rule = (array) $s['rule'];
                    $html .= self::statusLine(self::patternOf($rule), (string) ($rule['source'] ?? ''), $settingsUrl, $translate, $pageQuery);
                    break;
                case 'numbers':
                    $html .= self::acceptAllLine($s['idNames'], $translate, $pageQuery);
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

        return '<p class="fwcs-idpattern fwcs-idpattern--status">'
            . self::withCode($translate($own ? 'FeinwerkCampaignScore_PatternStatusSite' : 'FeinwerkCampaignScore_PatternStatusAll', ["\x01"]), $pattern)
            . ($own
                ? ' <button type="button" class="fwcs-pattern-remove-btn fwcs-row-btn"' . self::dataAttributes($pageQuery) . '>'
                    . htmlspecialchars($translate('FeinwerkCampaignScore_PatternRemove'), ENT_QUOTES) . '</button>'
                : '')
            . ' <a class="fwcs-idpattern__link" href="' . htmlspecialchars($settingsUrl, ENT_QUOTES) . '">'
            . htmlspecialchars($translate($own ? 'FeinwerkCampaignScore_PatternChange' : 'FeinwerkCampaignScore_PatternSetOwn'), ENT_QUOTES)
            . '</a></p>';
    }

    /**
     * The score card after the click (UI review 22:28 D4): the website's ID pattern, and Remove with the same
     * confirmation, where the user acted.
     *
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     */
    public static function trace(string $pattern, callable $translate, array $pageQuery = []): string
    {
        return '<p class="fwcs-idpattern fwcs-idpattern--trace">'
            . self::withCode($translate('FeinwerkCampaignScore_IdPatternTrace', ["\x01"]), $pattern)
            . ' <button type="button" class="fwcs-pattern-remove-btn fwcs-row-btn"' . self::dataAttributes($pageQuery) . '>'
            . htmlspecialchars($translate('FeinwerkCampaignScore_PatternRemove'), ENT_QUOTES) . '</button></p>';
    }

    /** A translated text with the pattern as code where the marker \x01 stands (a full stop after it reads apart). */
    private static function withCode(string $text, string $pattern): string
    {
        return str_replace("\x01", '<code>' . htmlspecialchars($pattern, ENT_QUOTES) . '</code>', htmlspecialchars($text, ENT_QUOTES));
    }

    /**
     * The question with the button that sets the ID pattern after a confirmation, where the preview is unknown or equal.
     * The button carries the period of the page for the dry run, escaped.
     *
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     */
    public static function question(string $modifier, callable $translate, array $pageQuery = []): string
    {
        return '<p class="fwcs-idpattern fwcs-idpattern--' . htmlspecialchars($modifier, ENT_QUOTES) . '">'
            . htmlspecialchars($translate('FeinwerkCampaignScore_IdPatternQuestion'), ENT_QUOTES)
            . ' <button type="button" class="fwcs-idpattern-btn fwcs-row-btn"' . self::dataAttributes($pageQuery) . '>'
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

        return '<p class="fwcs-idpattern fwcs-idpattern--' . htmlspecialchars($modifier, ENT_QUOTES) . '"><span class="fwcs-idpattern__answer">'
            . htmlspecialchars($answer, ENT_QUOTES) . '</span>'
            . ' <button type="button" class="fwcs-idpattern-btn fwcs-row-btn"' . self::dataAttributes($pageQuery) . '>'
            . htmlspecialchars($translate('FeinwerkCampaignScore_IdPatternCardButton', [$scoreAfter]), ENT_QUOTES) . '</button></p>';
    }

    /**
     * The score card of a mixed website (UI review 22:28 D2): the names of digits only and the score marking them all as
     * correct reaches, on the button of the confirmation that lists them.
     *
     * @param list<string> $names
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     */
    public static function numbersCard(array $names, string $scoreAfter, callable $translate, array $pageQuery = []): string
    {
        $count = count($names);

        return '<p class="fwcs-idpattern fwcs-idpattern--card"><span class="fwcs-idpattern__answer">'
            . htmlspecialchars($translate('FeinwerkCampaignScore_NumbersLine', [$count]), ENT_QUOTES) . '</span>'
            . ' <button type="button" class="fwcs-accept-all-btn fwcs-row-btn"' . self::valuesAttribute($names) . self::dataAttributes($pageQuery) . '>'
            . htmlspecialchars($translate('FeinwerkCampaignScore_AcceptAllCardButton', [$count, $scoreAfter]), ENT_QUOTES) . '</button></p>';
    }

    /**
     * The names of digits only and one button that marks them all as correct after a confirmation listing them (API
     * acceptValues); the values as Matomo stores them, as JSON, escaped.
     *
     * @param list<string> $names
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     */
    public static function acceptAllLine(array $names, callable $translate, array $pageQuery = []): string
    {
        $count = count($names);

        return '<p class="fwcs-idpattern fwcs-idpattern--numbers">'
            . htmlspecialchars($translate('FeinwerkCampaignScore_NumbersLine', [$count]), ENT_QUOTES)
            . ' <button type="button" class="fwcs-accept-all-btn fwcs-row-btn"' . self::valuesAttribute($names) . self::dataAttributes($pageQuery) . '>'
            . htmlspecialchars($translate('FeinwerkCampaignScore_AcceptAllButton', [$count]), ENT_QUOTES) . '</button></p>';
    }

    /**
     * The values marked as correct for the website (UI review 22:28 D4): their number, a button that takes them all back
     * after a confirmation listing them (API removeAcceptedValues: also those marked one by one earlier), and the form.
     *
     * @param list<string> $values getRules' accepted_values
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     */
    public static function acceptedLine(array $values, string $settingsUrl, callable $translate, array $pageQuery = []): string
    {
        $count = count($values);

        return '<p class="fwcs-idpattern fwcs-idpattern--accepted">'
            . htmlspecialchars($count === 1 ? $translate('FeinwerkCampaignScore_AcceptedLineOne') : $translate('FeinwerkCampaignScore_AcceptedLine', [$count]), ENT_QUOTES)
            . ' <button type="button" class="fwcs-accepted-undo-btn fwcs-row-btn"' . self::valuesAttribute($values) . self::dataAttributes($pageQuery) . '>'
            . htmlspecialchars($translate('FeinwerkCampaignScore_AcceptedUndo'), ENT_QUOTES) . '</button>'
            . ' <a class="fwcs-idpattern__link" href="' . htmlspecialchars($settingsUrl, ENT_QUOTES) . '">'
            . htmlspecialchars($translate('FeinwerkCampaignScore_PatternChange'), ENT_QUOTES) . '</a></p>';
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
     * to what the score misses): then the score card may carry the question (D4).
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
     * The campaign names of the "Number only" findings that the ID pattern makes clean (digits only): "2026-11" or "24/7"
     * stay findings, so they are not counted as IDs.
     *
     * @param list<array<string, mixed>> $findings
     * @return list<string>
     */
    public static function idNames(array $findings): array
    {
        $ids = Convention::defaults()->withNamePattern(Convention::ID_PATTERN);

        return array_values(array_filter(self::numberNames($findings), [$ids, 'matchesNamePattern']));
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
