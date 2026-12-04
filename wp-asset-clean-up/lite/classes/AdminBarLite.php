<?php
namespace WpAssetCleanUpLite;

use WpAssetCleanUp\AssetsManager;
use WpAssetCleanUp\FrontendManagerFrame;
use WpAssetCleanUp\Main;

/**
 *
 */
class AdminBarLite
{
    /**
     * @param \WP_Admin_Bar $bar
     *
     * @return void
     */
    public static function addOptimizePage($bar)
    {
        if (is_admin() || ! $bar->get_node('assetcleanup-parent') || ! AssetsManager::currentUserCanViewAssetsList()) {
            return;
        }

        if (Main::canShowFrontendManager() && Main::instance()->isUpdateable) {
            $alreadyOpen = FrontendManagerFrame::activeManager() === 'assets';
            if (FrontendManagerFrame::addToolbarShortcut($bar, 'assets', $alreadyOpen, esc_html__('Optimize page', 'wp-asset-clean-up'))) {
                $bar->remove_node('assetcleanup-manage-page-assets-dashboard');
                add_action('wp_footer', array(FrontendManagerFrame::class, 'navigationScript'), PHP_INT_MAX);
                return;
            }
        }

        // Keep the existing page-specific Dashboard destination when available.
        if ( ! $bar->get_node('assetcleanup-manage-page-assets-dashboard') ) {
            $bar->remove_node('assetcleanup-jump-to-assets-list');
            $bar->add_node(array(
                'parent' => 'assetcleanup-parent',
                'id'     => 'assetcleanup-manage-page-assets-dashboard',
                'title'  => esc_html__('Open CSS/JS Manager in Dashboard', 'wp-asset-clean-up'),
                'href'   => admin_url('admin.php?page=' . WPACU_PLUGIN_ID . '_assets_manager'),
                'meta'   => array('target' => '_blank', 'rel' => 'noopener')
            ));
        }
    }

    /**
     * @param $unloadedAssetsLists
     *
     * @return array
     */
    public static function filterUnloadedAssetsLists($unloadedAssetsLists)
    {
        // Do not print any irrelevant data from the Pro version such as hardcoded CSS/JS
        if (isset($unloadedAssetsLists['styles']) && is_array($unloadedAssetsLists['styles'])) {
            $unloadedAssetsLists['styles'] = array_filter($unloadedAssetsLists['styles'], function ($value) {
                return strpos($value, 'wpacu_hardcoded_style_') !== 0;
            });
        }

        if (isset($unloadedAssetsLists['scripts']) && is_array($unloadedAssetsLists['scripts'])) {
            $unloadedAssetsLists['scripts'] = array_filter($unloadedAssetsLists['scripts'], function ($value) {
                return strpos($value, 'wpacu_hardcoded_script_') !== 0;
            });
        }

        return $unloadedAssetsLists;
    }

    /**
     * @param $wp_admin_bar
     *
     * @return void
     */
    public static function addSupportForumLink($wp_admin_bar)
    {
        $wp_admin_bar->add_menu(array(
            'parent' => 'assetcleanup-parent',
            'id'     => 'assetcleanup-support-forum',
            'title'  => esc_html__('Support Forum', 'wp-asset-clean-up'),
            'href'   => 'https://wordpress.org/support/plugin/wp-asset-clean-up',
            'meta'   => array('target' => '_blank')
        ));
    }
}
