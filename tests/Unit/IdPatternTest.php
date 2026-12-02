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
        // the header names the pattern in force and where it comes from (UI review 2026-12-01 D2)
        $this->assertStringContainsString('ConventionFactory::rulesForSite($idSite)', $body);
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
        $this->assertSame(['score' => 0.0, 'score_with_id_pattern' => 100.0, 'outside_pattern' => ['names' => 0, 'visits' => 0, 'campaign_visits' => 75, 'examples' => []], 'id_names' => 3],
            IdPatternPreview::scores(Analyzer::analyze($ids, $convention), $ids, $convention, Convention::ID_PATTERN));

        $mixed = self::names(['120212345678901234' => 40, '987654' => 25, '555001' => 10, 'summer-sale' => 60, 'black-friday' => 30]);
        $now = Analyzer::analyze($mixed, $convention);
        $preview = IdPatternPreview::scores($now, $mixed, $convention, Convention::ID_PATTERN);
        $this->assertSame(round($now->score * 100, 1), $preview['score']);
        $this->assertSame(54.5, $preview['score'], '90 of 165 visits clean');
        $this->assertSame(45.5, $preview['score_with_id_pattern'], 'the 75 ID visits clean, the 90 with letters outside the pattern');

        $this->assertSame(['score' => 54.5, 'score_with_id_pattern' => 54.5, 'outside_pattern' => null, 'id_names' => null],
            IdPatternPreview::scores($now, $mixed, $convention, null), 'nothing to set');
        $empty = self::names([]);
        $this->assertSame(['score' => null, 'score_with_id_pattern' => null, 'outside_pattern' => null, 'id_names' => null],
            IdPatternPreview::scores(Analyzer::analyze($empty, $convention), $empty, $convention, null));
    }

    /**
     * D1 of the UI review 2026-12-01 (Peter chose it): the warning names this website's own names that are clean now and
     * outside the pattern afterwards, most visited first, as Matomo stores them (the dialog decodes them).
     */
    public function test_the_preview_names_the_clean_names_that_would_turn_into_findings(): void
    {
        $convention = Convention::defaults();
        $data = self::names([
            '120212345678901234' => 40, 'summer-sale' => 60, 'black-friday' => 30, 'winter-sale' => 2, 'x-mas' => 1,
            // already findings today (another spelling of summer-sale; not clean): not named, they lower the score either way
            'Summer Sale' => 9, 'Shoes &amp; More &quot;50%&quot;' => 5,
        ]);
        $preview = IdPatternPreview::scores(Analyzer::analyze($data, $convention), $data, $convention, Convention::ID_PATTERN);
        $this->assertSame(4, $preview['outside_pattern']['names'], 'summer-sale, black-friday, winter-sale, x-mas; not the findings of today');
        $this->assertSame(60 + 30 + 2 + 1, $preview['outside_pattern']['visits']);
        $this->assertSame(147, $preview['outside_pattern']['campaign_visits'], 'the base: all checked campaign visits');
        $this->assertSame(1, $preview['id_names'], 'one name the ID pattern makes clean: the one ID');
        $this->assertSame([
            ['name' => 'summer-sale', 'visits' => 60],
            ['name' => 'black-friday', 'visits' => 30],
            ['name' => 'winter-sale', 'visits' => 2],
        ], $preview['outside_pattern']['examples'], 'the three most visited, as stored');
    }

    /** Equal visits by name as people read it; a typo hint does not lower the score, so its names count as clean now. */
    public function test_the_named_names_on_ties_and_typo_hints(): void
    {
        $convention = Convention::defaults();
        $data = self::names(['sale-10' => 5, 'b-sale' => 5, 'sale-9' => 5, 'a-sale' => 5, '555001' => 40]);
        $preview = IdPatternPreview::scores(Analyzer::analyze($data, $convention), $data, $convention, Convention::ID_PATTERN);
        $this->assertSame(['a-sale', 'b-sale', 'sale-9'], array_column($preview['outside_pattern']['examples'], 'name'));

        $data = self::names(['newsletter-promo' => 30, 'newsleter-promo' => 3, '555001' => 40]);
        $now = Analyzer::analyze($data, $convention);
        $this->assertContains('similar', array_map(static function ($finding): string {
            return $finding->type;
        }, $now->findings), 'a typo hint today');
        $preview = IdPatternPreview::scores($now, $data, $convention, Convention::ID_PATTERN);
        $this->assertSame(['newsletter-promo', 'newsleter-promo'], array_column($preview['outside_pattern']['examples'], 'name'));
    }

    /** Only campaign names count: a source that is a finding today does not hide the campaign name of the same spelling. */
    public function test_a_finding_of_another_field_does_not_hide_a_name(): void
    {
        $convention = Convention::defaults();
        $data = new CampaignData(15, true, [
            'name' => ['fb' => 10, '555001' => 5], 'keyword' => [], 'source' => ['fb' => 15], 'medium' => ['cpc' => 15],
        ], [], [
            ['name' => 'fb', 'source' => 'fb', 'medium' => 'cpc', 'visits' => 10],
            ['name' => '555001', 'source' => 'fb', 'medium' => 'cpc', 'visits' => 5],
        ], 0);
        $now = Analyzer::analyze($data, $convention);
        $this->assertContains('fb', array_merge(...array_map(static function ($finding): array {
            return $finding->field === 'source' ? $finding->valuesToFix() : [];
        }, $now->findings)), 'the source fb is a finding today (an alias of facebook)');
        $preview = IdPatternPreview::scores($now, $data, $convention, Convention::ID_PATTERN);
        $this->assertSame([['name' => 'fb', 'visits' => 10]], $preview['outside_pattern']['examples']);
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
            '@param string|false $segment', '@return', 'score_with_id_pattern', 'outside_pattern', 'id_names', 'HTTP 400', '^[0-9]+$', 'Outside the pattern'] as $part) {
            $this->assertStringContainsString($part, $doc);
        }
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
        foreach (['IdPatternConfirm', 'IdPatternConfirmText', 'IdPatternConfirmTextNamed', 'IdPatternConfirmScore', 'IdPatternConfirmDrop', 'IdPatternConfirmNames',
            'IdPatternConfirmNamesOne', 'IdPatternConfirmNamesGeneric', 'IdPatternFailed',
            // the dialogs' buttons say what they do (UI review 2026-12-01 D1)
            'IdPatternButton', 'AcceptRowAction', 'AddMediumAction'] as $key) {
            $this->assertContains('FeinwerkCampaignScore_' . $key, $keys);
        }
        $this->assertContains('General_Cancel', $keys);
        $this->assertNotContains('General_Yes', $keys, 'no dialog asks yes or no any more');
    }

    public function test_the_findings_table_shows_the_line_and_the_script_sends_it(): void
    {
        $method = new \ReflectionMethod(GetFindings::class, 'configureView');
        $lines = file((string) $method->getFileName());
        $body = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
        // never in embedded widgets, which link nowhere into Matomo
        $this->assertStringContainsString("if (\$canAccept && !FeedbackBar::isEmbedded(Piwik::getModule(), Common::getRequestVar('disableLink', 0, 'int')))", $body);
        // the real admin flag reaches the line (view users never see the button)
        $this->assertStringContainsString('$numbers = (int) ($counts[Finding::NUMERIC] ?? 0);', $body);
        // one decision for every line above the findings (Ui/IdPatternUi::headerKinds), with the real admin flag
        $this->assertStringContainsString("'canAccept' => \$canAccept,", $body);
        $this->assertStringContainsString("'numbers' => \$numbers,", $body);
        $this->assertStringContainsString("'accepted' => count(\$acceptedValues),", $body);
        // the names for "mark all", and the preview from this request's analysis, only where the question may show
        // "mark all" takes the names of digits only (IDs), not 2026-11 or 24/7
        $this->assertStringContainsString('$counts = self::typeCounts($idNames);', $body);
        $this->assertStringContainsString('$idNames = IdPatternUi::idNames($rows);', (string) file_get_contents(__DIR__ . '/../../Reports/GetFindings.php'));
        $this->assertStringContainsString('$scores = $rule !== false && $numbers > 0 && IdPatternUi::noPattern([\'name_pattern\' => $rule])', $body);
        $this->assertStringContainsString('AnalysisRegistry::key($idSite, $period, $date, $segment)', $body);
        // the room left in the values marked as correct reaches the line (no "mark all" that could only fail)
        $this->assertStringContainsString('$acceptRoom = MeasurableSettings::MAX_ACCEPTED - count($acceptedValues);', $body);
        $this->assertStringContainsString("'idNames' => \$idNames,", $body);
        $this->assertStringContainsString("'acceptRoom' => \$acceptRoom,", $body);

        $script = (string) file_get_contents(__DIR__ . '/../../javascripts/accept.js');
        $this->assertStringContainsString("closest('.fwcs-idpattern-btn')", $script);
        $this->assertStringContainsString("send('useIdPattern', [], 'IdPatternFailed')", $script);
    }
}
