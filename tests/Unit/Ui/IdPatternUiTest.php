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
        $this->assertStringContainsString('[PatternStatusSite:<code>^summer|&amp;&lt;x&gt;</code>] <button type="button" class="fwcs-pattern-remove-btn fwcs-row-btn" data-period="week" data-date="2026-11-17">[PatternRemove]</button>', $own);
        $this->assertStringContainsString('<p class="fwcs-idpattern fwcs-idpattern--numbers">[NumbersLine:3]', $own, 'mark all under a readable pattern');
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
            IdPatternUi::numbersCard(['987654', '555001'], '100 %', self::translate(), ['period' => 'week'])
        );
        $this->assertSame(
            '<p class="fwcs-idpattern fwcs-idpattern--trace">[IdPatternTrace:<code>^[0-9]+$</code>] '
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

    /** The names counted as IDs are those the ID pattern makes clean: "2026-11" and "24/7" stay findings. */
    public function test_the_names_of_the_number_findings(): void
    {
        $rows = [
            ['type' => 'numeric', 'accept' => ['120212345678901234']],
            ['type' => 'numeric', 'accept' => ['2026-11', '202611']],
            ['type' => 'numeric', 'accept' => ['24/7', '202611']],
            ['type' => 'pattern', 'accept' => ['summer-sale']],
            ['type' => 'numeric'],
        ];
        $this->assertSame(['120212345678901234', '2026-11', '202611', '24/7'], IdPatternUi::numberNames($rows), 'each once');
        $this->assertSame(['120212345678901234', '202611'], IdPatternUi::idNames($rows));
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
        // one prompt on a dashboard
        $this->assertStringContainsString(
            "body:has(.widget:not(.hiddenContent) .fwcs-findings .fwcs-idpattern--question) .fwcs-card__idhint {\n    display: none;\n}",
            $css
        );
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

    public function test_the_card_renders_its_line_under_its_basis(): void
    {
        $line = IdPatternUi::answer(3, '100 %', true, 'card', self::translate(), []);
        $html = self::card(false, ['idQuestion' => $line]);
        $this->assertStringContainsString($line, $html, 'as built, not escaped twice');
        $this->assertGreaterThan(strpos($html, 'fwcs-card__basis'), strpos($html, 'fwcs-idpattern--card'));
        $this->assertStringNotContainsString('fwcs-idpattern', self::card(false, []), 'nothing without it');
    }

    /** D3: the widget's answer above its findings, so the rows below do not contradict it. */
    public function test_the_widget_answers_above_its_findings(): void
    {
        $answer = IdPatternUi::answer(3, '100 %', true, 'hint', self::translate(), ['period' => 'day']);
        $html = self::card(true, ['idHint' => $answer]);
        $this->assertStringContainsString('<div class="fwcs-card__idhint">' . $answer . '</div>', $html);
        $this->assertLessThan(strpos($html, 'fwcs-card__problems-title'), strpos($html, 'fwcs-card__idhint'));
        $this->assertStringNotContainsString('fwcs-card__idhint', self::card(true, []));
    }

    /** ScoreWidget feeds the decision with the real admin check, the rules and this request's analysis. */
    public function test_the_widget_renderer_wires_the_decision(): void
    {
        $source = (string) file_get_contents((string) (new \ReflectionClass(\Piwik\Plugins\FeinwerkCampaignScore\Ui\ScoreWidget::class))->getFileName());
        foreach ([
            'if (!Piwik::isUserHasAdminAccess($idSite)) {',
            'if ($embedded || $idSite <= 0 || ($asDashboardWidget && !IdPatternUi::hasNumbers($findings))) {',
            '$rules = ConventionFactory::rulesForSite($idSite);',
            'IdPatternState::preview($key, $read)',
            'IdPatternUi::widgetKind(',
            '$kind = IdPatternUi::cardKind([',
            "'ownIdPattern' => (\$rules['name_pattern']['source'] ?? '') === 'website' && IdPatternUi::isIdPattern(\$pattern),",
            // marking all as correct, from the text that would be saved
            "MeasurableSettings::mergeAccepted((string) (new MeasurableSettings(\$idSite))->accepted->getValue(), \$idNames);",
            "ConventionFactory::forSite(\$idSite, ['accepted' => \$merged])",
            // W3: where the card answers that the names are IDs, the guide says nothing about missing points
            "&& \$idUi['kind'] !== 'answer'",
            // the class of each place (the card's hides the header's line), and the score marking reaches on the button
            "round((float) \$scores['score_with_id_pattern']) >= 100, 'hint', \$translate, \$pageQuery)",
            "round((float) \$scores['score_with_id_pattern']) >= 100, 'card', \$translate, \$pageQuery)",
            "IdPatternUi::numbersCard(\$idNames, \$percent(\$acceptScores['score_after']), \$translate, \$pageQuery)",
            // the preview on the report page only where numbers cause most of the missing points
            '$scores = $noPattern && IdPatternUi::hasNumbers($findings) && ($asDashboardWidget || $inCard)',
        ] as $needle) {
            $this->assertStringContainsString($needle, $source, $needle);
        }
    }
}
