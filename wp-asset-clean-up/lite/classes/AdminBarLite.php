<?php
namespace WpAssetCleanUpLite;

use WpAssetCleanUp\AssetsManager;
use WpAssetCleanUp\FrontendManagerFrame;
use WpAssetCleanUp\Main;
use WpAssetCleanUp\Misc;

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
                add_action('wp_footer', array(__CLASS__, 'navigationScript'), PHP_INT_MAX);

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
     * Show progress while the toolbar shortcut opens or scrolls to the manager.
     *
     * @return void
     */
    public static function navigationScript()
    {
        ?>
        <style <?php echo Misc::getStyleTypeAttribute(); ?> data-wpacu-own-inline-style="true">
            #wpadminbar #wp-admin-bar-assetcleanup-parent > .ab-sub-wrapper[aria-busy="true"] {
                display: block;
                cursor: progress;
            }
            #wp-admin-bar-assetcleanup-parent > .ab-sub-wrapper[aria-busy="true"] > .ab-submenu {
                opacity: .35;
                pointer-events: none;
            }
            #wp-admin-bar-assetcleanup-parent > .ab-sub-wrapper[aria-busy="true"]::after {
                content: "";
                position: absolute;
                top: 50%;
                left: 50%;
                width: 28px;
                height: 28px;
                box-sizing: border-box;
                margin: -14px 0 0 -14px;
                border: 3px solid #53656a;
                border-top-color: #83dce4;
                border-radius: 50%;
                pointer-events: none;
                animation: wpacu-optimize-page-spin .8s linear infinite;
            }
            @keyframes wpacu-optimize-page-spin { to { transform: rotate(360deg); } }
            @media (prefers-reduced-motion: reduce) {
                #wp-admin-bar-assetcleanup-parent > .ab-sub-wrapper[aria-busy="true"]::after { animation: none; }
            }
        </style>
        <?php
        FrontendManagerFrame::navigationScript();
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
