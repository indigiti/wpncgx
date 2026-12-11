<?php
/** Explicitly approved public read models; never export raw private snapshots. */
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;

final class PublicDelivery {
    public const REFRESH = 'ncg_public_snapshot_refresh';
    private static array $locks = [];

    public static function configured(): ?PublicBundle {
        if (!defined('NCG_PUBLIC_SNAPSHOTS') || NCG_PUBLIC_SNAPSHOTS !== true ||
            !SnapshotEngine::enabled()) return null;
        $storage = SnapshotStorage::configured();
        return $storage ? PublicBundle::open($storage->directory()) : null;
    }

    public static function boot(): void {
        if (!defined('NCG_PUBLIC_SNAPSHOTS') || NCG_PUBLIC_SNAPSHOTS !== true) return;
        add_filter('cron_schedules', [self::class,'interval']);
        add_action(self::REFRESH,[self::class,'refresh_scheduled']);
        add_filter('wp_insert_post_data',[self::class,'before_insert'],1,2);
        add_action('before_delete_post',[self::class,'before_delete'],1,2);
        add_action('publish_future_post',[self::class,'before_id'],1,1);
        // Revoke on post changes that bypass wp_insert_post_data, and on term/meta updates.
        add_action('clean_post_cache',[self::class,'after_change'],1,2);
        add_action('set_object_terms',[self::class,'before_id'],1,1);
        foreach (['created_term','edited_term','delete_term'] as $hook)
            add_action($hook,[self::class,'revoke_for_request'],1,0);
        foreach (['add_post_metadata','update_post_metadata','delete_post_metadata'] as $hook)
            add_filter($hook,[self::class,'before_meta'],1,2);
        add_action('shutdown',[self::class,'release'],PHP_INT_MAX);
    }

    public static function interval(array $s): array {
        $s['ncg_public_minute']=['interval'=>60,'display'=>'NCG public snapshot minute'];
        return $s;
    }

    public static function schedule(): void {
        if (self::configured() && !wp_next_scheduled(self::REFRESH))
            wp_schedule_event(time()+5,'ncg_public_minute',self::REFRESH);
    }

    public static function before_insert(array $data,array $postarr): array {
        if (($data['post_type']??'')==='post' || (!empty($postarr['ID']) && get_post_type((int)$postarr['ID'])==='post')) self::revoke_for_request();
        return $data;
    }
    public static function before_delete(int $id,$post): void {
        if ($post instanceof \WP_Post && $post->post_type==='post') self::revoke_for_request();
    }
    public static function before_id(int $id): void {
        if (get_post_type($id)==='post') self::revoke_for_request();
    }
    public static function before_meta($check,int $id) {
        self::before_id($id);
        return $check;
    }
    public static function after_change(int $id,$post): void { self::before_delete($id,$post); }

    /** Acquire writer lock before mutation; readers fail closed until shutdown.
     * If storage cannot revoke, reject the mutation rather than serve old public data.
     */
    public static function revoke_for_request(): void {
        if (!SnapshotEngine::enabled()) return;
        $bundle=self::configured();
        if (!$bundle) {
            wp_die('Public snapshot storage unavailable. Disable the public route before publishing.',503);
        }
        $id=get_current_blog_id();
        if (isset(self::$locks[$id])) return;
        $fp=$bundle->lock(true);
        if (!$fp || !$bundle->revoke()) {
            if ($fp) fclose($fp);
            wp_die('Public snapshot revocation busy or failed. Retry the change.',503);
        }
        self::$locks[$id]=$fp;
    }

    public static function release(): void {
        foreach (self::$locks as $fp) fclose($fp);
        self::$locks=[];
    }

    /** Worker: one bounded public dataset, explicit per-post export approval. */
    /** WordPress actions discard return values; preserve bool for direct consumers. */
    public static function refresh_scheduled(): void { self::refresh(); }

    public static function refresh(): bool {
        $bundle=self::configured();
        if (!$bundle) return false;
        $fp=$bundle->lock(true);
        if (!$fp) return false;
        try {
            $posts=get_posts(['post_type'=>'post','post_status'=>'publish','has_password'=>false,
                'posts_per_page'=>50,'ignore_sticky_posts'=>true,'no_found_rows'=>true,
                'orderby'=>['date'=>'DESC','ID'=>'DESC']]);
            $articles=[]; $categories=[];
            foreach ($posts as $post) {
                if (!$post instanceof \WP_Post || $post->post_type!=='post' ||
                    $post->post_status!=='publish' || $post->post_password!=='') continue;
                // An integrator explicitly selects PUBLIC plain text. No default export.
                $payload=apply_filters('ncg_snapshot_public_payload',null,$post);
                if (!is_array($payload) || !is_string($payload['title']??null)) continue;
                $row=['id'=>(int)$post->ID,'url'=>esc_url_raw(get_permalink($post)),
                    'title'=>wp_strip_all_tags($payload['title']),
                    'excerpt'=>wp_strip_all_tags(is_string($payload['excerpt']??null)?$payload['excerpt']:''),
                    'content'=>wp_strip_all_tags(is_string($payload['content']??null)?$payload['content']:''),
                    'modified_gmt'=>$post->post_modified_gmt];
                if (strlen($row['title'])>4096 || strlen($row['excerpt'])>16384 ||
                    strlen($row['content'])>65536 || !$row['url']) continue;
                $articles[]=$row;
                foreach (wp_get_post_categories($post->ID) as $category) {
                    $categories[(string)(int)$category][]=(int)$post->ID;
                }
            }
            return $bundle->publish(['articles'=>$articles,'categories'=>(object)$categories,
                'homepage'=>array_column(array_slice($articles,0,20),'id')]);
        } finally { fclose($fp); }
    }

    public static function disable(): bool {
        wp_clear_scheduled_hook(self::REFRESH);
        $storage=SnapshotStorage::configured();
        if (!$storage) return !defined('NCG_PUBLIC_SNAPSHOTS') || NCG_PUBLIC_SNAPSHOTS!==true;
        $bundle=PublicBundle::open($storage->directory());
        if (!$bundle) return false;
        if (isset(self::$locks[get_current_blog_id()])) return $bundle->revoke();
        $fp=$bundle->lock(true);
        if (!$fp) return false;
        try { return $bundle->revoke(); } finally { fclose($fp); }
    }
}
