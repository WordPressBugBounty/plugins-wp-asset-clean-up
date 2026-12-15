<?php
namespace WpAssetCleanUpLite;

use WpAssetCleanUp\Main;
use WpAssetCleanUp\Misc;

/**
 * Lite-only front-end callbacks for the shared MainFront class, registered through its internal filters.
 */
class MainFrontLite
{
    /**
     * @param bool $shouldStop
     *
     * @return bool
     */
    public function shouldStopSetVarsAfterUpdate($shouldStop)
    {
        if ( ! Main::instance()->isUpdateable ) {
            return true;
        }

        return $shouldStop;
    }

    /**
     * @param bool   $useGlobalUnloadOnly
     * @param string $assetType
     * @param array  $globalUnload
     *
     * @return bool
     */
    public function useGlobalUnloadOnly($useGlobalUnloadOnly, $assetType, $globalUnload)
    {
        $nonAssetConfigPage = ! Main::instance()->isUpdateable && ! Misc::getShowOnFront();

        if ($nonAssetConfigPage && ! empty($globalUnload[$assetType])) {
            return true;
        }

        return $useGlobalUnloadOnly;
    }
}
