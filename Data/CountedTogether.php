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

    /** from this length on (without separators) Campaign Manager takes one letter more, less or other for a typing error */
    private const TYPO_MIN_LENGTH = 6;

    /** @var callable(): (array<int, mixed>|null) */
    private $read;

    /** Campaign Manager answered; known once campaigns() was read */
    private bool $available = false;

    /** @var array<string, string>|null value as compared => the campaign it counts as; null until asked */
    private ?array $campaigns = null;

    /** @var array<string, string> campaign => its label in the campaign report, as compared */
    private array $labels = [];

    /** @var array<int, self> by website, so the API and the report of one request ask Campaign Manager once */
    private static array $bySite = [];

    public static function forSite(int $idSite): self
    {
        return self::$bySite[$idSite] ??= new self($idSite);
    }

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
     * together: at least two that differ only in spaces, hyphens, underscores or dots (it knows no difference in case) or,
     * in longer names, in one letter. As there, a spelling that counts as a campaign already is compared under that
     * campaign's name. The page leaves out groups of campaigns that have details of their own; that is not known here.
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
            $this->campaigns();
            if (!$this->available) {
                return [];
            }
            if ($this->openGroup($finding->values) !== []) {
                $out[$finding->key()] = true;
            }
        }

        return $out;
    }

    /**
     * The address of the page, opened at the group of these spellings (the parameter qualityValue; a version of Campaign
     * Manager that does not know it opens the page at its top).
     *
     * @param string $pageUrl the page's address, its parameters behind the #; '' stays ''
     * @param array<int|string, int> $values value => visits, the most visited first
     * @param string $suggestion the spelling to use, '' for none
     * @param string $campaign the campaign all of them count as already, '' where they can still be put together
     */
    public function groupUrl(string $pageUrl, array $values, string $suggestion, string $campaign): string
    {
        if ($pageUrl === '' || $values === []) {
            return $pageUrl;
        }
        if ($campaign !== '') {
            // the campaign itself may also stand in a group that is still open: one of its other spellings does not
            $spellings = array_map([self::class, 'comparable'], array_map('strval', array_keys($values)));
            $this->campaigns();
            $value = array_values(array_diff($spellings, [self::comparable($campaign), $this->labels[$campaign] ?? '']))[0] ?? $spellings[0];
        } else {
            $group = $this->openGroup($values);
            if ($group === []) {
                return $pageUrl;
            }
            $value = $this->nameOf($suggestion);
            $value = in_array($value, $group, true) ? $value : $group[0];
        }

        return $value === '' ? $pageUrl : $pageUrl . '&qualityValue=' . rawurlencode($value);
    }

    /**
     * The names of a group on the page Data quality that these values stand in and that is still open: two or more, as
     * the page writes them; [] without such a group or without Campaign Manager.
     *
     * @param array<int|string, int> $values value => visits
     * @return list<string>
     */
    private function openGroup(array $values): array
    {
        $this->campaigns();
        if (!$this->available) {
            return [];
        }
        $byLetters = [];
        foreach (array_keys($values) as $value) {
            // a label that still reads like an address ("black+friday", "a%20b") comes from a link that was encoded twice:
            // Campaign Manager puts no such value into a group
            $value = self::comparable((string) $value);
            if (self::comparable(urldecode($value)) !== $value) {
                continue;
            }
            $name = $this->nameOf($value);
            $letters = (string) preg_replace('/[\s\p{Z}\-_.]+/u', '', $name);
            if ($letters !== '') {
                $byLetters[$letters][$name] = true;
            }
        }
        foreach ($byLetters as $names) {
            if (count($names) > 1) {
                return array_map('strval', array_keys($names));
            }
        }
        $letters = array_map('strval', array_keys($byLetters));
        foreach ($letters as $i => $one) {
            foreach (array_slice($letters, $i + 1) as $other) {
                if (self::oneLetterApart($one, $other)) {
                    return [(string) array_key_first($byLetters[$one]), (string) array_key_first($byLetters[$other])];
                }
            }
        }

        return [];
    }

    /** The name a value goes by in Campaign Manager: the campaign it counts as, else the value itself. */
    private function nameOf(string $value): string
    {
        $value = self::comparable($value);

        return self::comparable($this->campaigns()[$value] ?? $value);
    }

    /** One letter more, less or other; a digit makes another campaign ("sale2025" and "sale2026"), no typing error. */
    private static function oneLetterApart(string $a, string $b): bool
    {
        $a = mb_str_split($a, 1, 'UTF-8');
        $b = mb_str_split($b, 1, 'UTF-8');
        if (count($a) > count($b)) {
            [$a, $b] = [$b, $a];
        }
        if (count($a) < self::TYPO_MIN_LENGTH || count($b) - count($a) > 1 || $a === $b) {
            return false;
        }
        $at = 0;
        while (isset($a[$at]) && $a[$at] === $b[$at]) {
            $at++;
        }
        $other = count($a) === count($b);

        return !ctype_digit($b[$at]) && !($other && ctype_digit($a[$at]))
            && array_slice($a, $at + ($other ? 1 : 0)) === array_slice($b, $at + 1);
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
                $this->labels[$campaign] = self::comparable($label);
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
