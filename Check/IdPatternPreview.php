<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Check;

/**
 * The preview of API useIdPattern: the score of one period now and with the ID pattern, from the same report data, and
 * the campaign names that are clean now and would be outside the pattern (UI review 2026-12-01 D1; Peter, 2026-12-01:
 * "Knopf mit Vorschau (Empfohlen)", then D1 chosen). Pure.
 */
final class IdPatternPreview
{
    /** how many of the names the preview names */
    public const EXAMPLES = 3;

    /**
     * @param Result $now the analysis of the period now
     * @param string|null $plan the pattern the click sets (MeasurableSettings::idPatternPlan), null when an ID pattern is
     *                          in force already: then nothing changes
     * @return array{score: float|null, score_with_id_pattern: float|null, outside_pattern: array{names: int, visits: int,
     *         campaign_visits: int, examples: list<array{name: string, visits: int}>}|null, id_names: int|null} scores 0
     *         to 100 with one decimal, as getScore; campaign_visits: the checked campaign visits of the period (the base
     *         of visits); id_names: the campaign names the ID pattern makes clean; outside_pattern and id_names null where
     *         nothing changes or there is no score
     */
    public static function scores(Result $now, CampaignData $data, Convention $convention, ?string $plan): array
    {
        $after = $plan === null || $now->score === null ? null : Analyzer::analyze($data, $convention->withNamePattern($plan));
        $afterScore = $after === null ? $now->score : $after->score;

        return [
            'score' => $now->score === null ? null : round($now->score * 100, 1),
            'score_with_id_pattern' => $afterScore === null ? null : round($afterScore * 100, 1),
            'outside_pattern' => $after === null ? null : self::outside($now, $after),
            'id_names' => $after === null ? null : self::cleared($now, $after),
        ];
    }

    /**
     * How many campaign names someone has to change now and nobody afterwards: the names the ID pattern makes clean. One
     * number for the findings header, the score card and the dashboard widget (the widget sees only its top findings).
     */
    private static function cleared(Result $now, Result $after): int
    {
        $toFix = static function (Result $result): array {
            $values = [];
            foreach ($result->findings as $finding) {
                if ($finding->field === 'name' && in_array($finding->type, Finding::SCORED, true)) {
                    foreach ($finding->valuesToFix() as $value) {
                        $values[$value] = true;
                    }
                }
            }
            return $values;
        };

        return count(array_diff_key($toFix($now), $toFix($after)));
    }

    /**
     * The score of one period now and with another convention (removeNamePattern: the website without its own pattern),
     * 0 to 100 with one decimal, as getScore. Pure.
     *
     * @return array{score: float|null, score_after: float|null}
     */
    public static function compare(Result $now, CampaignData $data, Convention $after): array
    {
        $then = $now->score === null ? null : Analyzer::analyze($data, $after)->score;

        return [
            'score' => $now->score === null ? null : round($now->score * 100, 1),
            'score_after' => $then === null ? null : round($then * 100, 1),
        ];
    }

    /**
     * The campaign names that nobody has to change now and that are outside the pattern afterwards, most visited first
     * (names to change already lower the score either way; the clean spelling of a group of variants is not one of
     * them, Finding::valuesToFix()), as Matomo stores them (HTML-encoded, as getFindings returns them).
     *
     * @return array{names: int, visits: int, campaign_visits: int, examples: list<array{name: string, visits: int}>}
     */
    private static function outside(Result $now, Result $after): array
    {
        $before = [];
        foreach ($now->findings as $finding) {
            if ($finding->field === 'name' && in_array($finding->type, Finding::SCORED, true)) {
                foreach ($finding->valuesToFix() as $value) {
                    $before[$value] = true;
                }
            }
        }
        $names = [];
        foreach ($after->findings as $finding) {
            if ($finding->field === 'name' && $finding->type === Finding::PATTERN) {
                foreach ($finding->values as $value => $visits) {
                    $value = (string) $value;
                    if (!isset($before[$value])) {
                        $names[$value] = ($names[$value] ?? 0) + (int) $visits;
                    }
                }
            }
        }
        // most visited first; on equal visits by name as people read it (natural, case-insensitive), then exactly
        $order = array_map('strval', array_keys($names));
        usort($order, static function (string $a, string $b) use ($names): int {
            return ($names[$b] <=> $names[$a]) ?: (strnatcasecmp($a, $b) ?: strcmp($a, $b));
        });
        $examples = [];
        foreach (array_slice($order, 0, self::EXAMPLES) as $name) {
            $examples[] = ['name' => $name, 'visits' => $names[$name]];
        }

        return ['names' => count($names), 'visits' => array_sum($names), 'campaign_visits' => $now->checkedVisits, 'examples' => $examples];
    }
}
