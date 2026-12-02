<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\tests\Unit\Ui;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\FeinwerkCampaignScore\Reports\GetFindings;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;

/**
 * The templates of Peter's "D1-D5 umsetzen" (2026-12-01) rendered with Twig itself, as Matomo does (autoescape html,
 * strict variables), so a removed loop, attribute or branch fails here and not only on screen (code review 2026-12-01).
 *
 * @group FeinwerkCampaignScore
 */
class AllSitesTemplateTest extends TestCase
{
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

    private static function site(string $name, int $visits, string $change = ''): array
    {
        return ['name' => $name, 'url' => 'index.php?idSite=1', 'score' => $visits > 0 ? '80%' : '', 'level' => 'ok', 'visits' => (string) $visits,
            'campaignVisits' => $visits, 'findings' => '2', 'change' => $change, 'changeDirection' => 'up'];
    }

    private static function allSites(array $vars): string
    {
        return self::twig()->render('@FeinwerkCampaignScore/_allSites.twig', $vars + [
            'error' => null, 'loadUrl' => null, 'limited' => null, 'compare' => false, 'compareUrl' => null,
            'emptySites' => [], 'emptyId' => 'fwcs-allsites-empty-1a2b', 'showEmpty' => 'Show 2', 'hideEmpty' => 'Hide',
        ]);
    }

    public function test_the_websites_without_campaign_visits_are_in_a_hidden_part_that_the_button_opens(): void
    {
        $html = self::allSites(['sites' => [self::site('Shop', 410)], 'emptySites' => [self::site('Empty A', 0), self::site('Empty <b>B</b>', 0)]]);

        $this->assertSame(1, preg_match('#<tbody class="fwcs-allsites__empty" id="fwcs-allsites-empty-1a2b" hidden>(.*?)</tbody>#s', $html, $part));
        $this->assertSame(2, substr_count($part[1], '<tr>'), 'both folded websites');
        $this->assertStringContainsString('Empty &lt;b&gt;B&lt;/b&gt;', $part[1], 'website names escaped');
        $this->assertStringContainsString('aria-expanded="false" aria-controls="fwcs-allsites-empty-1a2b"', $html);
        $this->assertStringContainsString('data-show="Show 2" data-hide="Hide">Show 2</button>', $html);
        // the line is the last row of the visible websites and the folded ones open below it, so it stays where it was
        // clicked (UI review 2026-12-01 D2)
        $this->assertLessThan(strpos($html, 'class="fwcs-allsites__empty"'), strpos($html, 'fwcs-allsites__more'));
        $this->assertGreaterThan(strpos($html, 'Shop'), strpos($html, 'fwcs-allsites__more'));
        $this->assertLessThan(strpos($html, '</table>'), strpos($html, 'fwcs-allsites__more'));

        $plain = self::allSites(['sites' => [self::site('Shop', 410)]]);
        $this->assertStringNotContainsString('fwcs-allsites__empty', $plain);
        $this->assertStringNotContainsString('fwcs-allsites__more', $plain);
    }

    /** UI review 2026-12-01 F3: no website with campaign visits said so, and listed 100 rows of zeros. */
    public function test_no_website_with_campaign_visits_says_so_and_folds_them_all(): void
    {
        $html = self::allSites(['sites' => [], 'emptySites' => [self::site('Empty A', 0), self::site('Empty B', 0)]]);
        $this->assertStringContainsString('[FeinwerkCampaignScore_ScoreNoData]', $html);
        $this->assertSame(1, preg_match('#<tbody class="fwcs-allsites__empty"[^>]*hidden>(.*?)</tbody>#s', $html, $part));
        $this->assertSame(2, substr_count($part[1], '<tr>'));
        $this->assertStringContainsString('fwcs-allsites__more', $html);

        $nothing = self::allSites(['sites' => []]);
        $this->assertStringContainsString('[FeinwerkCampaignScore_ScoreNoData]', $nothing);
        $this->assertStringNotContainsString('<table', $nothing);
    }

    public function test_compare_sits_above_the_table_and_the_change_shows_when_compared(): void
    {
        $html = self::allSites(['sites' => [self::site('Shop', 410, '+3')], 'compareUrl' => 'index.php?fwcs_compare=1']);
        $this->assertLessThan(strpos($html, '<table'), strpos($html, 'fwcs-allsites__compare'));
        $this->assertStringNotContainsString('fwcs-allsites__change', $html, 'no change before the comparison');

        $compared = self::allSites(['sites' => [self::site('Shop', 410, '+3')], 'emptySites' => [self::site('Empty', 0, '+1')], 'compare' => true]);
        $this->assertSame(2, substr_count($compared, 'fwcs-allsites__change'), 'the macro gets the comparison, in both parts');
    }

    /** D1: the widget's line says what to do where there is no suggestion. */
    public function test_the_widget_shows_the_hint_where_there_is_no_suggestion(): void
    {
        $problem = ['points' => '+17.9', 'problem' => 'Number only', 'field' => 'Campaign name', 'value' => '12345', 'visits' => '40'];
        $html = self::twig()->render('@FeinwerkCampaignScore/_scoreCard.twig', [
            'asDashboardWidget' => true, 'reportUrl' => '', 'promoCard' => null, 'downloads' => [], 'feedback' => '',
            'sparkline' => null, 'longerPeriodUrl' => '', 'longerPeriodLabel' => '', 'emailReport' => null, 'split' => false,
            'card' => ['hasData' => true, 'score' => '28%', 'level' => 'poor', 'verdict' => 'Poor', 'basis' => 'b', 'delta' => null,
                'fixed' => null, 'lostPoints' => [], 'lostTitle' => '', 'fields' => 'f', 'unchecked' => null, 'hint' => null,
                'topPoints' => null, 'noData' => '', 'noDataHint' => '', 'problems' => [
                    $problem + ['suggestion' => '', 'hint' => 'Use a readable campaign name'],
                    $problem + ['suggestion' => 'black-friday', 'hint' => ''],
                ]],
        ]);
        // the arrow stays with what follows it (UI review 2026-12-01 W4: it ended a line in de, fr and es)
        $this->assertStringContainsString('&rarr;</span>&nbsp;<span class="fwcs-card__hint">Use a readable campaign name</span>', $html);
        $this->assertStringContainsString('&rarr;</span>&nbsp;<span class="fwcs-card__suggestion">black-friday</span>', $html);
        $this->assertSame(1, substr_count($html, 'fwcs-card__hint'));
    }

    /** D3 is wired into the table (the own field for rows of one value); the rows carry no settings link (D1 of 2026-12-01). */
    public function test_the_findings_table_passes_the_own_field_and_the_settings_link(): void
    {
        $method = new \ReflectionMethod(GetFindings::class, 'configureView');
        $lines = file((string) $method->getFileName());
        $body = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

        $this->assertStringContainsString("\$plain = self::adminFix(\$type, (string) \$row->getMetadata('field'), self::acceptButton(", $body);
        // a row the page's offer covers carries its button (D3)
        $this->assertStringContainsString("\$covered = \$offerButton !== '' && IdPatternUi::rowHintKey(\$type, array_map('strval', \$accept), \$idOffer) !== null;", $body);
        // both: the offer where the card carries it, the row's own button elsewhere (the stylesheet decides, D1)
        $this->assertStringContainsString("\$inlineFix = '<span class=\"fwcs-row-offer\">' . \$offerButton . ' ' . \$single . '</span>'\n"
            . "                                . '<span class=\"fwcs-row-single\">' . \$quiet . '</span>';", $body);
        // where the line above carries the offer: no advice to rename, the row's button quiet (17:15 F1, D2)
        $this->assertStringContainsString("Piwik::translate('FeinwerkCampaignScore_AcceptRowActionFor', [\$shown]), 'fwcs-accept-btn fwcs-only-btn');", $body);
        $this->assertStringContainsString('$only ? $onlyLabel : $acceptLabel,', $body, 'the single value by keyboard too');
        $this->assertStringContainsString("\$only = \$idOffer === 'markAll';", $body, '"Only this value" only beside "Mark all"');
        $this->assertStringContainsString("Piwik::translate(\$only ? 'FeinwerkCampaignScore_AcceptOnlyThisFor' : 'FeinwerkCampaignScore_AcceptRowActionFor', [\$shown]),", $body, 'its name starts with its label');
        $this->assertStringContainsString("'fwcs-accept-btn fwcs-only-btn'", $body, 'a quiet text button beside either offer (D2)');
        // the row's "mark all" without the list (the page would carry it in every row and its metadata)
        $this->assertStringContainsString('$offerButton = IdPatternUi::offerButton($idOffer, $state, [Piwik::class, \'translate\'], $formatPercent, $pageQuery, false);', $body);
        // after the header's preview, so the row's label names the same score
        $this->assertGreaterThan(strpos($body, "\$state['acceptScores'] = IdPatternState::markAll("), strpos($body, '$offerButton = IdPatternUi::offerButton('));
        $this->assertStringContainsString('$idOffer = IdPatternUi::idOffer($kinds);', $body);
        $this->assertDoesNotMatchRegularExpression('/\$translate, \$settingsUrl\)/', $body);
        $this->assertStringContainsString("count(\$values) > 1 ? null : (string) \$row->getMetadata('field')", $body);
    }
}
