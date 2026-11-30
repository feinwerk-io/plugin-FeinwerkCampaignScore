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
use Piwik\Plugins\FeinwerkCampaignScore\Check\Finding;

/**
 * What a fix is worth (score points per finding), where the score is lost (clean share per field) and what the team
 * fixed since the previous period.
 *
 * @group FeinwerkCampaignScore
 */
class AnalyzerValueTest extends TestCase
{
    private static function unit(?string $name, int $visits, ?string $source = null, ?string $medium = null): array
    {
        return ['name' => $name, 'source' => $source, 'medium' => $medium, 'visits' => $visits];
    }

    /** @return array<string, float> "type field" => score gain */
    private static function gains(array $findings): array
    {
        $gains = [];
        foreach ($findings as $finding) {
            $gains[$finding->type . ' ' . $finding->field] = round($finding->scoreGain, 6);
        }
        return $gains;
    }

    private static function namesOnly(array $names): CampaignData
    {
        $units = [];
        foreach ($names as $name => $visits) {
            $units[] = self::unit((string) $name, $visits);
        }
        return new CampaignData((int) array_sum($names), false, ['name' => $names, 'keyword' => []], [], $units, 0);
    }

    private static function withSourceMedium(): CampaignData
    {
        return new CampaignData(
            200,
            true,
            [
                'name' => ['spring-sale' => 200],
                'keyword' => [],
                'source' => ['google' => 100, 'newsletter' => 50],
                'medium' => ['cpc' => 100, 'Email' => 40],
            ],
            [],
            [
                self::unit('spring-sale', 100, 'google', 'cpc'),
                self::unit('spring-sale', 40, 'newsletter', 'Email'),
                self::unit('spring-sale', 10, 'newsletter', null),
            ],
            0
        );
    }

    public function test_score_gain_counts_the_visits_the_finding_makes_unclean(): void
    {
        $result = Analyzer::analyze(
            self::namesOnly(['spring-sale' => 60, 'Black Friday' => 20, 'newsletter' => 10, 'news_letter' => 5]),
            Convention::defaults()
        );

        // 95 checked visits: fixing "Black Friday" makes 20 clean, the variant news_letter 5 (newsletter is the suggestion)
        $this->assertEqualsWithDelta(['format name' => 2000 / 95, 'variants name' => 500 / 95], self::gains($result->findings), 0.00001);
    }

    public function test_a_visit_with_two_problems_counts_half_for_each_so_the_points_add_up(): void
    {
        $data = new CampaignData(
            100,
            true,
            ['name' => ['spring-sale' => 60, 'Black Friday' => 40], 'keyword' => [], 'source' => ['google' => 100], 'medium' => ['cpc' => 60, 'Email' => 40]],
            [],
            [self::unit('spring-sale', 60, 'google', 'cpc'), self::unit('Black Friday', 40, 'google', 'Email')],
            0
        );
        $result = Analyzer::analyze($data, Convention::defaults());

        // 40 visits with a wrong name and a wrong medium: 20 for each; together the 40 points the score misses
        $this->assertSame(['format name' => 20.0, 'format medium' => 20.0], self::gains($result->findings));
        $this->assertEqualsWithDelta(100 - $result->score * 100, array_sum(self::gains($result->findings)), 0.01);
    }

    public function test_score_gain_with_source_and_medium_needs_the_other_fields_clean(): void
    {
        $result = Analyzer::analyze(self::withSourceMedium(), Convention::defaults());

        $this->assertSame([
            // 10 visits of a unit with a clean name and source, and half of the 50 visits without source and medium
            // (no unit; until 6.4.0 nobody got their points, which said 25 for the 50 the score misses)
            'incomplete medium' => 17.5,
            'incomplete source' => 12.5,
            'format medium' => 20.0,
        ], self::gains($result->findings));
        $this->assertEqualsWithDelta(100 - $result->score * 100, array_sum(self::gains($result->findings)), 0.000001);
    }

    public function test_visits_without_source_and_medium_count_for_an_unclean_name_too(): void
    {
        $data = new CampaignData(
            100,
            true,
            ['name' => ['spring-sale' => 70, 'Black Friday' => 30], 'keyword' => [], 'source' => ['google' => 40], 'medium' => ['cpc' => 40]],
            [],
            [self::unit('spring-sale', 40, 'google', 'cpc')],
            0
        );
        $gains = self::gains(Analyzer::analyze($data, Convention::defaults())->findings);

        // 30 visits of spring-sale without source and medium: 15 each; 30 of "Black Friday": 10 for each of the three
        $this->assertEqualsWithDelta(25.0, $gains['incomplete source'], 0.000001);
        $this->assertEqualsWithDelta(25.0, $gains['incomplete medium'], 0.000001);
        $this->assertEqualsWithDelta(10.0, $gains['format name'], 0.000001);
    }

    public function test_names_in_the_others_row_never_take_more_than_the_visits_without_source_and_medium(): void
    {
        // 20 visits without source and medium; 30 visits of "old-sale" are in an "Others" row (combination unknown)
        $data = new CampaignData(
            100,
            true,
            ['name' => ['spring-sale' => 60, 'old-sale' => 30], 'keyword' => [], 'source' => ['google' => 80], 'medium' => ['cpc' => 80]],
            ['name' => 10],
            [self::unit('spring-sale', 50, 'google', 'cpc')],
            30
        );
        $result = Analyzer::analyze($data, Convention::defaults());

        $this->assertSame(70, $result->checkedVisits);
        $this->assertEqualsWithDelta(100 - $result->score * 100, array_sum(self::gains($result->findings)), 0.000001);
    }

    /** Code review of 2026-11-29: rounded to one decimal each, 1000 IDs with 4 visits had 0 points for 40 missing. */
    public function test_many_small_findings_keep_their_points(): void
    {
        $names = ['clean' => 6000];
        for ($i = 0; $i < 1000; $i++) {
            $names['9' . str_pad((string) ($i * 7919 % 1000000), 9, '0', STR_PAD_LEFT)] = 4;
        }
        $result = Analyzer::analyze(self::namesOnly($names), Convention::defaults());
        $points = array_sum(array_map(static function (Finding $finding): float {
            return $finding->scoreGain;
        }, $result->findings));

        $this->assertEqualsWithDelta(40.0, $points, 0.000001);
    }

    public function test_findings_that_do_not_lower_the_score_gain_nothing(): void
    {
        $data = new CampaignData(
            30,
            false,
            ['name' => ['summer-sale' => 30], 'keyword' => ['Shoes' => 20, 'shoes' => 10]],
            [],
            [self::unit('summer-sale', 30)],
            0
        );
        $result = Analyzer::analyze($data, Convention::defaults());

        $this->assertSame(Finding::VARIANTS, $result->findings[0]->type);
        $this->assertSame('keyword', $result->findings[0]->field);
        $this->assertSame(0.0, $result->findings[0]->scoreGain);
    }

    public function test_field_shares_show_where_the_score_is_lost(): void
    {
        $result = Analyzer::analyze(self::withSourceMedium(), Convention::defaults());

        // missing values count as not clean; the score (0.5) is lost in the medium and partly in the source
        $this->assertSame(['name' => 1.0, 'source' => 0.75, 'medium' => 0.5], $result->fieldShares);

        $names = Analyzer::analyze(self::namesOnly(['spring-sale' => 60, 'Black Friday' => 20]), Convention::defaults());
        $this->assertSame(['name' => 0.75], $names->fieldShares, 'without source and medium only the name');
        $this->assertSame(['name' => null], Analyzer::analyze(self::namesOnly([]), Convention::defaults())->fieldShares);
    }

    public function test_fixed_findings_need_the_clean_spelling_in_use_now(): void
    {
        $convention = Convention::defaults();
        $previous = Analyzer::analyze(
            self::namesOnly(['newsletter' => 10, 'news_letter' => 5, 'Black Friday' => 20, 'summer-sale' => 30]),
            $convention
        );
        // news_letter is gone and newsletter is used: fixed; "Black Friday" is gone, but its campaign did not run:
        // not fixed; summer-sale was clean before
        $now = Analyzer::analyze(self::namesOnly(['newsletter' => 12, 'summer-sale' => 30]), $convention, $previous);
        $this->assertSame(1, $now->fixedFindings);

        $this->assertNull(Analyzer::analyze(self::namesOnly(['newsletter' => 12]), $convention)->fixedFindings, 'no previous period');
        $this->assertSame(0, Analyzer::analyze(self::namesOnly(['news_letter' => 3, 'newsletter' => 9]), $convention, $previous)->fixedFindings);
    }

    public function test_a_filled_missing_value_counts_as_fixed(): void
    {
        $convention = Convention::defaults();
        $previous = Analyzer::analyze(self::withSourceMedium(), $convention);
        $complete = new CampaignData(
            100,
            true,
            ['name' => ['spring-sale' => 100], 'keyword' => [], 'source' => ['google' => 100], 'medium' => ['cpc' => 100]],
            [],
            [self::unit('spring-sale', 100, 'google', 'cpc')],
            0
        );

        // both missing values are filled now; "Email" is gone and its clean spelling "email" is not in use: not fixed
        $this->assertSame(2, Analyzer::analyze($complete, $convention, $previous)->fixedFindings);
    }

    /** Code review 2026-11-29: "newsletter" is a source and a medium, so its field was unknown and half its points were lost. */
    public function test_a_value_missing_in_one_field_only_costs_that_field(): void
    {
        $data = new CampaignData(
            100,
            true,
            ['name' => ['spring-sale' => 100], 'keyword' => [], 'source' => ['newsletter' => 50, 'google' => 50], 'medium' => ['email' => 50]],
            [],
            [self::unit('spring-sale', 50, 'google', 'email'), self::unit('spring-sale', 50, null, null)],
            0
        );
        $gains = self::gains(Analyzer::analyze($data, Convention::defaults())->findings);

        $this->assertSame(['incomplete medium' => 50.0], $gains, 'no visit lacks the source');
    }

    /** Code review 2026-11-29: campaign visits of which none could be checked are nothing to compare with. */
    public function test_a_previous_period_that_could_not_be_checked_is_no_comparison(): void
    {
        $convention = Convention::defaults();
        $unchecked = new CampaignData(50, false, ['name' => [], 'keyword' => []], ['name' => 50], [], 50);
        $result = Analyzer::analyze(self::namesOnly(['Black Friday' => 30, 'x' => 70]), $convention, Analyzer::analyze($unchecked, $convention));

        $this->assertNull($result->previousScore);
        $this->assertNull($result->fixedFindings);
        $this->assertFalse($result->findings[0]->isNew);
    }

    public function test_an_unknown_name_is_not_called_a_missing_one(): void
    {
        // 10 visits without source and medium whose name is in an "Others" row, and 20 that really have no name
        $data = new CampaignData(
            100,
            true,
            ['name' => ['spring-sale' => 70], 'keyword' => [], 'source' => ['google' => 90], 'medium' => ['cpc' => 90]],
            ['name' => 10],
            [self::unit('spring-sale', 70, 'google', 'cpc'), self::unit(null, 20, 'google', 'cpc')],
            0
        );
        $gains = self::gains(Analyzer::analyze($data, Convention::defaults())->findings);

        $this->assertEqualsWithDelta(['incomplete name' => 20.0, 'incomplete source' => 5.0, 'incomplete medium' => 5.0], $gains, 0.000001);
    }
}
