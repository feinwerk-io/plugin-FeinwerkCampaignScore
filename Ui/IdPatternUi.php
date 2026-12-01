<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Ui;

use Piwik\Plugins\FeinwerkCampaignScore\Check\Finding;

/**
 * Where teams that name campaigns by ID meet the pattern for campaign names (UI review 2026-12-01 D2, D3 and D4; Peter,
 * 2026-12-01, all four chosen): above the findings the pattern in force with the way to change it, else the question with
 * its button (javascripts/accept.js, API useIdPattern); the same question in the score card where numbers cause most of
 * the missing points; a line in the dashboard widget. Only for admins of the website. Pure.
 */
final class IdPatternUi
{
    /** the share of the missing points from "Number only" findings at which the score card carries the question */
    public const CARD_SHARE = 0.5;

    /**
     * The line above the findings: a pattern in force named with a link to the website form (D2: also right after the
     * one click, so the way back is in sight), else the question where campaign names of digits only are findings
     * (header modifier "question": the stylesheet hides it where the score card of the page carries it). '' for view
     * users, for a pattern without a form to link to and without number findings.
     *
     * @param int $numbers the number of "Number only" findings
     * @param bool $canAccept whether the user is an admin of the website
     * @param array{value: ?string, source: string}|null $rule the rule name_pattern of getRules (source website,
     *        all_websites or default), null for none
     * @param string $settingsUrl the website form (GetFindings::settingsUrl())
     * @param callable(string, array=): string $translate
     * @param array{period?: string, date?: string, segment?: string} $preview the period the dialog's preview reads
     */
    public static function headerLine(int $numbers, bool $canAccept, ?array $rule, string $settingsUrl, callable $translate, array $preview = []): string
    {
        if (!$canAccept) {
            return '';
        }
        $pattern = $rule !== null ? (string) ($rule['value'] ?? '') : '';
        if ($pattern !== '') {
            return $settingsUrl === '' ? '' : self::statusLine($pattern, (string) ($rule['source'] ?? ''), $settingsUrl, $translate);
        }

        return $numbers > 0 ? self::question('question', $translate, $preview) : '';
    }

    /**
     * The pattern in force and where it comes from; the website's own can be changed or removed in its form, the one for
     * all websites only overridden there (the website's field is empty).
     */
    public static function statusLine(string $pattern, string $source, string $settingsUrl, callable $translate): string
    {
        $own = $source === 'website';

        // the pattern as code, so a full stop after it does not read as part of it (UI review 2026-12-01 W2)
        $marker = "\x01";
        $text = htmlspecialchars($translate($own ? 'FeinwerkCampaignScore_PatternStatusSite' : 'FeinwerkCampaignScore_PatternStatusAll', [$marker]), ENT_QUOTES);

        return '<p class="fwcs-idpattern fwcs-idpattern--status">'
            . str_replace($marker, '<code>' . htmlspecialchars($pattern, ENT_QUOTES) . '</code>', $text)
            . ' <a class="fwcs-idpattern__link" href="' . htmlspecialchars($settingsUrl, ENT_QUOTES) . '">'
            . htmlspecialchars($translate($own ? 'FeinwerkCampaignScore_PatternChangeOrRemove' : 'FeinwerkCampaignScore_PatternSetOwn'), ENT_QUOTES)
            . '</a></p>';
    }

    /**
     * The question with the button that sets the ID pattern after a confirmation; $modifier "question" above the
     * findings, "card" in the score card. The button carries the period of the page for the dry run, escaped.
     *
     * @param array{period?: string, date?: string, segment?: string} $preview
     */
    public static function question(string $modifier, callable $translate, array $preview = []): string
    {
        $data = '';
        foreach (['period', 'date', 'segment'] as $key) {
            if (isset($preview[$key]) && $preview[$key] !== '') {
                $data .= ' data-' . $key . '="' . htmlspecialchars((string) $preview[$key], ENT_QUOTES) . '"';
            }
        }

        return '<p class="fwcs-idpattern fwcs-idpattern--' . htmlspecialchars($modifier, ENT_QUOTES) . '">'
            . htmlspecialchars($translate('FeinwerkCampaignScore_IdPatternQuestion'), ENT_QUOTES)
            . ' <button type="button" class="fwcs-idpattern-btn fwcs-row-btn"' . $data . '>'
            . htmlspecialchars($translate('FeinwerkCampaignScore_IdPatternButton'), ENT_QUOTES) . '</button></p>';
    }

    /**
     * Whether "Number only" findings cause at least CARD_SHARE of the missing points (the points of all findings add up
     * to what the score misses): then the score card carries the question (D4).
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

    /** Whether getRules' rules have no pattern for campaign names in force. Pure. */
    public static function noPattern(array $rules): bool
    {
        $value = is_array($rules['name_pattern'] ?? null) ? ($rules['name_pattern']['value'] ?? null) : null;

        return $value === null || $value === '';
    }

    /**
     * Where the score widget shows the ID pattern (D4 and D3): "card" on the report page where numbers cause most of
     * the missing points, "hint" in the dashboard widget where a number is among its findings and the report can be
     * linked, else null; never embedded, only for admins, only without a pattern in force, and only where the click does
     * not lower the score (Peter, 2026-12-01, UI review F1: "Nur wo nicht sinkt (Empfohlen)"; a mixed website keeps the
     * question above the findings, with the warning). The checks that read Matomo run last and only where it may show.
     *
     * @param list<array<string, mixed>> $findings the findings the widget shows (getFindings rows)
     * @param callable(): bool $isAdmin
     * @param callable(): bool $withoutPattern
     * @param callable(): bool $helps whether the preview shows no fall (previewHelps())
     */
    public static function widgetPlacement(
        bool $asDashboardWidget,
        bool $embedded,
        int $idSite,
        array $findings,
        bool $canLinkReport,
        callable $isAdmin,
        callable $withoutPattern,
        callable $helps
    ): ?string {
        if ($embedded || $idSite <= 0) {
            return null;
        }
        if ($asDashboardWidget) {
            $place = self::hasNumbers($findings) && $canLinkReport ? 'hint' : null;
        } else {
            $place = self::inCard(self::gainByType($findings)) ? 'card' : null;
        }

        return $place !== null && $isAdmin() && $withoutPattern() && $helps() ? $place : null;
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
}
