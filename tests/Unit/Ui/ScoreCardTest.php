<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\tests\Unit\Ui;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\FeinwerkCampaignScore\Ui\ScoreCard;

/**
 * What the score card and the dashboard widget show. Pure: translation and number formatting are passed in.
 *
 * @group FeinwerkCampaignScore
 */
class ScoreCardTest extends TestCase
{
    private static function card(array $score, array $findings = [], bool $mcrActivated = true): array
    {
        return ScoreCard::variables(
            $score,
            $findings,
            $mcrActivated,
            static function (string $key, ...$args): string {
                return '[' . $key . ($args ? ':' . implode('|', $args) : '') . ']';
            },
            static function ($number): string {
                return 'n' . $number;
            },
            static function ($percent): string {
                return 'p' . $percent;
            }
        );
    }

    private static function score(array $columns = []): array
    {
        return $columns + [
            'score' => 81.3,
            'clean_visits' => 650,
            'checked_visits' => 800,
            'campaign_visits' => 850,
            'unchecked_visits' => 0,
            'with_source_medium' => 1,
            'findings' => 2,
        ];
    }

    public function test_showsTheRoundedScoreWithItsBasisAndTheCheckedFields(): void
    {
        $card = self::card(self::score());

        $this->assertTrue($card['hasData']);
        $this->assertSame('p81', $card['score'], 'rounded to a whole percent');
        $this->assertSame('ok', $card['level']);
        $this->assertSame('[FeinwerkCampaignScore_ScoreBasis:n650|n800]', $card['basis']);
        $this->assertSame('[FeinwerkCampaignScore_ScoreFieldsAll]', $card['fields']);
        $this->assertNull($card['unchecked']);
        $this->assertNull($card['hint']);
    }

    /** The card's next step (Peter, 2026-12-02, item 6): what the top findings bring, in the widget's unit. */
    public function test_nextStep_namesWhatTheTopFindingsBring(): void
    {
        $translate = static function (string $key, ...$args): string {
            return '[' . $key . ($args === [] ? '' : ':' . implode('|', $args)) . ']';
        };
        $number = static function ($n): string {
            return 'n' . $n;
        };
        $oneDecimal = static function ($n): string {
            return number_format((float) $n, 1);
        };
        $findings = [['score_gain' => 24.2], ['score_gain' => 15.2], ['score_gain' => 6.1], ['score_gain' => 3.0]];
        $this->assertSame('[FeinwerkCampaignScore_CardNextStep:n3|45.5]', ScoreCard::nextStep($findings, $translate, $number, $oneDecimal), 'the top three');
        $this->assertSame('[FeinwerkCampaignScore_CardNextStepOne:12.0]', ScoreCard::nextStep([['score_gain' => 12.0]], $translate, $number, $oneDecimal));
        $this->assertSame('[FeinwerkCampaignScore_CardNextStep:n2|5.0]', ScoreCard::nextStep([['score_gain' => 3.0], ['score_gain' => 2.0]], $translate, $number, $oneDecimal));
        $this->assertNull(ScoreCard::nextStep([], $translate, $number, $oneDecimal), 'no findings');
        $this->assertNull(ScoreCard::nextStep([['score_gain' => 0.01]], $translate, $number, $oneDecimal), 'too little to name');
    }

    /**
     * ScoreWidget hands nextStep() a translator with ScoreCard's signature (values one by one), wrapping Matomo's
     * Piwik::translate($key, array $args): Matomo's own as the callback threw a TypeError and broke the card on every
     * website with a next step (regression of the first build of item 6).
     */
    public function test_nextStep_getsATranslatorThatTakesItsValuesOneByOne(): void
    {
        // Matomo's Piwik::translate(): a string as $args is wrapped, a second value lands in $language, and vsprintf()
        // then lacks a value for the second placeholder
        $matomo = static function (string $key, $args = [], $language = null): string {
            if (!is_array($args)) {
                $args = [$args];
            }
            $texts = ['FeinwerkCampaignScore_CardNextStep' => 'top %1$s: +%2$s', 'FeinwerkCampaignScore_CardNextStepOne' => 'top: +%s'];
            return vsprintf($texts[$key] ?? $key, $args);
        };
        $wrapped = static function (string $key, ...$args) use ($matomo): string {
            return $matomo($key, $args);
        };
        $number = static function ($n): string {
            return (string) $n;
        };
        $oneDecimal = static function ($n): string {
            return number_format((float) $n, 1);
        };
        $two = [['score_gain' => 12.0], ['score_gain' => 3.5]];
        $this->assertSame('top 2: +15.5', ScoreCard::nextStep($two, $wrapped, $number, $oneDecimal));
        try {
            ScoreCard::nextStep($two, $matomo, $number, $oneDecimal);
            $this->fail('Matomo\'s translate directly must not be enough');
        } catch (\ValueError | \ArgumentCountError $e) {
            $this->addToAssertionCount(1);
        }
        $source = (string) file_get_contents(__DIR__ . '/../../../Ui/ScoreWidget.php');
        $this->assertStringContainsString("? ScoreCard::nextStep(\$findings, static function (string \$key, ...\$args): string {\n"
            . "                return Piwik::translate(\$key, \$args);", $source);
        $this->assertStringNotContainsString("ScoreCard::nextStep(\$findings, [Piwik::class, 'translate']", $source);
    }

    public function test_delta_toThePreviousPeriodInWholePoints(): void
    {
        $up = self::card(self::score(['score' => 81.3, 'previous_score' => 75.0]));
        $this->assertSame('[FeinwerkCampaignScore_DeltaChange:+6]', $up['delta']);
        $this->assertSame('up', $up['deltaDirection']);

        $down = self::card(self::score(['score' => 70.0, 'previous_score' => 73.4]));
        $this->assertSame('[FeinwerkCampaignScore_DeltaChange:-3]', $down['delta']);
        $this->assertSame('down', $down['deltaDirection']);

        $same = self::card(self::score(['score' => 80.2, 'previous_score' => 79.9]));
        $this->assertSame('[FeinwerkCampaignScore_DeltaSame]', $same['delta']);

        $this->assertNull(self::card(self::score())['delta'], 'no previous period');
    }

    public function test_sparkline_pointsOnAFixedScaleFrom0To100(): void
    {
        $this->assertSame(['line' => 'M0,28L60,14L120,0', 'gaps' => '', 'dots' => [['x' => '0', 'y' => '28'], ['x' => '60', 'y' => '14'], ['x' => '120', 'y' => '0']]],
            ScoreCard::sparkline([0.0, 50.0, 100.0]));
        $lineAndGaps = static function (?array $spark): ?array {
            return $spark === null ? null : ['line' => $spark['line'], 'gaps' => $spark['gaps']];
        };
        $this->assertSame(['line' => 'M60,14L120,0', 'gaps' => ''], $lineAndGaps(ScoreCard::sparkline([null, 50.0, 100.0])), 'a period without a score keeps its place');
        $this->assertSame(['line' => 'M0,0l0,0M80,14L120,28', 'gaps' => 'M0,0L80,14'], $lineAndGaps(ScoreCard::sparkline([100.0, null, 50.0, 0.0])), 'a gap bridged, a single score as a dot');
        $this->assertSame(['line' => 'M0,28L40,14M120,0l0,0', 'gaps' => 'M40,14L120,0'], $lineAndGaps(ScoreCard::sparkline([0.0, 50.0, null, 100.0])));
        $this->assertNull(ScoreCard::sparkline([null, 80.0, null]), 'one score is no line');
        $this->assertNull(ScoreCard::sparkline([80.0]));
        $this->assertNull(ScoreCard::sparkline([]));
    }

    public function test_lastScoredBefore_theLatestEarlierPeriodWithAScore(): void
    {
        $this->assertSame(2, ScoreCard::lastScoredBefore([80.0, null, 75.0, null, null]));
        $this->assertSame(0, ScoreCard::lastScoredBefore([80.0, null]));
        $this->assertNull(ScoreCard::lastScoredBefore([null, null, 90.0]), 'the selected period itself does not count');
        $this->assertNull(ScoreCard::lastScoredBefore([]));
    }

    public function test_longerPeriod_monthForDayAndWeek_yearForMonth(): void
    {
        $this->assertSame('month', ScoreCard::longerPeriod('day'));
        $this->assertSame('month', ScoreCard::longerPeriod('week'));
        $this->assertSame('year', ScoreCard::longerPeriod('month'));
        $this->assertNull(ScoreCard::longerPeriod('year'));
        $this->assertNull(ScoreCard::longerPeriod('range'));
    }

    public function test_verdict_names_the_level_in_words(): void
    {
        $this->assertSame('[FeinwerkCampaignScore_VerdictOk]', self::card(self::score())['verdict']);
        $this->assertSame('[FeinwerkCampaignScore_VerdictGood]', self::card(self::score(['score' => 95.0]))['verdict']);
        $this->assertSame('[FeinwerkCampaignScore_VerdictPoor]', self::card(self::score(['score' => 40.0]))['verdict']);
        $this->assertSame('', self::card(['campaign_visits' => 0])['verdict'], 'no score, no verdict');
    }

    public function test_the_missing_points_per_field_in_the_unit_of_the_points_column(): void
    {
        $findings = [
            ['field' => 'medium', 'score_gain' => 4.2], ['field' => 'name', 'score_gain' => 5.0],
            ['field' => 'medium', 'score_gain' => 1.5], ['field' => 'source', 'score_gain' => 1.5],
            ['field' => 'keyword', 'score_gain' => 0.0],
        ];
        $card = self::card(self::score(['score' => 87.8]), $findings);

        $this->assertSame('[FeinwerkCampaignScore_LostPointsTitle:n12]', $card['lostTitle']);
        $this->assertSame([
            ['field' => '[FeinwerkCampaignScore_FieldMedium]', 'points' => '5.7', 'width' => 100, 'findings' => '[FeinwerkCampaignScore_FindingsCountMany:n2]'],
            ['field' => '[FeinwerkCampaignScore_FieldName]', 'points' => '5.0', 'width' => 88, 'findings' => '[FeinwerkCampaignScore_FindingsCountOne]'],
            ['field' => '[FeinwerkCampaignScore_FieldSource]', 'points' => '1.5', 'width' => 26, 'findings' => '[FeinwerkCampaignScore_FindingsCountOne]'],
        ], $card['lostPoints']);
        $this->assertSame('[FeinwerkCampaignScore_LostPointsTitleFew]', self::card(self::score(['score' => 98.6]), $findings)['lostTitle'], 'not "the missing 1 points"');
        // only the campaign name is checked: the score says it all
        $this->assertSame([], self::card(self::score(['with_source_medium' => 0]), $findings)['lostPoints']);
    }

    public function test_the_widget_names_what_its_top_findings_are_worth(): void
    {
        $findings = [['field' => 'name', 'score_gain' => 2.6, 'type' => 'variants'], ['field' => 'medium', 'score_gain' => 1.8, 'type' => 'format'],
            ['field' => 'medium', 'score_gain' => 1.5, 'type' => 'format'], ['field' => 'name', 'score_gain' => 9.0, 'type' => 'format']];
        $card = self::card(self::score(), $findings);
        $this->assertSame(['+2.6', '+1.8', '+1.5'], array_column($card['problems'], 'points'));
        $this->assertSame('[FeinwerkCampaignScore_TopFindingsPoints:n3|5.9]', $card['topPoints']);
    }

    public function test_fixed_findings_are_named_once_there_are_any(): void
    {
        $this->assertSame('[FeinwerkCampaignScore_FixedMany:n3]', self::card(self::score(['fixed_findings' => 3]))['fixed']);
        $this->assertSame('[FeinwerkCampaignScore_FixedOne]', self::card(self::score(['fixed_findings' => 1]))['fixed']);
        $this->assertNull(self::card(self::score(['fixed_findings' => 0]))['fixed']);
        $this->assertNull(self::card(self::score())['fixed'], 'no previous period');
    }

    public function test_level_followsTheScore(): void
    {
        $this->assertSame('good', self::card(self::score(['score' => 90.0]))['level']);
        $this->assertSame('ok', self::card(self::score(['score' => 70.0]))['level']);
        $this->assertSame('poor', self::card(self::score(['score' => 69.9]))['level']);
    }

    public function test_namesTheVisitsThatCouldNotBeChecked(): void
    {
        $this->assertSame('[FeinwerkCampaignScore_ScoreUnchecked:n50]', self::card(self::score(['unchecked_visits' => 50]))['unchecked']);
    }

    public function test_withoutMarketingCampaignsReporting_onlyTheNameIsCheckedAndAHintSaysWhy(): void
    {
        $card = self::card(self::score(['with_source_medium' => 0]), [], false);

        $this->assertSame('[FeinwerkCampaignScore_ScoreFieldsName]', $card['fields']);
        $this->assertSame('[FeinwerkCampaignScore_HintSourceMedium]', $card['hint']);
    }

    public function test_noHintWhenMarketingCampaignsReportingIsActiveButHadNoDataInThePeriod(): void
    {
        $this->assertNull(self::card(self::score(['with_source_medium' => 0]), [], true)['hint']);
    }

    public function test_withoutCheckableVisits_saysSo(): void
    {
        $card = self::card(['clean_visits' => 0, 'checked_visits' => 0, 'campaign_visits' => 0, 'unchecked_visits' => 0, 'with_source_medium' => 1, 'findings' => 0]);

        $this->assertFalse($card['hasData']);
        $this->assertSame('[FeinwerkCampaignScore_ScoreNoData]', $card['noData']);
        $this->assertSame('[FeinwerkCampaignScore_ScoreNoDataHint]', $card['noDataHint']);
    }

    /** Regression (release review 2026-11-24): campaign visits none of which could be checked are no "no campaign visits". */
    public function test_withCampaignVisitsButNoneCheckable_saysWhyNotTheParameterAdvice(): void
    {
        $card = self::card(['clean_visits' => 0, 'checked_visits' => 0, 'campaign_visits' => 12, 'unchecked_visits' => 12, 'with_source_medium' => 1, 'findings' => 0]);

        $this->assertFalse($card['hasData']);
        $this->assertSame('[FeinwerkCampaignScore_ScoreNoneChecked]', $card['noData']);
        $this->assertSame('[FeinwerkCampaignScore_ScoreUnchecked:n12]', $card['noDataHint']);
    }

    public function test_problems_areTheGivenFindingsReadable(): void
    {
        $card = self::card(self::score(), [
            ['label' => 'Newsletter, newsletter', 'type' => 'variants', 'field' => 'name', 'nb_visits' => 50, 'values' => ['Newsletter' => 30, 'newsletter' => 20], 'suggestion' => 'newsletter'],
            ['label' => '', 'type' => 'incomplete', 'field' => 'medium', 'nb_visits' => 7, 'values' => []],
        ]);

        // with the suggestion where there is one (design D2 of the UI review 2026-11-24)
        $this->assertSame([
            ['points' => '', 'problem' => '[FeinwerkCampaignScore_TypeVariants]', 'field' => '[FeinwerkCampaignScore_FieldName]', 'value' => 'Newsletter (n30), newsletter (n20)', 'visits' => 'n50', 'suggestion' => 'newsletter', 'hint' => ''],
            ['points' => '', 'problem' => '[FeinwerkCampaignScore_TypeIncomplete]', 'field' => '[FeinwerkCampaignScore_FieldMedium]', 'value' => '[FeinwerkCampaignScore_EmptyValue]', 'visits' => 'n7', 'suggestion' => '',
                'hint' => '[FeinwerkCampaignScore_HintIncomplete]'],
        ], $card['problems']);
    }

    /** UI review 2026-11-29 W1: "Fixing these 1 brings up to ...". */
    public function test_oneTopFindingIsNamedInTheSingular(): void
    {
        $card = self::card(self::score(), [['field' => 'name', 'score_gain' => 2.6, 'type' => 'format']]);
        $this->assertSame('[FeinwerkCampaignScore_TopFindingsPointsOne:2.6]', $card['topPoints']);
    }

    /** Peter, 2026-12-01: "D1-D5 umsetzen" (D1): the widget says what to do where there is no suggestion. */
    public function test_theWidgetSaysWhatToDoWithoutASuggestion(): void
    {
        $findings = [
            ['field' => 'name', 'score_gain' => 17.9, 'type' => 'numeric', 'suggestion' => '', 'label' => '120212345678901234'],
            ['field' => 'medium', 'score_gain' => 8.0, 'type' => 'unusual_medium', 'suggestion' => '', 'label' => 'FB Ads'],
            ['field' => 'name', 'score_gain' => 3.6, 'type' => 'format', 'suggestion' => 'shoes-more-50', 'label' => 'Shoes & More'],
        ];
        $problems = self::card(self::score(), $findings)['problems'];
        $this->assertSame(
            ['[FeinwerkCampaignScore_HintNumeric]', '[FeinwerkCampaignScore_HintUnusualMedium]', ''],
            array_column($problems, 'hint')
        );
        $this->assertSame('shoes-more-50', $problems[2]['suggestion']);
    }

    public function test_tooFewPointsToNameANumber_namesNone(): void
    {
        $findings = [['field' => 'name', 'score_gain' => 0.02, 'type' => 'numeric']];
        $card = self::card(self::score(), $findings);
        $this->assertNull($card['topPoints'], 'not "up to +0.0 points"');
        $this->assertSame(['< 0.1'], array_column($card['problems'], 'points'));
    }
}
