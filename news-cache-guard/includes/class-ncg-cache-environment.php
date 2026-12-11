<?php
/**
 * Admin-only cache environment hints. No network calls, no cache mutation.
 * These signals are not evidence that any request was served from cache.
 */
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;

final class CacheEnvironment {
    /**
     * Cheap, read-only snapshot of THIS administrator PHP request so far.
     * These are not server CPU/RAM totals, frontend cache-hit measurements or
     * page-load benchmarks. No SQL, Redis or outbound requests are added.
     */
    public static function resource_snapshot(): array {
        $elapsed = '';
        if (isset($_SERVER['REQUEST_TIME_FLOAT']) && is_numeric($_SERVER['REQUEST_TIME_FLOAT'])) {
            $seconds = microtime(true) - (float)$_SERVER['REQUEST_TIME_FLOAT'];
            if ($seconds >= 0 && $seconds < 3600) {
                $elapsed = number_format($seconds * 1000, 1, '.', '') . ' ms';
            }
        }
        return [
            'elapsed' => $elapsed !== '' ? $elapsed : 'Unavailable',
            'memory' => number_format(memory_get_usage(true) / 1048576, 1, '.', '') . ' MiB',
            'peak' => number_format(memory_get_peak_usage(true) / 1048576, 1, '.', '') . ' MiB',
            'queries' => function_exists('get_num_queries') ? (string)get_num_queries() : 'Unavailable',
            'object_cache' => function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache()
                ? 'External object cache configured' : 'No external object cache detected',
        ];
    }

    /**
     * Inspect stored sizes without loading option values into PHP or changing autoload.
     * Only an authorised, nonce-validated admin action should call this method.
     */
    public static function autoload_audit(): ?array {
        if (!current_user_can('manage_options')) return null;

        global $wpdb;
        // Core chooses the active autoload values (6.6+); older versions use yes.
        $flags = function_exists('wp_autoload_values_to_autoload')
            ? array_values(wp_autoload_values_to_autoload()) : ['yes'];
        if (!$flags) return ['bytes' => 0, 'count' => 0, 'largest' => []];
        $placeholders = implode(', ', array_fill(0, count($flags), '%s'));

        // Do not print raw database errors on the dashboard. Restore the caller's state.
        $previous = $wpdb->suppress_errors(true);
        try {
            $totals = $wpdb->get_row($wpdb->prepare(
                "SELECT COALESCE(SUM(OCTET_LENGTH(option_value)), 0) AS bytes, COUNT(*) AS option_count
                FROM {$wpdb->options} WHERE autoload IN ($placeholders)", $flags
            ), ARRAY_A);
            if (!is_array($totals) || $wpdb->last_error !== '') return null;

            $largest = [];
            if ((int) $totals['option_count'] > 0) {
                $largest = $wpdb->get_results($wpdb->prepare(
                    "SELECT option_name, OCTET_LENGTH(option_value) AS bytes
                    FROM {$wpdb->options} WHERE autoload IN ($placeholders)
                    ORDER BY bytes DESC, option_name ASC LIMIT 20", $flags
                ), ARRAY_A);
                if (!is_array($largest) || $wpdb->last_error !== '') return null;
            }

            return [
                'bytes' => (int) $totals['bytes'],
                'count' => (int) $totals['option_count'],
                'largest' => $largest,
            ];
        } finally {
            $wpdb->suppress_errors($previous);
        }
    }

    private static function active_plugins(): array {
        $active=(array)get_option('active_plugins',[]);
        if (function_exists('is_multisite') && is_multisite())
            $active=array_merge($active,array_keys((array)get_site_option('active_sitewide_plugins',[])));
        return $active;
    }

    /** Configuration evidence only; does not connect, ping, scan or flush Redis. */
    public static function object_cache(): array {
        $active=self::active_plugins();
        $external=function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache();
        global $wp_object_cache;
        $runtime=is_object($wp_object_cache)?get_class($wp_object_cache):'';
        $pro=defined('ObjectCachePro\Version') ||
            strpos($runtime,'ObjectCachePro\\')===0 || strpos($runtime,'RedisCachePro\\')===0;
        $redis=is_object($wp_object_cache) && is_callable([$wp_object_cache,'redis_status']);
        $name=$pro?'Object Cache Pro':($redis?'Redis Object Cache':'External object cache');
        if ($external && ($pro||$redis)) {
            $label=$name.' — external cache configured; connection unverified';
            if ($redis && !$pro) {
                // Redis Object Cache reports its existing connection state, no new ping.
                try {
                    $label=$name.($wp_object_cache->redis_status()?' — connection reported active':' — connection reported unavailable');
                } catch (\Throwable $e) { /* retain unverified state */ }
            }
        } elseif ($external) {
            $label='External object cache configured — backend unverified';
        } elseif ($pro || in_array('object-cache-pro/object-cache-pro.php',$active,true) ||
            in_array('redis-cache/redis-cache.php',$active,true)) {
            $label='Redis/Object Cache Pro plugin detected — external object cache not active';
        } else {
            $label='No external object cache detected';
        }
        return ['label'=>$label,'external'=>$external];
    }

    /** Only configuration / untrusted header hints: never use these to grant access. */
    public static function varnish_hint(bool $breeze): string {
        $active=self::active_plugins();
        if ($breeze) {
            $option=get_option('breeze_varnish_cache',[]);
            if (is_array($option) && array_key_exists('auto-purge-varnish',$option)) {
                $v=$option['auto-purge-varnish'];
                if (in_array($v,[1,'1',true],true)) return 'Unverified — Breeze automatic Varnish purge configured ON';
                if (in_array($v,[0,'0',false],true)) return 'Unverified — Breeze automatic Varnish purge configured OFF';
            }
        }
        if (in_array('varnish-http-purge/varnish-http-purge.php',$active,true))
            return 'Unverified — proxy purge plugin detected';
        if (!empty($_SERVER['HTTP_X_VARNISH']) || stripos((string)($_SERVER['HTTP_VIA']??''),'varnish')!==false)
            return 'Unverified — Varnish request-header hint; confirm with hosting';
        return 'Unverified from PHP; inspect hosting cache and response headers';
    }

    /** Only active plugins, including network-active plugins. No file scan or remote request. */
    public static function providers(): array {
        $active=self::active_plugins();
        $known=[
            'litespeed-cache/litespeed-cache.php'=>'LiteSpeed Cache',
            'breeze/breeze.php'=>'Breeze',
            'wp-rocket/wp-rocket.php'=>'WP Rocket',
            'wp-super-cache/wp-cache.php'=>'WP Super Cache',
            'w3-total-cache/w3-total-cache.php'=>'W3 Total Cache',
            'flying-press/flying-press.php'=>'FlyingPress',
            'wp-fastest-cache/wpFastestCache.php'=>'WP Fastest Cache',
            'cache-enabler/cache-enabler.php'=>'Cache Enabler',
            'wp-optimize/wp-optimize.php'=>'WP-Optimize',
            'hummingbird-performance/wp-hummingbird.php'=>'Hummingbird',
            'sg-cachepress/sg-cachepress.php'=>'Speed Optimizer',
            'nitropack/main.php'=>'NitroPack',
            'swift-performance-lite/performance.php'=>'Swift Performance Lite',
            'swift-performance/performance.php'=>'Swift Performance',
            'wp-cloudflare-page-cache/wp-cloudflare-super-page-cache.php'=>'Super Page Cache',
        ];
        $found=[];
        foreach ($known as $file=>$label) if (in_array($file,$active,true)) $found[$file]=$label;
        // Runtime hook/constant is integration evidence, unlike a web-server header.
        if (defined('LSCWP_V') || has_action('litespeed_init')!==false)
            $found['litespeed-cache/litespeed-cache.php']='LiteSpeed Cache';
        return $found;
    }

    public static function provider_name(array $providers): string {
        if ($providers) return implode(' + ',array_values($providers));
        return 'No known active page-cache plugin';
    }

    public static function signals(?array $providers=null): array {
        $software=(string)($_SERVER['SERVER_SOFTWARE']??'');
        if (stripos($software,'litespeed')!==false) $origin='LiteSpeed server header';
        elseif (stripos($software,'nginx')!==false) $origin='Nginx server header';
        elseif (stripos($software,'apache')!==false) $origin='Apache server header';
        else $origin='Not identified from PHP server headers';
        $providers=$providers??self::providers();
        $breeze=isset($providers['breeze/breeze.php']);
        $ls=isset($providers['litespeed-cache/litespeed-cache.php']);
        $legacy_litespeed=LiteSpeed::detected();
        $integration=$providers ? self::provider_name($providers).' — provider owns caching' :
            'No supported page-cache plugin detected';
        if ($breeze && $legacy_litespeed) $integration='LiteSpeed and Breeze signals detected — verify page cache owner';
        elseif ($breeze && count($providers)===1) $integration='Breeze detected — Breeze owns its cache settings and purges';
        elseif ($legacy_litespeed && !$providers) $integration='LiteSpeed integration detected';
        elseif ($ls && count($providers)===1) $integration='LiteSpeed integration detected';
        $result=[
            'provider'=>self::provider_name($providers),
            'origin'=>$origin,
            'integration'=>$integration,
            'litespeed'=>$legacy_litespeed?'LiteSpeed integration signal detected (HIT not verified)':'LiteSpeed integration not detected',
            'breeze'=>$breeze?'Breeze is listed as active':'Breeze not listed as active',
            'varnish'=>self::varnish_hint($breeze),
            'edge'=>'Unverified from PHP; inspect CDN response headers',
            'object_cache'=>self::object_cache()['label'],
            'dropin'=>defined('WP_CACHE') && WP_CACHE && defined('WP_CONTENT_DIR') && is_file(WP_CONTENT_DIR.'/advanced-cache.php')
                ? 'WordPress cache drop-in present (owner and HIT unverified)' : 'WordPress cache drop-in not confirmed',
        ];
        if ($breeze) {
            // Read only known scalar settings. Never expose tokens or rewrite provider configuration.
            $basic=get_option('breeze_basic_settings',[]);
            $varnish=get_option('breeze_varnish_cache',[]);
            $preload=get_option('breeze_preload_settings',[]);
            foreach (['page_cache'=>[$basic,'breeze-active'],'auto_purge'=>[$varnish,'auto-purge-varnish'],'link_preload'=>[$preload,'breeze-preload-links']] as $key=>$pair) {
                [$option,$field]=$pair;
                $value=is_array($option)?($option[$field]??null):null;
                $result[$key]=in_array($value,[1,'1',true],true)?'On (configured)':(in_array($value,[0,'0',false],true)?'Off (configured)':'Unknown');
            }
        }
        return $result;
    }
}
