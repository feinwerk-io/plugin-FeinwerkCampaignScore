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

    /**
     * The checkbox that unfolds the settings for sources and mediums while Marketing Campaigns Reporting is not active
     * (they change nothing without it); null while it is active, the form then keeps its order.
     *
     * @var Setting|null
     */
    public $mcrSettings;

    protected function init()
    {
        // the same heading in every language, never translated
        $this->title = 'Feinwerk Campaign Score';

        // without Marketing Campaigns Reporting the settings for sources and mediums change nothing: they come last,
        // folded under one checkbox that is open where they hold a value of their own; with it the form keeps its order
        $mcr = self::mcrActive();
        if ($mcr) {
            $this->mediums = $this->makeMediums(null);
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
            $this->sourceAliases = $this->makeSourceAliases(null);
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
            $this->mcrSettings = $this->makeSetting('mcrSettings', false, FieldConfig::TYPE_BOOL, self::foldField(false));
            $this->mediums = $this->makeMediums('mcrSettings');
            $this->sourceAliases = $this->makeSourceAliases('mcrSettings');
            if (self::ownValue($this->mediums->getValue(), implode("\n", MediumList::DEFAULTS)) || $this->sourceAliases->getValue() !== true) {
                $this->mcrSettings->setDefaultValue(true);
            }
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
            return array_values(array_filter(array_map('trim', preg_split('/\R/', $text) ?: []), 'strlen'));
        };
        $own = $lines((string) $value);

        return $own !== [] && $own !== $lines($default);
    }

    /**
     * The field of the checkbox "With Marketing Campaigns Reporting" in the website form and the general settings (a
     * boolean setting, false by default): the fields with it as their FieldConfig::$condition show only while it is
     * ticked (Matomo evaluates the condition in the browser). The website form shows no plugin heading, so its
     * description names the plugin; the general settings stand under the plugin's own heading.
     */
    public static function foldField(bool $websiteForm): \Closure
    {
        return static function (FieldConfig $field) use ($websiteForm) {
            $field->title = Piwik::translate('FeinwerkCampaignScore_SettingMcrFoldTitle');
            $field->description = Piwik::translate($websiteForm ? 'FeinwerkCampaignScore_SettingMcrFoldDescription' : 'FeinwerkCampaignScore_SettingMcrFoldDescriptionGeneral');
            $field->uiControl = FieldConfig::UI_CONTROL_CHECKBOX;
        };
    }

    /** @param string|null $condition the fold's name while Marketing Campaigns Reporting is not active */
    private function makeMediums(?string $condition): Setting
    {
        return $this->makeSetting(
            'mediums',
            implode("\n", MediumList::DEFAULTS),
            FieldConfig::TYPE_STRING,
            static function (FieldConfig $field) use ($condition) {
                $field->condition = $condition;
                $field->title = Piwik::translate('FeinwerkCampaignScore_SettingMediumsTitle');
                $field->description = Piwik::translate('FeinwerkCampaignScore_SettingMediumsDescription');
                // Matomo cuts the shown default after 50 characters: the whole list below the field
                $field->inlineHelp = htmlspecialchars(Piwik::translate('FeinwerkCampaignScore_SettingMediumsDefaultList', [
                    count(MediumList::DEFAULTS),
                    implode(', ', MediumList::DEFAULTS),
                ]), ENT_QUOTES);
                $field->uiControl = FieldConfig::UI_CONTROL_TEXTAREA;
            }
        );
    }

    /** @param string|null $condition the fold's name while Marketing Campaigns Reporting is not active */
    private function makeSourceAliases(?string $condition): Setting
    {
        return $this->makeSetting(
            'sourceAliases',
            true,
            FieldConfig::TYPE_BOOL,
            static function (FieldConfig $field) use ($condition) {
                $field->condition = $condition;
                $field->title = Piwik::translate('FeinwerkCampaignScore_SettingSourceAliasesTitle');
                $field->description = Piwik::translate('FeinwerkCampaignScore_SettingSourceAliasesDescription');
                $field->uiControl = FieldConfig::UI_CONTROL_CHECKBOX;
            }
        );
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
}
