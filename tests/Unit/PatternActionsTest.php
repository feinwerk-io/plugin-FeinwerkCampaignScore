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
use Piwik\Plugins\FeinwerkCampaignScore\Data\AnalysisRegistry;
use Piwik\Plugins\FeinwerkCampaignScore\Data\ConventionFactory;
use Piwik\Plugins\FeinwerkCampaignScore\Data\IdPatternState;
use Piwik\Plugins\FeinwerkCampaignScore\FeinwerkCampaignScore;
use Piwik\Plugins\FeinwerkCampaignScore\MeasurableSettings;

/**
 * The four proposals of the UI review of 2026-12-01 evening (Peter, 2026-12-01: "go den empfehlungen folgen"): the
 * previews reuse the analysis of the request; the way back from a website's own pattern in one click.
 *
 * @group FeinwerkCampaignScore
 */
class PatternActionsTest extends TestCase
{
    protected function tearDown(): void
    {
        AnalysisRegistry::clear();
    }

    private static function names(array $names): CampaignData
    {
        $units = [];
        foreach ($names as $name => $visits) {
            $units[] = ['name' => (string) $name, 'source' => null, 'medium' => null, 'visits' => $visits];
        }
        return new CampaignData(array_sum($names), false, ['name' => $names, 'keyword' => []], [], $units, 0);
    }

    private static function entry(array $names, ?Convention $convention = null): array
    {
        $convention = $convention ?? Convention::defaults();
        $data = self::names($names);
        return ['data' => $data, 'result' => Analyzer::analyze($data, $convention), 'convention' => $convention];
    }

    private static function body(string $class, string $method): string
    {
        $reflection = new \ReflectionMethod($class, $method);
        $lines = file((string) $reflection->getFileName());
        return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
    }

    /** One key for the API's cache and the readers: false, null and '' are the same segment. */
    public function test_the_key_is_the_one_the_api_uses(): void
    {
        $this->assertSame(AnalysisRegistry::key(3, 'week', '2026-11-17', false), AnalysisRegistry::key('3', 'week', '2026-11-17', ''));
        $this->assertSame(AnalysisRegistry::key(3, 'week', '2026-11-17', null), AnalysisRegistry::key(3, 'week', '2026-11-17', ''));
        $this->assertNotSame(AnalysisRegistry::key(3, 'week', '2026-11-17', ''), AnalysisRegistry::key(3, 'week', '2026-11-17', '', true));
        $this->assertNotSame(AnalysisRegistry::key(3, 'week', '2026-11-17', ''), AnalysisRegistry::key(3, 'week', '2026-11-17', 'referrerName==x'));

        $analyze = self::body(API::class, 'analyze');
        $this->assertStringContainsString('$key = AnalysisRegistry::key($idSite, $period, $date, $segment, $scoreOnly);', $analyze);
        $this->assertStringContainsString("AnalysisRegistry::put(\$key, ['data' => \$only['data'], 'result' => \$only['result'], 'convention' => \$convention]);", $analyze);
    }

    /** The preview reuses the analysis of the request: the fallback read runs only where there is none. */
    public function test_the_preview_reads_only_without_an_analysis(): void
    {
        $key = AnalysisRegistry::key(1, 'week', '2026-11-17', '');
        $reads = 0;
        $read = static function () use (&$reads): ?array {
            $reads++;
            return self::entry(['555001' => 10]);
        };
        AnalysisRegistry::put($key, self::entry(['120212345678901234' => 40, '987654' => 25]));
        $this->assertSame(100.0, IdPatternState::preview($key, $read)['score_with_id_pattern']);
        $this->assertSame(0, $reads, 'from the registry');

        AnalysisRegistry::clear();
        $this->assertSame(100.0, IdPatternState::preview($key, $read)['score_with_id_pattern']);
        $this->assertSame(1, $reads, 'read once without an analysis');

        $this->assertNull(IdPatternState::preview($key, static function (): ?array {
            return null;
        }), 'nothing to read: no preview');
    }

    /** Where a pattern of the team's own is in force there is no preview (the click never replaces it). */
    public function test_no_preview_under_a_pattern_of_the_teams_own(): void
    {
        $this->assertNull(IdPatternState::fromEntry(self::entry(['555001' => 10, 'summer-sale' => 5], Convention::defaults()->withNamePattern('^summer'))));
        $this->assertNotNull(IdPatternState::fromEntry(self::entry(['555001' => 10])));
    }

    /** Every reset of the API's cache clears the analyses kept for the previews too. */
    public function test_the_api_forgets_both_caches_together(): void
    {
        $source = (string) file_get_contents((string) (new \ReflectionClass(API::class))->getFileName());
        $this->assertSame(1, substr_count($source, '$this->analyses = [];'), 'only inside resetAnalyses()');
        $this->assertStringContainsString("        \$this->analyses = [];\n        AnalysisRegistry::clear();", $source);
        $this->assertGreaterThanOrEqual(6, substr_count($source, '$this->resetAnalyses();'));
    }

    /** Proposal 4: the score before and after removing the website's pattern, from the same data. */
    public function test_the_preview_of_removing_the_pattern(): void
    {
        $id = Convention::defaults()->withNamePattern(Convention::ID_PATTERN);
        $entry = self::entry(['120212345678901234' => 40, '987654' => 25, 'summer-sale' => 35], $id);
        // without the website's pattern and none for all websites: the numbers count as findings again
        $this->assertSame(['score' => 65.0, 'score_after' => 35.0], IdPatternPreview::compare($entry['result'], $entry['data'], Convention::defaults()));
        // the pattern for all websites then applies
        $this->assertSame(['score' => 65.0, 'score_after' => 35.0],
            IdPatternPreview::compare($entry['result'], $entry['data'], Convention::defaults()->withNamePattern('^summer')));
        $empty = self::entry([]);
        $this->assertSame(['score' => null, 'score_after' => null], IdPatternPreview::compare($empty['result'], $empty['data'], Convention::defaults()));
    }

    /** The dry run of the Remove dialog never removes anything. */
    public function test_only_a_real_call_removes(): void
    {
        $this->assertTrue(MeasurableSettings::savesRemoval(false));
        $this->assertFalse(MeasurableSettings::savesRemoval(true));
        $this->assertStringContainsString('if (self::savesRemoval($dryRun)) {', self::body(MeasurableSettings::class, 'removeOwnPattern'));
    }

    /**
     * The preview of Remove reads the website without its own pattern: the override wins over the stored value, and the
     * pattern for all websites then applies.
     */
    public function test_the_convention_without_the_websites_pattern(): void
    {
        $stored = ['mediums' => '', 'extraMediums' => '', 'accepted' => 'x', 'separator' => 'inherit', 'namePattern' => '^[0-9]+$'];
        $site = ConventionFactory::withOverride($stored, ['namePattern' => '']);
        $this->assertSame('', $site['namePattern']);
        $this->assertSame('x', $site['accepted'], 'the rest as stored');
        $this->assertSame('^summer', ConventionFactory::build(['namePattern' => '^summer'], $site)->namePattern, 'the pattern for all websites');
        $this->assertNull(ConventionFactory::build([], $site)->namePattern, 'or none');
        $this->assertSame('^[0-9]+$', ConventionFactory::build(['namePattern' => '^summer'], $stored)->namePattern, 'stored: the website\'s own');
        $this->assertStringContainsString("ConventionFactory::forSite(\$idSite, ['namePattern' => ''])", self::body(API::class, 'removeNamePattern'));
    }

    public function test_only_a_pattern_of_the_websites_own_can_be_removed(): void
    {
        $this->assertSame('^[0-9]+$', MeasurableSettings::removePlan(' ^[0-9]+$ '));
        $this->expectException(\DomainException::class);
        MeasurableSettings::removePlan('  ');
    }

    /** Admin access, POST and the dry run come before anything is removed; the error names idSite. */
    public function test_the_remove_method_checks_first(): void
    {
        $body = self::body(API::class, 'removeNamePattern');
        $write = strpos($body, '->removeOwnPattern($dryRun)');
        $this->assertIsInt($write);
        foreach (['Piwik::checkUserHasAdminAccess($idSite)', 'PluginFeedback::isAllowedMethod(', 'self::dryRun($dryRun)',
            'MeasurableSettings::removePlan('] as $guard) {
            $at = strpos($body, $guard);
            $this->assertIsInt($at, $guard);
            $this->assertLessThan($write, $at, $guard);
        }
        $this->assertStringContainsString("Piwik::translate('FeinwerkCampaignScore_ErrorNoOwnPattern', [\$idSite])", $body);
        // the convention afterwards: the website without its own pattern, so the one for all websites applies
        $this->assertStringContainsString("ConventionFactory::forSite(\$idSite, ['namePattern' => ''])", $body);

        $doc = (string) (new \ReflectionMethod(API::class, 'removeNamePattern'))->getDocComment();
        foreach (['@param int $idSite', '@param int|bool|string $dryRun', '@param string|false $period', '@param string|false $date',
            '@param string|false $segment', '@return', 'score_without_pattern', 'name_pattern', 'removed', 'HTTP 400'] as $part) {
            $this->assertStringContainsString($part, $doc);
        }
    }

    /**
     * D2 and D4 of the UI review 2026-12-01 22:28: marking values as correct and taking them back report the score of the
     * period before and after, from the text that would be saved, before anything is saved.
     */
    public function test_the_marking_methods_preview_from_the_saved_text(): void
    {
        $accept = self::body(API::class, 'acceptValues');
        $this->assertStringContainsString('$merged = MeasurableSettings::mergeAccepted((string) $settings->accepted->getValue(), $list);', $accept);
        $this->assertLessThan(strpos($accept, '$settings->accept($list, $dryRun)'), strpos($accept, '$this->valuesPreview($idSite, $merged, $period, $date, $segment)'));
        $remove = self::body(API::class, 'removeAcceptedValues');
        $this->assertStringContainsString('[$remaining] = MeasurableSettings::withoutAccepted((string) $settings->accepted->getValue(), $list);', $remove);
        $this->assertLessThan(strpos($remove, '$settings->removeAccepted($list, $dryRun)'), strpos($remove, '$this->valuesPreview($idSite, $remaining, $period, $date, $segment)'));
        $this->assertStringContainsString("ConventionFactory::forSite(\$idSite, ['accepted' => \$acceptedText])", self::body(API::class, 'valuesPreview'));
        foreach (['acceptValues', 'removeAcceptedValues'] as $method) {
            $doc = (string) (new \ReflectionMethod(API::class, $method))->getDocComment();
            foreach (['@param string|false $period', '@param string|false $date', '@param string|false $segment', 'score_after'] as $part) {
                $this->assertStringContainsString($part, $doc, $method . ' ' . $part);
            }
        }
        // a value with "&" counts as clean afterwards, as typed and as stored (the convention reads the merged text)
        $convention = ConventionFactory::build([], ['accepted' => MeasurableSettings::mergeAccepted('', ['Shoes &amp; More'])]);
        $this->assertTrue($convention->isAccepted('Shoes &amp; More'));
        $this->assertTrue($convention->isAccepted('Shoes & More'));
    }

    /** Without a period the dry run still answers in its documented shape: every preview key, as null. */
    public function test_the_id_pattern_answer_has_all_keys_without_a_period(): void
    {
        $this->assertStringContainsString("? ['score' => null, 'score_with_id_pattern' => null, 'outside_pattern' => null, 'id_names' => null]",
            self::body(API::class, 'idPatternPreview'));
        $this->assertStringContainsString("? ['score' => null, 'score_after' => null]", self::body(API::class, 'valuesPreview'));
    }

    public function test_the_new_dialogs_have_their_texts(): void
    {
        $plugin = (new \ReflectionClass(FeinwerkCampaignScore::class))->newInstanceWithoutConstructor();
        $keys = [];
        $plugin->getClientSideTranslationKeys($keys);
        foreach (['AcceptAllConfirm', 'AcceptAllConfirmText', 'AcceptAllConfirmButton', 'PatternRemoveConfirm', 'PatternRemoveConfirmText',
            'PatternRemoveConfirmTextAll', 'PatternRemoveButton', 'PatternRemoveFailed', 'AcceptAllConfirmList', 'AcceptedUndoConfirm', 'AcceptedUndoConfirmOne', 'AcceptedUndoConfirmTextOne', 'AcceptedUndo', 'AcceptedUndoListOne',
            'AcceptedUndoConfirmText', 'AcceptedUndoList', 'AcceptedUndoButton', 'AcceptedUndoFailed'] as $key) {
            $this->assertContains('FeinwerkCampaignScore_' . $key, $keys);
        }
        $script = (string) file_get_contents(__DIR__ . '/../../javascripts/accept.js');
        // the dry run of acceptValues before the confirmation: nobody confirms into the limit of 500
        $this->assertStringContainsString("post('acceptValues', values, dryRunOf(button))", $script);
        $this->assertStringContainsString("send('acceptValues', values, 'AcceptFailed')", $script);
        $this->assertStringContainsString("post('removeNamePattern', [], dryRunOf(button))", $script);
        $this->assertStringContainsString("send('removeNamePattern', [], 'PatternRemoveFailed')", $script);
    }
}
