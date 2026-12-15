<?php
namespace WpAssetCleanUp\Admin;

use WpAssetCleanUp\OptimiseAssets\HtmlCleanup;
use WpAssetCleanUp\OwnAssets;

/**
 * Provide the WordPress jQuery library to Asset CleanUp scripts that use it.
 */
class JqueryLoader
{
    /**
     * @var array Scripts in an Asset CleanUp dependency chain that uses jQuery.
     */
    private static $consumers = array();

    /**
     * @var bool
     */
    private static $delayed = false;

    /**
     * @var \WP_Scripts Parent document's registry. The block editor also prints a private registry.
     */
    private static $registry;

    /**
     * @var bool Whether a blocking library already received the browser-side availability check.
     */
    private static $fallbackChecked = false;

    /**
     * @var object|null A missing core registration supplied by us for this request.
     */
    private static $replacement;

    /**
     * @var array WordPress scripts used directly by the plugin.
     */
    private static $requested = array();

    /**
     * Mark a WordPress script handle as used directly by the plugin so its jQuery dependency chain is provided.
     *
     * @param string $handle
     *
     * @return void
     */
    public static function includeConsumer($handle)
    {
        self::$requested[$handle] = true;
    }

    /**
     * Prepare queued Asset CleanUp consumers without printing any WordPress dependency.
     *
     * @return void
     */
    public static function printForQueuedScripts()
    {
        global $wp_scripts;

        if (empty($wp_scripts->queue)) {
            return;
        }

        // Observe the head even when the first Asset CleanUp consumer is enqueued in the footer.
        self::$registry = $wp_scripts;
        add_filter('script_loader_tag', array(__CLASS__, 'filterScriptTag'), PHP_INT_MAX, 2);

        $seen = array();

        foreach ($wp_scripts->queue as $handle) {
            self::collectConsumers($wp_scripts, $handle, false, $seen);
        }

        if ( ! self::$consumers ) {
            return;
        }

        self::printLibrary();

        if (self::$delayed) {
            self::keepDelayedConsumersPrintable();
        }
    }

    /**
     * Older admin concatenators bypass script_loader_tag for bundled dependencies.
     *
     * @return void
     */
    private static function keepDelayedConsumersPrintable()
    {
        global $wp_version;

        // WordPress 7.2 removed admin script concatenation and deprecated in_default_dir().
        if ( ! is_admin() || version_compare((string)$wp_version, '7.2-alpha', '>=') ) {
            return;
        }

        $scripts = self::$registry;

        foreach (array_keys(self::$consumers) as $handle) {
            if ( ! isset($scripts->registered[$handle]) || in_array($handle, $scripts->done, true) ) {
                continue;
            }

            $src = $scripts->registered[$handle]->src;

            if ($src && $scripts->in_default_dir($src) && ! $scripts->get_data($handle, 'before') && ! $scripts->get_data($handle, 'after')) {
                wp_add_inline_script($handle, '/* Asset CleanUp jQuery dependency. */', 'before');
            }
        }
    }

    /**
     * Recursively check whether a script depends on jQuery and record the plugin scripts that do.
     *
     * @param \WP_Scripts $scripts
     * @param string      $handle
     * @param bool        $forPlugin
     * @param array       &$seen
     *
     * @return bool
     */
    private static function collectConsumers($scripts, $handle, $forPlugin, &$seen)
    {
        if (in_array($handle, array('jquery', 'jquery-core', 'jquery-migrate'), true)) {
            if ($forPlugin) {
                self::$requested[$handle] = true;
            }
            return true;
        }

        $forPlugin = $forPlugin || isset(self::$requested[$handle]) || strpos($handle, WPACU_PLUGIN_ID . '-') === 0 || strpos($handle, 'wpacu-') === 0;
        $context   = (int)$forPlugin;

        if (isset($seen[$context][$handle])) {
            return $seen[$context][$handle];
        }

        $seen[$context][$handle] = false;

        if (isset($scripts->registered[$handle])) {
            foreach ($scripts->registered[$handle]->deps as $dependency) {
                if (self::collectConsumers($scripts, $dependency, $forPlugin, $seen)) {
                    $seen[$context][$handle] = true;
                }
            }
        }
        if ($forPlugin && $seen[$context][$handle]) {
            self::$consumers[$handle] = true;
        }
        return $seen[$context][$handle];
    }

    /**
     * Keep each delayed consumer's
     * inline-before, external script and inline-after together in registry order.
     *
     * @param string $tag
     * @param string $handle
     *
     * @return string
     */
    public static function filterScriptTag($tag, $handle)
    {
        global $wp_scripts;

        if ($wp_scripts !== self::$registry || ! isset($wp_scripts->registered['jquery'])) {
            return $tag;
        }

        $jquery  = $wp_scripts->registered['jquery'];
        $primary = $jquery->src && ! in_array('jquery-core', $jquery->deps, true) ? 'jquery' : 'jquery-core';

        if ($handle === $primary) {
            self::$delayed = HtmlCleanup::removeTemporaryAttributes($tag, array('SCRIPT' => array('async', 'defer'))) !== $tag;

            if ( ! self::$consumers ) {
                return $tag;
            }

            // Older admin concatenators buffer a custom jQuery URL after load-scripts.php,
            // even if the bundle contains Migrate. Use core's own flush at this boundary.
            if (is_admin() && $wp_scripts->do_concat) {
                _print_scripts();
                $wp_scripts->reset();
            }

            if ($wp_scripts->registered[$handle] === self::$replacement && $tag !== '') {
                // A theme may already have loaded jQuery outside the WordPress registry.
                $tag = self::printTagIfMissing($tag);
            }

            if (self::$delayed) {
                self::keepDelayedConsumersPrintable();
                return $tag;
            }

            self::$fallbackChecked = true;
            return $tag . self::fallbackTag($wp_scripts->registered[$handle]->src);
        }

        if ($tag === '' || ! isset(self::$consumers[$handle])) {
            return $tag;
        }

        if (self::$delayed) {
            return '<template>' . $tag . '</template>' . OwnAssets::getInlineScriptTag(
                'window.wpacuQueueJqueryScripts(document.currentScript.previousElementSibling);'
            );
        }

        // A bundled or previously printed library may never have passed through this filter.
        if ( ! self::$fallbackChecked ) {
            self::$fallbackChecked = true;
            $primarySrc = isset($wp_scripts->registered[$primary]) ? $wp_scripts->registered[$primary]->src : '';
            return self::fallbackTag($primarySrc) . $tag;
        }

        return $tag;
    }

    /**
     * Restore missing registrations required by our scripts. WordPress prints them in dependency order.
     *
     * @return void
     */
    public static function printLibrary()
    {
        $scripts = wp_scripts();
        $folder  = 'js/jquery/';

        if ( ! isset($scripts->registered['jquery']) ) {
            wp_register_script('jquery', false, array('jquery-core', 'jquery-migrate'));
        }

        $jquery = $scripts->registered['jquery'];

        if (( ! $jquery->src || in_array('jquery-core', $jquery->deps, true)) && ! isset($scripts->registered['jquery-core'])) {
            $minFile = is_file(ABSPATH . WPINC . '/' . $folder . 'jquery.min.js') ? 'jquery.min.js' : 'jquery.js';
            wp_register_script('jquery-core', includes_url($folder . $minFile));
            self::$replacement = $scripts->registered['jquery-core'];
        }

        if (isset(self::$requested['jquery-migrate']) || (isset(self::$requested['jquery']) && in_array('jquery-migrate', $jquery->deps, true))) {
            if ( ! isset($scripts->registered['jquery-migrate']) ) {
                wp_register_script('jquery-migrate', includes_url($folder . 'jquery-migrate.min.js'), array('jquery-core'));
            }

            self::$consumers['jquery-migrate'] = true;
        }

        self::printReadyHelper();
    }

    /**
     * Also used by the isolated front-end manager, which has its own document.
     *
     * @param string|false $primarySrc
     *
     * @return string
     */
    public static function fallbackTag($primarySrc)
    {
        $folder      = 'js/jquery/';
        $minFile     = is_file(ABSPATH . WPINC . '/' . $folder . 'jquery.min.js') ? 'jquery.min.js' : 'jquery.js';
        $primaryPath = wp_parse_url($primarySrc, PHP_URL_PATH);
        $file        = basename((string)$primaryPath) === 'jquery.min.js' && is_file(ABSPATH . WPINC . '/' . $folder . 'jquery.js')
            ? 'jquery.js' : $minFile;
        $url = includes_url($folder . $file);
        $tag = function_exists('wp_get_script_tag')
            ? wp_get_script_tag(array('src' => $url))
            : '<script src="' . esc_url($url) . '"></script>';

        return self::printTagIfMissing($tag);
    }

    /**
     * @param string $tag Library tag to load if the browser has no usable jQuery.
     *
     * @return string
     */
    private static function printTagIfMissing($tag)
    {
        // A dynamically appended script would race the inline code that follows this tag.
        $encodedTag = wp_json_encode($tag, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        return OwnAssets::getInlineScriptTag(
            'if (document.readyState === "loading" && !(window.jQuery && window.jQuery.fn && window.jQuery.fn.jquery)) { document.write(' . $encodedTag . '); }'
        );
    }

    /**
     * Standalone inline features can wait for an intentionally deferred library.
     * Share a single recovery request among their DOM-ready callbacks.
     */
    public static function printReadyHelper()
    {
        static $printed = false;
        if ($printed) {
            return;
        }
        $printed = true;

        $folder       = 'js/jquery/';
        $file         = is_file(ABSPATH . WPINC . '/' . $folder . 'jquery.js') ? 'jquery.js' : 'jquery.min.js';
        $url          = wp_json_encode(includes_url($folder . $file), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $alternate    = is_file(ABSPATH . WPINC . '/' . $folder . 'jquery.min.js') ? includes_url($folder . 'jquery.min.js') : '';
        $alternateUrl = wp_json_encode($alternate, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $script       = <<<JS
(function () {
    var callbacks = [], scripts = [], loading = false, recovering = false;
    var domReady = document.readyState === 'complete';
    var nonce = document.currentScript && document.currentScript.nonce;

    function resume() {
        loading = false;
        drain();
    }

    function drain() {
        var jq = window.jQuery;
        if (loading || !domReady || (!scripts.length && !callbacks.length)) { return; }
        if (!(jq && jq.fn && jq.fn.jquery)) {
            if (recovering) { return; }
            // DOMContentLoaded waits for defer. Async scripts can finish later.
            if (document.readyState !== 'complete' && document.querySelector('script[async]#jquery-core-js, script[async]#jquery-js')) { return; }
            recovering = true;
            var fallback = document.createElement('script');
            var primary = document.getElementById('jquery-core-js') || document.getElementById('jquery-js');
            fallback.src = primary && primary.src && primary.src.split(/[?#]/)[0] === $url && $alternateUrl ? $alternateUrl : $url;
            if (nonce) { fallback.nonce = nonce; }
            fallback.onload = drain;
            fallback.onerror = function () { callbacks.length = scripts.length = 0; };
            document.head.appendChild(fallback);
            return;
        }

        loading = true;
        while (scripts.length) {
            var item = scripts.shift(), original = item.script;
            if (!item.anchor.parentNode) { continue; }
            var tag = document.createElement('script');
            Array.prototype.forEach.call(original.attributes, function (attr) {
                tag.setAttribute(attr.name, attr.value);
            });
            if (original.nonce) { tag.nonce = original.nonce; }
            tag.textContent = original.textContent;
            if (original.hasAttribute('src')) {
                tag.addEventListener('load', resume);
                tag.addEventListener('error', resume);
                item.anchor.parentNode.replaceChild(tag, item.anchor);
                return;
            }
            item.anchor.parentNode.replaceChild(tag, item.anchor);
        }
        loading = false;
        callbacks.splice(0).forEach(function (callback) { jq(callback); });
    }

    window.wpacuQueueJqueryScripts = function (template) {
        Array.prototype.forEach.call(template.content.querySelectorAll('script'), function (script) {
            var anchor = document.createComment('wpacu-script');
            script.parentNode.replaceChild(anchor, script);
            scripts.push({script: script, anchor: anchor});
        });
        template.parentNode.replaceChild(template.content, template);
        if (document.readyState !== 'loading') { drain(); }
    };
    window.wpacuJqueryReady = function (callback) {
        callbacks.push(callback);
        drain();
    };
    function ready() {
        domReady = true;
        drain();
    }
    document.addEventListener('DOMContentLoaded', ready);
    window.addEventListener('load', ready);
})();
JS;
        echo OwnAssets::getInlineScriptTag($script);
    }
}
