<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\tests\Unit\Check;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Analyzer;
use Piwik\Plugins\FeinwerkCampaignScore\Check\CampaignData;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Convention;
use Piwik\Plugins\FeinwerkCampaignScore\Check\FieldChecker;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Finding;
use Piwik\Plugins\FeinwerkCampaignScore\Check\MediumList;
use Piwik\Plugins\FeinwerkCampaignScore\Check\ValueRules;
use Piwik\Plugins\FeinwerkCampaignScore\Data\ConventionFactory;

/**
 * Campaign names of digits only are findings and lower the score (Peter, 2026-11-26: "auch scoring vergeben, wenn
 * kampagnen namen nur numerisch sind"); a setting for all websites switches it off.
 *
 * @group FeinwerkCampaignScore
 */
class NumericNamesTest extends TestCase
{
    public function test_digits_only_means_no_letter_in_any_script(): void
    {
        foreach (['12345', '2026', '2026-11', '123_456', '12.34', ' 99 '] as $value) {
            $this->assertTrue(ValueRules::isNumericOnly($value), $value);
        }
        foreach (['summer-2026', '2026-sale', 'q4', 'ä1', '', '-_.', 'черный-1'] as $value) {
            $this->assertFalse(ValueRules::isNumericOnly($value), $value);
        }
    }

    public function test_a_numeric_campaign_name_is_a_finding_without_suggestion(): void
    {
        $findings = FieldChecker::check('name', ['12345' => 40, 'summer-sale' => 60, '2026 11' => 5]);

        $types = [];
        foreach ($findings as $finding) {
            $types[(string) array_key_first($finding->values)] = [$finding->type, $finding->suggestion];
        }
        $this->assertSame([Finding::NUMERIC, null], $types['12345']);
        // digits only comes before the format: "2026-11" would not be a readable name either
        $this->assertSame([Finding::NUMERIC, null], $types['2026 11']);
        $this->assertArrayNotHasKey('summer-sale', $types);
    }

    public function test_only_the_campaign_name_is_checked_for_numbers(): void
    {
        foreach (['source', 'medium', 'keyword', 'content', 'group', 'placement'] as $field) {
            $types = array_map(static function (Finding $finding): string {
                return $finding->type;
            }, FieldChecker::check($field, ['12345' => 10], new Convention(MediumList::fromText('12345'))));
            $this->assertNotContains(Finding::NUMERIC, $types, $field);
        }
    }

    public function test_numeric_names_lower_the_score_and_cost_points(): void
    {
        $data = new CampaignData(
            100,
            false,
            ['name' => ['summer-sale' => 60, '987654321' => 40], 'keyword' => []],
            [],
            [['name' => 'summer-sale', 'source' => null, 'medium' => null, 'visits' => 60], ['name' => '987654321', 'source' => null, 'medium' => null, 'visits' => 40]],
            0
        );

        $result = Analyzer::analyze($data, Convention::defaults());
        $this->assertEqualsWithDelta(0.6, $result->score, 0.0001);
        $this->assertSame(Finding::NUMERIC, $result->findings[0]->type);
        $this->assertEqualsWithDelta(40.0, $result->findings[0]->scoreGain, 0.000001);

        $off = ConventionFactory::build(['numericNames' => '0'], []);
        $this->assertFalse($off->numericNames);
        $this->assertSame(1.0, Analyzer::analyze($data, $off)->score, 'switched off: digits are clean again');

        $accepted = new Convention(MediumList::defaults(), ['987654321' => true]);
        $this->assertSame(1.0, Analyzer::analyze($data, $accepted)->score, 'a value marked as correct is clean');
    }

    public function test_get_rules_reports_the_setting(): void
    {
        $this->assertTrue(ConventionFactory::rulesFrom([], [])['numeric_names']);
        $this->assertFalse(ConventionFactory::rulesFrom(['numericNames' => false], [])['numeric_names']);
    }

    /** @return list<string> "type value value" per finding */
    private static function types(array $values, Convention $convention): array
    {
        return array_map(static function (Finding $finding): string {
            return $finding->type . ' ' . implode(' ', array_keys($finding->values));
        }, FieldChecker::check('name', $values, $convention));
    }

    private static function pattern(string $pattern): Convention
    {
        return new Convention(MediumList::defaults(), [], 'any', $pattern);
    }

    /**
     * Peter, 2026-11-29: "1. ja" (a name that matches the pattern for campaign names is not "Number only"), then, after
     * the review showed that a pattern such as ^[a-z0-9_-]+$ would switch the check off, "Nur ID-Muster (Empfohlen)": only
     * a pattern that allows no readable names (an ID pattern) decides about numbers. A number that matches it is
     * intended, one that does not is outside the pattern.
     */
    public function test_an_id_pattern_decides_about_numbers(): void
    {
        $ids = self::pattern('^[0-9]{6}$');
        $this->assertTrue($ids->hasIdPattern());
        $this->assertSame([], FieldChecker::check('name', ['202610' => 50, '202611' => 50], $ids));
        $this->assertTrue(FieldChecker::isCleanValue('name', '202611', $ids));

        $data = new CampaignData(100, false, ['name' => ['202610' => 50, '202611' => 50], 'keyword' => []], [], [
            ['name' => '202610', 'source' => null, 'medium' => null, 'visits' => 50],
            ['name' => '202611', 'source' => null, 'medium' => null, 'visits' => 50],
        ], 0);
        $this->assertSame(1.0, Analyzer::analyze($data, $ids)->score, 'was 0 with 6.4.0');

        // outside the ID pattern: the pattern is the problem, not the missing letters (the advice "a readable name" would
        // break the pattern too)
        $this->assertSame(['pattern 12345'], self::types(['12345' => 5], $ids));
        $this->assertSame(['pattern 123-45'], self::types(['123-45' => 5], self::pattern('^[0-9]+$')));
        // the pattern of the general settings counts as well (the website inherits it)
        $general = ConventionFactory::build(['namePattern' => '^[0-9]{4}-[0-9]{2}$'], []);
        $this->assertSame([], self::types(['2026-11' => 5], $general));
        // a spelling with another form is a format finding with a suggestion that follows the pattern
        $this->assertSame([[Finding::FORMAT, '2026-11']], array_map(static function (Finding $finding): array {
            return [$finding->type, $finding->suggestion];
        }, FieldChecker::check('name', ['2026 11' => 5], $general)));
    }

    /** A pattern that also allows readable names says nothing about numbers: "Number only" as in 6.4.0. */
    public function test_a_pattern_that_allows_readable_names_leaves_numbers_as_they_were(): void
    {
        foreach (['^[a-z0-9_-]+$', '-', '.', '^[0-9]{4}-', 'sale', '^[A-Z]', '^summer'] as $pattern) {
            $convention = self::pattern($pattern);
            $this->assertFalse($convention->hasIdPattern(), $pattern);
            $this->assertSame('numeric', explode(' ', self::types(['2026-11' => 5], $convention)[0])[0], $pattern);
        }
        // without a pattern, and with an invalid one
        $this->assertSame(['numeric 202611'], self::types(['202611' => 5], Convention::defaults()));
        $this->assertSame(['numeric 2026-11'], self::types(['2026-11' => 5], self::pattern('([0-9')));
        $this->assertFalse(Convention::defaults()->hasIdPattern());
        // switched off: an ID pattern still applies as a pattern
        $off = new Convention(MediumList::defaults(), [], 'any', '^[0-9]+$', true, true, false);
        $this->assertSame(['pattern 123-45'], self::types(['123-45' => 5], $off));
        $this->assertSame([], self::types(['12345' => 5], $off));
    }
}
