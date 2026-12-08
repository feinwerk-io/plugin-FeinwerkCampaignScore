<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\tests\Unit\Ui;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\FeinwerkCampaignScore\Ui\IdPatternUi;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;

/**
 * Where teams that name campaigns by ID meet the pattern and the values marked as correct (the UI reviews of 2026-12-01;
 * Peter: all proposals chosen, "go den empfehlungen folgen", then "offene punkte go"): one decision for the findings
 * header, the score card and the dashboard widget, and the lines they are made of.
 *
 * @group FeinwerkCampaignScore
 */
class IdPatternUiTest extends TestCase
{
    private const URL = 'index.php?module=SitesManager&action=index&idSite=1#/editsiteid=1';

    private static function translate(): callable
    {
        return static function (string $key, array $args = []): string {
            return '[' . str_replace('FeinwerkCampaignScore_', '', $key) . ($args === [] ? '' : ':' . implode('|', $args)) . ']';
        };
    }

    private static function percent(): callable
    {
        return static function (float $value): string {
            return round($value) . ' %';
        };
    }

    private const RISES = ['score' => 0.0, 'score_with_id_pattern' => 100.0, 'id_names' => 3];
    private const FALLS = ['score' => 54.5, 'score_with_id_pattern' => 45.5, 'id_names' => 3];
    private const EQUAL = ['score' => 60.0, 'score_with_id_pattern' => 60.0, 'id_names' => 0];
    private const IDS = ['120212345678901234', '987654', '555001'];

    private static function state(array $s): array
    {
        return $s + ['canAccept' => true, 'rule' => null, 'numbers' => 3, 'idNames' => self::IDS, 'acceptRoom' => null,
            'scores' => null, 'accepted' => 0, 'hasForm' => true];
    }

    /** The header for every state of a website. */
    public function test_the_lines_above_the_findings(): void
    {
        $own = ['value' => '^summer', 'source' => 'website'];
        $ownId = ['value' => '^[0-9]+$', 'source' => 'website'];
        $all = ['value' => '^[a-z-]+$', 'source' => 'all_websites'];
        $cases = [
            'view user' => [[], ['canAccept' => false]],
            'own ID pattern: its status' => [['status'], ['rule' => $ownId, 'numbers' => 0]],
            'own readable pattern with numbers: status and mark all (W4)' => [['status', 'numbers'], ['rule' => $own]],
            'pattern for all websites, readable: the same' => [['status', 'numbers'], ['rule' => $all]],
            'readable pattern, one name of digits only: status only' => [['status'], ['rule' => $own, 'idNames' => ['555001']]],
            'readable pattern, no form to link to: mark all only' => [['numbers'], ['rule' => $own, 'hasForm' => false]],
            'no pattern, the ID pattern raises the score: the answer (D3)' => [['answer'], ['scores' => self::RISES]],
            'no pattern, unknown preview: the question' => [['question'], []],
            'no pattern, equal: the question' => [['question'], ['scores' => self::EQUAL]],
            'no pattern, it falls: mark all' => [['numbers'], ['scores' => self::FALLS]],
            'it falls, one name: nothing' => [[], ['scores' => self::FALLS, 'idNames' => ['555001']]],
            'it falls, exactly two names: mark all' => [['numbers'], ['scores' => self::FALLS, 'idNames' => ['555001', '987654']]],
            'it falls, beyond the room for marked values: nothing' => [[], ['scores' => self::FALLS, 'acceptRoom' => 2]],
            'no number findings: nothing' => [[], ['numbers' => 0, 'scores' => self::RISES]],
            'values marked as correct: their line last (D4)' => [['answer', 'accepted'], ['scores' => self::RISES, 'accepted' => 4]],
            'values marked as correct under a pattern' => [['status', 'accepted'], ['rule' => $ownId, 'numbers' => 0, 'accepted' => 1]],
            'it rises but clears no name: the question, never "0 campaign names"' => [['question'], ['scores' => ['id_names' => 0] + self::RISES]],
            'values marked as correct without a form: no line' => [['answer'], ['scores' => self::RISES, 'accepted' => 4, 'hasForm' => false]],
            'own ID pattern with numbers left: status only, no mark all' => [['status'], ['rule' => $ownId]],
        ];
        foreach ($cases as $name => [$expected, $s]) {
            $this->assertSame($expected, IdPatternUi::headerKinds(self::state($s)), $name);
        }
    }

    public function test_the_header_lines_as_html(): void
    {
        $page = ['period' => 'week', 'date' => '2026-11-17'];
        // the answer above the findings: the modifier "question", so the card's answer hides it
        $this->assertSame(
            '<p class="fwcs-idpattern fwcs-idpattern--question"><span class="fwcs-idpattern__answer">[IdPatternCardAnswerAll:3]</span> '
            . '<button type="button" class="fwcs-idpattern-btn fwcs-row-btn" data-period="week" data-date="2026-11-17">[IdPatternCardButton:100 %]</button></p>',
            IdPatternUi::headerLine(self::state(['scores' => self::RISES]), self::URL, self::translate(), self::percent(), $page)
        );
        // a readable pattern (it allows summer-sale), with characters to escape
        $own = IdPatternUi::headerLine(self::state(['rule' => ['value' => '^summer|&<x>', 'source' => 'website']]), self::URL, self::translate(), self::percent(), $page);
        $this->assertStringContainsString('<span class="fwcs-nowrap">[PatternStatusSite:<code>^summer|&amp;&lt;x&gt;</code>]</span> <button type="button" class="fwcs-pattern-remove-btn fwcs-row-btn" data-period="week" data-date="2026-11-17">[PatternRemove]</button>', $own);
        $this->assertStringContainsString('<p class="fwcs-idpattern fwcs-idpattern--numbers">[NumbersLine:3]', $own, 'mark all under a readable pattern');
        $this->assertStringContainsString('>[AcceptAllButton:3]</button>', $own, 'without a preview: the plain button');
        // the score the click reaches on the header's button (UI review 2026-12-02 proposal 3), only where it rises
        $withScore = IdPatternUi::headerLine(self::state(['rule' => ['value' => '^summer', 'source' => 'website'],
            'acceptScores' => ['score' => 36.4, 'score_after' => 81.8]]), self::URL, self::translate(), self::percent(), $page);
        $this->assertStringContainsString('>[AcceptAllCardButton:3|82 %]</button>', $withScore);
        $flat = IdPatternUi::headerLine(self::state(['rule' => ['value' => '^summer', 'source' => 'website'],
            'acceptScores' => ['score' => 36.4, 'score_after' => 36.4]]), self::URL, self::translate(), self::percent(), $page);
        $this->assertStringContainsString('>[AcceptAllButton:3]</button>', $flat, 'no rise: no score on the button');
        $all = IdPatternUi::headerLine(self::state(['rule' => ['value' => '^summer', 'source' => 'all_websites'], 'numbers' => 0]), self::URL, self::translate(), self::percent());
        $this->assertStringContainsString('>[PatternSetOwn]</a>', $all);
        $this->assertStringNotContainsString('fwcs-pattern-remove-btn', $all, 'the pattern for all websites is not the website\'s to remove');
        $this->assertStringContainsString('fwcs-idpattern--question">[IdPatternQuestion]', IdPatternUi::headerLine(self::state([]), self::URL, self::translate(), self::percent()));
        $accepted = IdPatternUi::headerLine(self::state(['numbers' => 0, 'accepted' => 2, 'acceptedValues' => ['e-mail', 'Shoes &amp; More']]), self::URL, self::translate(), self::percent(), $page);
        $this->assertSame(
            '<p class="fwcs-idpattern fwcs-idpattern--accepted">[AcceptedLine:2] <button type="button" class="fwcs-accepted-undo-btn fwcs-row-btn" '
            . 'data-values="[&quot;e-mail&quot;,&quot;Shoes &amp;amp; More&quot;]" data-period="week" data-date="2026-11-17">[AcceptedUndo]</button> '
            . '<a class="fwcs-idpattern__link" href="index.php?module=SitesManager&amp;action=index&amp;idSite=1#/editsiteid=1">[PatternChange]</a></p>',
            $accepted
        );
        $this->assertStringContainsString('[AcceptedLineOne]', IdPatternUi::acceptedLine(['e-mail'], self::URL, self::translate()));
        // the characters around the pattern stay on its line ("(^[0-9]+$)." in French, 11:24 W2)
        $french = static function (string $key, array $args = []): string {
            return $key === 'FeinwerkCampaignScore_IdPatternTrace' ? vsprintf('Les identifiants sont comptés comme voulus (%s).', $args) : 'Supprimer';
        };
        $this->assertStringStartsWith('<p class="fwcs-idpattern fwcs-idpattern--trace">Les identifiants sont comptés comme voulus '
            . '<span class="fwcs-nowrap">(<code>^[0-9]+$</code>).</span> <button', IdPatternUi::trace('^[0-9]+$', $french));
        $this->assertSame('', IdPatternUi::headerLine(self::state(['canAccept' => false, 'scores' => self::RISES]), self::URL, self::translate(), self::percent()));
    }

    /** The values of "mark all" come back exactly as stored when the browser reads the attribute. */
    public function test_the_values_travel_as_stored(): void
    {
        $names = ['120212345678901234', '24/7', 'Shoes &amp; More "50%"'];
        $line = IdPatternUi::acceptAllLine($names, self::translate(), ['period' => 'day']);
        $this->assertSame(
            '<p class="fwcs-idpattern fwcs-idpattern--numbers">[NumbersLine:3] <button type="button" class="fwcs-accept-all-btn fwcs-row-btn" '
            . 'data-values="[&quot;120212345678901234&quot;,&quot;24/7&quot;,&quot;Shoes &amp;amp; More \\&quot;50%\\&quot;&quot;]" data-period="day">[AcceptAllButton:3]</button></p>',
            $line
        );
        preg_match('/data-values="([^"]*)"/', $line, $m);
        $this->assertSame($names, json_decode(html_entity_decode($m[1], ENT_QUOTES), true));
    }

    /** The score card: the trace after the click, the answer, the names to mark (D2), or nothing. */
    public function test_what_the_score_card_shows(): void
    {
        $base = ['ownIdPattern' => false, 'noPattern' => true, 'inCard' => true, 'scores' => self::RISES, 'idNames' => self::IDS,
            'acceptRoom' => null, 'acceptScores' => null];
        $rises = ['score' => 54.5, 'score_after' => 100.0];
        $cases = [
            'the answer' => ['answer', []],
            'after the click: the website\'s ID pattern with Remove (D4)' => ['trace', ['ownIdPattern' => true, 'noPattern' => false]],
            'numbers do not cause most of the missing points' => [null, ['inCard' => false]],
            'a pattern in force' => [null, ['noPattern' => false]],
            'a mixed website where marking raises the score (D2)' => ['numbers', ['scores' => self::FALLS, 'acceptScores' => $rises]],
            'mixed, but marking does not raise it' => [null, ['scores' => self::FALLS, 'acceptScores' => ['score' => 54.5, 'score_after' => 54.6]]],
            'mixed, one name' => [null, ['scores' => self::FALLS, 'acceptScores' => $rises, 'idNames' => ['555001']]],
            'mixed, beyond the room' => [null, ['scores' => self::FALLS, 'acceptScores' => $rises, 'acceptRoom' => 1]],
            'equal: no answer in the card' => [null, ['scores' => self::EQUAL]],
            'equal, even where marking would raise it: no mark all (the header asks)' => [null, ['scores' => self::EQUAL, 'acceptScores' => $rises]],
            'unknown' => [null, ['scores' => null]],
            // the way back where the click was (UI review 2026-12-02 proposal 1): after "mark all" the values in the card
            'after mark all: the values marked as correct with Take back' => ['accepted', ['scores' => null, 'inCard' => false, 'accepted' => 3, 'acceptedIds' => true]],
            'one value marked as correct, an ID: the way back of its row stays above the findings' => [null, ['scores' => null, 'inCard' => false, 'accepted' => 1, 'acceptedIds' => true]],
            'values marked as correct that are not all IDs: the header keeps them' => [null, ['scores' => null, 'inCard' => false, 'accepted' => 3, 'acceptedIds' => false]],
            'values marked as correct under a pattern: the header keeps them' => [null, ['noPattern' => false, 'accepted' => 3, 'acceptedIds' => true]],
            'the answer comes first, the header keeps the marked values' => ['answer', ['accepted' => 1, 'acceptedIds' => true]],
            'the trace comes first' => ['trace', ['ownIdPattern' => true, 'noPattern' => false, 'accepted' => 2, 'acceptedIds' => true]],
            'mixed, numbers cause less than half: mark all stays above the findings' => [null, ['scores' => self::FALLS, 'acceptScores' => $rises, 'inCard' => false]],
            // under a readable pattern the card offers mark all as the header does (UI review 2026-12-02 11:24 F1, D1)
            'readable pattern, numbers cause most, marking raises it' => ['numbers', ['noPattern' => false, 'readablePattern' => true, 'scores' => null, 'acceptScores' => $rises]],
            'readable pattern, numbers cause less than half' => [null, ['noPattern' => false, 'readablePattern' => true, 'scores' => null, 'acceptScores' => $rises, 'inCard' => false]],
            'readable pattern, marking does not raise it' => [null, ['noPattern' => false, 'readablePattern' => true, 'scores' => null, 'acceptScores' => ['score' => 54.5, 'score_after' => 54.6]]],
            'readable pattern, one name' => [null, ['noPattern' => false, 'readablePattern' => true, 'scores' => null, 'acceptScores' => $rises, 'idNames' => ['555001']]],
            'readable pattern with values marked as correct: the header keeps them' => [null, ['noPattern' => false, 'readablePattern' => true, 'scores' => null, 'accepted' => 3, 'acceptedIds' => true]],
            'mark all comes before the values marked as correct' => ['numbers', ['scores' => self::FALLS, 'acceptScores' => $rises, 'accepted' => 2, 'acceptedIds' => true]],
        ];
        foreach ($cases as $name => [$expected, $s]) {
            $this->assertSame($expected, IdPatternUi::cardKind($s + $base), $name);
        }
    }

    public function test_what_the_dashboard_widget_shows(): void
    {
        $this->assertSame('answer', IdPatternUi::widgetKind(['noPattern' => true, 'hasNumbers' => true, 'scores' => self::RISES]));
        $this->assertNull(IdPatternUi::widgetKind(['noPattern' => true, 'hasNumbers' => true, 'scores' => self::FALLS]));
        $this->assertNull(IdPatternUi::widgetKind(['noPattern' => true, 'hasNumbers' => false, 'scores' => self::RISES]));
        $this->assertNull(IdPatternUi::widgetKind(['noPattern' => false, 'hasNumbers' => true, 'scores' => self::RISES]));
        $this->assertNull(IdPatternUi::widgetKind(['noPattern' => true, 'hasNumbers' => true, 'scores' => ['id_names' => 0] + self::RISES]));
        // a mixed website: mark all in the widget where it raises the score (UI review 2026-12-02 proposal 2)
        $mixed = ['noPattern' => true, 'hasNumbers' => true, 'scores' => self::FALLS, 'idNames' => self::IDS, 'acceptRoom' => null,
            'acceptScores' => ['score' => 54.5, 'score_after' => 100.0]];
        $this->assertSame('numbers', IdPatternUi::widgetKind($mixed));
        $this->assertNull(IdPatternUi::widgetKind(['acceptScores' => ['score' => 54.5, 'score_after' => 54.6]] + $mixed), 'no rise');
        $this->assertNull(IdPatternUi::widgetKind(['idNames' => ['555001']] + $mixed), 'one name');
        $this->assertNull(IdPatternUi::widgetKind(['acceptRoom' => 2] + $mixed), 'beyond the room');
        $this->assertNull(IdPatternUi::widgetKind(['scores' => self::EQUAL] + $mixed), 'equal: the answer form only, no mark all');
        $this->assertNull(IdPatternUi::widgetKind(['noPattern' => false] + $mixed), 'a pattern in force');
        // after its own click the way back, as in the card (Peter, 2026-12-02, item 4)
        $this->assertSame('trace', IdPatternUi::widgetKind(['noPattern' => false, 'hasNumbers' => false, 'scores' => null, 'ownIdPattern' => true]));
        $after = ['noPattern' => true, 'hasNumbers' => false, 'scores' => null, 'accepted' => 3, 'acceptedIds' => true];
        $this->assertSame('accepted', IdPatternUi::widgetKind($after));
        $this->assertNull(IdPatternUi::widgetKind(['accepted' => 1] + $after), 'one value: no line');
        $this->assertNull(IdPatternUi::widgetKind(['acceptedIds' => false] + $after), 'not all IDs');
        $this->assertNull(IdPatternUi::widgetKind(['noPattern' => false] + $after), 'a readable pattern in force');
        $this->assertSame('numbers', IdPatternUi::widgetKind(['accepted' => 2, 'acceptedIds' => true] + $mixed), 'mark all first');
        $this->assertSame('answer', IdPatternUi::widgetKind(['accepted' => 2, 'acceptedIds' => true, 'hasNumbers' => true, 'scores' => self::RISES] + $after));
        $this->assertSame('accepted', IdPatternUi::widgetKind(['hasNumbers' => true, 'scores' => self::EQUAL] + $after), 'numbers without an offer: the way back');
        // under a readable pattern: mark all as above the findings, so both widgets of a dashboard say the same (11:24 F1)
        $readable = ['noPattern' => false, 'readablePattern' => true, 'hasNumbers' => true, 'scores' => null, 'idNames' => self::IDS,
            'acceptRoom' => null, 'acceptScores' => ['score' => 36.4, 'score_after' => 81.8]];
        $this->assertSame('numbers', IdPatternUi::widgetKind($readable));
        $this->assertNull(IdPatternUi::widgetKind(['hasNumbers' => false] + $readable), 'no number among its findings');
        $this->assertNull(IdPatternUi::widgetKind(['acceptScores' => ['score' => 36.4, 'score_after' => 36.4]] + $readable), 'no rise');
        // after its own "mark all" under a readable pattern: the way back where the click was
        $this->assertSame('accepted', IdPatternUi::widgetKind(['hasNumbers' => false, 'accepted' => 3, 'acceptedIds' => true] + $readable));
        $this->assertNull(IdPatternUi::widgetKind(['hasNumbers' => false, 'accepted' => 3, 'acceptedIds' => false] + $readable), 'not all IDs');
        $this->assertNull(IdPatternUi::widgetKind(['hasNumbers' => false, 'accepted' => 1, 'acceptedIds' => true] + $readable), 'one value');
        $this->assertSame('numbers', IdPatternUi::widgetKind(['accepted' => 3, 'acceptedIds' => true] + $readable), 'mark all first');
        $this->assertTrue(IdPatternUi::readablePattern('^summer'));
        $this->assertFalse(IdPatternUi::readablePattern('^[0-9]+$'));
        $this->assertFalse(IdPatternUi::readablePattern(''));
    }

    /** The rows name the offer's button where the page offers a way for IDs (Peter, 2026-12-02, item 7). */
    public function test_the_rows_name_the_offer_for_ids(): void
    {
        $this->assertSame('pattern', IdPatternUi::idOffer(['answer', 'accepted']));
        $this->assertSame('pattern', IdPatternUi::idOffer(['question']));
        $this->assertSame('markAll', IdPatternUi::idOffer(['status', 'numbers']));
        $this->assertSame('', IdPatternUi::idOffer(['status', 'accepted']));
        $this->assertSame('', IdPatternUi::idOffer([null]));
        $cases = [
            'the ID pattern clears a name of digits only' => ['pattern', 'numeric', ['987654'], 'pattern'],
            'and several spellings of digits only' => ['pattern', 'numeric', ['0042', '42'], 'pattern'],
            'a date stays a finding under the ID pattern' => [null, 'numeric', ['2026-11', '202611'], 'pattern'],
            'mark all takes a single spelling of digits only' => ['markAll', 'numeric', ['987654'], 'markAll'],
            'mark all leaves spellings that share a finding' => [null, 'numeric', ['0042', '42'], 'markAll'],
            'no offer' => [null, 'numeric', ['987654'], ''],
            'another type' => [null, 'pattern', ['987654'], 'pattern'],
            'no values' => [null, 'numeric', [], 'pattern'],
        ];
        foreach ($cases as $name => [$expected, $type, $values, $offer]) {
            $this->assertSame($expected, IdPatternUi::rowHintKey($type, $values, $offer), $name);
        }
        // as text: "mark all" with the number its button names
        // the widget's top findings, in the order of the findings; a problem with a suggestion keeps none
        $problems = [['hint' => 'readable'], ['hint' => 'readable'], ['hint' => '', 'suggestion' => 'x'], ['hint' => 'readable']];
        $findings = [['type' => 'numeric', 'accept' => ['987654']], ['type' => 'numeric', 'accept' => ['2026-11']],
            ['type' => 'numeric', 'accept' => ['555001']], ['type' => 'pattern', 'accept' => ['555002']]];
        $hinted = IdPatternUi::problemHints($problems, $findings, 'markAll');
        $this->assertSame(['', 'readable', '', 'readable'], array_column($hinted, 'hint'), 'a covered row reads "Number only (...)"');
        $this->assertSame([], array_filter(array_column($hinted, 'offerHint')), 'no hint per row: the widget names the offer once (D1)');
        $this->assertSame($problems, IdPatternUi::problemHints($problems, $findings, ''), 'no offer');
    }

    /** Each kind as the line of its place: the class decides what the stylesheet hides (card: --card, widget: --hint). */
    public function test_the_line_of_each_kind_and_place(): void
    {
        $s = ['scores' => self::RISES, 'idNames' => ['987654', '555001'], 'acceptScores' => ['score' => 54.5, 'score_after' => 100.0],
            'pattern' => '^[0-9]+$', 'acceptedValues' => ['987654', '555001']];
        $cases = [
            ['answer', 'card', 'fwcs-idpattern--card', 'fwcs-idpattern-btn', '[IdPatternCardButton:100 %]'],
            ['answer', 'hint', 'fwcs-idpattern--hint', 'fwcs-idpattern-btn', '[IdPatternCardButton:100 %]'],
            ['numbers', 'card', 'fwcs-idpattern--card', 'fwcs-accept-all-btn', '[AcceptAllCardButton:2|100 %]'],
            ['numbers', 'hint', 'fwcs-idpattern--hint', 'fwcs-accept-all-btn', '[AcceptAllCardButton:2|100 %]'],
            ['trace', 'card', 'fwcs-idpattern--trace', 'fwcs-pattern-remove-btn', '[PatternRemove]'],
            ['accepted', 'card', 'fwcs-idpattern--accepted-card', 'fwcs-accepted-undo-btn', '[AcceptedUndo]'],
        ];
        foreach ($cases as [$kind, $place, $class, $button, $label]) {
            $html = IdPatternUi::cardLine($kind, $s, $place, self::translate(), self::percent(), ['period' => 'week']);
            $this->assertStringStartsWith('<p class="fwcs-idpattern ' . $class . '">', $html, "$kind in the $place");
            $this->assertStringContainsString('<button type="button" class="' . $button . ' fwcs-row-btn"', $html, "$kind in the $place");
            $this->assertStringContainsString('>' . $label . '</button>', $html, "$kind in the $place");
        }
        $this->assertSame('', IdPatternUi::cardLine(null, $s, 'card', self::translate(), self::percent()));
    }

    public function test_the_card_lines(): void
    {
        $this->assertSame(
            '<p class="fwcs-idpattern fwcs-idpattern--card"><span class="fwcs-idpattern__answer">[IdPatternCardAnswer:3]</span> '
            . '<button type="button" class="fwcs-idpattern-btn fwcs-row-btn" data-period="week">[IdPatternCardButton:80 %]</button></p>',
            IdPatternUi::answer(3, '80 %', false, 'card', self::translate(), ['period' => 'week'])
        );
        $this->assertStringContainsString('[IdPatternCardAnswerAll:3]', IdPatternUi::answer(3, '100 %', true, 'card', self::translate()));
        $this->assertStringContainsString('[IdPatternCardAnswerAllOne]', IdPatternUi::answer(1, '100 %', true, 'hint', self::translate()));
        $this->assertStringContainsString('[IdPatternCardAnswerOne]', IdPatternUi::answer(1, '80 %', false, 'card', self::translate()));
        $this->assertSame(
            '<p class="fwcs-idpattern fwcs-idpattern--card"><span class="fwcs-idpattern__answer">[NumbersLine:2]</span> '
            . '<button type="button" class="fwcs-accept-all-btn fwcs-row-btn" data-values="[&quot;987654&quot;,&quot;555001&quot;]" data-period="week">[AcceptAllCardButton:2|100 %]</button></p>',
            IdPatternUi::numbersCard(['987654', '555001'], '100 %', 'card', self::translate(), ['period' => 'week'])
        );
        $this->assertSame(
            '<p class="fwcs-idpattern fwcs-idpattern--accepted-card">[AcceptedLine:2] <button type="button" class="fwcs-accepted-undo-btn fwcs-row-btn" '
            . 'data-values="[&quot;987654&quot;,&quot;555001&quot;]" data-period="week">[AcceptedUndo]</button></p>',
            IdPatternUi::acceptedCard(['987654', '555001'], self::translate(), ['period' => 'week'])
        );
        $this->assertStringContainsString('>[AcceptedLineOne] <button', IdPatternUi::acceptedCard(['987654'], self::translate()));
        $this->assertSame(
            '<p class="fwcs-idpattern fwcs-idpattern--trace"><span class="fwcs-nowrap">[IdPatternTrace:<code>^[0-9]+$</code>]</span> '
            . '<button type="button" class="fwcs-pattern-remove-btn fwcs-row-btn" data-period="week">[PatternRemove]</button></p>',
            IdPatternUi::trace('^[0-9]+$', self::translate(), ['period' => 'week'])
        );
    }

    public function test_small_decisions(): void
    {
        $this->assertTrue(IdPatternUi::markAllFits(['a', 'b'], null));
        $this->assertFalse(IdPatternUi::markAllFits(['a'], null));
        $this->assertTrue(IdPatternUi::markAllFits(['a', 'b'], 2));
        $this->assertFalse(IdPatternUi::markAllFits(['a', 'b', 'c'], 2));
        $this->assertTrue(IdPatternUi::isIdPattern('^[0-9]+$'));
        $this->assertTrue(IdPatternUi::isIdPattern('^[0-9]{6,}$'));
        $this->assertFalse(IdPatternUi::isIdPattern('^summer'));
        $this->assertFalse(IdPatternUi::isIdPattern(''));
        $this->assertTrue(IdPatternUi::rises(54.4, 54.6));
        $this->assertFalse(IdPatternUi::rises(54.6, 54.9));
        $this->assertFalse(IdPatternUi::rises(null, 100.0));
    }

    public function test_the_card_takes_the_question_where_numbers_cause_most_missing_points(): void
    {
        $this->assertTrue(IdPatternUi::inCard(['numeric' => 50.0, 'pattern' => 50.0]), 'exactly half');
        $this->assertFalse(IdPatternUi::inCard(['numeric' => 49.9, 'pattern' => 50.1]));
        $this->assertTrue(IdPatternUi::inCard(['numeric' => 100.0]));
        $this->assertFalse(IdPatternUi::inCard(['pattern' => 10.0]), 'no numbers');
        $this->assertFalse(IdPatternUi::inCard([]), 'no missing points');
        $this->assertFalse(IdPatternUi::inCard(['numeric' => 0.0, 'similar' => 0.0]));
    }

    public function test_the_points_per_type_come_from_the_findings_rows(): void
    {
        $rows = [
            ['type' => 'numeric', 'score_gain' => 24.2], ['type' => 'numeric', 'score_gain' => '15.2'],
            ['type' => 'pattern', 'score_gain' => 36.4], ['type' => 'similar', 'score_gain' => 0], ['label' => 'no type'],
        ];
        $gains = IdPatternUi::gainByType($rows);
        $this->assertEqualsWithDelta(39.4, $gains['numeric'], 1e-9);
        $this->assertEqualsWithDelta(36.4, $gains['pattern'], 1e-9);
        $this->assertTrue(IdPatternUi::inCard($gains));
        $this->assertTrue(IdPatternUi::hasNumbers($rows));
        $this->assertFalse(IdPatternUi::hasNumbers([['type' => 'pattern'], ['type' => 'format']]));
    }

    /**
     * "Mark all" takes the names of digits only of "Number only" findings with one spelling: "2026-11" and "24/7" stay
     * findings, and a spelling that shares its finding with another ("202611" beside "2026-11") is never marked on the
     * side (Peter, 2026-12-02, item 5).
     */
    public function test_the_names_of_the_number_findings(): void
    {
        $rows = [
            ['type' => 'numeric', 'accept' => ['120212345678901234']],
            ['type' => 'numeric', 'accept' => ['2026-11', '202611']],
            ['type' => 'numeric', 'accept' => ['24/7', '202611']],
            ['type' => 'numeric', 'accept' => ['0042', '42']],
            ['type' => 'numeric', 'accept' => ['555001']],
            ['type' => 'numeric', 'accept' => ['24/7']],
            ['type' => 'pattern', 'accept' => ['summer-sale']],
            ['type' => 'numeric'],
        ];
        $this->assertSame(['120212345678901234', '2026-11', '202611', '24/7', '0042', '42', '555001'], IdPatternUi::numberNames($rows), 'each once');
        $this->assertSame(['120212345678901234', '555001'], IdPatternUi::idNames($rows));
        $this->assertTrue(IdPatternUi::allIds(['987654', '555001']));
        $this->assertFalse(IdPatternUi::allIds(['987654', 'e-mail']));
        $this->assertFalse(IdPatternUi::allIds([]), 'none marked');
    }

    public function test_the_preview_helps_where_the_rounded_score_does_not_fall(): void
    {
        $this->assertTrue(IdPatternUi::previewHelps(['score' => 0.0, 'score_with_id_pattern' => 100.0]));
        $this->assertFalse(IdPatternUi::previewHelps(['score' => 54.5, 'score_with_id_pattern' => 45.5]));
        $this->assertTrue(IdPatternUi::previewHelps(['score' => 60.0, 'score_with_id_pattern' => 60.0]), 'no fall');
        $this->assertTrue(IdPatternUi::previewHelps(['score' => 54.6, 'score_with_id_pattern' => 54.5]), 'both 55 % on the card');
        $this->assertFalse(IdPatternUi::previewHelps(['score' => 54.6, 'score_with_id_pattern' => 54.4]), '55 % to 54 %');
        $this->assertFalse(IdPatternUi::previewHelps([]));
        $this->assertTrue(IdPatternUi::previewRises(['score' => 0.0, 'score_with_id_pattern' => 100.0]));
        $this->assertFalse(IdPatternUi::previewRises(['score' => 60.0, 'score_with_id_pattern' => 60.0]), 'no change: nothing to offer');
        $this->assertFalse(IdPatternUi::previewRises(null));
    }

    public function test_no_pattern_means_no_value_in_the_rule(): void
    {
        $this->assertTrue(IdPatternUi::noPattern(['name_pattern' => ['value' => null, 'source' => 'default']]));
        $this->assertTrue(IdPatternUi::noPattern([]));
        $this->assertFalse(IdPatternUi::noPattern(['name_pattern' => ['value' => '^summer', 'source' => 'website']]));
    }

    public function test_the_stylesheet_keeps_one_place_and_readable_patterns(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../../stylesheets/campaignscore.css');
        // one place either way: the header hides its answer, question or mark-all line where the card of the page carries one
        $this->assertStringContainsString(
            "body:has(.fwcs-card .fwcs-idpattern--card) .fwcs-findings .fwcs-idpattern--question,\n"
            . "body:has(.fwcs-card .fwcs-idpattern--card) .fwcs-findings .fwcs-idpattern--numbers {\n    display: none;\n}",
            $css
        );
        // the score widget keeps its line next to a findings widget: its offer and, after its own click, its way back
        $this->assertStringNotContainsString(') .fwcs-card__idhint', $css);
        $this->assertStringNotContainsString('fwcs-card__offerpointer', $css);
        $this->assertStringNotContainsString('fwcs-pointer-btn', $css);
        $this->assertStringContainsString(".fwcs-card .fwcs-idpattern .fwcs-row-btn {\n    vertical-align: baseline;\n    text-align: left;\n}", $css,
            'a wrapped button from the left in card and widget, as above the findings');
        // the way back where the click was (UI review 2026-12-02 proposal 1)
        $this->assertStringContainsString(
            // only the report card: on a dashboard each widget keeps its own line and buttons
            "body:has(.fwcs-card:not(.fwcs-card--widget) .fwcs-idpattern--trace) .fwcs-findings .fwcs-idpattern--status .fwcs-pattern-remove-btn,\n"
            . "body:has(.fwcs-card:not(.fwcs-card--widget) .fwcs-idpattern--accepted-card) .fwcs-findings .fwcs-idpattern--accepted .fwcs-accepted-undo-btn {\n    display: none;\n}",
            $css
        );
        $this->assertStringContainsString(".card .card-content .fwcs-card p.fwcs-idpattern {\n    margin-top: 4px;\n}", $css, 'the step Materialize takes away');
        $this->assertStringContainsString(".card .card-content .fwcs-findings p.fwcs-idpattern {\n    margin-top: 8px;\n}", $css, 'also above the findings');
        // the pattern in the text colour: Matomo's code colour is nearly white in light mode
        $this->assertStringContainsString(".fwcs-idpattern--trace code,\n.fwcs-idpattern--status code {\n    color: inherit;", $css);
        // the narrow layout by width, the dialog footer
        $this->assertStringContainsString(".fwcs-findings.fwcs-findings--narrow table.dataTable tr:not(.subDataTableContainer) td.column:nth-child(4) {\n    display: none;", $css);
        $this->assertStringNotContainsString('@container', $css, "Matomo 5's LESS compiler stops at container queries");
        $this->assertStringContainsString(".modal.fwcs-modal .modal-footer {\n    display: flex;\n    flex-wrap: wrap;", $css);
        $this->assertStringContainsString("modal.classList.add('fwcs-modal');", (string) file_get_contents(__DIR__ . '/../../../javascripts/accept.js'));
        $this->assertStringContainsString("element.classList.toggle('fwcs-findings--narrow', width < NARROW);",
            (string) file_get_contents(__DIR__ . '/../../../javascripts/findings.js'));
    }

    private static function twig(): Environment
    {
        $loader = new FilesystemLoader();
        $loader->addPath(__DIR__ . '/../../../templates', 'FeinwerkCampaignScore');
        $twig = new Environment($loader, ['strict_variables' => true, 'autoescape' => 'html']);
        $twig->addFilter(new TwigFilter('translate', static function (string $key): string {
            return '[' . $key . ']';
        }));
        $twig->addFilter(new TwigFilter('rawSafeDecoded', static function ($value): string {
            return htmlspecialchars(html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
        }, ['is_safe' => ['html']]));
        return $twig;
    }

    private static function card(bool $widget, array $vars): string
    {
        $problem = ['points' => '+17.9', 'problem' => 'Number only', 'field' => 'Campaign name', 'value' => '12345', 'visits' => '40',
            'suggestion' => '', 'hint' => 'Use a readable campaign name'];
        return self::twig()->render('@FeinwerkCampaignScore/_scoreCard.twig', $vars + [
            'asDashboardWidget' => $widget, 'reportUrl' => $widget ? 'index.php?report' : '', 'promoCard' => null, 'downloads' => [],
            'feedback' => '', 'sparkline' => null, 'longerPeriodUrl' => '', 'longerPeriodLabel' => '', 'emailReport' => null, 'split' => false,
            'card' => ['hasData' => true, 'score' => '0%', 'level' => 'poor', 'verdict' => 'Poor', 'basis' => '0 of 75', 'delta' => null,
                'fixed' => null, 'lostPoints' => [], 'lostTitle' => '', 'fields' => 'f', 'unchecked' => null, 'hint' => null,
                'topPoints' => null, 'noData' => '', 'noDataHint' => '', 'problems' => [$problem]],
        ]);
    }

    /** The page's offer as the button of a covered row (D3): label and confirmation as above the findings. */
    public function test_the_offer_as_a_row_button(): void
    {
        $page = ['period' => 'week', 'date' => '2026-11-17'];
        $this->assertSame(
            '<button type="button" class="fwcs-accept-all-btn fwcs-row-btn" data-values="[&quot;987654&quot;,&quot;555001&quot;]" data-period="week" data-date="2026-11-17">[AcceptAllCardButton:2|82 %]</button>',
            IdPatternUi::offerButton('markAll', ['idNames' => ['987654', '555001'], 'acceptScores' => ['score' => 36.4, 'score_after' => 81.8]], self::translate(), self::percent(), $page)
        );
        $this->assertStringContainsString('>[AcceptAllButton:2]</button>', IdPatternUi::offerButton('markAll', ['idNames' => ['987654', '555001']], self::translate(), self::percent()), 'no preview: the plain label');
        $this->assertSame(
            '<button type="button" class="fwcs-idpattern-btn fwcs-row-btn" data-period="week" data-date="2026-11-17">[IdPatternCardButton:100 %]</button>',
            IdPatternUi::offerButton('pattern', ['scores' => self::RISES], self::translate(), self::percent(), $page)
        );
        $this->assertStringContainsString('>[IdPatternButton]</button>', IdPatternUi::offerButton('pattern', ['scores' => self::EQUAL], self::translate(), self::percent()), 'the question: the plain label');
        $this->assertSame('', IdPatternUi::offerButton('', ['scores' => self::RISES], self::translate(), self::percent()));
        $this->assertStringContainsString('>[AcceptAllButton:2]</button>', IdPatternUi::offerButton('markAll', ['idNames' => ['987654', '555001'],
            'acceptScores' => ['score' => 36.4, 'score_after' => 36.4]], self::translate(), self::percent()), 'no rise: the plain label');
        $this->assertStringContainsString('>[IdPatternButton]</button>', IdPatternUi::offerButton('pattern', ['scores' => ['id_names' => 0] + self::RISES],
            self::translate(), self::percent()), 'clears no name: the plain label');
        $this->assertSame('<button type="button" class="fwcs-accept-all-btn fwcs-row-btn" data-period="week">[AcceptAllButton:2]</button>',
            IdPatternUi::offerButton('markAll', ['idNames' => ['987654', '555001']], self::translate(), self::percent(), ['period' => 'week'], false), 'a row: no list');
    }

    /** D1: one offer per view; the widget names it once, rows carry it only where the card does. */
    public function test_one_offer_per_view(): void
    {
        $problem = ['points' => '+24.2', 'problem' => 'Number only', 'field' => 'Campaign name', 'value' => '987654', 'visits' => '40',
            'suggestion' => '', 'hint' => ''];
        $line = IdPatternUi::cardLine('numbers', ['idNames' => ['1', '2', '3'], 'acceptRoom' => 500], 'hint', self::translate(), self::percent(), []);
        $this->assertStringContainsString('fwcs-accept-all-btn fwcs-row-btn', $line, 'the card\'s outlined button');
        $html = self::card(true, ['idHint' => $line,
            'card' => ['hasData' => true, 'score' => '55%', 'level' => 'poor', 'verdict' => 'Poor', 'basis' => 'b', 'delta' => null,
            'fixed' => null, 'lostPoints' => [], 'lostTitle' => '', 'fields' => 'f', 'unchecked' => null, 'hint' => null,
            'topPoints' => null, 'noData' => '', 'noDataHint' => '', 'problems' => [$problem]]]);
        $this->assertStringContainsString('<div class="fwcs-card__idhint">' . $line . '</div>', $html, 'as built, not escaped twice');
        $this->assertStringContainsString('Number only (Campaign name)</span>', $html, 'the row reads plainly');
        $this->assertGreaterThan(strpos($html, '<span class="fwcs-card__problem">'), strpos($html, 'fwcs-card__idhint'), 'under the list');
        $this->assertLessThan(strpos($html, 'fwcs-card__link'), strpos($html, 'fwcs-card__idhint'), 'above "Show all findings"');
        $this->assertSame(1, substr_count($html, 'fwcs-card__idhint'), 'one place');
        $css = (string) file_get_contents(__DIR__ . '/../../../stylesheets/campaignscore.css');
        $this->assertStringContainsString(".fwcs-findings .fwcs-row-offer {\n    display: none;\n}", $css);
        $this->assertStringContainsString("body:has(.fwcs-card .fwcs-idpattern--card) .fwcs-findings .fwcs-row-offer {\n    display: inline;\n}", $css);
        $this->assertStringContainsString("body:has(.fwcs-card .fwcs-idpattern--card) .fwcs-findings .fwcs-row-single {\n    display: none;\n}", $css);
        $this->assertStringContainsString(".fwcs-findings .fwcs-row-btn.fwcs-only-btn {\n    border-color: transparent;", $css, 'D2'); 
        // D2: the counted rows tinted, calm without motion
        $this->assertStringContainsString(".fwcs-findings tr.fwcs-flash > td:first-child {\n    animation: fwcs-flash 2.4s ease-out;\n}", $css);
        $this->assertStringNotContainsString('background-color: var(--fwcs-flash', $css, 'no fill: the buttons keep their contrast');
        $this->assertStringContainsString("@media (prefers-reduced-motion: reduce) {\n    .fwcs-findings tr.fwcs-flash > td:first-child {\n        animation: fwcs-flash-hold 2.4s step-end;", $css,
            'held without movement');
        $this->assertStringContainsString(".fwcs-findings td .fwcs-row-btn {\n    min-height: 24px;", $css);
        $this->assertStringContainsString("    .fwcs-findings .fwcs-row-btn,\n    .fwcs-findings td .fwcs-row-btn,\n    .fwcs-card .fwcs-idpattern .fwcs-row-btn {\n        min-height: 32px;", $css,
            'on phones 32px, also for the row buttons');
        $this->assertStringContainsString(".fwcs-findings .fwcs-row-btn[disabled],", $css, 'the row buttons look busy too');
        $widget = (string) file_get_contents(__DIR__ . '/../../../Ui/ScoreWidget.php');
        $this->assertStringContainsString('$view->nextStepRows = min(ScoreCard::NEXT_STEP, count($findings));', $widget);
        $this->assertStringNotContainsString('pointer', $widget);
        $this->assertStringContainsString("\$card = IdPatternUi::withOffer(\$card, \$findings, \$offer);", $widget);
        $js = (string) file_get_contents(__DIR__ . '/../../../javascripts/findings.js');
        $this->assertStringContainsString("var count = parseInt(button.getAttribute('data-rows') || '0', 10);", $js);
        $this->assertStringContainsString("dataTable.param.filter_sort_column = 'score_gain';", $js, 'D4: sorted by points first');
        $this->assertStringContainsString('var narrowed = param.findingType || param.filter_pattern || param.filter_pattern_recursive;', $js, 'a search narrows like a chip');
        $this->assertStringContainsString("dataTable.param.findingType = '';", $js, 'the reload clears a filter (17:15 D3)');
        $this->assertStringNotContainsString('fwcs-pointer-btn', $js, 'the pointer is the offer itself: no jump of its own (B1)');
    }

    /** The next step in the card: under the basis line, with the button to the findings (Peter, 2026-12-02, item 6). */
    public function test_the_card_names_its_next_step(): void
    {
        $html = self::card(false, ['nextStep' => 'Fixing the top 3 findings brings up to +35.2 points.']);
        $this->assertStringContainsString('<p class="fwcs-idpattern fwcs-idpattern--next"><span class="fwcs-idpattern__answer">Fixing the top 3 findings brings up to +35.2 points.</span>', $html);
        $this->assertStringContainsString('<button type="button" class="fwcs-show-findings fwcs-row-btn" data-label="[FeinwerkCampaignScore_FindingsReport]">'
            . '[FeinwerkCampaignScore_CardNextStepShow]</button>', str_replace(' data-rows="3"', '', $html));
        $this->assertStringContainsString('data-rows="3">', $html, 'the rows the sentence counts, for the tint (D2)');
        $this->assertStringContainsString('data-rows="2">', self::card(false, ['nextStep' => 'x', 'nextStepRows' => 2]));
        $this->assertGreaterThan(strpos($html, 'fwcs-card__basis'), strpos($html, 'fwcs-idpattern--next'));
        $this->assertLessThan(strpos($html, 'fwcs-card__meta'), strpos($html, 'fwcs-idpattern--next'));
        $this->assertStringNotContainsString('fwcs-show-findings', self::card(false, []));
    }

    public function test_the_card_renders_its_line_under_its_basis(): void
    {
        $line = IdPatternUi::answer(3, '100 %', true, 'card', self::translate(), []);
        $html = self::card(false, ['idQuestion' => $line]);
        $this->assertStringContainsString($line, $html, 'as built, not escaped twice');
        $this->assertGreaterThan(strpos($html, 'fwcs-card__basis'), strpos($html, 'fwcs-idpattern--card'));
        // directly under it, before the checked field (UI review 2026-12-02 proposal 4)
        $this->assertLessThan(strpos($html, 'fwcs-card__meta'), strpos($html, 'fwcs-idpattern--card'));
        $this->assertStringNotContainsString('fwcs-idpattern', self::card(false, []), 'nothing without it');
    }

    /** The widget's answer in one place, under its top findings where the numbers stand, with or without a findings widget beside it. */
    public function test_the_widget_answers_under_its_top_findings(): void
    {
        $answer = IdPatternUi::answer(3, '100 %', true, 'hint', self::translate(), ['period' => 'day']);
        $html = self::card(true, ['idHint' => $answer]);
        $this->assertStringContainsString('<div class="fwcs-card__idhint">' . $answer . '</div>', $html);
        $this->assertGreaterThan(strpos($html, 'fwcs-card__problems-title'), strpos($html, 'fwcs-card__idhint'));
        $this->assertGreaterThan(strpos($html, '<span class="fwcs-card__problem">'), strpos($html, 'fwcs-card__idhint'));
        $this->assertLessThan(strpos($html, 'fwcs-card__link'), strpos($html, 'fwcs-card__idhint'));
        $this->assertStringNotContainsString('fwcs-card__idhint', self::card(true, []));
        $this->assertStringNotContainsString('fwcs-card__idhint', self::card(false, ['idHint' => $answer]), 'only in the widget');
        $noData = self::card(true, ['idHint' => $answer, 'card' => ['hasData' => false, 'noData' => 'No campaign visits', 'noDataHint' => '', 'hint' => null,
            'problems' => [], 'score' => '', 'level' => '', 'verdict' => '', 'basis' => '', 'delta' => null, 'fixed' => null, 'lostPoints' => [],
            'lostTitle' => '', 'fields' => '', 'unchecked' => null, 'topPoints' => null]]);
        $this->assertStringContainsString('No campaign visits', $noData);
        $this->assertStringNotContainsString('fwcs-card__idhint', $noData, 'no line without campaign visits');
    }

    /**
     * The widget's order: findings, the ID line, the note on Marketing Campaigns Reporting, the link to all findings
     * (only where there are findings); with an offer no points of the top findings above the list.
     */
    public function test_the_widget_reads_findings_action_note(): void
    {
        $base = ['hasData' => true, 'score' => '55%', 'level' => 'poor', 'verdict' => 'Poor', 'basis' => 'b', 'delta' => null,
            'fixed' => null, 'lostPoints' => [], 'lostTitle' => '', 'fields' => 'f', 'unchecked' => null,
            'hint' => 'With the free plugin Marketing Campaigns Reporting ...', 'topPoints' => null, 'noData' => '', 'noDataHint' => ''];
        $problem = ['points' => '+24.2', 'problem' => 'Number only', 'field' => 'Campaign name', 'value' => '987654', 'visits' => '40',
            'suggestion' => '', 'hint' => ''];
        $html = self::card(true, ['idHint' => '<p class="fwcs-idpattern fwcs-idpattern--hint">line</p>', 'card' => $base + ['problems' => [$problem]]]);
        $positions = [];
        foreach (['title' => 'fwcs-card__problems-title', 'list' => '<span class="fwcs-card__problem">', 'line' => 'fwcs-card__idhint',
            'note' => 'With the free plugin Marketing Campaigns Reporting', 'link' => 'fwcs-card__link'] as $name => $needle) {
            $positions[$name] = strpos($html, $needle);
            $this->assertNotFalse($positions[$name], $name . ' is there');
        }
        $sorted = $positions;
        asort($sorted);
        $this->assertSame(['title', 'list', 'line', 'note', 'link'], array_keys($sorted), 'findings, action, note, link');
        $this->assertSame(1, substr_count($html, 'With the free plugin Marketing Campaigns Reporting'), 'the note once');
        $css = (string) file_get_contents(__DIR__ . '/../../../stylesheets/campaignscore.css');
        $this->assertStringContainsString(".fwcs-card--widget .fwcs-card__problems + .fwcs-card__meta {\n    margin-top: 8px;", $css, 'the note as far from the list as the line');
        $this->assertStringContainsString(".fwcs-idpattern .fwcs-row-btn + .fwcs-idpattern__link {\n    margin-left: 3px;", $css, 'the focus ring clears the link');
        // no findings: no link to them
        $clean = self::card(true, ['card' => $base + ['problems' => []]]);
        $this->assertStringContainsString('[FeinwerkCampaignScore_NoProblems]', $clean);
        $this->assertStringNotContainsString('fwcs-card__link', $clean);
        $this->assertStringContainsString('With the free plugin Marketing Campaigns Reporting', $clean);
        // the report page shows the note in its own place, not in the card
        $this->assertStringNotContainsString('With the free plugin Marketing Campaigns Reporting', self::card(false, ['card' => $base + ['problems' => [$problem]]]));
    }

    /** One figure for the gain: with an offer the button names it, the points of the top findings above the list go. */
    public function test_with_an_offer_the_points_line_goes(): void
    {
        $card = ['topPoints' => 'Fixing these 2 brings up to +40 points.', 'score' => '55%',
            'problems' => [['hint' => 'readable', 'value' => '987654'], ['hint' => 'readable', 'value' => 'Summer']]];
        $findings = [['type' => 'numeric', 'accept' => ['987654']], ['type' => 'case', 'accept' => ['Summer']]];
        foreach (['markAll', 'pattern'] as $offer) {
            $withOffer = IdPatternUi::withOffer($card, $findings, $offer);
            $this->assertNull($withOffer['topPoints'], $offer . ': no points line');
            $this->assertSame(['', 'readable'], array_column($withOffer['problems'], 'hint'), $offer . ': only the covered row loses its advice');
            $this->assertSame('55%', $withOffer['score'], $offer . ': the rest stays');
        }
        $this->assertSame($card, IdPatternUi::withOffer($card, $findings, ''), 'without an offer the card stays as it is');
        $this->assertSame(['topPoints' => null, 'problems' => []], IdPatternUi::withOffer(['topPoints' => 'x'], [], 'markAll'), 'no top findings');
    }

    /** ScoreWidget feeds the decision with the real admin check, the rules and this request's analysis. */
    public function test_the_widget_renderer_wires_the_decision(): void
    {
        $source = (string) file_get_contents((string) (new \ReflectionClass(\Piwik\Plugins\FeinwerkCampaignScore\Ui\ScoreWidget::class))->getFileName());
        foreach ([
            'if (!Piwik::isUserHasAdminAccess($idSite)) {',
            'if ($embedded || $idSite <= 0) {',
            // the widget's way back after its own click, and its rows naming the offer's button (items 4 and 7)
            "'ownIdPattern' => \$ownIdPattern, 'readablePattern' => \$readable, 'pattern' => \$pattern, 'accepted' => count(\$acceptedValues),",
            "'hasNumbers' => IdPatternUi::hasNumbers(\$findings),",
            '$offer = $asDashboardWidget ? IdPatternUi::idOffer([$idUi[\'kind\']]) : \'\';',
            "\$card = IdPatternUi::withOffer(\$card, \$findings, \$offer);",
                        // the next step only on the report page where the card offers nothing else and has no field bars (item 6)
            "\$view->nextStep = !\$asDashboardWidget && !\$embedded && \$idUi['kind'] === null && !empty(\$card['hasData'])\n            && empty(\$card['lostPoints'])",
            '$rules = ConventionFactory::rulesForSite($idSite);',
            'IdPatternState::preview($key, $read)',
            'IdPatternUi::widgetKind(',
            '$kind = IdPatternUi::cardKind($state);',
            "\$ownIdPattern = (\$rules['name_pattern']['source'] ?? '') === 'website' && IdPatternUi::isIdPattern(\$pattern);",
            "'ownIdPattern' => \$ownIdPattern,",
            // marking all as correct, from the text that would be saved (IdPatternState::markAll)
            '$acceptScores = IdPatternState::markAll($idSite, $key, $read, $idNames);',
            // the widget: the names from all findings, read only where the ID pattern would lower the score
            "if ((\$scores !== null && !IdPatternUi::previewHelps(\$scores)) || (\$readable && IdPatternUi::hasNumbers(\$findings))) {\n"
                . "                    \$idNames = IdPatternUi::idNames(self::allFindings(\$idSite, \$pageQuery));",
            // under a readable pattern "mark all" in the card and the widget as above the findings (11:24 F1, D1)
            '$readable = IdPatternUi::readablePattern($pattern);',
            "if (((\$noPattern && \$scores !== null && !IdPatternUi::previewHelps(\$scores)) || \$readable) && \$inCard",
            "'readablePattern' => \$readable,\n",
            // "+100 points", not "+100.0"
            "return (string) \$formatter->formatNumber(\$number, 1, 0);",
            "'filter_limit' => -1,",
            // after mark all: the values marked as correct in the card where all are IDs
            "'acceptedIds' => IdPatternUi::allIds(\$acceptedValues),",
            // W3: where the card answers that the names are IDs, the guide says nothing about missing points
            "&& \$idUi['kind'] !== 'answer'",
            // the class of each place (the card's hides the header's line)
            "'hint' => IdPatternUi::cardLine(\$kind, \$state, 'hint', \$translate, \$percent, \$pageQuery)",
            "'card' => IdPatternUi::cardLine(\$kind, \$state, 'card', \$translate, \$percent, \$pageQuery)",
            // the preview on the report page only where numbers cause most of the missing points
            '$scores = $noPattern && IdPatternUi::hasNumbers($findings) && ($asDashboardWidget || $inCard)',
        ] as $needle) {
            $this->assertStringContainsString($needle, $source, $needle);
        }
        $state = (string) file_get_contents((string) (new \ReflectionClass(\Piwik\Plugins\FeinwerkCampaignScore\Data\IdPatternState::class))->getFileName());
        $this->assertStringContainsString("MeasurableSettings::mergeAccepted((string) (new MeasurableSettings(\$idSite))->accepted->getValue(), \$names);", $state);
        $this->assertStringContainsString("return self::compare(\$key, \$read, ConventionFactory::forSite(\$idSite, ['accepted' => \$merged]));", $state);
        $findings = (string) file_get_contents((string) (new \ReflectionClass(\Piwik\Plugins\FeinwerkCampaignScore\Reports\GetFindings::class))->getFileName());
        $this->assertStringContainsString("\$kinds = \$rule !== false ? IdPatternUi::headerKinds(\$state) : [];\n"
            . "            if (in_array('numbers', \$kinds, true)) {\n"
            . "                \$state['acceptScores'] = IdPatternState::markAll(\$idSite, \$key, \$read, \$idNames);", $findings, 'the header preview only where its line shows');
        // the evolution graph under the findings (item 5)
        $score = (string) file_get_contents((string) (new \ReflectionClass(\Piwik\Plugins\FeinwerkCampaignScore\Reports\GetScore::class))->getFileName());
        $this->assertStringContainsString('$factory->createWidget()->forceViewDataTable(Evolution::ID)->setIsWide()->setOrder(150)', $score);
        // the card's button to the findings (item 6)
        $js = (string) file_get_contents(__DIR__ . '/../../../javascripts/findings.js');
        $this->assertStringContainsString("event.target.closest('.fwcs-show-findings')", $js);
        $this->assertStringContainsString("var findings = document.querySelector('.fwcs-findings');", $js);
        $this->assertStringContainsString("var heading = card !== findings ? card.querySelector('.card-title, h2, .widgetName') : null;", $js);
        $this->assertStringContainsString("target.focus({ preventScroll: true });", $js);
    }
}
