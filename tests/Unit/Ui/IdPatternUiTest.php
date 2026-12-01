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

    /** D2: a pattern in force is named with the way to change it, whoever set it and whatever the findings. */
    public function test_a_pattern_in_force_is_named_with_the_way_back(): void
    {
        $this->assertSame(
            '<p class="fwcs-idpattern fwcs-idpattern--status">[PatternStatusSite:<code>^[0-9]+$</code>] '
            . '<a class="fwcs-idpattern__link" href="index.php?module=SitesManager&amp;action=index&amp;idSite=1#/editsiteid=1">[PatternChangeOrRemove]</a></p>',
            IdPatternUi::headerLine(0, true, ['value' => '^[0-9]+$', 'source' => 'website'], self::URL, self::translate())
        );
        // the pattern for all websites: the website's field is empty, so the link sets one for this website, never "remove"
        $all = IdPatternUi::headerLine(3, true, ['value' => '^summer & <x>', 'source' => 'all_websites'], self::URL, self::translate());
        $this->assertStringContainsString('[PatternStatusAll:<code>^summer &amp; &lt;x&gt;</code>]', $all);
        $this->assertStringContainsString('>[PatternSetOwn]</a>', $all);
        $this->assertStringNotContainsString('PatternChangeOrRemove', $all);
        $this->assertStringNotContainsString('fwcs-idpattern-btn', $all, 'never a button where a pattern is in force');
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

    /** The card's question is the header's markup with its own modifier, so one script and one style serve both. */
    public function test_the_card_question_is_the_same_button(): void
    {
        $card = IdPatternUi::question('card', self::translate(), ['period' => 'week', 'date' => '2026-11-17']);
        $this->assertSame(
            '<p class="fwcs-idpattern fwcs-idpattern--card">[IdPatternQuestion] '
            . '<button type="button" class="fwcs-idpattern-btn fwcs-row-btn" data-period="week" data-date="2026-11-17">[IdPatternButton]</button></p>',
            $card
        );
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
        $question = IdPatternUi::question('card', self::translate(), []);
        $html = self::card(false, ['idQuestion' => $question]);
        $this->assertStringContainsString($question, $html, 'as built, not escaped twice');
        $this->assertGreaterThan(strpos($html, 'fwcs-card__basis'), strpos($html, 'fwcs-idpattern--card'));
        $this->assertStringNotContainsString('fwcs-idpattern', self::card(false, []), 'nothing without it');
    }

    /** D3: the widget leads ID teams to the report, under its findings, as a plain link. */
    public function test_the_widget_line_leads_to_the_report(): void
    {
        $html = self::card(true, ['idHint' => ['url' => 'index.php?report&a=1', 'text' => 'Campaign names are IDs? Set it once in Campaign Score']]);
        $this->assertStringContainsString(
            '<div class="fwcs-card__meta fwcs-card__idhint"><a href="index.php?report&amp;a=1">Campaign names are IDs? Set it once in Campaign Score</a></div>',
            $html
        );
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
        $place = static function (bool $widget, bool $embedded, array $findings, bool $link = true, ?callable $admin = null, ?callable $free = null, ?callable $helps = null) use ($yes): ?string {
            return IdPatternUi::widgetPlacement($widget, $embedded, 1, $findings, $link, $admin ?? $yes, $free ?? $yes, $helps ?? $yes);
        };
        $this->assertSame('card', $place(false, false, $numbers), 'report page, numbers dominate');
        $this->assertNull($place(false, false, $fewNumbers), 'report page, numbers do not dominate: the header has it');
        $this->assertSame('hint', $place(true, false, $fewNumbers), 'dashboard: any number among the findings');
        $this->assertNull($place(true, false, $none), 'dashboard, no number');
        $this->assertNull($place(true, false, $numbers, false), 'dashboard without a report to link to');
        $this->assertNull($place(false, true, $numbers), 'embedded');
        $this->assertNull($place(true, true, $numbers), 'embedded widget');
        $this->assertNull($place(false, false, $numbers, true, $no), 'view user');
        $this->assertNull($place(false, false, $numbers, true, $yes, $no), 'a pattern in force');
        // Peter, 2026-12-01: "Nur wo nicht sinkt (Empfohlen)": a mixed or untidy website keeps the question above the findings
        $this->assertNull($place(false, false, $numbers, true, $yes, $yes, $no), 'the click would lower the score');
        $this->assertNull($place(true, false, $numbers, true, $yes, $yes, $no), 'the widget line neither');
        $this->assertNull(IdPatternUi::widgetPlacement(false, false, 0, $numbers, true, $yes, $yes, $yes), 'no website');

        // the checks that read Matomo run only where it may show
        $calls = 0;
        $count = static function () use (&$calls): bool {
            $calls++;
            return true;
        };
        IdPatternUi::widgetPlacement(false, false, 1, $fewNumbers, true, $count, $count, $count);
        IdPatternUi::widgetPlacement(false, true, 1, $numbers, true, $count, $count, $count);
        $this->assertSame(0, $calls);
        // the preview (a read of the reports) only after the admin and pattern checks passed
        $calls = 0;
        IdPatternUi::widgetPlacement(false, false, 1, $numbers, true, $no, $count, $count);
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
        $this->assertStringContainsString('return self::idPatternHelps($idSite, $period, $date, $params[\'segment\']);', $source);
        $this->assertStringContainsString('IdPatternUi::previewHelps(IdPatternPreview::scores(Analyzer::analyze($entry[\'data\'], $convention)', $source);
        $this->assertStringContainsString('return IdPatternUi::noPattern(ConventionFactory::rulesForSite($idSite));', $source);
        $this->assertStringContainsString("\$place === 'card'", $source);
        $this->assertStringContainsString("\$place === 'hint'", $source);
    }
}
