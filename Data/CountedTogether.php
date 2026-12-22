<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Data;

use Piwik\API\Request;
use Piwik\Common;
use Piwik\Plugin\Manager as PluginManager;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Finding;

/**
 * Which findings on campaign names have all their values counted as one campaign in Feinwerk Campaign Manager already,
 * because someone put these spellings together there (its API method getCampaignSpellings, 5.7.0 or newer). Matomo's own
 * reports keep telling them apart, so the finding, its points and its suggestion stay. Also which findings have spellings
 * that could still be put together there. Asked once per object and only for a finding that could be meant; without the
 * plugin, with an older version or on any error nothing is said.
 */
final class CountedTogether
{
    /** its page Data quality in Matomo's reporting menu */
    public const PAGE_CATEGORY = 'FeinwerkCampaignManager_Campaigns';
    public const PAGE = 'FeinwerkCampaignManager_DataQuality';

    private const PLUGIN = 'FeinwerkCampaignManager';
    private const API = '\\Piwik\\Plugins\\FeinwerkCampaignManager\\API';
    private const METHOD = 'getCampaignSpellings';

    /** @var callable(): (array<int, mixed>|null) */
    private $read;

    /** Campaign Manager answered; known once campaigns() was read */
    private bool $available = false;

    /** @var array<string, string>|null value as compared => the campaign it counts as; null until asked */
    private ?array $campaigns = null;

    /** @param (callable(): (array<int, mixed>|null))|null $read test seam: the answer of getCampaignSpellings, null without it */
    public function __construct(int $idSite, ?callable $read = null)
    {
        $this->read = $read ?? static function () use ($idSite): ?array {
            // an older version has no such method: Matomo would log the call as an error
            if (!PluginManager::getInstance()->isPluginActivated(self::PLUGIN) || !method_exists(self::API, self::METHOD)) {
                return null;
            }

            return (array) Request::processRequest(self::PLUGIN . '.' . self::METHOD, ['idSite' => $idSite, 'filter_limit' => -1], []);
        };
    }

    /**
     * @param list<Finding> $findings
     * @return array<string, string> Finding::key() => the campaign, for every finding whose values all count as that one
     */
    public function of(array $findings): array
    {
        $out = [];
        foreach ($findings as $finding) {
            if ($finding->field !== 'name' || count($finding->values) < 2) {
                continue;
            }
            $campaigns = $this->campaigns();
            if ($campaigns === []) {
                return [];
            }
            $of = [];
            foreach (array_keys($finding->values) as $value) {
                // '' for a value that counts for itself: then not all of them count as one
                $of[$campaigns[self::comparable((string) $value)] ?? ''] = true;
            }
            if (count($of) === 1 && !isset($of[''])) {
                $out[$finding->key()] = (string) array_key_first($of);
            }
        }

        return $out;
    }

    /**
     * The findings on campaign names with spellings that Campaign Manager groups on its page Data quality to be put
     * together: at least two that differ only in spaces, hyphens, underscores or dots (it knows no difference in case).
     * As there, a spelling that counts as a campaign already is compared under that campaign's name. The page leaves out
     * groups of campaigns that have details of their own; that is not known here.
     *
     * @param list<Finding> $findings
     * @return array<string, true> Finding::key() => true
     */
    public function offered(array $findings): array
    {
        $out = [];
        foreach ($findings as $finding) {
            if ($finding->field !== 'name' || count($finding->values) < 2) {
                continue;
            }
            $campaigns = $this->campaigns();
            if (!$this->available) {
                return [];
            }
            $spelled = [];
            foreach (array_keys($finding->values) as $value) {
                $value = self::comparable((string) $value);
                $value = self::comparable($campaigns[$value] ?? $value);
                $same = (string) preg_replace('/[\s\p{Z}\-_.]+/u', '', $value);
                if ($same !== '') {
                    $spelled[$same][$value] = true;
                }
            }
            if ($spelled !== [] && max(array_map('count', $spelled)) > 1) {
                $out[$finding->key()] = true;
            }
        }

        return $out;
    }

    /**
     * A campaign value as Campaign Manager compares it: without the entities Matomo stores, control characters and double
     * spaces, in lower case. Both sides are the labels of Matomo's campaign report, so nothing is decoded like a URL here.
     */
    public static function comparable(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES, 'UTF-8');
        $value = (string) preg_replace('/[\p{Cc}\p{Cf}](?<![\t\n\r])/u', '', $value);

        return mb_strtolower(trim((string) preg_replace('/[\s\p{Z}]+/u', ' ', $value)), 'UTF-8');
    }

    /** @return array<string, string> */
    private function campaigns(): array
    {
        if ($this->campaigns !== null) {
            return $this->campaigns;
        }
        $this->campaigns = [];
        try {
            $groups = ($this->read)();
            $this->available = $groups !== null;
            foreach ($groups ?? [] as $group) {
                $label = is_array($group) && is_string($group['label'] ?? null) ? $group['label'] : '';
                $spellings = is_array($group) && is_array($group['spellings'] ?? null) ? $group['spellings'] : [];
                if ($label === '' || $spellings === []) {
                    continue;
                }
                // encoded like the other values of the API, which Matomo stores so
                $campaign = Common::sanitizeInputValue(is_string($group['campaign'] ?? null) && $group['campaign'] !== '' ? $group['campaign'] : $label);
                foreach (array_merge([$label], array_filter($spellings, 'is_scalar')) as $value) {
                    $this->campaigns[self::comparable((string) $value)] = $campaign;
                }
            }
        } catch (\Throwable $e) {
            $this->campaigns = [];
            $this->available = false;
        }

        return $this->campaigns;
    }
}
