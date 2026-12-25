<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore;

use Piwik\Http\BadRequestException;
use Piwik\Piwik;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Convention;
use Piwik\Plugins\FeinwerkCampaignScore\Check\MediumList;
use Piwik\Plugins\FeinwerkCampaignScore\Check\ValueRules;
use Piwik\Plugins\FeinwerkCampaignScore\Data\ConventionFactory;
use Piwik\Settings\FieldConfig;
use Piwik\Settings\Setting;

/**
 * The naming convention of one website (admins of the website, Websites > Manage): its own mediums, the values it
 * accepts, its separator and name pattern. Empty or "inherit": the system settings apply.
 */
class MeasurableSettings extends \Piwik\Settings\Measurable\MeasurableSettings
{
    /** @var Setting */
    public $mediums;

    /** @var Setting */
    public $accepted;

    /** @var Setting */
    public $extraMediums;

    /** @var Setting */
    public $separator;

    /** @var Setting */
    public $namePattern;

    protected function init()
    {
        // the same heading in every language, never translated
        $this->title = 'Feinwerk Campaign Score';

        $this->accepted = $this->makeSetting(
            'accepted',
            '',
            FieldConfig::TYPE_STRING,
            static function (FieldConfig $field) {
                $field->title = Piwik::translate('FeinwerkCampaignScore_SettingAcceptedTitle');
                $field->description = Piwik::translate('FeinwerkCampaignScore_SettingAcceptedDescription') . ' '
                    . Piwik::translate('FeinwerkCampaignScore_SettingAcceptedLimit', [self::MAX_ACCEPTED]);
                $field->uiControl = FieldConfig::UI_CONTROL_TEXTAREA;
                // the same limit as "Mark as correct" and the API, so a list typed here never blocks those later
                $field->validate = static function ($value, $setting = null): void {
                    $stored = $setting instanceof Setting ? count(Convention::acceptedFromText((string) $setting->getValue())) : null;
                    self::checkLimit(count(Convention::acceptedFromText((string) $value)), self::MAX_ACCEPTED, 'FeinwerkCampaignScore_SettingAcceptedTooMany', null, $stored);
                };
            }
        );

        // without Marketing Campaigns Reporting the two medium fields change nothing: they come last, and only where they
        // hold a value of their own (SystemSettings::fieldWithoutMcr()); with it the form keeps its order
        $mcr = SystemSettings::mcrActive();
        if ($mcr) {
            $this->extraMediums = $this->makeExtraMediums(false);
            $this->mediums = $this->makeMediums(false);
        }

        $this->separator = $this->makeSetting(
            'separator',
            ConventionFactory::SEPARATOR_INHERIT,
            FieldConfig::TYPE_STRING,
            static function (FieldConfig $field) {
                $field->title = Piwik::translate('FeinwerkCampaignScore_SettingSeparatorTitle');
                // the website form shows no plugin heading: every description names the plugin
                $field->description = Piwik::translate('FeinwerkCampaignScore_SettingSiteSeparatorDescription');
                $field->uiControl = FieldConfig::UI_CONTROL_SINGLE_SELECT;
                $field->availableValues = [ConventionFactory::SEPARATOR_INHERIT => Piwik::translate('FeinwerkCampaignScore_SeparatorInherit')]
                    + SystemSettings::separatorOptions();
            }
        );

        $this->namePattern = $this->makeSetting(
            'namePattern',
            '',
            FieldConfig::TYPE_STRING,
            static function (FieldConfig $field) {
                $field->title = Piwik::translate('FeinwerkCampaignScore_SettingNamePatternTitle');
                $field->description = Piwik::translate('FeinwerkCampaignScore_SettingSiteNamePatternDescription');
                $field->uiControl = FieldConfig::UI_CONTROL_TEXT;
                // Matomo calls only a Closure here (Setting::validateValue checks instanceof \Closure)
                $field->validate = static function ($value): void {
                    SystemSettings::validatePattern($value);
                };
            }
        );

        if (!$mcr) {
            $this->extraMediums = $this->makeExtraMediums(true);
            $this->mediums = $this->makeMediums(true);
        }
    }

    /**
     * Mediums that count as usual for this website on top of the list in force ("Add to usual mediums" from a finding,
     * without copying the general list into the website).
     *
     * @param bool $withoutMcr Marketing Campaigns Reporting is not active (SystemSettings::fieldWithoutMcr())
     */
    private function makeExtraMediums(bool $withoutMcr): Setting
    {
        // Matomo builds the field when it is shown, after this returns: the closure reads the stored value then
        $setting = null;
        $setting = $this->makeSetting(
            'extraMediums',
            '',
            FieldConfig::TYPE_STRING,
            static function (FieldConfig $field) use ($withoutMcr, &$setting) {
                $field->title = Piwik::translate('FeinwerkCampaignScore_SettingExtraMediumsTitle');
                $field->description = Piwik::translate('FeinwerkCampaignScore_SettingExtraMediumsDescription') . ' '
                    . Piwik::translate('FeinwerkCampaignScore_SettingExtraMediumsLimit', [self::MAX_EXTRA_MEDIUMS]);
                $field->uiControl = FieldConfig::UI_CONTROL_TEXTAREA;
                // the same limit as "Add to usual mediums" and the API
                $field->validate = static function ($value, $setting = null): void {
                    $stored = $setting instanceof Setting ? count(MediumList::parse((string) $setting->getValue())) : null;
                    self::checkLimit(count(MediumList::parse((string) $value)), self::MAX_EXTRA_MEDIUMS, 'FeinwerkCampaignScore_SettingExtraMediumsTooMany', null, $stored);
                };
                SystemSettings::fieldWithoutMcr($field, $withoutMcr, $setting instanceof Setting && SystemSettings::ownValue($setting->getValue()));
            }
        );

        return $setting;
    }

    /** @param bool $withoutMcr Marketing Campaigns Reporting is not active (SystemSettings::fieldWithoutMcr()) */
    private function makeMediums(bool $withoutMcr): Setting
    {
        $setting = null;
        $setting = $this->makeSetting(
            'mediums',
            '',
            FieldConfig::TYPE_STRING,
            static function (FieldConfig $field) use ($withoutMcr, &$setting) {
                // the website's own list replaces the general one; the additional mediums above are the common case
                $field->title = Piwik::translate('FeinwerkCampaignScore_SettingSiteMediumsTitle');
                $field->description = Piwik::translate('FeinwerkCampaignScore_SettingSiteMediumsDescription');
                $field->uiControl = FieldConfig::UI_CONTROL_TEXTAREA;
                SystemSettings::fieldWithoutMcr($field, $withoutMcr, $setting instanceof Setting && SystemSettings::ownValue($setting->getValue()));
            }
        );

        return $setting;
    }

    /**
     * What a click on "Count IDs as intended" does with the pattern for campaign names in force for the website (its own,
     * else the one for all websites; Data/ConventionFactory): Convention::ID_PATTERN where none (or only an invalid one,
     * which the check ignores) is in force; null where an ID pattern is in force already (nothing to do). Any other
     * pattern is the team's own and is never replaced: \DomainException with that pattern as the message. Pure.
     */
    public static function idPatternPlan(string $inForce): ?string
    {
        $inForce = trim($inForce);
        if ($inForce === '' || !Convention::isValidPattern($inForce)) {
            return Convention::ID_PATTERN;
        }
        if (Convention::defaults()->withNamePattern($inForce)->hasIdPattern()) {
            return null;
        }
        throw new \DomainException($inForce);
    }

    /**
     * Sets the website's pattern for campaign names to Convention::ID_PATTERN as idPatternPlan() says, and saves, unless
     * $dryRun or nothing is to do.
     *
     * @param string $inForce the pattern in force for the website ('' for none)
     * @return array{name_pattern: string, changed: bool} the pattern in force afterwards; whether the website's changed
     * @throws \DomainException where another pattern is in force
     */
    public function useIdPattern(string $inForce, bool $dryRun): array
    {
        $plan = self::idPatternPlan($inForce);
        if (self::savesIdPattern($plan, $dryRun)) {
            $this->namePattern->setValue($plan);
            $this->save();
        }
        return ['name_pattern' => $plan ?? trim($inForce), 'changed' => $plan !== null];
    }

    /**
     * The website's own pattern that removeNamePattern takes out (trimmed); \DomainException where the website has none
     * (then only a pattern for all websites, or none, is in force). Pure.
     */
    public static function removePlan(string $own): string
    {
        $own = trim($own);
        if ($own === '') {
            throw new \DomainException('no pattern of its own');
        }

        return $own;
    }

    /** Whether removeOwnPattern() saves: never in a dry run. Pure. */
    public static function savesRemoval(bool $dryRun): bool
    {
        return !$dryRun;
    }

    /** Empties the website's own pattern for campaign names and saves, unless $dryRun. */
    public function removeOwnPattern(bool $dryRun): void
    {
        if (self::savesRemoval($dryRun)) {
            $this->namePattern->setValue('');
            $this->save();
        }
    }

    /** Whether useIdPattern() saves: only with something to set and not in a dry run. Pure. */
    public static function savesIdPattern(?string $plan, bool $dryRun): bool
    {
        return $plan !== null && !$dryRun;
    }

    /** at most this many additional usual mediums per website */
    public const MAX_EXTRA_MEDIUMS = 100;

    /**
     * Adds mediums to the website's additional usual mediums and saves, unless $dryRun or nothing is new.
     *
     * @param list<string> $values
     * @param list<string> $inForce the usual mediums in force for the website (they are reported as already usual)
     * @return array{additional_mediums: int, added: list<string>, already: list<string>}
     * @throws \LengthException beyond MAX_EXTRA_MEDIUMS
     */
    public function addMediums(array $values, array $inForce, bool $dryRun = false): array
    {
        [$text, $added, $already] = self::withMediums((string) $this->extraMediums->getValue(), $inForce, $values);
        $count = count(MediumList::parse($text));
        if ($count > self::MAX_EXTRA_MEDIUMS) {
            throw new \LengthException(Piwik::translate('FeinwerkCampaignScore_ErrorTooManyMediums', [self::MAX_EXTRA_MEDIUMS]));
        }
        if (!$dryRun && $added !== []) {
            $this->extraMediums->setValue($text);
            $this->save();
        }
        return ['additional_mediums' => $count, 'added' => $added, 'already' => $already];
    }

    /**
     * Takes mediums out of the website's additional usual mediums and saves, unless $dryRun or nothing was there.
     *
     * @param list<string> $values
     * @return array{additional_mediums: int, removed: list<string>, not_found: list<string>}
     */
    public function removeMediums(array $values, bool $dryRun = false): array
    {
        [$text, $removed, $notFound] = self::withoutMediums((string) $this->extraMediums->getValue(), $values);
        if (!$dryRun && $removed !== []) {
            $this->extraMediums->setValue($text);
            $this->save();
        }
        return ['additional_mediums' => count(MediumList::parse($text)), 'removed' => $removed, 'not_found' => $notFound];
    }

    /**
     * The additional mediums with the given ones: [text, added, already usual]. Pure.
     *
     * @param list<string> $inForce
     * @param list<string> $values
     * @return array{0: string, 1: list<string>, 2: list<string>}
     */
    public static function withMediums(string $existing, array $inForce, array $values): array
    {
        $extra = array_fill_keys(MediumList::parse($existing), true);
        $usual = array_fill_keys(array_map('strval', $inForce), true) + $extra;
        $added = [];
        $already = [];
        foreach (MediumList::parse(implode("\n", array_map('strval', $values))) as $medium) {
            if (isset($usual[$medium])) {
                $already[] = $medium;
                continue;
            }
            $usual[$medium] = true;
            $extra[$medium] = true;
            $added[] = $medium;
        }
        return [implode("\n", array_map('strval', array_keys($extra))), $added, $already];
    }

    /**
     * The additional mediums without the given ones: [text, removed, not found]. Pure.
     *
     * @param list<string> $values
     * @return array{0: string, 1: list<string>, 2: list<string>}
     */
    public static function withoutMediums(string $existing, array $values): array
    {
        $extra = array_fill_keys(MediumList::parse($existing), true);
        $removed = [];
        $notFound = [];
        foreach (MediumList::parse(implode("\n", array_map('strval', $values))) as $medium) {
            if (isset($extra[$medium])) {
                // exactly this entry: another spelling beside it is an entry of its own and stays
                unset($extra[$medium]);
                $removed[] = $medium;
                continue;
            }
            $found = false;
            foreach (array_map('strval', array_keys($extra)) as $listed) {
                // the list may hold what somebody typed ("fb ads"), the request the clean spelling ("fb-ads")
                $spellings = [$listed, MediumList::form($listed)];
                foreach ([Convention::SEPARATOR_ANY, Convention::SEPARATOR_HYPHEN, Convention::SEPARATOR_UNDERSCORE] as $separator) {
                    $spellings[] = ValueRules::cleanSpelling($listed, $separator);
                }
                if (in_array($medium, $spellings, true)) {
                    unset($extra[$listed]);
                    $found = true;
                }
            }
            if ($found) {
                $removed[] = $medium;
            } else {
                $notFound[] = $medium;
            }
        }
        return [implode("\n", array_map('strval', array_keys($extra))), $removed, $notFound];
    }

    /** at most this many accepted values per website (the setting is one text value in Matomo's database) */
    public const MAX_ACCEPTED = 500;

    /**
     * Refuses a list in the website form that is longer than the buttons and the API allow (Matomo shows the message
     * with the field's title in front, in the form and through SitesManager.updateSite). A list saved above the limit before the form checked it may still shrink
     * step by step: Matomo validates every field of the form on each save, also when only the website's name changes.
     * Pure apart from the translation.
     *
     * @param int $count the number of values in the list
     * @param int $max MAX_ACCEPTED or MAX_EXTRA_MEDIUMS
     * @param string $key the translation key of the message, with the limit and the count as its two placeholders
     * @param callable(string, array=): string|null $translate Piwik::translate by default
     * @param int|null $stored the number of values stored now, null when unknown
     * @throws BadRequestException beyond $max, unless the list gets no longer than it is
     */
    public static function checkLimit(int $count, int $max, string $key, ?callable $translate = null, ?int $stored = null): void
    {
        if ($count > $max && ($stored === null || $count > $stored)) {
            throw new BadRequestException(($translate ?? [Piwik::class, 'translate'])($key, [$max, $count]));
        }
    }

    /**
     * Adds values to the accepted ones (the buttons of the findings table) and saves, unless $dryRun.
     *
     * @param list<string> $values
     * @return array{accepted: int, added: list<string>, already: list<string>} accepted: the number afterwards
     * @throws \LengthException beyond MAX_ACCEPTED values
     */
    public function accept(array $values, bool $dryRun = false): array
    {
        $existing = (string) $this->accepted->getValue();
        try {
            $merged = self::mergeAccepted($existing, $values);
        } catch (\LengthException $e) {
            throw new \LengthException(Piwik::translate('FeinwerkCampaignScore_ErrorTooManyAccepted', [self::MAX_ACCEPTED]));
        }
        if (!$dryRun) {
            $this->accepted->setValue($merged);
            $this->save();
        }

        return ['accepted' => count(Convention::acceptedFromText($merged))] + self::splitByPresence($existing, $values);
    }

    /**
     * Takes values out of the accepted ones and saves, unless $dryRun.
     *
     * @param list<string> $values
     * @return array{accepted: int, removed: list<string>, not_found: list<string>} accepted: the number afterwards
     */
    public function removeAccepted(array $values, bool $dryRun = false): array
    {
        $existing = (string) $this->accepted->getValue();
        [$remaining, $removed, $notFound] = self::withoutAccepted($existing, $values);
        if (!$dryRun && $removed !== []) {
            $this->accepted->setValue($remaining);
            $this->save();
        }

        return ['accepted' => count(Convention::acceptedFromText($remaining)), 'removed' => $removed, 'not_found' => $notFound];
    }

    /**
     * Which of the given values are new and which are accepted already. Pure.
     *
     * @param list<string> $values
     * @return array{added: list<string>, already: list<string>}
     */
    public static function splitByPresence(string $existing, array $values): array
    {
        $accepted = Convention::acceptedFromText($existing);
        $added = [];
        $already = [];
        foreach ($values as $value) {
            $value = Convention::plain((string) $value);
            if ($value === '' || in_array($value, $added, true) || in_array($value, $already, true)) {
                continue;
            }
            if (isset($accepted[$value])) {
                $already[] = $value;
            } else {
                $added[] = $value;
            }
        }

        return ['added' => $added, 'already' => $already];
    }

    /**
     * The stored list without the given values. Pure.
     *
     * @param list<string> $values
     * @return array{0: string, 1: list<string>, 2: list<string>} the list left, the values removed, the values not found
     */
    public static function withoutAccepted(string $existing, array $values): array
    {
        $accepted = Convention::acceptedFromText($existing);
        $removed = [];
        $notFound = [];
        foreach ($values as $value) {
            $value = Convention::plain((string) $value);
            if ($value === '' || in_array($value, $removed, true) || in_array($value, $notFound, true)) {
                continue;
            }
            if (isset($accepted[$value])) {
                unset($accepted[$value]);
                $removed[] = $value;
            } else {
                $notFound[] = $value;
            }
        }

        return [implode("\n", array_map('strval', array_keys($accepted))), $removed, $notFound];
    }

    /**
     * The stored list (one value per line) with the new values added once. Pure.
     *
     * @param list<string> $values
     * @throws \LengthException beyond MAX_ACCEPTED values
     */
    public static function mergeAccepted(string $existing, array $values): string
    {
        $accepted = Convention::acceptedFromText($existing);
        foreach ($values as $value) {
            $value = Convention::plain((string) $value);
            if ($value !== '') {
                $accepted[$value] = true;
            }
        }
        if (count($accepted) > self::MAX_ACCEPTED) {
            throw new \LengthException('more than ' . self::MAX_ACCEPTED . ' accepted values');
        }
        return implode("\n", array_map('strval', array_keys($accepted)));
    }
}
