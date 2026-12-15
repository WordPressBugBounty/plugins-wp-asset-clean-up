<?php
/** @noinspection OffsetOperationsInspection */

use WpAssetCleanUp\Admin\MainAdmin;

if ( ! isset($data) ) {
    exit(); // no direct access
}

$assetTypes = array('styles', 'scripts'); // default
$ruleLists  = array('load_exceptions_per_page', 'load_exceptions_post_type', 'handle_load_logged_in');

if (defined('WPACU_PRO_PLUGIN_VERSION')) {
    $ruleLists[] = 'handle_unload_via_tax';
    $ruleLists[] = 'unloads_regex_matches';
    $ruleLists[] = 'load_exceptions_regex_matches';
    $ruleLists[] = 'load_exceptions_post_type_via_tax_matches';
    $ruleLists[] = 'load_exceptions_via_tax_type_matches';
    $ruleLists[] = 'load_exceptions_via_author_type_matches';
}

foreach ($assetTypes as $assetType) {
    $assetTypeS = substr($assetType, 0, -1); // "styles" to "style" & "scripts" to "script"
    $assetTypeAbbr = $assetType === 'styles' ? 'css' : 'js';

    $allAssets      = $data['all'][$assetType];
    $allAssetsFinal = $data['unloaded_'.$assetTypeAbbr.'_handles'] = array();

    // Index each list once. Numeric handles such as "01" and "1" are distinct keys.
    $bulkType      = isset($data['bulk_unloaded_type']) ? $data['bulk_unloaded_type'] : false;
    $bulkHandles   = $bulkType && isset($data['bulk_unloaded'][$bulkType][$assetType]) && is_array($data['bulk_unloaded'][$bulkType][$assetType])
        ? array_fill_keys($data['bulk_unloaded'][$bulkType][$assetType], true) : array();
    $pageHandles   = isset($data['current_unloaded_page_level'][$assetType]) && is_array($data['current_unloaded_page_level'][$assetType])
        ? array_fill_keys($data['current_unloaded_page_level'][$assetType], true) : array();
    $globalHandles = isset($data['global_unload'][$assetType]) && is_array($data['global_unload'][$assetType])
        ? array_fill_keys($data['global_unload'][$assetType], true) : array();
    $allHandles    = isset($data['current_unloaded_all'][$assetType]) && is_array($data['current_unloaded_all'][$assetType])
        ? array_fill_keys($data['current_unloaded_all'][$assetType], true) : array();

    $ruleHandles = array();

    foreach ($ruleLists as $ruleList) {
        if ( ! empty($data[$ruleList][$assetType]) && is_array($data[$ruleList][$assetType]) ) {
            $ruleHandles[$ruleList] = array_fill_keys($data[$ruleList][$assetType], true);
        }
    }

    foreach ($allAssets as $obj) {
        $row        = array();
        $row['obj'] = $obj;

        // e.g. Unload on this page, Unload on all 404 pages, etc.
        $activePageLevel = isset($pageHandles[$obj->handle]);

        $row['class']   = $activePageLevel ? 'wpacu_not_load' : '';
        $row['checked'] = $activePageLevel ? 'checked="checked"' : '';

        /*
         * $row['is_group_unloaded'] is only used to apply a red background in the asset's area to point out that the style is unloaded
         * is set to `true` if either the asset is unloaded everywhere or it's unloaded on a group of pages (such as all pages belonging to 'page' post type)
        */
        $row['global_unloaded'] = $row['is_post_type_unloaded'] = $row['is_load_exception_per_page'] = $row['is_group_unloaded'] = false;

        // Mark it as unloaded - Everywhere
        if ( ! $row['class'] && isset($globalHandles[$obj->handle]) ) {
            $row['global_unloaded'] = $row['is_group_unloaded'] = true;
        }

        // Mark it as unloaded - for the Current Post Type
        if (isset($bulkHandles[$obj->handle])) {
            $row['is_group_unloaded'] = true;

            if ($data['bulk_unloaded_type'] === 'post_type') {
                $row['is_post_type_unloaded'] = true;
            }
        }

        $isLoadExceptionPerPage              = isset($ruleHandles['load_exceptions_per_page'][$obj->handle]);
        $isLoadExceptionForCurrentPostType   = isset($ruleHandles['load_exceptions_post_type'][$obj->handle]);
        $isUnloadRegExMatch                  = isset($ruleHandles['unloads_regex_matches'][$obj->handle]);
        $isLoadExceptionRegExMatch           = isset($ruleHandles['load_exceptions_regex_matches'][$obj->handle]);
        $isLoadExceptionForCurrentPostViaTax = isset($ruleHandles['load_exceptions_post_type_via_tax_matches'][$obj->handle]);
        $isLoadExceptionForCurrentTaxType    = isset($ruleHandles['load_exceptions_via_tax_type_matches'][$obj->handle]);
        $isLoadExceptionAuthorType           = isset($ruleHandles['load_exceptions_via_author_type_matches'][$obj->handle]);

        $row['is_load_exception_per_page']  = $isLoadExceptionPerPage;
        $row['is_load_exception_post_type'] = $isLoadExceptionForCurrentPostType;
        $row['is_load_exception_logged_in'] = isset($ruleHandles['handle_load_logged_in'][$obj->handle]);

        if (defined('WPACU_PRO_PLUGIN_VERSION')) {
            $row['is_marked_for_tax_unload']         = isset($ruleHandles['handle_unload_via_tax'][$obj->handle]);
            $row['is_load_exception_via_tax_type']    = $isLoadExceptionForCurrentTaxType;
            $row['is_load_exception_via_author_type'] = $isLoadExceptionAuthorType;
        }

        $isLoadException = $isLoadExceptionPerPage || $isLoadExceptionForCurrentPostType
           /* [wpacu_pro] */
           || $isLoadExceptionRegExMatch
           || $isLoadExceptionForCurrentPostViaTax
           || $isLoadExceptionForCurrentTaxType
           || $isLoadExceptionAuthorType
           /* [/wpacu_pro] */;

        $isLoadException = apply_filters('wpacu_internal_asset_row_load_exception', $isLoadException, $row['obj']->handle, $assetType);

        // No load exception to any kind and a bulk unload rule is applied? Append the CSS class for unloading
        if ( ! $isLoadException && ( $row['is_group_unloaded']
            /* [wpacu_pro] */
            || $isUnloadRegExMatch
            /* [/wpacu_pro] */
        ) ) {
            $row['class'] .= ' wpacu_not_load';
        }

        // Probably most reliable to use to check the unloaded styles; it might be the only one used in future plugin versions
        if ( ! $isLoadException &&
             isset($allHandles[$obj->handle]) &&
             strpos($row['class'], 'wpacu_not_load') === false) {
            $row['class'] .= ' wpacu_not_load';
        }

        if (strpos($row['class'], 'wpacu_not_load') !== false) {
            // Actually unloaded assets, not just marked for unloading
            $data['unloaded_'.$assetTypeAbbr.'_handles'][] = $row['obj']->handle;
        }

        if ($assetType === 'scripts') {
            foreach (array('data', 'before', 'after') as $extraKey) {
                // "data": CDATA added via wp_localize_script()
                // "before" / "after" the tag inline content added via wp_add_inline_script()
                $row['extra_' . $extraKey . '_js'] = (is_object($row['obj']->extra) && isset($row['obj']->extra->{$extraKey})) ? $row['obj']->extra->{$extraKey} : false;

                if ( ! $row['extra_' . $extraKey . '_js']) {
                    $row['extra_' . $extraKey . '_js'] = (is_array($row['obj']->extra) && isset($row['obj']->extra[$extraKey])) ? $row['obj']->extra[$extraKey] : false;
                }
            }
        } else {
            $row['extra_data_css_list'] = ( is_object( $row['obj']->extra ) && isset( $row['obj']->extra->after ) ) ? $row['obj']->extra->after : array();

            if ( ! $row['extra_data_css_list'] ) {
                $row['extra_data_css_list'] = ( is_array( $row['obj']->extra ) && isset( $row['obj']->extra['after'] ) ) ? $row['obj']->extra['after'] : array();
            }
        }

        $row['class'] .= ' '.$assetTypeS.'_' . $row['obj']->handle;

        $row['asset_type'] = $assetType;

        $allAssetsFinal[$obj->handle] = $row;
    }

    foreach ($allAssetsFinal as $assetHandle => $row) {
        $data['row'] = $row;

        // Load Template
        $parseTemplate = MainAdmin::instance()->parseTemplate(
            '/meta-box-loaded-assets/_asset-single-row',
            $data,
            false,
            true
        );

        $templateRowOutput = $parseTemplate['output'];
        $data              = $parseTemplate['data'];

        $uniqueHandle = $row['obj']->handle;

        if (array_key_exists($uniqueHandle, $data['rows_assets'])) {
            $uniqueHandle .= 1; // make sure each key is unique
        }

        if (isset($data['rows_by_location']) && $data['rows_by_location']) {
            $data['rows_assets']
            [$row['obj']->locationMain] // 'plugins', 'themes' etc.
            [$row['obj']->locationChild] // Theme/Plugin Title
            [$uniqueHandle]
            [$assetTypeS] = $templateRowOutput;
        } elseif (isset($data['rows_by_position']) && $data['rows_by_position']) {
            $handlePosition = defined('WPACU_PRO_PLUGIN_VERSION') && isset($row['obj']->position_new) && $row['obj']->position_new
                ? $row['obj']->position_new
                : $row['obj']->position;

            $data['rows_assets']
            [$handlePosition] // 'head', 'body'
            [$uniqueHandle]
            [$assetTypeS] = $templateRowOutput;
        } elseif (isset($data['rows_by_preload']) && $data['rows_by_preload']) {
            $preloadStatus = $row['obj']->preload_status;

            $data['rows_assets']
            [$preloadStatus] // 'preloaded', 'not_preloaded'
            [$uniqueHandle]
            [$assetTypeS] = $templateRowOutput;
        } elseif (isset($data['rows_by_parents']) && $data['rows_by_parents']) {
            $childHandles = isset($data['all_deps']['parent_to_child'][$assetType][$row['obj']->handle]) ? $data['all_deps']['parent_to_child'][$assetType][$row['obj']->handle] : array();

            if ( ! empty($childHandles)) {
                $handleStatus = 'parent';
            } elseif (isset($row['obj']->deps) && ! empty($row['obj']->deps)) {
                $handleStatus = 'child';
            } else {
                $handleStatus = 'independent';
            }

            $data['rows_assets']
            [$handleStatus] // 'parent', 'child', 'independent'
            [$uniqueHandle]
            [$assetType] = $templateRowOutput;
        } elseif (isset($data['rows_by_loaded_unloaded']) && $data['rows_by_loaded_unloaded']) {
            if (isset($allHandles[$row['obj']->handle])) {
                $handleStatus = 'unloaded';
            } else {
                $handleStatus = ( strpos( $row['class'], 'wpacu_not_load' ) !== false ) ? 'unloaded' : 'loaded';
            }

            $data['rows_assets']
            [$handleStatus] // 'loaded', 'unloaded'
            [$uniqueHandle]
            [$assetTypeS] = $templateRowOutput;
        } elseif (isset($data['rows_by_size']) && $data['rows_by_size']) {
            $sizeStatus = (isset($row['obj']->size_raw) && is_int($row['obj']->size_raw)) ? 'with_size' : 'external_na';

            $data['rows_assets']
            [$sizeStatus] // 'with_size', 'external_na'
            [$uniqueHandle]
            [$assetTypeS] = $templateRowOutput;

            if ($sizeStatus === 'with_size') {
                // Associated the handle with the raw size of the file
                $data['handles_sizes'][$uniqueHandle] = $row['obj']->size_raw;
            }
        } elseif (isset($data['rows_by_rules']) && $data['rows_by_rules']) {
            $ruleStatus = (isset($data['row']['at_least_one_rule_set']) && $data['row']['at_least_one_rule_set']) ? 'with_rules' : 'with_no_rules';
            $data['rows_assets']
            [$ruleStatus] // 'with_rules', 'with_no_rules'
            [$uniqueHandle]
            [$assetTypeS] = $templateRowOutput;
        } elseif (isset($data['rows_by_asset_type']) && $data['rows_by_asset_type']) {
            $data['rows_assets']
            [$assetType] // 'styles', 'scripts' (default view)
            [$uniqueHandle]
            [$assetTypeS] = $templateRowOutput;
        } else {
            $data['rows_assets']
            ['all'] // all styles & scripts printed in one list
            [$uniqueHandle]
            [$assetTypeS] = $templateRowOutput;
        }
    }
}

