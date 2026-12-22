<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Ui;

use Piwik\Date;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Arrival;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Finding;

/**
 * The readable form of a finding in the report and the widget.
 */
final class FindingTexts
{
    /** finding type => translation key */
    public const TYPES = [
        Finding::INCOMPLETE => 'FeinwerkCampaignScore_TypeIncomplete',
        Finding::VARIANTS => 'FeinwerkCampaignScore_TypeVariants',
        Finding::ALIAS => 'FeinwerkCampaignScore_TypeAlias',
        Finding::UNUSUAL_MEDIUM => 'FeinwerkCampaignScore_TypeUnusualMedium',
        Finding::FORMAT => 'FeinwerkCampaignScore_TypeFormat',
        Finding::SEPARATOR => 'FeinwerkCampaignScore_TypeSeparator',
        Finding::PATTERN => 'FeinwerkCampaignScore_TypePattern',
        Finding::NUMERIC => 'FeinwerkCampaignScore_TypeNumeric',
        Finding::SIMILAR => 'FeinwerkCampaignScore_TypeSimilar',
    ];

    /** campaign field => translation key */
    public const FIELDS = [
        'name' => 'FeinwerkCampaignScore_FieldName',
        'keyword' => 'FeinwerkCampaignScore_FieldKeyword',
        'source' => 'FeinwerkCampaignScore_FieldSource',
        'medium' => 'FeinwerkCampaignScore_FieldMedium',
        'content' => 'FeinwerkCampaignScore_FieldContent',
        'group' => 'FeinwerkCampaignScore_FieldGroup',
        'placement' => 'FeinwerkCampaignScore_FieldPlacement',
    ];

    /**
     * The value column: spelling variants with their visits, "(not set)" for a missing value, else the value.
     *
     * @param array<string|int, int> $values value => visits
     * @param callable(string): string $translate
     * @param callable(int|float): string $formatNumber
     */
    public static function value(string $type, string $label, array $values, callable $translate, callable $formatNumber): string
    {
        if ($type === Finding::INCOMPLETE) {
            return $translate('FeinwerkCampaignScore_EmptyValue');
        }
        // several spellings of one value; a single value needs no count beside the visits column
        if (count($values) > 1) {
            $parts = [];
            foreach ($values as $value => $visits) {
                $parts[] = $value . ' (' . $formatNumber($visits) . ')';
            }
            return implode(', ', $parts);
        }
        return $label;
    }

    /** the points a finding shows at least: fewer are shown as "< 0.1", not as 0 */
    public const MIN_POINTS = 0.1;

    /**
     * The score points of a finding as shown (score card, widget): "+2.6", "< 0.1" for less, '' for none.
     *
     * @param callable(int|float): string $formatOneDecimal
     */
    public static function points(float $gain, callable $formatOneDecimal, string $sign = '+'): string
    {
        if ($gain <= 0) {
            return '';
        }
        $rounded = round($gain, 1);

        return $rounded > 0 ? $sign . $formatOneDecimal($rounded) : '< ' . $formatOneDecimal(self::MIN_POINTS);
    }

    /** @param callable(string): string $translate */
    public static function type(string $type, callable $translate): string
    {
        return isset(self::TYPES[$type]) ? $translate(self::TYPES[$type]) : $type;
    }

    /** @param callable(string): string $translate */
    public static function field(string $field, callable $translate): string
    {
        return isset(self::FIELDS[$field]) ? $translate(self::FIELDS[$field]) : $field;
    }

    /**
     * Where the values occur, as plain text (Matomo's HTML encoding undone; escape it for HTML):
     * "winter-sale (facebook, Facebook Ads), spring-sale (google, cpc)". With $ownField the row's own field is left out,
     * because the row shows its value already: under a name
     * "facebook / Facebook Ads, google / cpc", under a source or medium "winter-sale (cpc)"; each combination once.
     *
     * @param list<array{name: ?string, source: ?string, medium: ?string, visits: int}> $contexts
     * @param callable(string): string $translate
     * @param string|null $ownField name, source or medium: the field of a row with one value (or a missing one)
     */
    public static function contexts(array $contexts, callable $translate, ?string $ownField = null): string
    {
        $empty = $translate('FeinwerkCampaignScore_EmptyValue');
        $text = static function ($value) use ($empty): string {
            return $value === null || $value === '' ? $empty : html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        };
        $parts = [];
        foreach ($contexts as $context) {
            if ($ownField === null) {
                $parts[] = $text($context['name'] ?? null) . ' (' . $text($context['source'] ?? null) . ', ' . $text($context['medium'] ?? null) . ')';
                continue;
            }
            // under a campaign name "source / medium"; under a source or medium the campaign name first and the other
            // field in brackets, because "x / y" reads as source / medium
            if ($ownField === 'name') {
                $parts[] = $text($context['source'] ?? null) . ' / ' . $text($context['medium'] ?? null);
            } else {
                $other = $ownField === 'source' ? 'medium' : 'source';
                $parts[] = $text($context['name'] ?? null) . ' (' . $text($context[$other] ?? null) . ')';
            }
        }
        return implode(', ', array_values(array_unique($parts)));
    }
    /**
     * What to do with a finding that has no clean suggestion, as plain text: a missing value is to be added, an unusual
     * medium to be taken from the list or added, a name outside the pattern to be renamed (the widget's arrow promises
     * a fix); else a general "change it in the links". $field is kept for later texts per field.
     *
     * @param callable(string, array=): string $translate like Piwik::translate(string $key, array $args = [])
     */
    public static function hint(string $type, string $field, callable $translate): string
    {
        if ($type === Finding::INCOMPLETE) {
            return $translate('FeinwerkCampaignScore_HintIncomplete');
        }
        if ($type === Finding::UNUSUAL_MEDIUM) {
            return $translate('FeinwerkCampaignScore_HintUnusualMedium');
        }
        if ($type === Finding::PATTERN) {
            return $translate('FeinwerkCampaignScore_HintPattern');
        }
        if ($type === Finding::SIMILAR) {
            return $translate('FeinwerkCampaignScore_HintSimilar');
        }
        if ($type === Finding::NUMERIC) {
            return $translate('FeinwerkCampaignScore_HintNumeric');
        }
        return $translate('FeinwerkCampaignScore_HintChangeInLinks');
    }

    /**
     * The spelling variants as chips with their visits, the suggested spelling marked. HTML,
     * every value escaped once (Matomo stores tracked values HTML-encoded: decoded first). aria-hidden: the label next
     * to it says the same for screen readers.
     *
     * @param array<string|int, int> $values value => visits
     * @param callable(int|float): string $formatNumber
     */
    public static function chips(array $values, string $suggestion, callable $formatNumber): string
    {
        $html = '';
        foreach ($values as $value => $visits) {
            $text = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $clean = $suggestion !== '' && (string) $value === $suggestion;
            $html .= '<span class="fwcs-chip' . ($clean ? ' fwcs-chip--clean' : '') . '">'
                . ($clean ? '<span class="fwcs-chip__mark">&#10003;</span>' : '')
                . htmlspecialchars($text, ENT_QUOTES, 'UTF-8')
                . '<span class="fwcs-chip__count">' . htmlspecialchars($formatNumber($visits), ENT_QUOTES, 'UTF-8') . '</span></span>';
        }
        return $html === '' ? '' : '<span class="fwcs-chips" aria-hidden="true">' . $html . '</span>';
    }

    /**
     * Whether the value of a finding still arrives ("still arriving", "last seen Nov 16, 2026", once it stopped "not since Nov 9,
     * 2026" or "no longer arriving"; for a missing value "still missing", "last missing on ..."), '' where nothing is
     * known. Plain text: the words alone tell the states apart, as in the email.
     *
     * @param string $state Check/Arrival: arriving, quiet, stopped or ''
     * @param string $lastSeen YYYY-MM-DD or ''
     * @param callable(string, array=): string $translate
     */
    public static function arrival(string $type, string $state, string $lastSeen, callable $translate): string
    {
        $missing = $type === Finding::INCOMPLETE;
        if ($state === Arrival::ARRIVING) {
            return $translate($missing ? 'FeinwerkCampaignScore_ArrivalMissing' : 'FeinwerkCampaignScore_ArrivalArriving');
        }
        if ($state !== Arrival::QUIET && $state !== Arrival::STOPPED) {
            return '';
        }

        if ($lastSeen === '') {
            return $translate($missing ? 'FeinwerkCampaignScore_ArrivalMissingStopped' : 'FeinwerkCampaignScore_ArrivalStopped');
        }
        if ($state === Arrival::STOPPED) {
            return $translate($missing ? 'FeinwerkCampaignScore_ArrivalMissingNotSince' : 'FeinwerkCampaignScore_ArrivalNotSince', [self::day($lastSeen)]);
        }

        return $translate($missing ? 'FeinwerkCampaignScore_ArrivalMissingLast' : 'FeinwerkCampaignScore_ArrivalLastSeen', [self::day($lastSeen)]);
    }

    /** arrival() for the small line under a value, after its problem and field: a tick where the value stopped arriving. */
    public static function arrivalHtml(string $type, string $state, string $lastSeen, callable $translate): string
    {
        $text = self::arrival($type, $state, $lastSeen, $translate);
        if ($text === '') {
            return '';
        }
        $stopped = Arrival::hasStopped($state);

        // the dot stays at the end of a line, never at the start of the next; in a narrow table, where the state gets a
        // line of its own, it goes (stylesheets). Its space stands inside its element: Matomo's table cells drop white
        // space between two tags
        return ($stopped ? '<span class="fwcs-arrival__dot">&nbsp;· </span>' : "\u{00A0}" . '· ') . '<span class="fwcs-arrival' . ($stopped ? ' fwcs-arrival--stopped' : '') . '" title="'
            . htmlspecialchars($translate('FeinwerkCampaignScore_ArrivalTitle', [Arrival::DAYS]), ENT_QUOTES, 'UTF-8') . '">'
            . ($stopped ? '<span aria-hidden="true">&#10003;</span>&nbsp;' : '') . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</span>';
    }

    /** A day in the user's language, in one piece ("Nov 9, 2026"). */
    private static function day(string $day): string
    {
        try {
            return str_replace(' ', "\u{00A0}", Date::factory($day)->getLocalized(Date::DATE_FORMAT_SHORT, false));
        } catch (\Throwable $e) {
            // no date format of a language: the day as the API gives it
            return $day;
        }
    }

    /**
     * What a campaign brought in all its spellings together ("Together 14 conversions"): only for several spellings with a
     * conversion; their visits stand on the chips and in the table's own column. Plain text.
     *
     * @param array<string, int> $values value => visits
     * @param callable(string, array=): string $translate
     * @param callable(int|float): string $formatNumber
     */
    public static function together(array $values, int $conversions, callable $translate, callable $formatNumber): string
    {
        if (count($values) < 2 || $conversions <= 0) {
            return '';
        }

        return $conversions === 1
            ? $translate('FeinwerkCampaignScore_SpellingsTogetherOne')
            : $translate('FeinwerkCampaignScore_SpellingsTogether', [$formatNumber($conversions)]);
    }

    /**
     * The lines on several spellings as HTML: what the campaign brought in all of them (together()) and, where Campaign
     * Manager counts all of them as one campaign, that it does while Matomo's reports do not; why correcting the links
     * stays worthwhile is its title. '' without any of them.
     *
     * @param string $campaign the campaign they count as in Campaign Manager, '' for none
     * @param callable(string, array=): string $translate
     * @param string $pageUrl Campaign Manager's page Data quality, '' where nothing may be linked (embedded widgets)
     */
    public static function spellingsHtml(string $together, string $campaign, callable $translate, string $pageUrl = ''): string
    {
        $escape = static function (string $text): string {
            return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        };
        $html = $together !== '' ? '<span class="fwcs-context">' . $escape($together) . '</span>' : '';
        if ($campaign !== '') {
            $html .= '<span class="fwcs-context"><span title="' . $escape($translate('FeinwerkCampaignScore_CountedAsOneTitle')) . '">'
                . sprintf(
                    $escape($translate('FeinwerkCampaignScore_CountedAsOne', ['%1$s', '%2$s'])),
                    $pageUrl !== '' ? '<a class="fwcs-context__link" href="' . $escape($pageUrl) . '">' : '',
                    $pageUrl !== '' ? '</a>' : ''
                ) . '</span></span>';
        }

        return $html;
    }

    /**
     * The link to the page of Campaign Manager where these spellings can still be put together, as HTML; '' without an
     * address.
     *
     * @param string $pageUrl Campaign Manager's page Data quality
     * @param callable(string, array=): string $translate
     */
    public static function countTogetherLink(string $pageUrl, callable $translate): string
    {
        return $pageUrl === '' ? '' : '<a href="' . htmlspecialchars($pageUrl, ENT_QUOTES, 'UTF-8') . '" title="'
            . htmlspecialchars($translate('FeinwerkCampaignScore_CountTogetherTitle'), ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars($translate('FeinwerkCampaignScore_CountTogether'), ENT_QUOTES, 'UTF-8') . '</a>';
    }

    /**
     * The filter above the findings table: "All" and one chip per type present, each with its count; the active one
     * pressed (javascripts/findings.js reloads the table with the parameter findingType). '' with fewer than two types.
     *
     * @param array<string, int> $counts finding type => findings
     * @param list<string> $active the types filtered for, [] for all
     * @param callable(string, array=): string $translate
     * @param callable(int|float): string $formatNumber
     */
    public static function filter(array $counts, array $active, callable $translate, callable $formatNumber): string
    {
        $present = [];
        foreach (Finding::TYPES as $type) {
            if (($counts[$type] ?? 0) > 0) {
                $present[$type] = (int) $counts[$type];
            }
        }
        if (count($present) < 2) {
            return '';
        }
        $chip = static function (string $type, string $label, int $count, bool $pressed) use ($formatNumber): string {
            return '<button type="button" class="fwcs-filter__chip' . ($pressed ? ' is-active' : '') . '" data-fwcs-type="'
                . htmlspecialchars($type, ENT_QUOTES, 'UTF-8') . '" aria-pressed="' . ($pressed ? 'true' : 'false') . '">'
                . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
                . ' <span class="fwcs-filter__count">' . htmlspecialchars($formatNumber($count), ENT_QUOTES, 'UTF-8') . '</span></button>';
        };
        $html = $chip('', $translate('FeinwerkCampaignScore_FilterAll'), (int) array_sum($present), $active === []);
        foreach ($present as $type => $count) {
            $html .= $chip($type, self::type($type, $translate), $count, $active === [$type]);
        }
        // the number of all findings: a narrow widget that shows them all drops the chips (javascripts/findings.js)
        return '<div class="fwcs-filter" role="group" data-fwcs-total="' . (int) array_sum($present) . '" aria-label="'
            . htmlspecialchars($translate('FeinwerkCampaignScore_FilterLabel'), ENT_QUOTES, 'UTF-8') . '">' . $html . '</div>';
    }
}
