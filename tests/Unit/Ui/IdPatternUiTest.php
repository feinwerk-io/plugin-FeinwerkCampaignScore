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
 * Where teams that name campaigns by ID meet the pattern (UI review 2026-12-01 D2, D3, D4; Peter, 2026-12-01, all four
 * chosen): the status line of a pattern in force, the question above the findings or in the score card, the line in the
 * dashboard widget.
 *
 * @group FeinwerkCampaignScore
 */
class IdPatternUiTest extends TestCase
{
    private static function translate(): callable
    {
        return static function (string $key, array $args = []): string {
            return '[' . str_replace('FeinwerkCampaignScore_', '', $key) . ($args === [] ? '' : ':' . implode('|', $args)) . ']';
        };
    }

    private const URL = 'index.php?module=SitesManager&action=index&idSite=1#/editsiteid=1';

    /**
     * D2 and proposal 4: a pattern in force is named with the way back; the website's own one click away (a button with
     * the period for the dry run), whoever set it and whatever the findings.
     */
    public function test_a_pattern_in_force_is_named_with_the_way_back(): void
    {
        $this->assertSame(
            '<p class="fwcs-idpattern fwcs-idpattern--status">[PatternStatusSite:<code>^[0-9]+$</code>] '
            . '<button type="button" class="fwcs-pattern-remove-btn fwcs-row-btn" data-period="week" data-date="2026-11-17">[PatternRemove]</button> '
            . '<a class="fwcs-idpattern__link" href="index.php?module=SitesManager&amp;action=index&amp;idSite=1#/editsiteid=1">[PatternChange]</a></p>',
            IdPatternUi::headerLine(0, true, ['value' => '^[0-9]+$', 'source' => 'website'], self::URL, self::translate(), ['period' => 'week', 'date' => '2026-11-17'])
        );
        // the pattern for all websites: the website's field is empty, so the link sets one for this website, never "remove"
        $all = IdPatternUi::headerLine(3, true, ['value' => '^summer & <x>', 'source' => 'all_websites'], self::URL, self::translate());
        $this->assertStringContainsString('[PatternStatusAll:<code>^summer &amp; &lt;x&gt;</code>]', $all);
        $this->assertStringContainsString('>[PatternSetOwn]</a>', $all);
        $this->assertStringNotContainsString('fwcs-pattern-remove-btn', $all);
        $this->assertStringNotContainsString('fwcs-idpattern-btn', $all, 'never the ID button where a pattern is in force');
    }

    /**
     * Proposal 2 (Peter, 2026-12-01: "go den empfehlungen folgen"): where the ID pattern would lower the score, the line
     * offers to mark all names without letters as correct instead; with one such name nothing (its row has the button);
     * with an unknown preview the question stays (its dialog warns).
     */
    public function test_a_mixed_website_gets_mark_all_instead_of_the_id_button(): void
    {
        $falls = ['score' => 54.5, 'score_with_id_pattern' => 45.5];
        $names = ['120212345678901234', '24/7', 'Shoes &amp; More "50%"'];
        $line = IdPatternUi::headerLine(3, true, null, self::URL, self::translate(), [], $falls, $names);
        $this->assertSame(
            '<p class="fwcs-idpattern fwcs-idpattern--numbers">[NumbersLine:3] <button type="button" class="fwcs-accept-all-btn fwcs-row-btn" '
            . 'data-values="[&quot;120212345678901234&quot;,&quot;24/7&quot;,&quot;Shoes &amp;amp; More \\&quot;50%\\&quot;&quot;]">[AcceptAllButton:3]</button></p>',
            $line
        );
        // the values come back exactly as stored when the browser reads the attribute
        preg_match('/data-values="([^"]*)"/', $line, $m);
        $this->assertSame($names, json_decode(html_entity_decode($m[1], ENT_QUOTES), true));
        $this->assertStringNotContainsString('fwcs-idpattern-btn', $line);

        $this->assertSame('', IdPatternUi::headerLine(1, true, null, self::URL, self::translate(), [], $falls, ['555001']), 'one name: its row has the button');
        $this->assertStringContainsString('[AcceptAllButton:2]',
            IdPatternUi::headerLine(2, true, null, self::URL, self::translate(), [], $falls, ['555001', '987654']), 'two names: the line');
        // the limit of values marked as correct (500): a click that could only fail is not offered
        $this->assertStringContainsString('fwcs-accept-all-btn', IdPatternUi::headerLine(3, true, null, self::URL, self::translate(), [], $falls, $names, 3));
        $this->assertSame('', IdPatternUi::headerLine(3, true, null, self::URL, self::translate(), [], $falls, $names, 2), 'beyond the room left');
        $this->assertStringContainsString('fwcs-idpattern--question',
            IdPatternUi::headerLine(3, true, null, self::URL, self::translate(), [], null, $names), 'unknown preview: the question');
        $this->assertStringContainsString('fwcs-idpattern--question',
            IdPatternUi::headerLine(3, true, null, self::URL, self::translate(), [], ['score' => 0.0, 'score_with_id_pattern' => 100.0], $names));
        $this->assertSame('', IdPatternUi::headerLine(3, false, null, self::URL, self::translate(), [], $falls, $names), 'view users');
    }

    public function test_without_a_pattern_the_question_needs_number_findings(): void
    {
        $line = IdPatternUi::headerLine(3, true, null, self::URL, self::translate(), ['period' => 'day', 'date' => '2026-11-30', 'segment' => 'a"b<c']);
        $this->assertSame(
            '<p class="fwcs-idpattern fwcs-idpattern--question">[IdPatternQuestion] '
            . '<button type="button" class="fwcs-idpattern-btn fwcs-row-btn" data-period="day" data-date="2026-11-30" data-segment="a&quot;b&lt;c">'
            . '[IdPatternButton]</button></p>',
            $line
        );
        $this->assertSame('', IdPatternUi::headerLine(0, true, null, self::URL, self::translate()), 'no number findings');
        // a rule without a value (getRules' "default") is no pattern: the question shows
        $this->assertStringContainsString('fwcs-idpattern--question',
            IdPatternUi::headerLine(3, true, ['value' => null, 'source' => 'default'], self::URL, self::translate()));
    }

    public function test_view_users_and_missing_links_get_nothing(): void
    {
        $this->assertSame('', IdPatternUi::headerLine(3, false, null, self::URL, self::translate()));
        $this->assertSame('', IdPatternUi::headerLine(3, false, ['value' => '^summer', 'source' => 'website'], self::URL, self::translate()));
        $this->assertSame('', IdPatternUi::headerLine(3, true, ['value' => '^summer', 'source' => 'website'], '', self::translate()), 'no form to link to');
    }

    /** D4: the card carries the question where numbers cause at least half of the missing points. */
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

    /** Proposal 1: the card answers first, with the score the click reaches on the same button as the header's. */
    public function test_the_card_answers_first(): void
    {
        $this->assertSame(
            '<p class="fwcs-idpattern fwcs-idpattern--card"><span class="fwcs-idpattern__answer">[IdPatternCardAnswer:3]</span> '
            . '<button type="button" class="fwcs-idpattern-btn fwcs-row-btn" data-period="week" data-date="2026-11-17">[IdPatternCardButton:100 %]</button></p>',
            IdPatternUi::cardAnswer(3, '100 %', self::translate(), ['period' => 'week', 'date' => '2026-11-17'])
        );
        $this->assertStringContainsString('[IdPatternCardAnswerOne]', IdPatternUi::cardAnswer(1, '100 %', self::translate()));
        // where the click reaches 100 %, all campaign names are IDs: "Your 3 campaign names are IDs"
        $this->assertStringContainsString('[IdPatternCardAnswerAll:3]', IdPatternUi::cardAnswer(3, '100 %', self::translate(), [], true));
        $this->assertStringContainsString('[IdPatternCardAnswerAllOne]', IdPatternUi::cardAnswer(1, '100 %', self::translate(), [], true));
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

    /** Proposal 3: the widget line is a button that opens the confirmation on the dashboard. */
    public function test_the_widget_line_is_a_button(): void
    {
        $this->assertSame(
            '<button type="button" class="fwcs-idpattern-btn fwcs-card__idhint-btn" data-period="day" data-date="yesterday">[IdPatternWidgetHint]</button>',
            IdPatternUi::widgetButton(self::translate(), ['period' => 'day', 'date' => 'yesterday'])
        );
        // one prompt on a dashboard: hidden where a findings widget that is not minimised asks already
        $css = (string) file_get_contents(__DIR__ . '/../../../stylesheets/campaignscore.css');
        $this->assertStringContainsString(
            "body:has(.widget:not(.hiddenContent) .fwcs-findings .fwcs-idpattern--question) .fwcs-card__idhint {\n    display: none;\n}",
            $css
        );
        $this->assertStringContainsString("    .fwcs-card .fwcs-card__idhint-btn {\n        min-height: 32px;", $css, 'a finger-sized target on phones');
    }

    /**
     * One place either way: the findings header always renders its question (a findings table also stands alone, on a
     * dashboard), and the stylesheet hides it where the score card of the same page carries it. A browser without
     * :has() shows it twice, never nowhere.
     */
    /** F3 of the review 2026-12-01 18:11: a narrow findings table (a dashboard widget) gets the phone layout by its width. */
    public function test_a_narrow_findings_table_gets_the_phone_layout(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../../stylesheets/campaignscore.css');
        foreach (['td.column:nth-child(2) {', 'td.column:nth-child(4) {'] as $phone) {
            $this->assertStringContainsString($phone, $css);
        }
        $this->assertStringContainsString(".fwcs-findings.fwcs-findings--narrow table.dataTable tr:not(.subDataTableContainer) td.column:nth-child(4) {\n    display: none;", $css);
        $this->assertStringContainsString(".fwcs-findings.fwcs-findings--narrow .fwcs-fix-inline {\n    display: block;", $css);
        $this->assertStringNotContainsString('@container', $css, "Matomo 5's LESS compiler stops at container queries");
        $script = (string) file_get_contents(__DIR__ . '/../../../javascripts/findings.js');
        $this->assertStringContainsString("element.classList.toggle('fwcs-findings--narrow', width < NARROW);", $script);
    }

    /** F2: the plugin's dialogs keep both buttons in view on phones. */
    public function test_the_dialog_footer_grows_with_its_buttons(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../../stylesheets/campaignscore.css');
        $this->assertStringContainsString(".modal.fwcs-modal .modal-footer {\n    display: flex;\n    flex-wrap: wrap;", $css);
        $this->assertStringContainsString("    height: auto;\n    min-height: 36px;", $css);
        $this->assertStringContainsString("modal.classList.add('fwcs-modal');", (string) file_get_contents(__DIR__ . '/../../../javascripts/accept.js'));
    }

    /** The pattern in the status line in the text colour: Matomo's code colour is nearly white in light mode. */
    public function test_the_pattern_in_the_status_line_is_readable(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../../stylesheets/campaignscore.css');
        $this->assertMatchesRegularExpression('/\.fwcs-idpattern--status code \{\n    color: inherit;/', $css);
    }

    public function test_the_header_question_hides_where_the_card_has_it(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../../stylesheets/campaignscore.css');
        $this->assertStringContainsString(
            "body:has(.fwcs-card .fwcs-idpattern--card) .fwcs-findings .fwcs-idpattern--question {\n    display: none;\n}",
            $css
        );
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

    public function test_the_card_renders_the_question_under_its_basis(): void
    {
        $question = IdPatternUi::cardAnswer(3, '100 %', self::translate(), []);
        $html = self::card(false, ['idQuestion' => $question]);
        $this->assertStringContainsString($question, $html, 'as built, not escaped twice');
        $this->assertGreaterThan(strpos($html, 'fwcs-card__basis'), strpos($html, 'fwcs-idpattern--card'));
        $this->assertStringNotContainsString('fwcs-idpattern', self::card(false, []), 'nothing without it');
    }

    /** D3 and proposal 3: the widget's line under its findings, the button as built. */
    public function test_the_widget_line_sits_under_the_findings(): void
    {
        $button = IdPatternUi::widgetButton(self::translate(), ['period' => 'day']);
        $html = self::card(true, ['idHint' => $button]);
        $this->assertStringContainsString('<div class="fwcs-card__meta fwcs-card__idhint">' . $button . '</div>', $html);
        $this->assertGreaterThan(strpos($html, 'fwcs-card__problems'), strpos($html, 'fwcs-card__idhint'));
        $this->assertStringNotContainsString('fwcs-card__idhint', self::card(true, []));
    }

    /** The widget's decision for every combination: page, embedded, admin, pattern, findings, report link. */
    public function test_where_the_score_widget_shows_it(): void
    {
        $numbers = [['type' => 'numeric', 'score_gain' => 60.0], ['type' => 'pattern', 'score_gain' => 40.0]];
        $fewNumbers = [['type' => 'numeric', 'score_gain' => 10.0], ['type' => 'pattern', 'score_gain' => 90.0]];
        $none = [['type' => 'pattern', 'score_gain' => 40.0]];
        $yes = static function (): bool {
            return true;
        };
        $no = static function (): bool {
            return false;
        };
        $place = static function (bool $widget, bool $embedded, array $findings, ?callable $admin = null, ?callable $free = null, ?callable $rises = null) use ($yes): ?string {
            return IdPatternUi::widgetPlacement($widget, $embedded, 1, $findings, $admin ?? $yes, $free ?? $yes, $rises ?? $yes);
        };
        $this->assertSame('card', $place(false, false, $numbers), 'report page, numbers dominate');
        $this->assertNull($place(false, false, $fewNumbers), 'report page, numbers do not dominate: the header has it');
        $this->assertSame('hint', $place(true, false, $fewNumbers), 'dashboard: any number among the findings');
        $this->assertNull($place(true, false, $none), 'dashboard, no number');
        $this->assertNull($place(false, true, $numbers), 'embedded');
        $this->assertNull($place(true, true, $numbers), 'embedded widget');
        $this->assertNull($place(false, false, $numbers, $no), 'view user');
        $this->assertNull($place(false, false, $numbers, $yes, $no), 'a pattern in force');
        // Peter, 2026-12-01: "Nur wo nicht sinkt (Empfohlen)", and a card whose button names the result only where it rises
        $this->assertNull($place(false, false, $numbers, $yes, $yes, $no), 'the click would not raise the score');
        $this->assertNull($place(true, false, $numbers, $yes, $yes, $no), 'the widget line neither');
        $this->assertNull(IdPatternUi::widgetPlacement(false, false, 0, $numbers, $yes, $yes, $yes), 'no website');

        // the checks that read Matomo run only where it may show
        $calls = 0;
        $count = static function () use (&$calls): bool {
            $calls++;
            return true;
        };
        IdPatternUi::widgetPlacement(false, false, 1, $fewNumbers, $count, $count, $count);
        IdPatternUi::widgetPlacement(false, true, 1, $numbers, $count, $count, $count);
        $this->assertSame(0, $calls);
        // the preview only after the admin and pattern checks passed
        $calls = 0;
        IdPatternUi::widgetPlacement(false, false, 1, $numbers, $no, $count, $count);
        $this->assertSame(0, $calls);
    }

    public function test_the_preview_helps_where_the_rounded_score_does_not_fall(): void
    {
        $this->assertTrue(IdPatternUi::previewHelps(['score' => 0.0, 'score_with_id_pattern' => 100.0]));
        $this->assertFalse(IdPatternUi::previewHelps(['score' => 54.5, 'score_with_id_pattern' => 45.5]));
        $this->assertFalse(IdPatternUi::previewHelps(['score' => 44.6, 'score_with_id_pattern' => 22.3]), 'site 4 of the review');
        $this->assertTrue(IdPatternUi::previewHelps(['score' => 60.0, 'score_with_id_pattern' => 60.0]), 'no fall');
        $this->assertTrue(IdPatternUi::previewHelps(['score' => 54.6, 'score_with_id_pattern' => 54.5]), 'both 55 % on the card');
        $this->assertFalse(IdPatternUi::previewHelps(['score' => 54.6, 'score_with_id_pattern' => 54.4]), '55 % to 54 %');
        $this->assertFalse(IdPatternUi::previewHelps(['score' => null, 'score_with_id_pattern' => null]));
        $this->assertFalse(IdPatternUi::previewHelps([]));
    }

    public function test_the_card_and_widget_need_a_rising_score(): void
    {
        $this->assertTrue(IdPatternUi::previewRises(['score' => 0.0, 'score_with_id_pattern' => 100.0]));
        $this->assertFalse(IdPatternUi::previewRises(['score' => 60.0, 'score_with_id_pattern' => 60.0]), 'no change: nothing to offer');
        $this->assertFalse(IdPatternUi::previewRises(['score' => 54.6, 'score_with_id_pattern' => 54.9]), 'both 55 %');
        $this->assertTrue(IdPatternUi::previewRises(['score' => 54.4, 'score_with_id_pattern' => 54.6]), '54 % to 55 %');
        $this->assertFalse(IdPatternUi::previewRises(['score' => 54.5, 'score_with_id_pattern' => 45.5]));
        $this->assertFalse(IdPatternUi::previewRises(null));
    }

    public function test_no_pattern_means_no_value_in_the_rule(): void
    {
        $this->assertTrue(IdPatternUi::noPattern(['name_pattern' => ['value' => null, 'source' => 'default']]));
        $this->assertTrue(IdPatternUi::noPattern(['name_pattern' => ['value' => '', 'source' => 'default']]));
        $this->assertTrue(IdPatternUi::noPattern([]));
        $this->assertFalse(IdPatternUi::noPattern(['name_pattern' => ['value' => '^summer', 'source' => 'website']]));
        $this->assertFalse(IdPatternUi::noPattern(['name_pattern' => ['value' => '^[a-z]+$', 'source' => 'all_websites']]));
    }

    /** ScoreWidget::render feeds the decision with the real admin check and the rules of the website. */
    public function test_the_widget_renderer_wires_the_decision(): void
    {
        $class = new \ReflectionClass(\Piwik\Plugins\FeinwerkCampaignScore\Ui\ScoreWidget::class);
        $source = (string) file_get_contents((string) $class->getFileName());
        $this->assertStringContainsString('IdPatternUi::widgetPlacement(', $source);
        $this->assertStringContainsString('return Piwik::isUserHasAdminAccess($idSite);', $source);
        $this->assertStringContainsString('return self::withoutNamePattern($idSite);', $source);
        $this->assertStringContainsString('$preview = self::idPatternPreview($idSite, $period, $date, $params[\'segment\']);', $source);
        $this->assertStringContainsString('return IdPatternUi::previewRises($preview);', $source);
        // the preview reuses the analysis of this request (registry), the read is only the fallback
        $this->assertStringContainsString('IdPatternState::preview(', $source);
        $this->assertStringContainsString("round((float) \$preview['score_with_id_pattern']) >= 100", $source);
        $this->assertStringContainsString('AnalysisRegistry::key($idSite, $period, $date, $segment)', $source);
        $this->assertStringContainsString('count(IdPatternUi::idNames($findings))', $source);
        $this->assertStringContainsString('return IdPatternUi::noPattern(ConventionFactory::rulesForSite($idSite));', $source);
        $this->assertStringContainsString("\$place === 'card'", $source);
        $this->assertStringContainsString("\$place === 'hint'", $source);
    }
}
