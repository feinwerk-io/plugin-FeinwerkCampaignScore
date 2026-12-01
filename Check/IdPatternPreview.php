<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Check;

/**
 * The preview of API useIdPattern: the score of one period now and with the ID pattern, from the same report data (UI
 * review 2026-12-01 D1; Peter, 2026-12-01: "Knopf mit Vorschau (Empfohlen)"). Pure.
 */
final class IdPatternPreview
{
    /**
     * @param float|null $now the score now (0 to 1), null without a score
     * @param string|null $plan the pattern the click sets (MeasurableSettings::idPatternPlan), null when an ID pattern is
     *                          in force already: then the score stays
     * @return array{score: float|null, score_with_id_pattern: float|null} 0 to 100, one decimal, as getScore
     */
    public static function scores(?float $now, CampaignData $data, Convention $convention, ?string $plan): array
    {
        $after = $plan === null ? $now : Analyzer::analyze($data, $convention->withNamePattern($plan))->score;

        return [
            'score' => $now === null ? null : round($now * 100, 1),
            'score_with_id_pattern' => $after === null ? null : round($after * 100, 1),
        ];
    }
}
