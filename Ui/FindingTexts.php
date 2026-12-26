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
     * The value column: spelling variants with their visits, "(not set)" for a missing value, else the value. A possible
     * typo in the row of another finding is named as one: "newsleter (14, possible typo)".
     *
     * @param array<string|int, int> $values value => visits
     * @param callable(string, array=): string $translate
     * @param callable(int|float): string $formatNumber
     * @param mixed $typos the row's metadata typos
     * @param string $typoState typoState(), where no line of its own gives it
     * @param string $space before the visits in brackets
     */
    public static function value(string $type, string $label, array $values, callable $translate, callable $formatNumber, $typos = null, string $typoState = '', string $space = ' '): string
    {
        if ($type === Finding::INCOMPLETE) {
            return $translate('FeinwerkCampaignScore_EmptyValue');
        }
        // several spellings of one value; a single value needs no count beside the visits column
        return count($values) > 1 ? self::counted($type, $values, $translate, $formatNumber, $typos, $typoState, $space) : $label;
    }

    /**
     * The same for the score widget, where the suggestion follows with its visits: without the clean spelling where that is in
     * use, "winter sale (18), winter_sale (12)" before "winter-sale (90)". A number stays on the line of its spelling.
     *
     * @param array<string|int, int> $values value => visits
     * @param callable(string, array=): string $translate
     * @param callable(int|float): string $formatNumber
     * @param mixed $typos the row's metadata typos
     */
    public static function valueToChange(string $type, string $label, array $values, string $suggestion, callable $translate, callable $formatNumber, $typos = null, string $typoState = ''): string
    {
        [$values, $isShorter] = self::withoutClean($values, $suggestion);
        return $isShorter ? self::counted($type, $values, $translate, $formatNumber, $typos, $typoState, "\u{00A0}")
            : self::value($type, $label, $values, $translate, $formatNumber, $typos, $typoState, "\u{00A0}");
    }

    /**
     * The spellings of a finding without the clean one where that is in use and follows as the suggestion.
     *
     * @param array<string|int, int> $values value => visits
     * @return array{0: array<string|int, int>, 1: bool} and whether it was among them
     */
    public static function withoutClean(array $values, string $suggestion): array
    {
        if (!self::showsClean($values, $suggestion)) {
            return [$values, false];
        }
        unset($values[$suggestion]);

        return [$values, true];
    }

    /**
     * @param array<string|int, int> $values value => visits
     * @param callable(string, array=): string $translate
     * @param callable(int|float): string $formatNumber
     * @param mixed $typos the row's metadata typos
     */
    private static function counted(string $type, array $values, callable $translate, callable $formatNumber, $typos, string $typoState, string $space): string
    {
        $parts = [];
        foreach ($values as $value => $visits) {
            $count = $formatNumber($visits);
            $parts[] = $value . $space . '(' . (self::isTypo($type, $typos, (string) $value) ? $translate('FeinwerkCampaignScore_TypeWithTypo', [$count])
                . ($typoState !== '' ? ', ' . $typoState : '') : $count) . ')';
        }
        return implode(', ', $parts);
    }

    /**
     * The spellings of a row without their visits, for the email, the possible typos named as such; '' where the row of
     * another finding has none.
     *
     * @param array<string|int, int> $values value => visits
     * @param mixed $typos the row's metadata typos
     * @param callable(string, array=): string $translate
     * @param string $typoState typoState()
     */
    public static function valuesWithTypos(string $type, array $values, $typos, callable $translate, string $typoState = ''): string
    {
        if (count(Finding::rowTypes($type, $typos)) < 2) {
            return '';
        }
        return implode(', ', array_map(static function ($value) use ($type, $typos, $translate, $typoState): string {
            if (!self::isTypo($type, $typos, (string) $value)) {
                return (string) $value;
            }
            return $typoState === '' ? $translate('FeinwerkCampaignScore_TypoValue', [(string) $value])
                : $translate('FeinwerkCampaignScore_TypoValueState', [(string) $value, $typoState]);
        }, array_keys($values)));
    }

    /**
     * Whether a value is a possible typo in the row of another finding (a row of typos only says so as its problem).
     *
     * @param mixed $typos the row's metadata typos
     */
    private static function isTypo(string $type, $typos, string $value): bool
    {
        return count(Finding::rowTypes($type, $typos)) > 1 && in_array($value, array_map('strval', $typos), true);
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

    /** points a finding has to cost more or less than in the previous period to say so: from here on the score can show it */
    public const MIN_CHANGE = 0.5;

    /**
     * How many points more (minus: less) a finding costs than in the previous period; 0 where that is less than MIN_CHANGE
     * or not known, as for a new one.
     *
     * @param mixed $previous the row's metadata previous_score_gain, null or false without it
     */
    public static function changeOf(float $gain, $previous): float
    {
        $change = $previous === null || $previous === false ? 0.0 : $gain - (float) $previous;

        return abs($change) < self::MIN_CHANGE ? 0.0 : $change;
    }

    /**
     * What the finding cost in the previous period, for the line below its points: "was +1.7". '' for a new one, without
     * points or where it costs about the same (MIN_CHANGE).
     *
     * @param mixed $previous the row's metadata previous_score_gain, null or false without it
     * @param callable(string, array=): string $translate
     * @param callable(int|float): string $formatOneDecimal
     */
    public static function before(float $gain, $previous, callable $translate, callable $formatOneDecimal): string
    {
        if ($gain <= 0 || self::changeOf($gain, $previous) === 0.0) {
            return '';
        }

        return $translate('FeinwerkCampaignScore_ScoreGainBefore', [
            (float) $previous > 0 ? self::points((float) $previous, $formatOneDecimal) : $formatOneDecimal(0),
        ]);
    }

    /**
     * What fixing the findings of the pressed filter brings, below the filter: "Fixing these 5 brings up to +13.1 points."
     * Those without points and those that no longer arrive need no fix: then it says how many of the rows it counts, and
     * where none is left to fix, that what costs points here stopped arriving. '' without a filter, where only one finding
     * brings points or stopped arriving (its row says it) and where none ever did.
     *
     * @param array{rows: int, open: int, points: float, stopped: int}|null $open ResultTables::openPoints(), null without a filter
     * @param callable(string, array=): string $translate
     * @param callable(int|float): string $formatNumber
     * @param callable(int|float): string $formatOneDecimal
     * @param bool $besideOffer the line for IDs below it is about the same rows and names the score they bring: the sum goes
     *     where that line shows (stylesheets/campaignscore.css)
     */
    public static function filterSum(?array $open, callable $translate, callable $formatNumber, callable $formatOneDecimal, bool $besideOffer = false): string
    {
        $text = '';
        $class = 'fwcs-filter__sum';
        if ($open !== null && $open['open'] === 0 && $open['stopped'] > 1) {
            $text = $translate('FeinwerkCampaignScore_CardStopped', [$formatNumber(Arrival::STOPPED_AFTER)]);
        } elseif ($open !== null && $open['open'] > 1 && round($open['points'], 1) > 0) {
            $text = $translate(
                $open['open'] === $open['rows'] ? 'FeinwerkCampaignScore_TopFindingsPoints' : 'FeinwerkCampaignScore_FilterPointsSome',
                [$formatNumber($open['open']), self::points($open['points'], $formatOneDecimal, '')]
            );
            $class .= $besideOffer ? ' fwcs-filter__sum--offer' : '';
        }

        return $text === '' ? '' : '<div class="' . $class . '">'
            . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</div>';
    }

    /**
     * The problem of a finding in words; with a possible typo in its row "Spelling variants, possible typo".
     *
     * @param callable(string, array=): string $translate
     * @param mixed $typos the row's metadata typos
     */
    public static function type(string $type, callable $translate, $typos = null): string
    {
        $name = isset(self::TYPES[$type]) ? $translate(self::TYPES[$type]) : $type;

        return count(Finding::rowTypes($type, $typos)) > 1 ? $translate('FeinwerkCampaignScore_TypeWithTypo', [$name]) : $name;
    }

    /** @param callable(string): string $translate */
    public static function field(string $field, callable $translate): string
    {
        return isset(self::FIELDS[$field]) ? $translate(self::FIELDS[$field]) : $field;
    }

    /**
     * The line with the places of a row, "Found in: ..." (contexts()). It leaves out what the row names already: its own field
     * with one value, and for several spellings of a campaign name the names, where all of them share one source and medium
     * (Finding::$onePlace). Where only those to change do, it names them so: "Other spellings in: newsletter / email", because
     * the clean one occurs elsewhere, too.
     *
     * @param list<array{name: ?string, source: ?string, medium: ?string, visits: int}> $contexts
     * @param int $values the number of values of the row
     * @param int $toChange how many of them are to change (Finding::valuesToChange())
     * @param callable(string, array=): string $translate
     */
    public static function places(array $contexts, string $field, int $values, int $toChange, bool $onePlace, bool $onePlaceToChange, callable $translate): string
    {
        $othersOnly = $values > 1 && $field === 'name' && !$onePlace && $onePlaceToChange;
        $key = !$othersOnly ? 'ContextLabel' : ($toChange === 1 ? 'ContextLabelOther' : 'ContextLabelOthers');

        return $translate('FeinwerkCampaignScore_' . $key, [self::contexts($contexts, $translate,
            $values < 2 || ($field === 'name' && ($onePlace || $onePlaceToChange)) ? $field : null)]);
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
     * Why each value of a row is there, for the dialog that marks some of them as correct: another spelling or a possible typo
     * of the suggested value, else the row's problem. One text for several values with the same reason. Plain text.
     *
     * @param list<string> $values the row's metadata accept
     * @param mixed $typos the row's metadata typos
     * @param callable(string, array=): string $translate
     * @return array<string|int, string> value => text, or '' => the text for all of them
     */
    public static function choiceNotes(string $type, array $values, $typos, string $suggestion, callable $translate): array
    {
        $typos = is_array($typos) ? array_map('strval', $typos) : [];
        $of = [html_entity_decode($suggestion, ENT_QUOTES | ENT_HTML5, 'UTF-8')];
        $spelling = in_array($type, [Finding::VARIANTS, Finding::FORMAT, Finding::SEPARATOR], true);
        $reasons = [];
        foreach ($values as $value) {
            $reasons[$value] = in_array((string) $value, $typos, true) ? 'Typo' : ($spelling ? 'Spelling' : '');
        }
        $note = static function (string $reason, string $plural) use ($type, $suggestion, $of, $translate): string {
            return $reason === '' || $suggestion === ''
                ? self::type($reason === 'Typo' ? Finding::SIMILAR : $type, $translate)
                : $translate('FeinwerkCampaignScore_AcceptNote' . $reason . $plural, $of);
        };
        if (count($reasons) > 1 && count(array_unique($reasons)) === 1) {
            return ['' => $note((string) reset($reasons), 's')];
        }
        return array_map(static function (string $reason) use ($note): string {
            return $note($reason, '');
        }, $reasons);
    }

    /**
     * A campaign value as HTML with a place to break after each underscore: a long name then breaks between its words, as it
     * does at hyphens, not within one. An element, not a hidden character, so a copied name stays as it is. Matomo stores
     * tracked values HTML-encoded: decoded, then escaped once.
     */
    public static function breakable(string $value): string
    {
        return str_replace('_', '_<wbr>', htmlspecialchars(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8'));
    }

    /**
     * One value without other spellings, where it has an underscore: Matomo prints a row's name itself, without a place to
     * break. '' for any other value. aria-hidden: the name beside it says the same for screen readers.
     */
    public static function nameHtml(string $value): string
    {
        return strpos($value, '_') === false ? '' : '<span class="fwcs-name" aria-hidden="true">' . self::breakable($value) . '</span>';
    }

    /**
     * The spelling variants as chips with their visits, the suggested spelling marked with a tick, a possible typo with a
     * question mark and an outline: it costs no points. HTML, every value escaped once (Matomo stores tracked values
     * HTML-encoded: decoded first). aria-hidden: the label next to it says the same for screen readers.
     *
     * @param array<string|int, int> $values value => visits
     * @param callable(int|float): string $formatNumber
     * @param mixed $typos the row's metadata typos
     * @param string $typoTitle what the outline means
     */
    public static function chips(array $values, string $suggestion, callable $formatNumber, $typos = null, string $typoTitle = ''): string
    {
        $typos = is_array($typos) ? array_map('strval', $typos) : [];
        $html = '';
        foreach ($values as $value => $visits) {
            $clean = self::isClean($value, $suggestion);
            $typo = !$clean && in_array((string) $value, $typos, true);
            $html .= '<span class="fwcs-chip' . ($clean ? ' fwcs-chip--clean' : '') . ($typo ? ' fwcs-chip--typo' : '') . '"'
                . ($typo && $typoTitle !== '' ? ' title="' . htmlspecialchars($typoTitle, ENT_QUOTES, 'UTF-8') . '"' : '') . '>'
                . ($clean ? '<span class="fwcs-chip__mark">&#10003;</span>' : ($typo ? '<span class="fwcs-chip__mark">?</span>' : ''))
                // in an element of its own: the chip is a flex box, which would put a gap at each place to break
                . '<span>' . self::breakable((string) $value) . '</span>'
                . '<span class="fwcs-chip__count">' . htmlspecialchars($formatNumber($visits), ENT_QUOTES, 'UTF-8') . '</span></span>';
        }
        return $html === '' ? '' : '<span class="fwcs-chips" aria-hidden="true">' . $html . '</span>';
    }

    /**
     * The suggestion in its own column (wide tables): the clean spelling as the chip with its tick and its visits where it is
     * in use, and the chips under the value leave it out there; else the text to change the value to. HTML.
     *
     * @param array<string|int, int> $values value => visits
     * @param callable(int|float): string $formatNumber
     */
    public static function suggestionHtml(array $values, string $suggestion, callable $formatNumber): string
    {
        if (!self::showsClean($values, $suggestion)) {
            return self::breakable($suggestion);
        }
        // for screen readers the value's name counts the visits of each spelling
        return '<span class="fwcs-chip fwcs-chip--clean"><span class="fwcs-chip__mark" aria-hidden="true">&#10003;</span><span>'
            . self::breakable($suggestion) . '</span><span class="fwcs-chip__count" aria-hidden="true">'
            . htmlspecialchars($formatNumber($values[$suggestion]), ENT_QUOTES, 'UTF-8') . '</span></span>';
    }

    /** Whether the chips of a value show the suggestion already, as the clean spelling with its tick. */
    public static function showsClean(array $values, string $suggestion): bool
    {
        foreach (count($values) > 1 ? array_keys($values) : [] as $value) {
            if (self::isClean($value, $suggestion)) {
                return true;
            }
        }

        return false;
    }

    /** @param int|string $value a key of the values, which PHP makes a number for digits only */
    private static function isClean($value, string $suggestion): bool
    {
        return $suggestion !== '' && (string) $value === $suggestion;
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

    /**
     * The note on the possible typos in the row of another finding whose own values stopped arriving while these may
     * not have ("possible typo: last seen Dec 18, 2026", where that is not known "possible typo still to check"): the row
     * then reads as done otherwise. '' where there is nothing to say.
     *
     * @param array<string, mixed> $row the row's metadata (Arrival::onlyTyposOpen())
     * @param callable(string, array=): string $translate
     */
    public static function typosToCheck(array $row, callable $translate): string
    {
        if (!Arrival::onlyTyposOpen($row)) {
            return '';
        }
        $arrival = self::typoArrival($row, $translate);

        return $arrival !== '' ? $translate('FeinwerkCampaignScore_ArrivalTypo', [$arrival]) : $translate('FeinwerkCampaignScore_ArrivalTypoOpen');
    }

    /**
     * The same note for right behind the value ("last seen Dec 18, 2026"), where the row has one such typo and its state is
     * known: the email and the score widget say it there instead of in typosToCheck(). '' otherwise.
     *
     * @param array<string, mixed> $row the row's metadata
     * @param callable(string, array=): string $translate
     */
    public static function typoState(array $row, callable $translate): string
    {
        return Arrival::onlyTyposOpen($row) && count((array) ($row['typos'] ?? [])) === 1 ? self::typoArrival($row, $translate) : '';
    }

    /**
     * arrival() of the possible typos in a row, in words that go with "possible typo" (its gender in French and Spanish).
     *
     * @param array<string, mixed> $row the row's metadata
     * @param callable(string, array=): string $translate
     */
    private static function typoArrival(array $row, callable $translate): string
    {
        $state = (string) ($row['typos_arrival'] ?? '');
        $lastSeen = (string) ($row['typos_last_seen'] ?? '');

        return $state === Arrival::QUIET && $lastSeen !== ''
            ? $translate('FeinwerkCampaignScore_TypoLastSeen', [self::day($lastSeen)])
            : self::arrival(Finding::SIMILAR, $state, $lastSeen, $translate);
    }

    /**
     * Whether a finding on the screen names its field: not the campaign name, which goes without saying, almost every finding
     * is about it, and not where the problem names it already ("Unusual medium", "Source alias"). Always for a missing value,
     * which shows no value to go by.
     *
     * @param string $fieldKey a key of FIELDS, such as name or source
     */
    public static function saysField(string $type, string $fieldKey): bool
    {
        return $type === Finding::INCOMPLETE
            || ($fieldKey !== 'name' && $type !== Finding::UNUSUAL_MEDIUM && $type !== Finding::ALIAS);
    }

    /**
     * The small line under a value as HTML: its problem, the field, whether it still arrives, what its spellings brought in
     * together. The dot between two parts comes from the stylesheet (.fwcs-parts), only between parts on the same line. Every
     * part ends with a space, so copied text keeps its words apart; it stands inside the element, because Matomo's table cells
     * drop white space between two tags.
     *
     * The field only where it says something (saysField()).
     *
     * @param string $problem the type of the finding as text
     * @param string $fieldKey a key of FIELDS, such as name or source
     * @param string $field the field as text
     * @param string ...$more parts as HTML (arrivalHtml(), togetherHtml()), '' for none
     */
    public static function kindHtml(string $type, string $problem, string $fieldKey, string $field, string ...$more): string
    {
        $parts = '<span>' . htmlspecialchars($problem, ENT_QUOTES, 'UTF-8') . ' </span>';
        if (self::saysField($type, $fieldKey)) {
            $parts .= '<span>' . htmlspecialchars($field, ENT_QUOTES, 'UTF-8') . ' </span>';
        }

        return '<span class="fwcs-context fwcs-context--kind fwcs-parts">' . $parts . implode('', $more) . '</span>';
    }

    /**
     * arrival() as a part of kindHtml(), a tick where the value stopped arriving. '' for one that still arrives: almost every
     * finding does, so the table names only the others.
     */
    public static function arrivalHtml(string $type, string $state, string $lastSeen, callable $translate): string
    {
        $text = $state === Arrival::ARRIVING ? '' : self::arrival($type, $state, $lastSeen, $translate);
        if ($text === '') {
            return '';
        }
        $stopped = Arrival::hasStopped($state);

        return '<span class="fwcs-arrival' . ($stopped ? ' fwcs-arrival--stopped' : '') . '" title="'
            . htmlspecialchars($translate('FeinwerkCampaignScore_ArrivalTitle', [Arrival::DAYS]), ENT_QUOTES, 'UTF-8') . '">'
            . ($stopped ? '<span aria-hidden="true">&#10003;</span>&nbsp;' : '') . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . ' </span>';
    }

    /**
     * A state that needs nothing any more with its check mark, for the HTML email: "✓ no longer arriving". Plain text, in
     * one piece by no-break spaces, which every mail program knows; one with a date is too long for that on a phone.
     */
    public static function ticked(string $state, bool $inOnePiece = true): string
    {
        return "✓\u{00A0}" . ($inOnePiece ? str_replace(' ', "\u{00A0}", $state) : $state);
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
     * A text for the end of the small line under the value as a part of kindHtml(), such as what the campaign brought in all
     * spellings (together()); in a narrow table a line of its own (stylesheets). '' without it.
     */
    public static function togetherHtml(string $together): string
    {
        return $together === '' ? '' : '<span class="fwcs-together">'
            . htmlspecialchars($together, ENT_QUOTES, 'UTF-8') . ' </span>';
    }

    /**
     * The line on several spellings as HTML: where Campaign Manager counts all of them as one campaign, that it does while
     * Matomo's reports do not; why correcting the links stays worthwhile is its title. '' where it does not.
     *
     * @param string $campaign the campaign they count as in Campaign Manager, '' for none
     * @param callable(string, array=): string $translate
     * @param string $pageUrl Campaign Manager's page Data quality, '' where nothing may be linked (embedded widgets)
     */
    public static function spellingsHtml(string $campaign, callable $translate, string $pageUrl = ''): string
    {
        $escape = static function (string $text): string {
            return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        };
        return $campaign === '' ? '' : '<span class="fwcs-context"><span title="' . $escape($translate('FeinwerkCampaignScore_CountedAsOneTitle')) . '">'
            . sprintf(
                $escape($translate('FeinwerkCampaignScore_CountedAsOne', ['%1$s', '%2$s'])),
                $pageUrl !== '' ? '<a class="fwcs-context__link" href="' . $escape($pageUrl) . '">' : '',
                $pageUrl !== '' ? '</a>' : ''
            ) . '</span></span>';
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
        // short in the row; its name for screen readers and its tooltip say where it leads
        return $pageUrl === '' ? '' : '<a href="' . htmlspecialchars($pageUrl, ENT_QUOTES, 'UTF-8') . '" title="'
            . htmlspecialchars($translate('FeinwerkCampaignScore_CountTogetherTitle'), ENT_QUOTES, 'UTF-8') . '" aria-label="'
            . htmlspecialchars($translate('FeinwerkCampaignScore_CountTogether'), ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars($translate('FeinwerkCampaignScore_CountTogetherShort'), ENT_QUOTES, 'UTF-8') . '</a>';
    }

    /**
     * The filter above the findings table: "All", "New" for those that were not there in the previous period, and one chip
     * per type present, each with its count; the active one pressed (javascripts/findings.js reloads the table with the
     * parameter findingType). '' where no chip would show fewer findings than there are.
     *
     * @param array<string, int> $counts ResultTables::typeCounts(): a finding can count for several of them
     * @param int $total all findings
     * @param list<string> $active the types filtered for, [] for all
     * @param callable(string, array=): string $translate
     * @param callable(int|float): string $formatNumber
     */
    public static function filter(array $counts, int $total, array $active, callable $translate, callable $formatNumber): string
    {
        $present = [];
        foreach (Finding::TYPES as $type) {
            if (($counts[$type] ?? 0) > 0) {
                $present[$type] = (int) $counts[$type];
            }
        }
        // where all findings are new or none is, the chip changes nothing, unless it is the one pressed
        $new = (int) ($counts[Finding::FILTER_NEW] ?? 0);
        $withNew = ($new > 0 && $new < $total) || $active === [Finding::FILTER_NEW];
        if (count($present) < 2) {
            $present = [];
        }
        if (($present === [] && !$withNew) || $total < 2) {
            return '';
        }
        $chip = static function (string $type, string $label, int $count, bool $pressed) use ($formatNumber): string {
            return '<button type="button" class="fwcs-filter__chip' . ($pressed ? ' is-active' : '') . '" data-fwcs-type="'
                . htmlspecialchars($type, ENT_QUOTES, 'UTF-8') . '" aria-pressed="' . ($pressed ? 'true' : 'false') . '">'
                . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
                . ' <span class="fwcs-filter__count">' . htmlspecialchars($formatNumber($count), ENT_QUOTES, 'UTF-8') . '</span></button>';
        };
        $html = $chip('', $translate('FeinwerkCampaignScore_FilterAll'), $total, $active === []);
        if ($withNew) {
            $html .= $chip(Finding::FILTER_NEW, $translate('FeinwerkCampaignScore_FilterNew'), $new, $active === [Finding::FILTER_NEW]);
        }
        foreach ($present as $type => $count) {
            $html .= $chip($type, self::type($type, $translate), $count, $active === [$type]);
        }
        // the number of all findings: a narrow widget that shows them all drops the chips (javascripts/findings.js)
        return '<div class="fwcs-filter" role="group" data-fwcs-total="' . $total . '" aria-label="'
            . htmlspecialchars($translate('FeinwerkCampaignScore_FilterLabel'), ENT_QUOTES, 'UTF-8') . '">' . $html . '</div>';
    }
}
