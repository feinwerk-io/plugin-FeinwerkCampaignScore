<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Check;

/**
 * One problem in the campaign data: a group of spelling variants, a known source alias, a medium outside the list, a
 * value that is not clean, the wrong separator, a campaign name outside the pattern, campaign visits without a value,
 * or (as a hint that does not lower the score) two similar values that may be a typo.
 */
final class Finding
{
    public const VARIANTS = 'variants';
    public const ALIAS = 'alias';
    public const FORMAT = 'format';
    public const UNUSUAL_MEDIUM = 'unusual_medium';
    public const SEPARATOR = 'separator';
    public const PATTERN = 'pattern';
    public const INCOMPLETE = 'incomplete';
    public const SIMILAR = 'similar';
    /** a campaign name without letters, such as an ad platform's campaign ID: says nothing in reports */
    public const NUMERIC = 'numeric';

    /** the order of the types when two findings have the same visits */
    public const TYPES = [
        self::INCOMPLETE, self::VARIANTS, self::ALIAS, self::UNUSUAL_MEDIUM, self::FORMAT, self::SEPARATOR,
        self::PATTERN, self::NUMERIC, self::SIMILAR,
    ];

    /** no type: the findings that were not there in the previous period, for the filter findingType */
    public const FILTER_NEW = 'new';

    /** what findingType can ask for: the types, and the new findings whatever their type */
    public const FILTERS = [...self::TYPES, self::FILTER_NEW];

    /** types whose values count as not clean in the score (a typo hint is only a hint) */
    public const SCORED = [
        self::VARIANTS, self::ALIAS, self::UNUSUAL_MEDIUM, self::FORMAT, self::SEPARATOR, self::PATTERN, self::NUMERIC,
    ];

    /**
     * @param array<string, int> $values the values concerned with their visits, most visited first (empty for INCOMPLETE)
     * @param list<array{name: ?string, source: ?string, medium: ?string, visits: int}> $contexts where the values
     *        to fix occur: campaign name, source and medium, most visited first
     * @param bool $isNew not found in the previous period
     * @param float $scoreGain score points (0 to 100, not rounded) the finding accounts for: its share of the unclean
     *        visits (a visit with two unclean fields counts half for each) over the checked visits; 0 for findings that
     *        do not lower the score
     * @param string $group the value without its spelling (FieldChecker groups the spellings by it); '' for a missing
     *        value, the two groups of a typo hint sorted and joined
     * @param int|null $conversions the conversions behind its visits, null for a missing value
     * @param int|null $conversionsTogether those of all its values: for a typo hint also those of the more visited value
     * @param list<Finding> $typoHints the typo hints on one of its values that stand in its row (withTypoHints())
     * @param bool $onePlace several spellings of a campaign name, all of them in one and the same source and medium only
     * @param bool $onePlaceToChange the same for those to change (valuesToChange()), wherever the clean spelling occurs
     * @param float|null $previousGain the score points it cost in the previous period; null for a new one and without comparison
     */
    public function __construct(
        public readonly string $type,
        public readonly string $field,
        public readonly array $values,
        public readonly int $visits,
        public readonly ?string $suggestion,
        public readonly array $contexts = [],
        public readonly bool $isNew = false,
        public readonly float $scoreGain = 0.0,
        public readonly string $group = '',
        public readonly ?int $conversions = null,
        public readonly ?int $conversionsTogether = null,
        public readonly array $typoHints = [],
        public readonly bool $onePlace = false,
        public readonly bool $onePlaceToChange = false,
        public readonly ?float $previousGain = null
    ) {
    }

    /**
     * The values its own problem is about: all values, except the suggested spelling of a variant group and the most
     * visited value of a typo pair. Without the possible typos that stand in the same row (typos()): they cost no points.
     *
     * @return list<string>
     */
    public function valuesToFix(): array
    {
        if ($this->type === self::SIMILAR) {
            return $this->typos();
        }
        $typos = $this->typos();
        return array_values(array_filter(array_map('strval', array_keys($this->values)), function (string $value) use ($typos): bool {
            return ($this->type !== self::VARIANTS || $value !== $this->suggestion) && !in_array($value, $typos, true);
        }));
    }

    /**
     * The values among them that may be typos of the others.
     *
     * @return list<string>
     */
    public function typos(): array
    {
        if ($this->type === self::SIMILAR) {
            return array_slice(array_map('strval', array_keys($this->values)), 1);
        }
        $typos = [];
        foreach ($this->typoHints as $hint) {
            $typos = array_merge($typos, $hint->typos());
        }
        return $typos;
    }

    /**
     * Every value of the row someone has to change: valuesToFix() and the possible typos.
     *
     * @return list<string>
     */
    public function valuesToChange(): array
    {
        return array_values(array_unique(array_merge($this->valuesToFix(), $this->typos())));
    }

    /**
     * The types a findings row belongs to, for the filter by type: its own, and "similar" with possible typos in it.
     *
     * @param mixed $typos the row's metadata typos: the values that may be typos, false or null without any
     * @return list<string>
     */
    public static function rowTypes(string $type, $typos): array
    {
        return is_array($typos) && $typos !== [] && $type !== self::SIMILAR ? [$type, self::SIMILAR] : [$type];
    }

    /** types that another spelling solves: the same problem of the same value, however it is spelled */
    private const SPELLING = [self::VARIANTS, self::FORMAT, self::SEPARATOR, self::ALIAS];

    /**
     * Identifies the same problem in another period, whatever the spelling: the value without its spelling and whether a
     * spelling is the problem, a missing value by its field, a typo hint by its two values. Findings without a group (made
     * outside FieldChecker) by the suggested spelling or the values to fix.
     */
    public function key(): string
    {
        $kind = in_array($this->type, self::SPELLING, true) ? 'spelling' : $this->type;
        if ($this->type === self::INCOMPLETE) {
            $anchor = '';
        } elseif ($this->group !== '') {
            $anchor = $this->group;
        } elseif ($this->type === self::VARIANTS) {
            $anchor = ValueRules::normalize((string) ($this->suggestion ?? array_key_first($this->values)));
        } else {
            $anchor = implode(',', array_map('mb_strtolower', $this->valuesToFix()));
        }
        return $kind . '|' . $this->field . '|' . $anchor;
    }

    /**
     * Its key() and those of the typo hints in its row: each of them is known in the next period, too, when it stands alone.
     *
     * @return list<string>
     */
    public function keys(): array
    {
        $keys = [$this->key()];
        foreach ($this->typoHints as $hint) {
            $keys = array_merge($keys, $hint->keys());
        }
        return $keys;
    }

    /**
     * The finding together with the typo hints on one of its values: one row with all spellings of one campaign. Type,
     * suggestion, points and key stay its own; the visits and conversions of the possible typos are added. A typo that
     * joins does not make the row new: a row of typos only is new when all of them are.
     *
     * @param list<Finding> $hints
     */
    public function withTypoHints(array $hints): self
    {
        $values = $this->values;
        $visits = $this->visits;
        $conversions = $this->conversions;
        $together = $this->conversionsTogether;
        $isNew = $this->isNew;
        foreach ($hints as $hint) {
            $isNew = $isNew && ($this->type !== self::SIMILAR || $hint->isNew);
            foreach ($hint->typos() as $typo) {
                $values[$typo] = $hint->values[$typo];
            }
            $visits += $hint->visits;
            $conversions = $conversions === null ? null : $conversions + (int) $hint->conversions;
            $together = $together === null ? null : $together + (int) $hint->conversions;
        }
        return new self($this->type, $this->field, $values, $visits, $this->suggestion, $this->contexts, $isNew, $this->scoreGain, $this->group, $conversions, $together, array_merge($this->typoHints, $hints), $this->onePlace, $this->onePlaceToChange, $this->previousGain);
    }

    /** The same finding with another suggestion (FieldChecker: the spelling of that value that is in use already). */
    public function withSuggestion(?string $suggestion): self
    {
        return new self($this->type, $this->field, $this->values, $this->visits, $suggestion, $this->contexts, $this->isNew, $this->scoreGain, $this->group, $this->conversions, $this->conversionsTogether, $this->typoHints, $this->onePlace, $this->onePlaceToChange, $this->previousGain);
    }

    /**
     * @param list<array{name: ?string, source: ?string, medium: ?string, visits: int}> $contexts
     */
    public function with(array $contexts, bool $isNew, float $scoreGain = 0.0, ?int $conversions = null, ?int $conversionsTogether = null, bool $onePlace = false, bool $onePlaceToChange = false, ?float $previousGain = null): self
    {
        return new self($this->type, $this->field, $this->values, $this->visits, $this->suggestion, $contexts, $isNew, $scoreGain, $this->group, $conversions, $conversionsTogether, $this->typoHints, $onePlace, $onePlaceToChange, $previousGain);
    }

    /**
     * @param list<Finding> $findings
     * @return list<Finding> most visits first; then by type and first value, so the order never depends on the input
     */
    public static function sort(array $findings): array
    {
        usort($findings, static function (Finding $a, Finding $b): int {
            return [$b->visits, array_search($a->type, self::TYPES, true), (string) array_key_first($a->values)]
                <=> [$a->visits, array_search($b->type, self::TYPES, true), (string) array_key_first($b->values)];
        });
        return $findings;
    }
}
