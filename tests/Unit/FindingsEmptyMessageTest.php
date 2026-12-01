<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\tests\Unit;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\FeinwerkCampaignScore\Reports\GetFindings;

/**
 * The empty findings table says "no problems" only when campaign visits were checked (UI review F4 and release review
 * of 2026-11-24: a period whose campaign visits could not be checked was reported as clean).
 */
class FindingsEmptyMessageTest extends TestCase
{
    public function test_the_empty_table_says_which_empty_it_is(): void
    {
        $this->assertSame('FeinwerkCampaignScore_ScoreNoData', GetFindings::emptyMessageKey(['campaign' => 0, 'checked' => 0]));
        $this->assertSame('FeinwerkCampaignScore_ScoreNoneChecked', GetFindings::emptyMessageKey(['campaign' => 12, 'checked' => 0]));
        $this->assertSame('FeinwerkCampaignScore_NoProblems', GetFindings::emptyMessageKey(['campaign' => 12, 'checked' => 12]));
        $this->assertSame('FeinwerkCampaignScore_NoProblems', GetFindings::emptyMessageKey(null), 'unknown basis: as before');
    }

    /** D5 (Peter, 2026-11-24): the visible "Accept" of rows without a suggestion, its texts escaped. */
    public function test_the_accept_button_is_a_plain_escaped_button(): void
    {
        $button = GetFindings::acceptButton('Accept <value>', 'Count "this" as clean');
        $this->assertStringStartsWith('<button type="button" class="fwcs-accept-btn fwcs-row-btn"', $button);
        $this->assertStringStartsWith('<button type="button" class="fwcs-medium-btn fwcs-row-btn"', GetFindings::acceptButton('Add', 'Usual', '', 'fwcs-medium-btn'));
        $this->assertStringContainsString('title="Count &quot;this&quot; as clean"', $button);
        $this->assertStringContainsString('>Accept &lt;value&gt;</button>', $button);
        $this->assertStringNotContainsString('aria-label', $button);

        // a name per row for screen readers, escaped like the rest
        $named = GetFindings::acceptButton('Accept value', 'Count as clean', 'Accept value: <b>fb</b> & "x"');
        $this->assertStringContainsString('aria-label="Accept value: &lt;b&gt;fb&lt;/b&gt; &amp; &quot;x&quot;"', $named);
    }

    /**
     * Peter, 2026-11-29 ("2. ja"): for a campaign name without letters admins first read what to do, then the button to
     * mark it as correct; other findings without a suggestion keep the button alone.
     */
    public function test_a_number_says_what_to_do_before_the_button(): void
    {
        $translate = static function (string $key): string {
            return '[' . $key . ']';
        };
        $button = GetFindings::acceptButton('Mark as correct', 'Count as clean');

        $numeric = GetFindings::adminFix('numeric', 'name', $button, $translate);
        $this->assertSame('<span class="fwcs-hint fwcs-hint--before">[FeinwerkCampaignScore_HintNumeric]</span>' . $button, $numeric);
        $this->assertLessThan(strpos($numeric, '<button'), strpos($numeric, 'HintNumeric'));

        $this->assertSame($button, GetFindings::adminFix('unusual_medium', 'medium', $button, $translate));
        $this->assertSame($button, GetFindings::adminFix('pattern', 'name', $button, $translate));
    }

    /**
     * Peter, 2026-12-01: "D1-D5 umsetzen" (D5): for a number, admins also get the way out for a team that names campaigns
     * by ID: a pattern in the website settings instead of marking every value.
     */
    public function test_a_number_offers_the_pattern_in_the_website_settings(): void
    {
        $translate = static function (string $key): string {
            return '[' . $key . ']';
        };
        $button = GetFindings::acceptButton('Mark as correct', 'Count as clean');
        $url = GetFindings::settingsUrl(3, 'day', 'yesterday');
        $this->assertSame('index.php?module=SitesManager&action=index&idSite=3&period=day&date=yesterday#/editsiteid=3', $url);

        $fix = GetFindings::adminFix('numeric', 'name', $button, $translate, $url);
        $this->assertSame(
            '<span class="fwcs-hint fwcs-hint--before">[FeinwerkCampaignScore_HintNumeric]</span>' . $button
            // a line break, not a block: Matomo writes the cell's value after it, a block would leave an empty line (W1)
            . '<br><a class="fwcs-hint-link" href="index.php?module=SitesManager&amp;action=index&amp;idSite=3&amp;period=day&amp;date=yesterday#/editsiteid=3">'
            . '[FeinwerkCampaignScore_PatternLink]</a>',
            $fix
        );
        $this->assertSame($button, GetFindings::adminFix('unusual_medium', 'medium', $button, $translate, $url), 'only for numbers');
        $this->assertStringNotContainsString('<a ', GetFindings::adminFix('numeric', 'name', $button, $translate), 'no link without a URL');
        $this->assertSame('', GetFindings::settingsUrl(0, 'day', 'yesterday'));
    }
}
