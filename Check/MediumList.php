<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Check;

/**
 * The mediums that count as usual: those of the list, and while it still holds the whole default list also the kinds of
 * mediums that Channel Grouping's default grouping assigns to a channel by a rule (DEFAULT_KINDS). Any other list says
 * exactly what is usual.
 */
final class MediumList
{
    /** Common mediums, each in a spelling that Feinwerk Channel Grouping's default grouping assigns to a channel. */
    public const DEFAULTS = [
        'affiliate', 'app', 'audio', 'banner', 'cpa', 'cpc', 'cpm', 'cpv', 'display', 'e-mail', 'e_mail', 'email',
        'expandable', 'interstitial', 'link', 'mobile', 'newsletter', 'notification', 'organic', 'paid', 'ppc',
        'push', 'referral', 'retargeting', 'sm', 'sms', 'social', 'social-media', 'social-network', 'video',
    ];

    /**
     * Mediums that start with "paid", contain "cp", "video", "mobile" or "notification", or end with "push", such as
     * "paid_social", "cpc-brand", "shorts-video" or "web-push".
     */
    public const DEFAULT_KINDS = '/^(paid.*|.*cp.*|.*video.*|.*mobile.*|.*notification.*|.*push)$/';

    /** @var array<string, true> */
    private $values;

    /** @var bool whether the kinds of the default list count, too */
    private $withKinds;

    /** @var array<string, list<string>> the mediums by their form without case, spaces and separators */
    private $spellings = [];

    /**
     * @param list<string> $values
     */
    private function __construct(array $values)
    {
        $this->values = array_fill_keys($values, true);
        $this->withKinds = array_diff(self::DEFAULTS, $values) === [];
        foreach ($values as $value) {
            $this->spellings[ValueRules::normalize($value)][] = $value;
        }
    }

    /**
     * One medium per line or separated by commas; surrounding spaces and case do not matter. Empty: the defaults.
     */
    public static function fromText(string $text): self
    {
        $values = self::parse($text);

        return new self($values === [] ? self::DEFAULTS : $values);
    }

    /**
     * The mediums of a text: one per line or separated by commas, trimmed and lowercase, each once; [] for none.
     *
     * @return list<string>
     */
    public static function parse(string $text): array
    {
        $values = [];
        foreach (preg_split('/[\r\n,]+/', $text) ?: [] as $value) {
            $value = mb_strtolower(trim($value), 'UTF-8');
            if ($value !== '') {
                $values[$value] = true;
            }
        }
        return array_map('strval', array_keys($values));
    }

    /**
     * This list plus further mediums (a website's additional usual mediums).
     *
     * @param list<string> $extra
     */
    public function with(array $extra): self
    {
        $values = $this->values;
        foreach ($extra as $value) {
            $value = mb_strtolower(trim((string) $value), 'UTF-8');
            if ($value !== '') {
                $values[$value] = true;
            }
        }
        return new self(array_map('strval', array_keys($values)));
    }

    /**
     * A medium as the lists hold it: lowercase, without HTML entities (Matomo keeps tracked values encoded) and without
     * commas, which separate the mediums of a list. For values that have no clean spelling (other scripts).
     */
    public static function form(string $medium): string
    {
        return mb_strtolower(trim((string) preg_replace('/[\s,]+/', ' ', Convention::plain($medium))), 'UTF-8');
    }

    public static function defaults(): self
    {
        return new self(self::DEFAULTS);
    }

    /**
     * @return list<string>
     */
    public function values(): array
    {
        return array_map('strval', array_keys($this->values));
    }

    public function contains(string $medium): bool
    {
        return isset($this->values[$medium]);
    }

    /** In the list, or with the default list one of its kinds. */
    public function isUsual(string $medium): bool
    {
        return $this->contains($medium)
            || ($this->withKinds && ValueRules::isClean($medium) && preg_match(self::DEFAULT_KINDS, $medium) === 1);
    }

    /** Whether the kinds of the default list count: while the list holds the whole default list. */
    public function hasKinds(): bool
    {
        return $this->withKinds;
    }

    /**
     * How the list spells a medium that differs only in case, spaces or separators ("social_media": "social-media").
     *
     * @return list<string>
     */
    public function spellings(string $medium): array
    {
        return $this->spellings[ValueRules::normalize($medium)] ?? [];
    }
}
