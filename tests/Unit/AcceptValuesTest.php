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
use Piwik\Plugins\FeinwerkCampaignScore\Check\Convention;
use Piwik\Plugins\FeinwerkCampaignScore\Check\MediumList;
use Piwik\Plugins\FeinwerkCampaignScore\Http\InvalidInputException;
use Piwik\Plugins\FeinwerkCampaignScore\MeasurableSettings;

/**
 * Accepting values: the guards of the API method (review 2026-11-13) and the limits of the stored list.
 *
 * @group FeinwerkCampaignScore
 */
class AcceptValuesTest extends TestCase
{
    /** Admin access and POST are checked before anything is stored. */
    public function test_theGuardsComeFirst(): void
    {
        $method = new \ReflectionMethod(API::class, 'acceptValues');
        $lines = file((string) $method->getFileName());
        $body = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

        $admin = strpos($body, 'Piwik::checkUserHasAdminAccess($idSite)');
        $post = strpos($body, 'PluginFeedback::isAllowedMethod(');
        $store = strpos($body, '->accept(');

        $this->assertNotFalse($admin);
        $this->assertNotFalse($post);
        $this->assertNotFalse($store);
        $this->assertLessThan($store, $admin);
        $this->assertLessThan($store, $post);
    }

    public function test_merge_addsNewValuesOnceAndKeepsTheOldOnes(): void
    {
        $this->assertSame("e-mail\nfb\nPartner Mail", MeasurableSettings::mergeAccepted("e-mail\nfb", ['fb', ' Partner Mail ', '']));
    }

    public function test_valuesAreTheSameHoweverTheyAreEncoded(): void
    {
        $typed = "Shoes & More\nfb";
        $stored = "Shoes &amp; More\nfb";

        foreach ([$typed, $stored] as $existing) {
            $this->assertSame("Shoes & More\nfb", MeasurableSettings::mergeAccepted($existing, ['Shoes &amp; More', 'Shoes & More']));
            $this->assertSame(['added' => [], 'already' => ['Shoes & More']], MeasurableSettings::splitByPresence($existing, ['Shoes &amp; More']));
            $this->assertSame(['fb', ['Shoes & More'], []], MeasurableSettings::withoutAccepted($existing, ['Shoes &amp; More']));
        }
    }

    /**
     * A campaign value comes from any visitor's link: one that decodes to a line break must stay one value, else marking
     * it as correct would mark a second value too (security review of 2026-11-29, before release).
     */
    public function test_aValueThatDecodesToALineBreak_staysOneValue(): void
    {
        foreach (['x&#10;spam', 'x&amp;#10;spam', 'x&amp;amp;#10;spam', 'x&NewLine;spam', "x\nspam", 'x&#x0a;spam'] as $value) {
            $stored = MeasurableSettings::mergeAccepted('fb', [$value]);
            $this->assertSame("fb\nx spam", $stored, $value);
            // saving again changes nothing, and the second half is no accepted value of its own
            $this->assertSame($stored, MeasurableSettings::mergeAccepted($stored, [$value]), $value);
            $accepted = Convention::acceptedFromText($stored);
            $this->assertSame(['fb', 'x spam'], array_map('strval', array_keys($accepted)), $value);
            $this->assertTrue((new Convention(MediumList::defaults(), $accepted))->isAccepted($value), $value);
            $this->assertFalse((new Convention(MediumList::defaults(), $accepted))->isAccepted('spam'), $value);
            $this->assertSame(['fb', ['x spam'], []], MeasurableSettings::withoutAccepted($stored, [$value]), $value);
        }
    }

    /** The button of the findings table sends each value of its own: joined by line breaks, one with a line break was two. */
    public function test_theButton_sendsEachValueOfItsOwn(): void
    {
        $script = (string) file_get_contents(__DIR__ . '/../../javascripts/accept.js');
        $this->assertStringContainsString("body.append('values[]', String(value))", $script);
        $this->assertStringNotContainsString("join('\\n')", $script);

        $list = new \ReflectionMethod(API::class, 'valueList');
        $list->setAccessible(true);
        $values = $list->invoke(null, ["x\nspam", 'fb']);
        $this->assertSame(["x\nspam", 'fb'], $values);
        $this->assertSame("x spam\nfb", MeasurableSettings::mergeAccepted('', $values));
    }

    public function test_theSettingsText_readsAnEncodedLineBreakAsOneValue(): void
    {
        foreach (['x&#10;spam', 'x&amp;#10;spam', 'x&NewLine;spam'] as $text) {
            $this->assertSame(['x spam'], array_keys(Convention::acceptedFromText($text)), $text);
        }
    }

    public function test_plain_isTheSameHoweverOftenItIsApplied(): void
    {
        // PHP leaves &#13; as it is (no valid character reference in HTML5): one line all the same
        foreach (['x&#13;&#10;spam', 'a & b', 'a &amp; b', 'a &amp;amp; b', '&amp;amp;amp;#10;', '&lt;b&gt;', "Kids&#039; Week", '', '&', str_repeat('&amp;', 40)] as $value) {
            $plain = Convention::plain($value);
            $this->assertSame($plain, Convention::plain($plain), $value);
            $this->assertSame(0, preg_match('/[\x00-\x1F\x7F]/', $plain), $value);
        }
    }

    public function test_theLimitCountsTheLinesThatAreWritten(): void
    {
        $values = array_map(static function (int $i): string {
            return 'value&#10;' . $i;
        }, range(1, MeasurableSettings::MAX_ACCEPTED));

        $this->assertCount(MeasurableSettings::MAX_ACCEPTED, explode("\n", MeasurableSettings::mergeAccepted('', $values)));
    }

    public function test_merge_refusesMoreThanTheLimit(): void
    {
        $existing = implode("\n", array_map(static function (int $i): string {
            return 'value-' . $i;
        }, range(1, MeasurableSettings::MAX_ACCEPTED)));

        $this->expectException(\LengthException::class);
        MeasurableSettings::mergeAccepted($existing, ['one-more']);
    }

    /**
     * Wrong input is the caller's error: HTTP 400 through the plugin's own InvalidInputException (Matomo sets the status
     * from an HttpCodeException), not a plain exception that ends as 500, and not
     * core's BadRequestException, which drops the code on Matomo 5.0.0 (the status would stay 200 there).
     */
    public function test_inputErrorsOfTheApiAreBadRequests(): void
    {
        $source = (string) file_get_contents((string) (new \ReflectionClass(API::class))->getFileName());

        $this->assertStringContainsString('use Piwik\\Plugins\\FeinwerkCampaignScore\\Http\\InvalidInputException;', $source);
        $this->assertStringNotContainsString('BadRequestException', $source);
        $this->assertSame(0, preg_match('/throw new \\\\(InvalidArgumentException|Exception)\(/', $source), 'no plain exception for input errors');
        $error = new InvalidInputException('x');
        $this->assertSame(400, $error->getCode());
        $this->assertInstanceOf(\Piwik\Http\HttpCodeException::class, $error);
    }
}
