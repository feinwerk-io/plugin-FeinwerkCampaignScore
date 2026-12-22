<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Check;

/**
 * What a clean campaign value is. A clean value is lowercase and uses only a-z, 0-9, "_", "-" and ".". Two values are
 * spelling variants of each other when they are equal after lowercasing and removing whitespace, "_", "-" and ".".
 */
final class ValueRules
{
    /**
     * German umlauts spelled out (also as letter and combining mark), other Latin letters without their accent ("été"
     * becomes "ete", not "t")
     */
    private const TRANSLITERATION = [
        'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', "a\u{0308}" => 'ae', "o\u{0308}" => 'oe', "u\u{0308}" => 'ue',
        'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', 'ø' => 'o', 'å' => 'a', 'þ' => 'th', 'ð' => 'd', 'ł' => 'l',
        'đ' => 'd', 'ı' => 'i', 'ª' => 'a', 'º' => 'o', 'ﬁ' => 'fi', 'ﬂ' => 'fl', 'ﬀ' => 'ff', 'à' => 'a', 'á' => 'a',
        'â' => 'a', 'ã' => 'a', 'ā' => 'a', 'ă' => 'a', 'ą' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ấ' => 'a', 'ầ' => 'a',
        'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a', 'ắ' => 'a', 'ằ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a', 'ç' => 'c',
        'ć' => 'c', 'č' => 'c', 'ĉ' => 'c', 'ċ' => 'c', 'ď' => 'd', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'ē' => 'e', 'ĕ' => 'e', 'ė' => 'e', 'ę' => 'e', 'ě' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ế' => 'e',
        'ề' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e', 'ğ' => 'g', 'ĝ' => 'g', 'ġ' => 'g', 'ģ' => 'g', 'ĥ' => 'h',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ĩ' => 'i', 'ī' => 'i', 'ĭ' => 'i', 'į' => 'i', 'ỉ' => 'i',
        'ị' => 'i', 'ĵ' => 'j', 'ķ' => 'k', 'ĺ' => 'l', 'ļ' => 'l', 'ľ' => 'l', 'ñ' => 'n', 'ń' => 'n', 'ņ' => 'n',
        'ň' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ō' => 'o', 'ŏ' => 'o', 'ő' => 'o', 'ọ' => 'o',
        'ỏ' => 'o', 'ố' => 'o', 'ồ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o', 'ơ' => 'o', 'ớ' => 'o', 'ờ' => 'o',
        'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o', 'ŕ' => 'r', 'ř' => 'r', 'ŗ' => 'r', 'ś' => 's', 'š' => 's', 'ş' => 's',
        'ŝ' => 's', 'ș' => 's', 'ť' => 't', 'ţ' => 't', 'ț' => 't', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ũ' => 'u',
        'ū' => 'u', 'ŭ' => 'u', 'ů' => 'u', 'ű' => 'u', 'ų' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ư' => 'u', 'ứ' => 'u',
        'ừ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u', 'ŵ' => 'w', 'ý' => 'y', 'ÿ' => 'y', 'ŷ' => 'y', 'ỳ' => 'y',
        'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ź' => 'z', 'ż' => 'z', 'ž' => 'z',
    ];

    public static function normalize(string $value): string
    {
        return (string) preg_replace('/[\s_.\-]+/u', '', mb_strtolower($value, 'UTF-8'));
    }

    /**
     * Whether a value has digits and no letter in any script, such as "12345", "2026-11" or "24/7"; HTML entities are
     * decoded first. Signs count as no letters on purpose: the clean form of "24/7" is "24-7", a number again.
     */
    public static function isNumericOnly(string $value): bool
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match('/\d/u', $value) === 1 && preg_match('/\p{L}/u', $value) === 0;
    }

    public static function isClean(string $value): bool
    {
        return preg_match('/^[a-z0-9_.\-]+$/D', $value) === 1;
    }

    /**
     * The clean form of a value, as a suggestion: lowercase, German umlauts spelled out, accents removed, every run of other characters
     * replaced by one "-" (by "_" when the convention uses it), with one separator only (separated()). Empty when nothing usable is left. Matomo stores tracked values HTML-encoded ("&amp;"), so entities are decoded
     * first.
     */
    public static function cleaned(string $value, string $separator = Convention::SEPARATOR_ANY): string
    {
        $joiner = $separator === Convention::SEPARATOR_UNDERSCORE ? '_' : '-';
        $value = (string) preg_replace('/[^a-z0-9_.\-]+/', $joiner, self::latin($value));
        $value = (string) preg_replace('/([-_]){2,}/', '$1', $value);
        return self::separated(trim($value, '-_.'), $separator);
    }

    /**
     * Whether the clean form drops letters (Cyrillic, Greek, Chinese ...): it is no spelling of the value any more ("лето
     * sale" and "зима sale" would both become "sale"), so it is no suggestion either.
     */
    public static function losesLetters(string $value): bool
    {
        $value = self::latin($value);

        return preg_match('/[^\x00-\x7F]/', $value) === 1 && preg_match('/(?![a-z])\p{L}/u', $value) === 1;
    }

    /** The clean form of a value, '' where it would drop letters: the rest ("podcast" of "podcast рассылка") is another value. */
    public static function cleanSpelling(string $value, string $separator = Convention::SEPARATOR_ANY): string
    {
        return self::losesLetters($value) ? '' : self::cleaned($value, $separator);
    }

    /**
     * Values with the same result are one value for Matomo's database: it puts them into one row per day, whichever of them
     * the row shows. It ignores case and accents and takes "ü" for "u", where a suggestion spells it out as "ue".
     */
    public static function databaseForm(string $value): string
    {
        $value = mb_strtolower(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'UTF-8');

        return self::latin(strtr($value, ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', "a\u{0308}" => 'a', "o\u{0308}" => 'o', "u\u{0308}" => 'u']));
    }

    /** Lowercase, without HTML entities, Latin letters without accents (precomposed or as combining marks). */
    private static function latin(string $value): string
    {
        $value = strtr(mb_strtolower(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'UTF-8'), self::TRANSLITERATION);

        return preg_match('/[^\x00-\x7F]/', $value) === 1 ? (string) (preg_replace('/(?<=[a-z])\p{Mn}+/u', '', $value) ?? $value) : $value;
    }

    /**
     * The value with one separator only: that of the convention, or without a rule the more frequent of "-" and "_"
     * (hyphen on a tie). A value that mixes both is a finding, so a suggestion must not.
     */
    public static function separated(string $value, string $separator = Convention::SEPARATOR_ANY): string
    {
        $hyphens = substr_count($value, '-');
        $underscores = substr_count($value, '_');
        if ($separator === Convention::SEPARATOR_HYPHEN) {
            return str_replace('_', '-', $value);
        }
        if ($separator === Convention::SEPARATOR_UNDERSCORE || ($hyphens > 0 && $underscores > $hyphens)) {
            return str_replace('-', '_', $value);
        }
        return $hyphens > 0 && $underscores > 0 ? str_replace('_', '-', $value) : $value;
    }
}
