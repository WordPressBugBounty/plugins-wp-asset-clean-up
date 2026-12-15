<?php
namespace WpAssetCleanUp\ThirdParty;

/**
 * Pairs temporary language changes with the restore supported by each WPML version.
 */
class WpmlLanguage
{
    /**
     * @param string $languageCode
     *
     * @return string|null|false Language to restore, or false when no switch was made.
     */
    public static function open($languageCode)
    {
        if ( ! $languageCode || ! has_action('wpml_switch_language') ) {
            return false;
        }

        // WPML 5.x pops one scope with null. On 4.x null restores the first language
        // of the request, which could be outside the caller's own language switch.
        $restoreLanguage = null;

        if ( ! defined('ICL_SITEPRESS_VERSION') || version_compare(ICL_SITEPRESS_VERSION, '5.0', '<') ) {
            $currentLanguage = apply_filters('wpml_current_language', null);

            if (is_string($currentLanguage) && $currentLanguage !== '') {
                $restoreLanguage = $currentLanguage;
            }
        }

        do_action('wpml_switch_language', $languageCode);

        return $restoreLanguage;
    }

    /**
     * @param string|null|false $restoreLanguage Value returned by open().
     *
     * @return void
     */
    public static function close($restoreLanguage)
    {
        if ($restoreLanguage !== false) {
            do_action('wpml_switch_language', $restoreLanguage);
        }
    }
}
