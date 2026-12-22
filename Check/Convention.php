<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Check;

/**
 * The naming convention a website's campaign values are checked against: the usual mediums, values the admins
 * accepted, the separator inside values, an optional pattern for campaign names, and whether source aliases and typo
 * hints are on. Built from the system and website settings (Data/ConventionFactory).
 */
final class Convention
{
    public const SEPARATOR_ANY = 'any';
    public const SEPARATOR_HYPHEN = '-';
    public const SEPARATOR_UNDERSCORE = '_';

    /**
     * Readable campaign names: a pattern for campaign names that allows none of them is an ID pattern, which decides about
     * names of numbers only.
     */
    private const READABLE_NAMES = [
        'sale', 'summer-sale', 'summer_sale', 'summersale', 'Summer Sale', 'Summer-Sale', 'SUMMER-SALE',
        'summer-sale-2026', '2026-summer-sale', 'summer_sale_2026', '2026_summer_sale',
    ];

    /**
     * The pattern for teams that name every campaign by ID: names of digits only (API useIdPattern).
     */
    public const ID_PATTERN = '^[0-9]+$';

    /** set in the constructor, so a convention serializes the same before and after a check (cache keys) */
    private bool $idPattern;

    /**
     * @param array<string, true> $accepted values that count as clean in every field
     * @param string|null $namePattern a PCRE pattern without delimiters for campaign names; an invalid one is ignored
     */
    public function __construct(
        public readonly MediumList $mediums,
        public readonly array $accepted = [],
        public readonly string $separator = self::SEPARATOR_ANY,
        public readonly ?string $namePattern = null,
        public readonly bool $sourceAliases = true,
        public readonly bool $typoHints = true,
        public readonly bool $numericNames = true
    ) {
        $this->idPattern = $this->hasNamePattern() && !in_array(true, array_map([$this, 'matchesNamePattern'], self::READABLE_NAMES), true);
    }

    public static function defaults(): self
    {
        return new self(MediumList::defaults());
    }

    /**
     * The usual medium behind another spelling of it, as a link should carry it: clean and in the separator of the rule
     * ("social_media" and "socialmedia": "social-media"); null when the list has none.
     */
    public function listedMedium(string $medium): ?string
    {
        foreach ($this->mediums->spellings($medium) as $listed) {
            if (ValueRules::isClean($listed) && $this->separatorFix($listed) === null) {
                return $listed;
            }
        }
        return null;
    }

    /** The same convention with another pattern for campaign names (the preview of API useIdPattern). Pure. */
    public function withNamePattern(?string $namePattern): self
    {
        return new self(
            $this->mediums,
            $this->accepted,
            $this->separator,
            $namePattern,
            $this->sourceAliases,
            $this->typoHints,
            $this->numericNames
        );
    }

    /**
     * The same convention without typo hints: for results whose findings nobody reads (the score over time, the scores
     * of a preview), as typo hints never lower the score. Pure.
     */
    public function withoutTypoHints(): self
    {
        return $this->typoHints
            ? new self($this->mediums, $this->accepted, $this->separator, $this->namePattern, $this->sourceAliases, false, $this->numericNames)
            : $this;
    }

    /**
     * One value per line, surrounding spaces removed, case kept, as people write them: Matomo keeps tracked values
     * HTML-encoded ("&amp;"), its settings form what was typed ("&").
     *
     * @return array<string, true>
     */
    public static function acceptedFromText(string $text): array
    {
        $accepted = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $line = self::plain($line);
            if ($line !== '') {
                $accepted[$line] = true;
            }
        }
        return $accepted;
    }

    public function isAccepted(string $value): bool
    {
        // the common case first; plain() only where it can change something (checked for every value of a report)
        return isset($this->accepted[$value])
            || (preg_match('/[&\x00-\x1F\x7F]/', $value) === 1 && isset($this->accepted[self::plain($value)]));
    }

    /**
     * The value as people write it: without HTML entities and surrounding spaces, on one line. Decoded until nothing
     * changes, so the result is the same however often a value passes here (read from the settings, merged, compared),
     * and without control characters: campaign values come from any visitor's link, and one that decodes to a line break
     * ("x&#10;y") must not become two lines of the list.
     */
    public static function plain(string $value): string
    {
        do {
            $before = $value;
            // every pass that changes something makes the value shorter, so this ends
            $value = html_entity_decode($before, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        } while ($value !== $before);

        return trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value));
    }

    public static function isValidPattern(string $pattern): bool
    {
        return $pattern === '' || @preg_match(self::delimit($pattern), '') !== false;
    }

    /** Whether a (valid) pattern for campaign names applies: of the website, else of the general settings. */
    public function hasNamePattern(): bool
    {
        return $this->namePattern !== null && $this->namePattern !== '' && self::isValidPattern($this->namePattern);
    }

    /**
     * Whether the pattern for campaign names allows only IDs, no readable names such as summer-sale: then a name of
     * numbers only that matches it is intended, and one that does not is outside the pattern.
     */
    public function hasIdPattern(): bool
    {
        return $this->idPattern;
    }

    public function matchesNamePattern(string $value): bool
    {
        if ($this->namePattern === null || $this->namePattern === '' || !self::isValidPattern($this->namePattern)) {
            return true;
        }
        return preg_match(self::delimit($this->namePattern), $value) === 1;
    }

    /**
     * The value with the separator of the convention, or null when it already follows the rule. Without a rule only
     * values that mix "-" and "_" break it; they get the more frequent of the two (hyphen on a tie).
     */
    public function separatorFix(string $value): ?string
    {
        $separated = ValueRules::separated($value, $this->separator);

        return $separated === $value ? null : $separated;
    }

    /** A control character as delimiter: it cannot be typed into the setting, so the pattern needs no escaping. */
    private static function delimit(string $pattern): string
    {
        return "\x01" . str_replace("\x01", '', $pattern) . "\x01u";
    }
}
