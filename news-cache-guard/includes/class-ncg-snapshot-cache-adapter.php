<?php
/** Optional URL-scoped Cloudflare purge. Breeze retains its own page-cache ownership. */
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;

final class SnapshotCacheAdapter {
    public const EVENT='ncg_snapshot_edge_purge';
    private static array $previous = [];
    public static function boot(): void {
        add_action(self::EVENT,[self::class,'run'],10,2);
        if (!defined('NCG_SNAPSHOT_DIR')) return;
        add_action('pre_post_update',[self::class,'capture_previous'],5,1);
        add_filter('breeze_purge_post_cache_urls',[self::class,'breeze_urls'],10,3);
    }
    public static function capture_previous(int $id): void {
        if (!SnapshotEngine::enabled()) return;
        $post=get_post($id);
        if (!$post instanceof \WP_Post || $post->post_type!=='post' || $post->post_status!=='publish') return;
        $urls=[get_permalink($post)];
        foreach (wp_get_post_categories($id) as $term) {
            $url=get_category_link((int)$term);
            if (is_string($url)) $urls[]=$url;
        }
        self::$previous[get_current_blog_id().':'.$id]=self::urls($urls);
    }

    public static function previous(int $id): array {
        return self::$previous[get_current_blog_id().':'.$id]??[];
    }

    /** Extend Breeze's own targeted URL set; never launch a duplicate purge. */
    public static function breeze_urls($urls,$id,$backend=null) {
        if (!is_array($urls) || !is_numeric($id)) return $urls;
        return array_values(array_unique(array_merge($urls,self::previous((int)$id))));
    }

    public static function configured(): bool {
        return defined('NCG_CF_ZONE') && is_string(NCG_CF_ZONE) &&
            preg_match('/^[a-f0-9]{32}$/iD',NCG_CF_ZONE) &&
            defined('NCG_CF_TOKEN') && is_string(NCG_CF_TOKEN) && NCG_CF_TOKEN!=='';
    }
    public static function urls(array $urls): array {
        $host=wp_parse_url(home_url('/'),PHP_URL_HOST);
        return array_slice(array_values(array_unique(array_filter($urls,static function($url) use($host): bool {
            return is_string($url) && strlen($url)<=2048 &&
                in_array(wp_parse_url($url,PHP_URL_SCHEME),['http','https'],true) &&
                wp_parse_url($url,PHP_URL_HOST)===$host &&
                wp_parse_url($url,PHP_URL_USER)===null &&
                wp_parse_url($url,PHP_URL_PASS)===null &&
                wp_parse_url($url,PHP_URL_FRAGMENT)===null;
        }))),0,30);
    }
    public static function enqueue(array $urls): void {
        if (!self::configured() || !SnapshotEngine::enabled()) return;
        $urls=self::urls($urls);
        if (!$urls) return;
        sort($urls);
        if (!wp_next_scheduled(self::EVENT,[$urls,0]))
            wp_schedule_single_event(time()+5,self::EVENT,[$urls,0]);
    }
    public static function run(array $urls,int $attempt=0): void {
        if (!self::configured() || !SnapshotEngine::enabled()) return;
        $urls=self::urls($urls);
        if (!$urls) return;
        $response=wp_remote_post('https://api.cloudflare.com/client/v4/zones/'.NCG_CF_ZONE.'/purge_cache',[
            'timeout'=>8,'redirection'=>0,
            'headers'=>['Authorization'=>'Bearer '.NCG_CF_TOKEN,'Content-Type'=>'application/json'],
            'body'=>wp_json_encode(['files'=>$urls]),
        ]);
        $body=is_wp_error($response)?null:json_decode(wp_remote_retrieve_body($response),true);
        $ok=!is_wp_error($response)&&wp_remote_retrieve_response_code($response)===200&&
            is_array($body)&&($body['success']??false)===true;
        update_option('ncg_snapshot_edge_status',['ok'=>$ok,'at'=>time(),'attempt'=>$attempt],false);
        if (!$ok && $attempt<3)
            wp_schedule_single_event(time()+60*(2**$attempt),self::EVENT,[$urls,$attempt+1]);
    }
    public static function disable(): void { wp_unschedule_hook(self::EVENT); }
}
