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
 * Where teams that name campaigns by ID meet the pattern for campaign names (UI review 2026-12-01 D2, D3 and D4, then the
 * four proposals of the evening review; Peter, 2026-12-01: all chosen, "go den empfehlungen folgen"):
 * - above the findings the pattern in force with the way to remove (the website's own) or change it; else, without a
 *   pattern, the question with its button, or on a mixed website, where the ID pattern would lower the score, one
 *   button that marks all campaign names without letters as correct;
 * - in the score card, where numbers cause most of the missing points and the click raises the score, the answer first;
 * - in the dashboard widget a button that opens the same confirmation.
 * Only for admins of the website (javascripts/accept.js, API useIdPattern, acceptValues, removeNamePattern). Pure.
 */
final class IdPatternUi
{
    /** the share of the missing points from "Number only" findings at which the score card carries the question */
    public const CARD_SHARE = 0.5;

    /** at least this many campaign names without letters for the line that marks them all as correct */
    public const ACCEPT_ALL_MIN = 2;

    /**
     * The line above the findings. '' for view users, for a pattern without a form to link to, and without number
     * findings; on a mixed website with a single name without letters too (its row has the button).
     *
     * @param int $numbers the number of "Number only" findings
     * @param bool $canAccept whether the user is an admin of the website
     * @param array{value: ?string, source: string}|null $rule the rule name_pattern of getRules (source website,
     *        all_websites or default), null for none
     * @param string $settingsUrl the website form (GetFindings::settingsUrl())
     * @param callable(string, array=): string $translate
     * @param array{period?: string, date?: string, segment?: string} $pageQuery the period the dialogs' previews read
     * @param array{score?: float|null, score_with_id_pattern?: float|null}|null $scores the preview of the ID pattern,
     *        null where unknown (then the question, whose dialog warns)
     * @param list<string> $numberNames the campaign names of digits only (IDs) of the "Number only" findings, as Matomo
     *        stores them (idNames()); "mark all" takes only these (UI review 2026-12-01 22:28 D1: 2026-11 and 24/7 are no IDs)
     * @param int|null $acceptRoom how many more values the website can mark as correct (MeasurableSettings::MAX_ACCEPTED
     *        minus its values marked as correct), null where unknown: beyond it the line shows nothing (its click would
     *        always fail)
     */
    public static function headerLine(
        int $numbers,
        bool $canAccept,
        ?array $rule,
        string $settingsUrl,
        callable $translate,
        array $pageQuery = [],
        ?array $scores = null,
        array $numberNames = [],
        ?int $acceptRoom = null
    ): string {
        if (!$canAccept) {
            return '';
        }
        $pattern = $rule !== null ? (string) ($rule['value'] ?? '') : '';
        if ($pattern !== '') {
            return $settingsUrl === '' ? '' : self::statusLine($pattern, (string) ($rule['source'] ?? ''), $settingsUrl, $translate, $pageQuery);
        }
        if ($numbers <= 0) {
            return '';
        }
        // a mixed website: the ID pattern would lower the score, marking the names as correct raises it (proposal 2)
        if ($scores !== null && !self::previewHelps($scores)) {
            $count = count($numberNames);
            return $count >= self::ACCEPT_ALL_MIN && ($acceptRoom === null || $count <= $acceptRoom)
                ? self::acceptAllLine($numberNames, $translate)
                : '';
        }

        return self::question('question', $translate, $pageQuery);
    }

    /**
     * The pattern in force and where it comes from: the website's own with a button that removes it after a confirmation
     * (proposal 4) and the link to its form; the one for all websites with a link to set one for this website (the
     * website's field is empty there, so nothing to remove).
     *
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     */
    public static function statusLine(string $pattern, string $source, string $settingsUrl, callable $translate, array $pageQuery = []): string
    {
        $own = $source === 'website';

        // the pattern as code, so a full stop after it does not read as part of it (UI review 2026-12-01 W2)
        $marker = "\x01";
        $text = htmlspecialchars($translate($own ? 'FeinwerkCampaignScore_PatternStatusSite' : 'FeinwerkCampaignScore_PatternStatusAll', [$marker]), ENT_QUOTES);

        return '<p class="fwcs-idpattern fwcs-idpattern--status">'
            . str_replace($marker, '<code>' . htmlspecialchars($pattern, ENT_QUOTES) . '</code>', $text)
            . ($own
                ? ' <button type="button" class="fwcs-pattern-remove-btn fwcs-row-btn"' . self::dataAttributes($pageQuery) . '>'
                    . htmlspecialchars($translate('FeinwerkCampaignScore_PatternRemove'), ENT_QUOTES) . '</button>'
                : '')
            . ' <a class="fwcs-idpattern__link" href="' . htmlspecialchars($settingsUrl, ENT_QUOTES) . '">'
            . htmlspecialchars($translate($own ? 'FeinwerkCampaignScore_PatternChange' : 'FeinwerkCampaignScore_PatternSetOwn'), ENT_QUOTES)
            . '</a></p>';
    }

    /**
     * The question with the button that sets the ID pattern after a confirmation; $modifier "question" above the
     * findings. The button carries the period of the page for the dry run, escaped.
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
     * The score card's answer (proposal 1): how many campaign names are IDs, and the score the click reaches, on the
     * button that opens the same confirmation. The modifier "card" makes the findings header hide its question.
     *
     * @param int $idNames campaign names the ID pattern would make clean (idNames())
     * @param string $scoreAfter the score with the ID pattern, formatted (whole percent, as the card)
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     * @param bool $all whether the click reaches 100 %: then all campaign names are IDs
     */
    public static function cardAnswer(int $idNames, string $scoreAfter, callable $translate, array $pageQuery = [], bool $all = false): string
    {
        // all of them where the click reaches 100 % (UI review 2026-12-01 22:28 W2), else "N of your"
        if ($all) {
            $answer = $idNames === 1
                ? $translate('FeinwerkCampaignScore_IdPatternCardAnswerAllOne')
                : $translate('FeinwerkCampaignScore_IdPatternCardAnswerAll', [$idNames]);
        } else {
            $answer = $idNames === 1
                ? $translate('FeinwerkCampaignScore_IdPatternCardAnswerOne')
                : $translate('FeinwerkCampaignScore_IdPatternCardAnswer', [$idNames]);
        }

        return '<p class="fwcs-idpattern fwcs-idpattern--card"><span class="fwcs-idpattern__answer">' . htmlspecialchars($answer, ENT_QUOTES) . '</span>'
            . ' <button type="button" class="fwcs-idpattern-btn fwcs-row-btn"' . self::dataAttributes($pageQuery) . '>'
            . htmlspecialchars($translate('FeinwerkCampaignScore_IdPatternCardButton', [$scoreAfter]), ENT_QUOTES) . '</button></p>';
    }

    /**
     * The dashboard widget's line (proposal 3): a button that opens the same confirmation on the dashboard; the
     * stylesheet hides it where a findings widget of the page asks already.
     *
     * @param array{period?: string, date?: string, segment?: string} $pageQuery
     */
    public static function widgetButton(callable $translate, array $pageQuery = []): string
    {
        return '<button type="button" class="fwcs-idpattern-btn fwcs-card__idhint-btn"' . self::dataAttributes($pageQuery) . '>'
            . htmlspecialchars($translate('FeinwerkCampaignScore_IdPatternWidgetHint'), ENT_QUOTES) . '</button>';
    }

    /**
     * A mixed website (proposal 2): the campaign names without letters and one button that marks them all as correct
     * after a confirmation listing them (API acceptValues); the values as Matomo stores them, as JSON, escaped.
     *
     * @param list<string> $names
     */
    public static function acceptAllLine(array $names, callable $translate): string
    {
        $count = count($names);

        return '<p class="fwcs-idpattern fwcs-idpattern--numbers">'
            . htmlspecialchars($translate('FeinwerkCampaignScore_NumbersLine', [$count]), ENT_QUOTES)
            . ' <button type="button" class="fwcs-accept-all-btn fwcs-row-btn" data-values="'
            . htmlspecialchars((string) json_encode(array_values($names), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES) . '">'
            . htmlspecialchars($translate('FeinwerkCampaignScore_AcceptAllButton', [$count]), ENT_QUOTES) . '</button></p>';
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
     * Where the score widget shows the ID pattern: "card" on the report page where numbers cause most of the missing
     * points, "hint" in the dashboard widget where a number is among its findings, else null; never embedded, only for
     * admins, only without a pattern in force, and only where the click raises the score (Peter, 2026-12-01: "Nur wo
     * nicht sinkt (Empfohlen)"; a card that shows the result on its button only where there is one). The checks that
     * read Matomo run last and only where it may show.
     *
     * @param list<array<string, mixed>> $findings the findings the widget shows (getFindings rows)
     * @param callable(): bool $isAdmin
     * @param callable(): bool $withoutPattern
     * @param callable(): bool $rises whether the preview shows a higher score (previewRises())
     */
    public static function widgetPlacement(
        bool $asDashboardWidget,
        bool $embedded,
        int $idSite,
        array $findings,
        callable $isAdmin,
        callable $withoutPattern,
        callable $rises
    ): ?string {
        if ($embedded || $idSite <= 0) {
            return null;
        }
        if ($asDashboardWidget) {
            $place = self::hasNumbers($findings) ? 'hint' : null;
        } else {
            $place = self::inCard(self::gainByType($findings)) ? 'card' : null;
        }

        return $place !== null && $isAdmin() && $withoutPattern() && $rises() ? $place : null;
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
