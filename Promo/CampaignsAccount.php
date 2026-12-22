<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Promo;

use Piwik\Plugin\Manager as PluginManager;

/**
 * Whether this Matomo works with Feinwerk Campaigns already: the plugin Feinwerk Campaign Manager is active and connected
 * to it. Nothing recommends Feinwerk Campaigns there; the guide keeps the steps that are of use (GuideBanner).
 */
final class CampaignsAccount
{
    /** False on any error and in demo mode, which shows the recommendations. */
    public static function isConnected(): bool
    {
        try {
            $connection = PromoLine::CAMPAIGN_MANAGER_CONNECTION;

            return !PromoLine::demo() && PluginManager::getInstance()->isPluginActivated(PromoLine::CAMPAIGN_MANAGER)
                && class_exists($connection) && (bool) $connection::isConnected();
        } catch (\Throwable $e) {
            return false;
        }
    }
}
