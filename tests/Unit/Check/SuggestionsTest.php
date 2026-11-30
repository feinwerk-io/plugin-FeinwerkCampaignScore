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

/**
 * A suggestion is never itself a finding: whoever follows it is done. Code review of 2026-11-29: 6.3.0 and 6.4.0
 * suggested spellings outside the name pattern, unusual mediums and numbers, showed too few points for such groups and
 * counted them as fixed while they came back as a new finding.
 *
 * @group FeinwerkCampaignScore
 */
class SuggestionsTest extends TestCase
{
    /** @param array<string|int, int> $names */
    private static function names(array $names): CampaignData
    {
        $units = [];
        foreach ($names as $name => $visits) {
            $units[] = ['name' => (string) $name, 'source' => null, 'medium' => null, 'visits' => $visits];
        }
        return new CampaignData((int) array_sum($names), false, ['name' => $names, 'keyword' => []], [], $units, 0);
    }

    private static function pattern(string $pattern, string $separator = Convention::SEPARATOR_ANY): Convention
    {
        return new Convention(MediumList::defaults(), [], $separator, $pattern);
    }

    /** @return array<string, array{0: string, 1: array<string|int, int>, 2: Convention}> */
    public static function values(): array
    {
        $default = Convention::defaults();
        return [
            'spellings of a number' => ['name', ['2026-11' => 30, '202611' => 10, 'summer-sale' => 60], $default],
            'a name of which only a number is left' => ['name', ['черный-1' => 4, 'лето 2026' => 3, '50%' => 2], $default],
            'spellings outside the pattern' => ['name', ['abc-x' => 30, 'abcx' => 10, 'summer-sale' => 60], self::pattern('^summer')],
            'not clean and outside the pattern' => ['name', ['Black Friday' => 30, 'summer-sale' => 60], self::pattern('^summer')],
            'the clean form leaves the pattern' => ['name', ['Summer Sale' => 30, 'Summer_Sale' => 9, 'Big Sale' => 4], self::pattern('^[A-Z]')],
            'the separator fix leaves the pattern' => ['name', ['summer_sale' => 30], self::pattern('_', Convention::SEPARATOR_HYPHEN)],
            'only one spelling leads into the pattern' => ['name', ['Sale X' => 30, 'Sale_X' => 10], self::pattern('^sale_')],
            'spellings of an unusual medium' => ['medium', ['FB Ads' => 30, 'fb-ads' => 10, 'cpc' => 60], $default],
            'usual medium' => ['medium', ['Email' => 30, 'e-mail' => 10, 'CPC' => 5], $default],
            'sources' => ['source', ['fb' => 30, 'Google Ads' => 10, 'News Letter' => 5, 'news_letter' => 9], $default],
            'typo of a number' => ['name', ['120212345678901234' => 500, 'fb-120212345678901234' => 20], $default],
            'typo of a name outside the pattern' => ['name', ['newsletter-may' => 500, 'newslettr-may-x' => 2], self::pattern('-x$')],
            'typo' => ['name', ['newsletter-may' => 500, 'newslettr-may' => 2], $default],
        ];
    }

    /**
     * @dataProvider values
     * @param array<string|int, int> $values
     */
    public function test_a_suggestion_is_clean_and_whoever_follows_it_has_no_finding_there(string $field, array $values, Convention $convention): void
    {
        $fixed = $values;
        $suggestions = [];
        foreach (FieldChecker::check($field, $values, $convention) as $finding) {
            if ($finding->suggestion === null) {
                continue;
            }
            $suggestions[] = $finding->suggestion;
            $this->assertTrue(FieldChecker::isCleanValue($field, $finding->suggestion, $convention), $finding->suggestion);
            foreach ($finding->valuesToFix() as $value) {
                $visits = $fixed[$value] ?? 0;
                unset($fixed[$value]);
                $fixed[$finding->suggestion] = ($fixed[$finding->suggestion] ?? 0) + $visits;
            }
        }
        $left = [];
        foreach (FieldChecker::check($field, $fixed, $convention) as $finding) {
            $left = array_merge($left, array_map('strval', array_keys($finding->values)));
        }
        $this->assertSame([], array_values(array_intersect($suggestions, $left)));
        // which of the cases have a suggestion at all: without this the test could compare [] with [] everywhere
        $this->assertSame(!in_array($this->dataName(), ['spellings of a number', 'a name of which only a number is left',
            'spellings outside the pattern', 'not clean and outside the pattern', 'the clean form leaves the pattern',
            'the separator fix leaves the pattern', 'spellings of an unusual medium', 'typo of a number',
            'typo of a name outside the pattern'], true), $suggestions !== []);
    }

    /** @return array<string, array{0: array<string|int, int>, 1: Convention}> */
    public static function nameValues(): array
    {
        $cases = [];
        foreach (self::values() as $case => [$field, $values, $convention]) {
            if ($field === 'name') {
                $cases[$case] = [$values, $convention];
            }
        }
        return $cases;
    }

    /**
     * @dataProvider nameValues
     * @param array<string|int, int> $values
     */
    public function test_the_points_of_the_names_add_up_to_what_the_score_misses(array $values, Convention $convention): void
    {
        $result = Analyzer::analyze(self::names($values), $convention);
        $points = array_sum(array_map(static function (Finding $finding): float {
            return $finding->scoreGain;
        }, $result->findings));

        $this->assertEqualsWithDelta(100 - $result->score * 100, $points, 0.000001);
    }

    public function test_spellings_of_a_number_are_one_number_only_finding(): void
    {
        $findings = FieldChecker::check('name', ['2026-11' => 30, '202611' => 10, 'summer-sale' => 60]);

        $this->assertCount(1, $findings);
        $this->assertSame(Finding::NUMERIC, $findings[0]->type);
        $this->assertSame(['2026-11' => 30, 202611 => 10], $findings[0]->values);
        $this->assertSame(40, $findings[0]->visits);
        $this->assertNull($findings[0]->suggestion);
        $this->assertSame(['2026-11', '202611'], $findings[0]->valuesToFix());
    }

    public function test_spellings_whose_value_is_the_problem_are_one_finding_of_that_kind(): void
    {
        $outside = FieldChecker::check('name', ['abc-x' => 30, 'abcx' => 10, 'summer-sale' => 60], self::pattern('^summer'));
        $this->assertSame([Finding::PATTERN, null], [$outside[0]->type, $outside[0]->suggestion]);
        $this->assertCount(1, $outside);

        $unusual = FieldChecker::check('medium', ['FB Ads' => 30, 'fb-ads' => 10, 'cpc' => 60]);
        $this->assertSame([Finding::UNUSUAL_MEDIUM, null], [$unusual[0]->type, $unusual[0]->suggestion]);
        $this->assertCount(1, $unusual);

        // a spelling that follows the pattern: the spellings are the problem again
        $spelling = FieldChecker::check('name', ['Sale X' => 30, 'Sale_X' => 10], self::pattern('^sale_'));
        $this->assertSame([Finding::VARIANTS, 'sale_x'], [$spelling[0]->type, $spelling[0]->suggestion]);
    }

    public function test_a_value_that_is_not_clean_and_outside_the_pattern_is_outside_the_pattern(): void
    {
        $findings = FieldChecker::check('name', ['Black Friday' => 5], self::pattern('^[0-9]{4}-'));
        $this->assertSame([Finding::PATTERN, null], [$findings[0]->type, $findings[0]->suggestion]);

        // the value follows the pattern, only its clean form would not: not clean, without a suggestion
        $findings = FieldChecker::check('name', ['Summer Sale' => 5], self::pattern('^[A-Z]'));
        $this->assertSame([Finding::FORMAT, null], [$findings[0]->type, $findings[0]->suggestion]);
    }

    public function test_another_spelling_of_the_same_problem_is_neither_new_nor_fixed(): void
    {
        $cases = [
            [['2026-11' => 30, '202611' => 10], ['2026-11' => 40], Convention::defaults()],
            [['abc-x' => 30, 'abcx' => 10], ['abcx' => 40], self::pattern('^summer')],
        ];
        foreach ($cases as [$before, $now, $convention]) {
            $previous = Analyzer::analyze(self::names($before), $convention);
            $result = Analyzer::analyze(self::names($now), $convention, $previous);

            $this->assertCount(1, $result->findings);
            $this->assertFalse($result->findings[0]->isNew);
            $this->assertSame(0, $result->fixedFindings);
        }
    }

    public function test_a_typo_hint_needs_a_clean_value_to_point_to(): void
    {
        $findings = FieldChecker::check('name', ['120212345678901234' => 500, 'fb-120212345678901234' => 20]);

        $this->assertSame([Finding::NUMERIC], array_map(static function (Finding $finding): string {
            return $finding->type;
        }, $findings));
    }

    /**
     * Code review 2026-11-29 (found before release): the clean form of "DE_Brand Search" mixed "_" and "-", counted as a
     * separator finding and was dropped; nothing checked that a suggestion exists at all.
     */
    public function test_ordinary_values_keep_a_suggestion(): void
    {
        $expected = [
            'DE_Brand Search' => 'de-brand-search', 'Sommer Sale_2026' => 'sommer-sale-2026', 'Winter-Sale_2026' => 'winter-sale-2026',
            'Q4_Black Friday' => 'q4-black-friday', 'fb_Retargeting - DE' => 'fb-retargeting-de', 'BLACK-FRIDAY_DE' => 'black-friday-de',
            'Search | Brand_DE' => 'search-brand-de', 'a_b_C d' => 'a_b_c_d', 'Black Friday' => 'black-friday',
        ];
        foreach ($expected as $value => $suggestion) {
            $findings = FieldChecker::check('name', [$value => 10]);
            $this->assertSame([Finding::FORMAT, $suggestion], [$findings[0]->type, $findings[0]->suggestion], $value);
        }
        $variants = FieldChecker::check('name', ['Winter Sale_2026' => 10, 'winter sale_2026' => 5]);
        $this->assertSame([Finding::VARIANTS, 'winter-sale-2026'], [$variants[0]->type, $variants[0]->suggestion]);
        $source = FieldChecker::check('source', ['Facebook Ads_Retargeting' => 10]);
        $this->assertSame('facebook-ads-retargeting', $source[0]->suggestion);
    }

    /** Found on 2026-11-29: "Soldes d'été" was suggested as "soldes-d-t" since the first version. */
    public function test_a_suggestion_keeps_the_letters_of_the_value(): void
    {
        $expected = [
            'Soldes d&#039;été' => 'soldes-d-ete', 'Promoción Año Nuevo' => 'promocion-ano-nuevo', 'Città' => 'citta', 'Große Aktion' => 'grosse-aktion',
            'Ærlig Łódź' => 'aerlig-lodz', 'FRÜHLING' => 'fruehling', 'U.S.A. Sale!.' => 'u.s.a.-sale',
            // other scripts: the clean form would only be a rest of the value
            'лето sale' => null, 'καλοκαίρι 2026' => null, '夏季 sale' => null, 'ete лето' => null,
            // signs and emoji are no letters
            'Sale ★ 2026' => 'sale-2026', 'Sale 🎉' => 'sale',
        ];
        foreach ($expected as $value => $suggestion) {
            $findings = FieldChecker::check('name', [$value => 10]);
            $this->assertSame([Finding::FORMAT, $suggestion], [$findings[0]->type, $findings[0]->suggestion], $value);
        }
    }

    public function test_of_two_suggestions_that_spell_the_same_the_more_visited_counts(): void
    {
        $this->assertSame(
            ['format email emailnews!' => 'email-emailnews', 'format email+email news' => 'email-emailnews'],
            self::suggestions('name', ['email emailnews!' => 50, 'email+email news' => 20])
        );
    }

    /**
     * Keywords and contents hold free text: signs carry meaning there ("C++" is not "C", "[exact]" not the broad term), so
     * a suggestion is a spelling that is in use, and other keywords never change it (code review 2026-11-29).
     */
    public function test_free_text_suggests_a_spelling_of_its_own(): void
    {
        foreach (['keyword', 'content'] as $field) {
            $expected = [
                [['C++ Kurs' => 30, 'c++ kurs' => 10, 'C Kurs' => 100], ['variants C++ Kurs c++ kurs' => 'C++ Kurs']],
                [['[schuhe rot]' => 30, '[Schuhe Rot]' => 10, 'Schuhe ROT' => 100], ['variants [schuhe rot] [Schuhe Rot]' => '[schuhe rot]']],
                [['Blue Shoes' => 5, 'blue shoes' => 4], ['variants Blue Shoes blue shoes' => 'Blue Shoes']],
                [['A-B_C' => 5, 'a-b_c' => 4], ['variants A-B_C a-b_c' => 'a-b_c']],
                [['Blue Shoes' => 5, 'blue-shoes' => 4], ['variants Blue Shoes blue-shoes' => 'blue-shoes']],
                [['лето sale' => 5, 'Лето Sale' => 4], ['variants лето sale Лето Sale' => 'лето sale']],
            ];
            foreach ($expected as [$values, $suggestions]) {
                $this->assertSame($suggestions, self::suggestions($field, $values), $field);
            }
        }
    }

    public function test_accents_of_every_kind_become_their_letter(): void
    {
        $expected = [
            'İndirim Yaz' => 'indirim-yaz', 'İSTANBUL' => 'istanbul', "Soldes d'e\u{0301}te\u{0301}" => 'soldes-d-ete', "Fru\u{0308}hling" => 'fruehling',
            'Khuyến mãi' => 'khuyen-mai', 'Promo 1ª semana' => 'promo-1a-semana', '2º round' => '2o-round', 'ﬁnal sale' => 'final-sale',
        ];
        foreach ($expected as $value => $suggestion) {
            $findings = FieldChecker::check('name', [$value => 10]);
            $this->assertSame([Finding::FORMAT, $suggestion], [$findings[0]->type, $findings[0]->suggestion], $value);
        }
    }

    /**
     * A value marked as correct is clean and changes nothing for the others. Code review 2026-11-29, third round: an
     * attempt to suggest it made a clean spelling in use unclean and took the score from 90.5 to 4.3.
     */
    public function test_a_value_marked_as_correct_changes_no_other_value(): void
    {
        $values = ['brand_de' => 100, 'brand-de' => 1, 'Brand | DE' => 10, 'BRAND DE' => 5];
        $convention = new Convention(MediumList::defaults(), ['BRAND DE' => true]);
        $this->assertSame(['variants brand_de brand-de' => 'brand_de', 'format Brand | DE' => 'brand_de'], self::suggestions('name', $values, $convention));
        $this->assertEqualsWithDelta(105 / 116, Analyzer::analyze(self::names($values), $convention)->score, 0.000001);

        $this->assertSame(['format brand de' => 'brand-de'], self::suggestions('name', ['Brand_DE' => 100, 'brand de' => 5], new Convention(MediumList::defaults(), ['Brand_DE' => true])));
        $source = new Convention(MediumList::defaults(), ['Facebook' => true]);
        $this->assertSame(
            ['variants facebook fb' => 'facebook', 'format Face Book!' => 'facebook'],
            self::suggestions('source', ['facebook' => 100, 'fb' => 5, 'Face Book!' => 2, 'Facebook' => 9], $source)
        );
    }

    /** A medium of another script is not its Latin rest ("podcast рассылка" is not "podcast"). */
    public function test_a_medium_of_another_script_is_compared_as_it_is(): void
    {
        $this->assertSame(['unusual_medium рассылка cpc' => null], self::suggestions('medium', ['рассылка cpc' => 5]));
        $list = \Piwik\Plugins\FeinwerkCampaignScore\Data\ConventionFactory::build([], ['extraMediums' => 'podcast рассылка']);
        $this->assertSame(['unusual_medium podcast' => null], self::suggestions('medium', ['podcast' => 5], $list));
        $this->assertSame(['format Podcast Рассылка' => null], self::suggestions('medium', ['Podcast Рассылка' => 5], $list));
        // the button's spelling is found again, also with capitals, an entity or a comma in the value
        foreach (['Рассылка &amp; CPC', 'Рассылка &quot;X&quot;', '夏 Sale, 2026', 'Podcast Рассылка'] as $medium) {
            $added = \Piwik\Plugins\FeinwerkCampaignScore\Reports\GetFindings::usualMediums([$medium], 'any');
            $this->assertCount(1, $added);
            $stored = \Piwik\Plugins\FeinwerkCampaignScore\MeasurableSettings::withMediums('', [], $added)[0];
            $with = \Piwik\Plugins\FeinwerkCampaignScore\Data\ConventionFactory::build([], ['extraMediums' => $stored]);
            $this->assertSame(['format ' . $medium => null], self::suggestions('medium', [$medium => 5], $with), $stored);
            $this->assertSame(['unusual_medium 2026' => null], self::suggestions('medium', ['2026' => 5], $with), 'one medium, not two');
        }
        // an entry stored HTML-encoded counts too
        $encoded = \Piwik\Plugins\FeinwerkCampaignScore\Data\ConventionFactory::build([], ['extraMediums' => 'рассылка &amp; cpc']);
        $this->assertSame(['format Рассылка &amp; CPC' => null], self::suggestions('medium', ['Рассылка &amp; CPC' => 5], $encoded));
        $this->assertSame('', ValueRules::cleanSpelling('podcast рассылка'));
        $this->assertSame('fb-ads', ValueRules::cleanSpelling('FB Ads'));
    }

    /** The form of the medium lists (lowercase) says nothing about the pattern of the campaign names. */
    public function test_the_pattern_is_compared_with_the_value_and_its_clean_form(): void
    {
        $this->assertSame(['pattern Sale X' => null], self::suggestions('name', ['Sale X' => 5], self::pattern('^sale x$')));
        $this->assertSame(['pattern Summer Лето' => null], self::suggestions('name', ['Summer Лето' => 5], self::pattern('^summer')));
    }

    public function test_spelling_variants_with_a_clean_one_can_be_the_rare_half_of_a_typo(): void
    {
        $this->assertArrayHasKey(
            'similar newsletter-may newslettr-may',
            self::suggestions('name', ['newsletter-may' => 100, 'newslettr-may' => 3, 'Newslettr May' => 2])
        );
    }

    /** @return array<string, string|null> first value of the finding => suggestion */
    private static function suggestions(string $field, array $values, ?Convention $convention = null): array
    {
        $suggestions = [];
        foreach (FieldChecker::check($field, $values, $convention) as $finding) {
            $suggestions[$finding->type . ' ' . implode(' ', array_keys($finding->values))] = $finding->suggestion;
        }
        return $suggestions;
    }

    public function test_the_suggestions_of_one_table_agree(): void
    {
        $this->assertSame(
            ['variants winter_sale winter-sale' => 'winter_sale', 'format Winter Sale!' => 'winter_sale'],
            self::suggestions('name', ['winter_sale' => 100, 'winter-sale' => 1, 'Winter Sale!' => 10])
        );
        $this->assertSame(['format Brand | DE' => 'brand_de'], self::suggestions('name', ['brand_de' => 100, 'Brand | DE' => 20]));
        $this->assertSame(['format Frühlings-Aktion' => 'fruehlings_aktion'], self::suggestions('name', ['fruehlings_aktion' => 100, 'Frühlings-Aktion' => 20]));
        $this->assertSame(
            ['variants Summer Sale summer_sale' => 'summer_sale', 'similar Summer Sale sumersale' => 'summer_sale'],
            self::suggestions('name', ['Summer Sale' => 100, 'summer_sale' => 10, 'sumersale' => 3])
        );
        // the typo hint follows the same spelling, and never suggests a value to itself ("winter_sale" for "winter_sale")
        $this->assertSame(
            ['format Winter Sale!' => 'winter_sale', 'similar Winter Sale! winter-salex' => 'winter_sale'],
            self::suggestions('name', ['Winter Sale!' => 100, 'winter_sale' => 10, 'winter-salex' => 3])
        );
        $this->assertSame(['format Face Book!' => 'facebook'], self::suggestions('source', ['facebook' => 50, 'Face Book!' => 2]));
    }

    public function test_two_groups_are_never_the_same_finding(): void
    {
        $keys = array_map(static function (Finding $finding): string {
            return $finding->key();
        }, FieldChecker::check('name', ['A+B' => 5, 'a+b' => 4, 'a_b' => 3, 'A_B' => 2]));

        $this->assertCount(2, $keys);
        $this->assertCount(2, array_unique($keys));
    }

    /** @return array<string, array{0: array<string, int>, 1: array<string, int>, 2: int, 3: int}> before, now, fixed, new */
    public static function periods(): array
    {
        return [
            'the problem is still there' => [['Black Friday' => 100], ['Black Friday' => 95, 'black-friday' => 5], 0, 0],
            'another spelling of the same problem' => [['Black Friday' => 100], ['Black_Friday' => 100], 0, 0],
            'the typo is now the more visited value' => [['newsletter-may' => 30, 'newslettr-may' => 20], ['newsletter-may' => 20, 'newslettr-may' => 30], 0, 0],
            'the typo stays beside another value' => [['abcdefgh' => 30, 'abcdefgx' => 20], ['abcdefgh' => 10, 'abcdefgx' => 20, 'abcdefgy' => 50], 0, 2],
            'fixed' => [['Black Friday' => 100], ['black-friday' => 100], 1, 0],
            'fixed into the spelling that is in use' => [['brand_de' => 100, 'Brand | DE' => 20], ['brand_de' => 120], 1, 0],
            'the typo is gone' => [['newsletter-may' => 30, 'newslettr-may' => 20], ['newsletter-may' => 50], 1, 0],
            'only gone' => [['Black Friday' => 100, 'summer-sale' => 10], ['summer-sale' => 10], 0, 0],
            'a new problem' => [['summer-sale' => 10], ['summer-sale' => 10, 'Black Friday' => 5], 0, 1],
        ];
    }

    /**
     * @dataProvider periods
     * @param array<string, int> $before
     * @param array<string, int> $now
     */
    public function test_fixed_and_new_say_what_changed(array $before, array $now, int $fixed, int $new): void
    {
        $convention = Convention::defaults();
        $result = Analyzer::analyze(self::names($now), $convention, Analyzer::analyze(self::names($before), $convention));

        $this->assertSame($fixed, $result->fixedFindings, 'fixed');
        $this->assertCount($new, array_filter($result->findings, static function (Finding $finding): bool {
            return $finding->isNew;
        }), 'new');
    }

    public function test_a_flagged_spelling_is_never_the_typo(): void
    {
        // two spellings outside the pattern that are close to a clean name: their problem is the pattern, not a typo
        $types = array_map(static function (Finding $finding): string {
            return $finding->type;
        }, FieldChecker::check('name', ['sumersale-x' => 100, 'sumer-sale' => 3, 'sumersale' => 2], self::pattern('-x$')));

        $this->assertSame([Finding::PATTERN], $types);
    }

    /**
     * Random values and rules (fixed seed): what must hold for every combination.
     */
    public function test_the_rules_hold_for_random_values_and_conventions(): void
    {
        mt_srand(20261129);
        $parts = ['Summer', 'sale', 'SALE', 'fb', '2026', '11', 'Brand', 'DE', 'ä', 'è', 'x', '50%', 'лето', 'email', 'cpc', 'news', 'letter'];
        $joins = ['-', '_', ' ', ' | ', '.', '', '+', ' - '];
        $patterns = [null, null, '^[a-z0-9_.-]+$', '_', '^[0-9]{4}', '^[A-Z]', 'sale'];
        for ($round = 0; $round < 1500; $round++) {
            $values = [];
            // every second round several spellings of one or two values, so that they meet in one table (values of random
            // parts almost never do: they missed the accepted spelling that took a score from 90.5 to 4.3)
            $words = [$parts[array_rand($parts)], $parts[array_rand($parts)]];
            for ($i = mt_rand(1, 7); $i > 0; $i--) {
                if ($round % 2 === 1) {
                    $spelled = array_map(['strval', 'mb_strtoupper', 'mb_strtolower'][mt_rand(0, 2)], $words);
                    $values[implode($joins[array_rand($joins)], $spelled) . ['', '', '!', '-x'][mt_rand(0, 3)]] = mt_rand(1, 100);
                    continue;
                }
                $value = $parts[array_rand($parts)];
                for ($j = mt_rand(0, 2); $j > 0; $j--) {
                    $value .= $joins[array_rand($joins)] . $parts[array_rand($parts)];
                }
                $values[$value] = mt_rand(1, 100);
            }
            $accepted = [];
            for ($i = mt_rand(0, 4); $i > 0; $i--) {
                $accepted[(string) array_rand($values)] = true;
            }
            $convention = new Convention(MediumList::defaults(), $accepted, ['any', '-', '_'][mt_rand(0, 2)], $patterns[array_rand($patterns)],
                (bool) mt_rand(0, 1), (bool) mt_rand(0, 1), (bool) mt_rand(0, 1));
            $about = json_encode([$values, $accepted, $convention->separator, $convention->namePattern, $convention->numericNames], JSON_UNESCAPED_UNICODE);

            foreach (['name', 'source', 'medium', 'group', 'keyword', 'content'] as $field) {
                $findings = FieldChecker::check($field, $values, $convention);
                $seen = [];
                foreach ($findings as $finding) {
                    if (in_array($field, ['keyword', 'content'], true)) {
                        $this->assertContains($finding->suggestion, array_map('strval', array_keys($finding->values)), "$field $about");
                    } elseif ($finding->suggestion !== null) {
                        $this->assertTrue(FieldChecker::isCleanValue($field, $finding->suggestion, $convention), "$field $finding->suggestion $about");
                    } elseif (in_array($finding->type, [Finding::FORMAT, Finding::SEPARATOR, Finding::VARIANTS], true)) {
                        // no suggestion only where no spelling has a clean form
                        foreach (array_keys($finding->values) as $value) {
                            if (ValueRules::losesLetters((string) $value)) {
                                continue;
                            }
                            $clean = ValueRules::cleaned((string) $value, $convention->separator);
                            $this->assertFalse($clean !== '' && FieldChecker::isCleanValue($field, $clean, $convention), "$field $value -> $clean $about");
                        }
                    }
                    // a clean spelling of a group that is in use stays clean, and nothing marked as correct is to be fixed
                    $cleanOnes = array_filter(array_map('strval', array_keys($finding->values)), static function (string $value) use ($field, $convention): bool {
                        return FieldChecker::isCleanValue($field, $value, $convention) && ValueRules::isClean($value);
                    });
                    if ($finding->type === Finding::VARIANTS && $cleanOnes !== [] && !in_array($field, ['keyword', 'content'], true)) {
                        $this->assertContains($finding->suggestion, $cleanOnes, "$field $about");
                    }
                    $this->assertSame([], array_intersect($finding->valuesToFix(), array_map('strval', array_keys($accepted))), "$field $about");
                    if ($finding->type !== Finding::SIMILAR) {
                        $this->assertArrayNotHasKey($finding->key(), $seen, "$field $about");
                        $seen[$finding->key()] = true;
                    }
                }
            }
            // whoever follows all suggestions has no finding about them any more; with a name pattern one can stay: a
            // spelling outside the pattern, which has no suggestion, becomes a variant of the new one
            $followed = $values;
            $suggestions = [];
            foreach (FieldChecker::check('name', $values, $convention) as $finding) {
                foreach ($finding->suggestion === null || $finding->type === Finding::SIMILAR ? [] : $finding->valuesToFix() as $value) {
                    $visits = $followed[$value] ?? 0;
                    unset($followed[$value]);
                    $followed[$finding->suggestion] = ($followed[$finding->suggestion] ?? 0) + $visits;
                    $suggestions[] = $finding->suggestion;
                }
            }
            foreach (FieldChecker::check('name', $followed, $convention) as $finding) {
                if ($finding->type !== Finding::SIMILAR && $convention->namePattern === null) {
                    $this->assertSame([], array_intersect(array_map('strval', array_keys($finding->values)), $suggestions), (string) $about);
                }
            }

            $result = Analyzer::analyze(self::names($values), $convention);
            $points = array_sum(array_map(static function (Finding $finding): float {
                return $finding->scoreGain;
            }, $result->findings));
            $this->assertEqualsWithDelta(100 - $result->score * 100, $points, 0.000001, (string) $about);
        }
    }
}
