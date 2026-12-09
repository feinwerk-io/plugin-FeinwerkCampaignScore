<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Ui;

/**
 * The info box above the Campaign Score report while the free plugin Marketing Campaigns Reporting is not active:
 * install it, or activate it when it is already there. Nothing when it is active. Pure.
 */
final class McrHint
{
    public const INSTALL = 'install';
    public const ACTIVATE = 'activate';
    public const PLUGIN = 'MarketingCampaignsReporting';
    /** the plugin's name as every language file writes it */
    public const NAME = 'Marketing Campaigns Reporting';
    public const PLUGIN_PAGE = 'https://plugins.matomo.org/MarketingCampaignsReporting';

    /** null when the plugin is active: then there is nothing to say */
    public static function state(bool $inFilesystem, bool $activated): ?string
    {
        if ($activated) {
            return null;
        }
        return $inFilesystem ? self::ACTIVATE : self::INSTALL;
    }

    /**
     * Where the box links to: super users to Matomo's Marketplace (or its plugin list to activate), everyone else to
     * the public plugin page; null when only a super user can act and there is no page to show.
     * Inside Matomo for WordPress Matomo's Marketplace and plugin list are switched off (HTTP 403 and 500):
     * super users go to the Marketplace in WordPress ($wordpressUrl, or the public plugin page
     * when it is unknown), and the activate link goes (plugins are switched on in WordPress there).
     *
     * @return array{url: string, label: string, external: bool}|null label is a translation key
     */
    public static function link(
        string $state,
        bool $isSuperUser,
        bool $marketplace,
        bool $wordpress = false,
        string $wordpressUrl = ''
    ): ?array {
        if ($state === self::ACTIVATE) {
            return $isSuperUser && !$wordpress
                ? ['url' => 'index.php?module=CorePluginsAdmin&action=plugins', 'label' => 'FeinwerkCampaignScore_McrHintManage', 'external' => false]
                : null;
        }
        if ($isSuperUser && $wordpress && $wordpressUrl !== '') {
            return ['url' => $wordpressUrl, 'label' => 'FeinwerkCampaignScore_McrHintMarketplace', 'external' => false];
        }
        if ($isSuperUser && $marketplace && !$wordpress) {
            return [
                'url' => 'index.php?module=Marketplace&action=overview#?popover=browsePluginDetail%243A' . self::PLUGIN,
                'label' => 'FeinwerkCampaignScore_McrHintMarketplace',
                'external' => false,
            ];
        }
        return ['url' => self::PLUGIN_PAGE, 'label' => 'FeinwerkCampaignScore_McrHintPluginPage', 'external' => true];
    }

    /**
     * The dashboard widget's note as HTML: the sentence escaped, the plugin's name in it as the link of link(), so the
     * note leads where the box above the report does (an external page in a new tab). The plain sentence without a
     * link, or where the sentence does not name the plugin.
     *
     * @param string $sentence the translated note (FeinwerkCampaignScore_HintSourceMedium), not escaped
     * @param array{url: string, label: string, external: bool}|null $link link(), null for none
     */
    public static function noteHtml(string $sentence, ?array $link): string
    {
        $html = htmlspecialchars($sentence, ENT_QUOTES);
        $name = htmlspecialchars(self::NAME, ENT_QUOTES);
        $at = strpos($html, $name);
        if ($link === null || $at === false) {
            return $html;
        }
        $anchor = '<a class="fwcs-card__mcr-link" href="' . htmlspecialchars($link['url'], ENT_QUOTES) . '"'
            . (!empty($link['external']) ? ' target="_blank" rel="noopener"' : '') . '>' . $name . '</a>';

        return substr_replace($html, $anchor, $at, strlen($name));
    }
}
