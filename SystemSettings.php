<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore;

use Piwik\Piwik;
use Piwik\Plugin\Manager as PluginManager;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Convention;
use Piwik\Plugins\FeinwerkCampaignScore\Check\MediumList;
use Piwik\Plugins\FeinwerkCampaignScore\Data\CampaignReader;
use Piwik\Settings\FieldConfig;
use Piwik\Settings\Setting;

/**
 * The naming convention for all websites (super users, Administration > System > General settings). Each website can
 * override mediums, separator and name pattern and add accepted values (MeasurableSettings).
 */
class SystemSettings extends \Piwik\Settings\Plugin\SystemSettings
{
    /** @var Setting */
    public $mediums;

    /** @var Setting */
    public $separator;

    /** @var Setting */
    public $namePattern;

    /** @var Setting */
    public $sourceAliases;

    /** @var Setting */
    public $typoHints;

    /** @var Setting */
    public $numericNames;

    protected function init()
    {
        // the same heading in every language, never translated
        $this->title = 'Feinwerk Campaign Score';

        // without Marketing Campaigns Reporting the settings for sources and mediums change nothing: they come last,
        // and only where they hold a value of their own (fieldWithoutMcr()); with it the form keeps its order
        $mcr = self::mcrActive();
        if ($mcr) {
            $this->mediums = $this->makeMediums(false);
        }

        $this->separator = $this->makeSetting(
            'separator',
            Convention::SEPARATOR_ANY,
            FieldConfig::TYPE_STRING,
            static function (FieldConfig $field) {
                $field->title = Piwik::translate('FeinwerkCampaignScore_SettingSeparatorTitle');
                $field->description = Piwik::translate('FeinwerkCampaignScore_SettingSeparatorDescription');
                $field->uiControl = FieldConfig::UI_CONTROL_SINGLE_SELECT;
                $field->availableValues = self::separatorOptions();
            }
        );

        $this->namePattern = $this->makeSetting(
            'namePattern',
            '',
            FieldConfig::TYPE_STRING,
            static function (FieldConfig $field) {
                $field->title = Piwik::translate('FeinwerkCampaignScore_SettingNamePatternTitle');
                $field->description = Piwik::translate('FeinwerkCampaignScore_SettingNamePatternDescription');
                $field->uiControl = FieldConfig::UI_CONTROL_TEXT;
                // Matomo calls only a Closure here (Setting::validateValue checks instanceof \Closure)
                $field->validate = static function ($value): void {
                    SystemSettings::validatePattern($value);
                };
            }
        );

        if ($mcr) {
            $this->sourceAliases = $this->makeSourceAliases(false);
        }

        $this->typoHints = $this->makeSetting(
            'typoHints',
            true,
            FieldConfig::TYPE_BOOL,
            static function (FieldConfig $field) {
                $field->title = Piwik::translate('FeinwerkCampaignScore_SettingTypoHintsTitle');
                $field->description = Piwik::translate('FeinwerkCampaignScore_SettingTypoHintsDescription');
                $field->uiControl = FieldConfig::UI_CONTROL_CHECKBOX;
            }
        );

        // campaign names without letters are findings; off for teams that name campaigns by ID
        $this->numericNames = $this->makeSetting(
            'numericNames',
            true,
            FieldConfig::TYPE_BOOL,
            static function (FieldConfig $field) {
                $field->title = Piwik::translate('FeinwerkCampaignScore_SettingNumericNamesTitle');
                $field->description = Piwik::translate('FeinwerkCampaignScore_SettingNumericNamesDescription');
                $field->uiControl = FieldConfig::UI_CONTROL_CHECKBOX;
            }
        );

        if (!$mcr) {
            $this->mediums = $this->makeMediums(true);
            $this->sourceAliases = $this->makeSourceAliases(true);
        }
    }

    /**
     * Whether Marketing Campaigns Reporting is active; true where Matomo cannot say, so the form then keeps its order.
     */
    public static function mcrActive(): bool
    {
        try {
            return PluginManager::getInstance()->isPluginActivated(CampaignReader::MCR);
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * Whether a list setting holds a value of its own: anything but empty or its default, compared line by line.
     *
     * @param mixed $value the setting's value
     */
    public static function ownValue($value, string $default = ''): bool
    {
        $lines = static function (string $text): array {
            return array_values(array_filter(array_map('trim', preg_split('/\R/', $text) ?: []), [self::class, 'notEmpty']));
        };
        $own = $lines((string) $value);

        return $own !== [] && $own !== $lines($default);
    }

    /**
     * A field about sources and mediums while Marketing Campaigns Reporting is not active (it changes nothing then):
     * shown only while it holds a value of its own, with the note that it needs that plugin; else out of sight
     * (FieldConfig::$condition "false", which Matomo evaluates in the browser), its value kept. Nothing changes with the
     * plugin active. No setting of its own: the form stores no state for this.
     */
    public static function fieldWithoutMcr(FieldConfig $field, bool $withoutMcr, bool $ownValue, ?callable $translate = null): void
    {
        if (!$withoutMcr) {
            return;
        }
        $field->description .= ' ' . ($translate ?? [Piwik::class, 'translate'])('FeinwerkCampaignScore_SettingNeedsMcr');
        if (!$ownValue) {
            $field->condition = 'false';
        }
    }

    /** @param bool $withoutMcr Marketing Campaigns Reporting is not active (fieldWithoutMcr()) */
    private function makeMediums(bool $withoutMcr): Setting
    {
        // Matomo builds the field when it is shown, after this returns: the closure reads the stored value then
        $setting = null;
        $setting = $this->makeSetting(
            'mediums',
            implode("\n", MediumList::DEFAULTS),
            FieldConfig::TYPE_STRING,
            static function (FieldConfig $field) use ($withoutMcr, &$setting) {
                $field->title = Piwik::translate('FeinwerkCampaignScore_SettingMediumsTitle');
                $field->description = Piwik::translate('FeinwerkCampaignScore_SettingMediumsDescription');
                // Matomo cuts the shown default after 50 characters: the whole list below the field
                $field->inlineHelp = htmlspecialchars(Piwik::translate('FeinwerkCampaignScore_SettingMediumsDefaultList', [
                    count(MediumList::DEFAULTS),
                    implode(', ', MediumList::DEFAULTS),
                ]), ENT_QUOTES);
                $field->uiControl = FieldConfig::UI_CONTROL_TEXTAREA;
                self::fieldWithoutMcr($field, $withoutMcr,
                    $setting instanceof Setting && self::ownValue($setting->getValue(), implode("\n", MediumList::DEFAULTS)));
            }
        );

        return $setting;
    }

    /** @param bool $withoutMcr Marketing Campaigns Reporting is not active (fieldWithoutMcr()) */
    private function makeSourceAliases(bool $withoutMcr): Setting
    {
        $setting = null;
        $setting = $this->makeSetting(
            'sourceAliases',
            true,
            FieldConfig::TYPE_BOOL,
            static function (FieldConfig $field) use ($withoutMcr, &$setting) {
                $field->title = Piwik::translate('FeinwerkCampaignScore_SettingSourceAliasesTitle');
                $field->description = Piwik::translate('FeinwerkCampaignScore_SettingSourceAliasesDescription');
                $field->uiControl = FieldConfig::UI_CONTROL_CHECKBOX;
                // switched off is a value of its own (on is the default)
                self::fieldWithoutMcr($field, $withoutMcr, $setting instanceof Setting && $setting->getValue() !== true);
            }
        );

        return $setting;
    }

    /** @return array<string, string> */
    public static function separatorOptions(): array
    {
        return [
            Convention::SEPARATOR_ANY => Piwik::translate('FeinwerkCampaignScore_SeparatorAny'),
            Convention::SEPARATOR_HYPHEN => Piwik::translate('FeinwerkCampaignScore_SeparatorHyphen'),
            Convention::SEPARATOR_UNDERSCORE => Piwik::translate('FeinwerkCampaignScore_SeparatorUnderscore'),
        ];
    }

    /**
     * @param mixed $value
     * @throws \Exception for a pattern PHP cannot compile
     */
    public static function validatePattern($value): void
    {
        if (!Convention::isValidPattern(trim((string) $value))) {
            throw new \Exception(Piwik::translate('FeinwerkCampaignScore_ErrorNamePattern'));
        }
    }

    /** For array_filter: a value that is not the empty string ("0" stays). */
    private static function notEmpty(string $item): bool
    {
        return $item !== '';
    }
}
