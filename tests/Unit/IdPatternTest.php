<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\tests\Unit;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\FeinwerkCampaignScore\API;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Analyzer;
use Piwik\Plugins\FeinwerkCampaignScore\Check\CampaignData;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Convention;
use Piwik\Plugins\FeinwerkCampaignScore\Check\IdPatternPreview;
use Piwik\Plugins\FeinwerkCampaignScore\Check\MediumList;
use Piwik\Plugins\FeinwerkCampaignScore\FeinwerkCampaignScore;
use Piwik\Plugins\FeinwerkCampaignScore\MeasurableSettings;
use Piwik\Plugins\FeinwerkCampaignScore\Reports\GetFindings;

/**
 * The one-click way for teams that name campaigns by ID (UI review 2026-12-01 D1; Peter, 2026-12-01: "Erst
 * veröffentlichen (Empfohlen)", then "go"): the question once above the findings, a confirmation, and the website's
 * pattern ^[0-9]+$, instead of a link in every number row.
 *
 * @group FeinwerkCampaignScore
 */
class IdPatternTest extends TestCase
{
    private static function translate(): callable
    {
        return static function (string $key, array $args = []): string {
            return '[' . $key . ($args === [] ? '' : ':' . implode('|', $args)) . ']';
        };
    }

    public function test_the_id_pattern_is_one_that_decides_about_numbers(): void
    {
        $this->assertSame('^[0-9]+$', Convention::ID_PATTERN);
        $this->assertTrue((new Convention(MediumList::defaults(), [], 'any', Convention::ID_PATTERN))->hasIdPattern());
    }

    public function test_the_plan_sets_it_keeps_it_or_refuses_an_own_pattern(): void
    {
        $this->assertSame('^[0-9]+$', MeasurableSettings::idPatternPlan(''));
        $this->assertSame('^[0-9]+$', MeasurableSettings::idPatternPlan('  '));
        $this->assertNull(MeasurableSettings::idPatternPlan('^[0-9]+$'), 'set before: nothing to do');
        $this->assertNull(MeasurableSettings::idPatternPlan(' ^[0-9]+$ '));

        // an invalid pattern is ignored by the check, so it is no pattern of its own either
        $this->assertSame('^[0-9]+$', MeasurableSettings::idPatternPlan('(unclosed'));
        // another ID pattern in force: kept
        $this->assertNull(MeasurableSettings::idPatternPlan('^[0-9]{6,}$'));

        $this->expectException(\DomainException::class);
        MeasurableSettings::idPatternPlan('^summer');
    }

    /**
     * The pattern in force decides, not only the website's own: where the website has none, the pattern for all
     * websites applies (Data/ConventionFactory), and a click must not replace it silently.
     */
    public function test_the_pattern_for_all_websites_counts_as_a_pattern(): void
    {
        $method = new \ReflectionMethod(API::class, 'useIdPattern');
        $lines = file((string) $method->getFileName());
        $body = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
        $this->assertStringContainsString('ConventionFactory::forSite($idSite)', $body);
        $this->assertStringContainsString('->useIdPattern((string) $convention->namePattern', $body);

        $findings = new \ReflectionMethod(GetFindings::class, 'configureView');
        $lines = file((string) $findings->getFileName());
        $body = implode('', array_slice($lines, $findings->getStartLine() - 1, $findings->getEndLine() - $findings->getStartLine() + 1));
        $this->assertStringContainsString('ConventionFactory::forSite($idSite)->namePattern', $body);
    }

    /** The dry run saves nothing; the real call saves only where there is something to set. */
    public function test_only_a_real_call_with_something_to_set_saves(): void
    {
        $this->assertTrue(MeasurableSettings::savesIdPattern('^[0-9]+$', false));
        $this->assertFalse(MeasurableSettings::savesIdPattern('^[0-9]+$', true));
        $this->assertFalse(MeasurableSettings::savesIdPattern(null, false));
        $this->assertFalse(MeasurableSettings::savesIdPattern(null, true));
    }

    private static function names(array $names): CampaignData
    {
        // without Marketing Campaigns Reporting: the campaign names, each visit one combination of the scored fields
        $units = [];
        foreach ($names as $name => $visits) {
            $units[] = ['name' => (string) $name, 'source' => null, 'medium' => null, 'visits' => $visits];
        }
        return new CampaignData(array_sum($names), false, ['name' => $names, 'keyword' => []], [], $units, 0);
    }

    /** The preview: IDs only rise to 100, a mix with readable names falls, an ID pattern in force keeps the score. */
    public function test_the_preview_scores_the_same_data_with_the_id_pattern(): void
    {
        $convention = Convention::defaults();
        $ids = self::names(['120212345678901234' => 40, '987654' => 25, '555001' => 10]);
        $now = Analyzer::analyze($ids, $convention)->score;
        $this->assertSame(['score' => 0.0, 'score_with_id_pattern' => 100.0],
            IdPatternPreview::scores($now, $ids, $convention, Convention::ID_PATTERN));

        $mixed = self::names(['120212345678901234' => 40, '987654' => 25, '555001' => 10, 'summer-sale' => 60, 'black-friday' => 30]);
        $now = Analyzer::analyze($mixed, $convention)->score;
        $preview = IdPatternPreview::scores($now, $mixed, $convention, Convention::ID_PATTERN);
        $this->assertSame(round($now * 100, 1), $preview['score']);
        $this->assertSame(54.5, $preview['score'], '90 of 165 visits clean');
        $this->assertSame(45.5, $preview['score_with_id_pattern'], 'the 75 ID visits clean, the 90 with letters outside the pattern');

        $this->assertSame(['score' => 54.5, 'score_with_id_pattern' => 54.5], IdPatternPreview::scores($now, $mixed, $convention, null), 'nothing to set');
        $this->assertSame(['score' => null, 'score_with_id_pattern' => null], IdPatternPreview::scores(null, self::names([]), $convention, null));
    }

    /** With a single period, the dry run tells the score before and after, so the dialog can show what the click does. */
    public function test_the_preview_compares_the_score_with_the_id_pattern(): void
    {
        $convention = new Convention(MediumList::defaults(), ['x' => true], Convention::SEPARATOR_HYPHEN, null, false, false, true);
        $id = $convention->withNamePattern(Convention::ID_PATTERN);
        $this->assertSame(Convention::ID_PATTERN, $id->namePattern);
        $this->assertTrue($id->hasIdPattern());
        $this->assertSame([$convention->mediums, $convention->accepted, $convention->separator, false, false, true],
            [$id->mediums, $id->accepted, $id->separator, $id->sourceAliases, $id->typoHints, $id->numericNames]);
        $this->assertNull($convention->namePattern, 'the original stays as it was');
    }

    /** Admin access and POST come before anything is stored; the request is refused with a message naming the pattern. */
    public function test_the_api_method_checks_first(): void
    {
        $method = new \ReflectionMethod(API::class, 'useIdPattern');
        $lines = file((string) $method->getFileName());
        $body = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

        $store = strpos($body, '->useIdPattern(');
        $this->assertIsInt($store);
        // each guard present (strpos false would pass a bare "less than") and before the write
        foreach (['Piwik::checkUserHasAdminAccess($idSite)', 'PluginFeedback::isAllowedMethod(', 'self::dryRun($dryRun)'] as $guard) {
            $at = strpos($body, $guard);
            $this->assertIsInt($at, $guard);
            $this->assertLessThan($store, $at, $guard);
        }
        $this->assertStringContainsString("'FeinwerkCampaignScore_ErrorOwnPattern'", $body);

        $doc = (string) $method->getDocComment();
        foreach (['@param int $idSite', '@param int|bool|string $dryRun', '@param string|false $period', '@param string|false $date',
            '@param string|false $segment', '@return', 'score_with_id_pattern', 'HTTP 400', '^[0-9]+$', 'Outside the pattern'] as $part) {
            $this->assertStringContainsString($part, $doc);
        }
    }

    public function test_the_question_shows_once_for_admins_with_number_findings(): void
    {
        $line = GetFindings::idPatternLine(3, true, null, 'index.php?x', self::translate());
        $this->assertSame(
            '<p class="fwcs-idpattern">[FeinwerkCampaignScore_IdPatternQuestion] '
            . '<button type="button" class="fwcs-idpattern-btn fwcs-row-btn">[FeinwerkCampaignScore_IdPatternButton]</button></p>',
            $line
        );
        // a pattern of the team's own in force: named, and the link to the form changes it (the API would refuse to
        // replace it; UI review 2026-12-01 F1)
        $this->assertSame(
            '<p class="fwcs-idpattern">[FeinwerkCampaignScore_PatternInForce:^summer &amp; &lt;x&gt;] '
            . '<a class="fwcs-idpattern__link" href="index.php?a=1&amp;b=2#/editsiteid=1">[FeinwerkCampaignScore_PatternChange]</a></p>',
            GetFindings::idPatternLine(3, true, '^summer & <x>', 'index.php?a=1&b=2#/editsiteid=1', self::translate())
        );
        // the period for the dry run, escaped: the segment is a raw request value
        $this->assertStringContainsString(
            '<button type="button" class="fwcs-idpattern-btn fwcs-row-btn" data-period="day" data-date="2026-11-30" data-segment="a&quot;b&lt;c">',
            GetFindings::idPatternLine(3, true, null, 'index.php?x', self::translate(), ['period' => 'day', 'date' => '2026-11-30', 'segment' => 'a"b<c'])
        );
        $this->assertSame('', GetFindings::idPatternLine(0, true, null, 'index.php?x', self::translate()), 'no number findings');
        $this->assertSame('', GetFindings::idPatternLine(3, false, null, 'index.php?x', self::translate()), 'view users');
        $this->assertSame('', GetFindings::idPatternLine(3, false, '^summer', 'index.php?x', self::translate()), 'view users, with a pattern');
    }

    public function test_the_rows_keep_only_the_hint_and_the_button(): void
    {
        $button = GetFindings::acceptButton('Mark as correct', 'Count as clean');
        $this->assertSame(
            '<span class="fwcs-hint fwcs-hint--before">[FeinwerkCampaignScore_HintNumeric]</span>' . $button,
            GetFindings::adminFix('numeric', 'name', $button, self::translate())
        );
    }

    public function test_the_dialog_texts_reach_the_browser(): void
    {
        $plugin = (new \ReflectionClass(FeinwerkCampaignScore::class))->newInstanceWithoutConstructor();
        $keys = [];
        $plugin->getClientSideTranslationKeys($keys);
        foreach (['IdPatternConfirm', 'IdPatternConfirmText', 'IdPatternConfirmScore', 'IdPatternConfirmDrop', 'IdPatternFailed'] as $key) {
            $this->assertContains('FeinwerkCampaignScore_' . $key, $keys);
        }
    }

    public function test_the_findings_table_shows_the_line_and_the_script_sends_it(): void
    {
        $method = new \ReflectionMethod(GetFindings::class, 'configureView');
        $lines = file((string) $method->getFileName());
        $body = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
        $this->assertStringContainsString('self::idPatternLine(', $body);
        // the real admin flag reaches the line (view users never see the button)
        $this->assertMatchesRegularExpression('/self::idPatternLine\(\s*\(int\) \$counts\[Finding::NUMERIC\],\s*\$canAccept,/', $body);

        $script = (string) file_get_contents(__DIR__ . '/../../javascripts/accept.js');
        $this->assertStringContainsString("closest('.fwcs-idpattern-btn')", $script);
        $this->assertStringContainsString("send('useIdPattern', [], 'IdPatternFailed')", $script);
    }
}
