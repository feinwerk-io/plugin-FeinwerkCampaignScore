<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Check;

/**
 * The score and the findings of one website and period.
 */
final class Result
{
    /** how many fixed and how many gone findings a result keeps at most, of any number that it counts */
    public const LISTED_MAX = 100;

    /**
     * @param float|null $score share of the checked campaign visits with clean values (0 to 1), null without any
     * @param list<Finding> $findings most visits first
     * @param float|null $previousScore the score of the previous period, when it was analyzed (0 to 1)
     * @param array<string, float|null> $fieldShares scored field (name, source, medium) => share of its visits with a
     *        clean value (0 to 1), null without visits; only the scored fields
     * @param int|null $fixedFindings findings of the previous period that are fixed now (the clean spelling is in use,
     *        or a missing value is filled); null without a previous period to compare with
     * @param float|null $fixedPoints the score points (not rounded) these cost in the previous period; null as above
     * @param string|null $fixedValue the value of the fixed finding where it is one with one value to fix, else null
     * @param int|null $goneFindings the other findings of the previous period that cost points and whose values have no
     *        visits any more (a campaign that ended), without fields with "Others"; null as above
     * @param float|null $gonePoints the score points (not rounded) these cost in the previous period; null as above
     * @param string|null $goneValue as $fixedValue, for these
     * @param list<Finding> $fixedList the fixed findings, as they were in the previous period, the LISTED_MAX with
     *        the most points, the largest first
     * @param list<Finding> $goneList as $fixedList, for those that are gone
     */
    public function __construct(
        public readonly ?float $score,
        public readonly int $cleanVisits,
        public readonly int $checkedVisits,
        public readonly int $campaignVisits,
        public readonly int $uncheckedVisits,
        public readonly bool $withSourceMedium,
        public readonly array $findings,
        public readonly ?float $previousScore = null,
        public readonly array $fieldShares = [],
        public readonly ?int $fixedFindings = null,
        public readonly ?float $fixedPoints = null,
        public readonly ?string $fixedValue = null,
        public readonly ?int $goneFindings = null,
        public readonly ?float $gonePoints = null,
        public readonly ?string $goneValue = null,
        public readonly array $fixedList = [],
        public readonly array $goneList = []
    ) {
    }
}
