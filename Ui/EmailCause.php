<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Ui;

use Piwik\Plugins\FeinwerkCampaignScore\Check\Result;
use Piwik\Plugins\FeinwerkCampaignScore\Data\ResultTables;

/**
 * Why the score changed, for the email: the line under the change in the score card (ScoreCard::changeCause()) as plain
 * text, "new year deals! is new -26 · 4711 gone +17 · the rest +1". Pure.
 */
final class EmailCause
{
    /**
     * @param callable(string, array=): string $translate like Piwik::translate(string $key, array $args = [])
     * @param callable(int|float): string $formatNumber
     * @return array{named: string, counted: string, change: int, withNew: bool}|null named: plain text with the campaign values
     *         as they are, not HTML-encoded; counted: the same with numbers in place of all names ("1 new finding -26 · 1 gone
     *         +17"), which is short in every language; change: in whole points; withNew: whether the line speaks of the new
     *         findings. Null without a change to the previous period or where no finding explains it
     */
    public static function of(Result $result, callable $translate, callable $formatNumber): ?array
    {
        $texts = static function (string $key, ...$args) use ($translate): string {
            return $translate($key, $args);
        };
        $row = ResultTables::score($result)->getFirstRow();
        $findings = [];
        foreach (ResultTables::findings($result)->getRows() as $finding) {
            $findings[] = $finding->getColumns() + (array) $finding->getMetadata();
        }
        $card = ScoreCard::variables($row ? $row->getColumns() + (array) $row->getMetadata() : [], [], false, $texts, $formatNumber, $formatNumber);
        $cause = ScoreCard::changeCause($card, $findings, $texts, $formatNumber);
        if ($cause === null) {
            return null;
        }
        $nameless = array_map(static function (array $finding): array {
            return ['values' => []] + $finding;
        }, $findings);

        return [
            'named' => self::text($cause),
            'counted' => self::text(ScoreCard::changeCause(['fixedNamed' => null, 'goneValue' => ''] + $card, $nameless, $texts, $formatNumber) ?? $cause),
            'change' => (int) $card['deltaPoints'],
            // the part of the new findings is the one that leads to findings and to no row that costs more or less than before
            'withNew' => array_filter($cause['parts'], static function (array $part): bool {
                return $part['type'] !== null && $part['rows'] === '';
            }) !== [],
        ];
    }

    /** @param array{parts: list<array<string, mixed>>, rest: array{before: string, points: string, after: string, direction: string}|null, fixed: bool} $cause */
    private static function text(array $cause): string
    {
        $parts = [];
        foreach ($cause['parts'] as $part) {
            $name = $part['named'];
            $text = $name === null ? $part['text'] : $name['before'] . $name['value'] . ($name['clean'] !== '' ? ' → ' . $name['clean'] : '')
                . ($name['field'] !== '' ? ' (' . $name['field'] . ')' : '') . $name['after'];
            // the points stay on the line of the word before them
            $parts[] = $text . ($part['points'] !== '' ? "\u{00A0}" . $part['points'] : '');
        }
        if ($cause['rest'] !== null) {
            $parts[] = $cause['rest']['before'] . $cause['rest']['points'] . $cause['rest']['after'];
        }

        return html_entity_decode(implode(' · ', $parts), ENT_QUOTES, 'UTF-8');
    }
}
