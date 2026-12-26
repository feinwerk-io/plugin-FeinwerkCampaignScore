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
 * text, "new year deals! is new -26 · no longer arriving · 4711 gone +17 · the rest +1". Pure.
 */
final class EmailCause
{
    /**
     * @param callable(string, array=): string $translate like Piwik::translate(string $key, array $args = [])
     * @param callable(int|float): string $formatNumber
     * @param array<string, array{state: string, last_seen: string}> $arrivals whether the values still arrive
     *        (Data/ArrivalReader), [] where the line has nothing to say about it
     * @return array{parts: list<array{text: string, isState: bool}>, named: string, counted: string, change: int, withNew: bool}|null
     *         parts: the line in its parts, plain text with the campaign values as they are, not HTML-encoded; isState: the part
     *         says of the only new or worse one that it no longer arrives; named: the line in one text without that part;
     *         counted: the same with numbers in place of all names ("1 new finding -26 · 1 gone
     *         +17"), which is short in every language; change: in whole points; withNew: whether the line speaks of the new
     *         findings. Null without a change to the previous period or where no finding explains it
     */
    public static function of(Result $result, callable $translate, callable $formatNumber, array $arrivals = []): ?array
    {
        $texts = static function (string $key, ...$args) use ($translate): string {
            return $translate($key, $args);
        };
        $row = ResultTables::score($result)->getFirstRow();
        $findings = [];
        foreach (ResultTables::findings($result, $arrivals)->getRows() as $finding) {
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

        $counted = ScoreCard::changeCause(['fixedNamed' => null, 'goneValue' => ''] + $card, $nameless, $texts, $formatNumber) ?? $cause;
        $change = ($card['deltaPoints'] > 0 ? '+' : '-') . $formatNumber(abs($card['deltaPoints']));

        return [
            'parts' => self::parts($cause, $change),
            'named' => self::withoutState(self::parts($cause, $change)),
            'counted' => self::withoutState(self::parts($counted, $change)),
            'change' => (int) $card['deltaPoints'],
            // the part of the new findings is the one that leads to findings and to no row that costs more or less than before
            'withNew' => array_filter($cause['parts'], static function (array $part): bool {
                return $part['type'] !== null && $part['rows'] === '';
            }) !== [],
        ];
    }

    /**
     * @param array{parts: list<array<string, mixed>>, rest: array{before: string, points: string, after: string, direction: string}|null, fixed: bool} $cause
     * @param string $change the whole change, which stands beside the line: a single part that explains it all does not repeat it
     * @return list<array{text: string, isState: bool}>
     */
    private static function parts(array $cause, string $change): array
    {
        $repeats = count($cause['parts']) === 1 && $cause['rest'] === null && $cause['parts'][0]['points'] === $change;
        $parts = [];
        $add = static function (string $text, bool $isState = false) use (&$parts): void {
            $parts[] = ['text' => html_entity_decode($text, ENT_QUOTES, 'UTF-8'), 'isState' => $isState];
        };
        foreach ($cause['parts'] as $part) {
            $name = $part['named'];
            $text = $name === null ? $part['text'] : $name['before'] . $name['value'] . ($name['clean'] !== '' ? " →\u{00A0}" . $name['clean'] : '')
                . ($name['field'] !== '' ? ' (' . $name['field'] . ')' : '') . $name['after'];
            // the points stay on the line of the word before them
            $add($text . ($part['points'] !== '' && !$repeats ? "\u{00A0}" . $part['points'] : ''));
            if ($part['state'] !== '') {
                $add($part['state'], true);
            }
        }
        if ($cause['rest'] !== null) {
            $add($cause['rest']['before'] . $cause['rest']['points'] . $cause['rest']['after']);
        }

        return $parts;
    }

    /** @param list<array{text: string, isState: bool}> $parts */
    private static function withoutState(array $parts): string
    {
        return implode(' · ', array_column(array_filter($parts, static function (array $part): bool {
            return !$part['isState'];
        }), 'text'));
    }
}
