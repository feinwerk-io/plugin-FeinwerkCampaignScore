<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\tests\Unit;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\FeinwerkCampaignScore\SystemSettings;

/**
 * House rule of 2026-11-27 (Peter, PluginLead session): Matomo's website form shows the settings of every plugin
 * without a heading, so each description of a website setting starts with the plugin name, untranslated, in all five
 * languages.
 *
 * @group FeinwerkCampaignScore
 */
class WebsiteSettingsTextsTest extends TestCase
{
    /** UI review 2026-11-29 R3: without Marketing Campaigns Reporting the settings about source and medium change nothing. */
    public function test_the_settings_about_source_and_medium_say_what_they_need(): void
    {
        foreach (['MeasurableSettings' => ['SettingExtraMediumsDescription', 'SettingSiteMediumsDescription'],
            'SystemSettings' => ['SettingMediumsDescription', 'SettingSourceAliasesDescription']] as $file => $keys) {
            $source = (string) file_get_contents(__DIR__ . '/../../' . $file . '.php');
            foreach ($keys as $key) {
                $this->assertMatchesRegularExpression("/Piwik::translate\\('FeinwerkCampaignScore_$key'\\) \\. (SystemSettings|self)::mcrNote\\(\\);/", $source);
            }
        }
    }

    public function test_the_note_shows_only_where_the_plugin_is_missing(): void
    {
        $this->assertSame('', SystemSettings::mcrNote(true));
        $this->assertSame(' FeinwerkCampaignScore_SettingNeedsMcr', SystemSettings::mcrNote(false, 'strval'));
    }

    public function test_every_website_setting_description_names_the_plugin_in_every_language(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../MeasurableSettings.php');
        preg_match_all("/->description = Piwik::translate\\('FeinwerkCampaignScore_(\\w+)'\\)/", $source, $matches);
        $keys = $matches[1];
        $this->assertCount(5, $keys, 'five website settings');

        foreach (['en', 'de', 'fr', 'es', 'it'] as $language) {
            $texts = json_decode((string) file_get_contents(__DIR__ . '/../../lang/' . $language . '.json'), true)['FeinwerkCampaignScore'];
            foreach ($keys as $key) {
                $this->assertMatchesRegularExpression('/^Feinwerk Campaign Score\x{00A0}?:/u', $texts[$key], $language . ' ' . $key);
                // one or two sentences after the name: what it does and when it is needed, not a single word
                $this->assertGreaterThan(80, mb_strlen($texts[$key]), $language . ' ' . $key);
            }
        }
    }
}
