<?php
/** Opt-in private read models, no global query interception or public route. */
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;

final class SnapshotEngine {
    public const ENABLED = 'ncg_snapshot_enabled';
    public const REVISION = 'ncg_snapshot_revision';
    public const WARM = 'ncg_snapshot_warm';
    public const RECONCILE = 'ncg_snapshot_reconcile';
    public const APPLIED = 'ncg_snapshot_applied';
    public const PROGRESS = 'ncg_snapshot_warm_progress';
    public const LIST_TTL = 30;
    private static bool $booted = false;

    public static function enabled(): bool {
        return defined('NCG_SNAPSHOT_DIR') && (bool)get_option(self::ENABLED, false);
    }

    public static function boot(): void {
        if (self::$booted) return;
        self::$booted = true;
        add_action('admin_post_ncg_snapshot_settings', [self::class, 'save_settings']);
        add_action(self::WARM, [self::class, 'scheduled_warm']);
        add_action(self::RECONCILE, [self::class, 'reconcile']);
        add_filter('cron_schedules', static function(array $s): array {
            $s['ncg_snapshot_minute']=['interval'=>60,'display'=>'NCG snapshot retry'];
            return $s;
        });
        if (defined('WP_CLI') && WP_CLI) \WP_CLI::add_command('ncg snapshots', SnapshotCLI::class);
        if (!defined('NCG_SNAPSHOT_DIR')) return;
        add_action('clean_post_cache', [self::class, 'changed'], 10, 2);
        add_action('before_delete_post', [self::class, 'changed'], 10, 2);
        add_action('wp_after_insert_post', [self::class, 'saved'], 30, 2);
        add_action('set_object_terms', [self::class, 'terms_changed'], 10, 1);
        foreach (['created_term','edited_term','delete_term'] as $hook) {
            add_action($hook, [self::class, 'invalidate'], 10, 0);
        }
    }

    private static function storage(): ?SnapshotStorage {
        return self::enabled() ? SnapshotStorage::configured() : null;
    }

    public static function invalidate(): void {
        if (!self::enabled()) return;
        update_option(self::REVISION, wp_generate_uuid4(), false);
        if (!wp_next_scheduled(self::WARM)) wp_schedule_single_event(time()+10, self::WARM);
        if (!wp_next_scheduled(self::RECONCILE))
            wp_schedule_event(time()+60,'ncg_snapshot_minute',self::RECONCILE);
    }

    public static function changed(int $id, $post = null): void {
        if (!self::enabled()) return;
        if (!$post instanceof \WP_Post) $post = get_post($id);
        if (!$post instanceof \WP_Post || $post->post_type !== 'post') return;
        $store = self::storage();
        if ($store) $store->remove('article:'.$id);
        self::invalidate();
    }

    public static function terms_changed(int $id): void { self::changed($id); }

    private static function eligible($post): bool {
        return $post instanceof \WP_Post && $post->post_type === 'post' &&
            $post->post_status === 'publish' && $post->post_password === '';
    }

    private static function project(\WP_Post $post): array {
        // Raw fields, NOT rendered public HTML. Consumers apply access controls and escaping.
        return ['id'=>(int)$post->ID,'title'=>$post->post_title,'slug'=>$post->post_name,
            'excerpt'=>$post->post_excerpt,'content'=>$post->post_content,
            'published_gmt'=>$post->post_date_gmt,'modified_gmt'=>$post->post_modified_gmt];
    }

    private static function revision(array $data): string {
        return hash('sha256', serialize($data));
    }

    public static function saved(int $id, \WP_Post $post): void {
        if (!self::enabled() || $post->post_type !== 'post') return;
        self::invalidate();
        $store = self::storage();
        if (!$store) return;
        $current = get_post($id);
        if (!self::eligible($current)) { $store->remove('article:'.$id); return; }
        $data = self::project($current);
        $store->write('article:'.$id, self::revision($data), $data);
    }

    /** Private trusted PHP API. Current WP_Post visibility check is mandatory. */
    public static function article(int $id): ?array {
        if ($id <= 0) return null;
        $post = get_post($id);
        if (!self::eligible($post)) return null;
        $data = self::project($post);
        $store = self::storage();
        if (!$store) return $data;
        $key = 'article:'.$id;
        $revision = self::revision($data);
        $hit = $store->read($key, $revision, 86400);
        if ($hit !== null && $hit === $data) return $hit;
        $store->write_if_missing($key, $revision, $data, 86400);
        return $data;
    }

    /** Latest or exact-category candidate IDs; no implicit WP_Query substitution.
     * A warm selection still revalidates the current eligibility in bulk.
     * No personalized, restricted or multilingual query-filter support.
     */
    public static function latest(int $limit = 20, int $category = 0): array {
        $limit = max(1,min(50,$limit)); $category = max(0,$category);
        $args = ['post_type'=>'post','post_status'=>'publish','has_password'=>false,
            'posts_per_page'=>$limit,'ignore_sticky_posts'=>true,'no_found_rows'=>true,
            'orderby'=>['date'=>'DESC','ID'=>'DESC'],'update_post_meta_cache'=>false,
            'update_post_term_cache'=>false,'suppress_filters'=>true];
        if ($category > 0) $args['category__in'] = [$category];
        $store = self::storage();
        $key = 'list:'.$category.':'.$limit;
        $revision = $store ? (string)get_option(self::REVISION,'') : '';
        if ($revision !== '' && $store) {
            $hit = $store->read($key,$revision,self::LIST_TTL);
            if (is_array($hit) && count($hit) <= $limit && array_values($hit) === $hit &&
                count(array_filter($hit,static function($id): bool {return is_int($id)&&$id>0;})) === count($hit)) {
                if ($hit === []) return [];
                $check = $args; $check['post__in'] = $hit; $check['orderby'] = 'post__in';
                if (self::ids(get_posts($check)) === $hit) return $hit;
            }
        }
        $ids = self::ids(get_posts($args));
        if ($store && $revision !== '') $store->write_if_missing($key,$revision,$ids,self::LIST_TTL);
        return $ids;
    }

    private static function ids(array $posts): array {
        $ids = [];
        foreach ($posts as $post) if (self::eligible($post)) $ids[] = (int)$post->ID;
        return array_values(array_unique($ids));
    }

    /** Retry unfinished generation; duplicate scheduled warm skips completed work. */
    public static function reconcile(): void { self::scheduled_warm(); }
    public static function scheduled_warm(): void { self::warm(false); }

    /** Bounded single-worker warm with revision-scoped checkpoint. */
    public static function warm(bool $force=true): void {
        $store=self::storage();
        if (!$store) return;
        $path=$store->directory().'/warm.lock';
        if (is_link($path)) return;
        $fp=@fopen($path,'c');
        if (!$fp) return;
        try {
            if (!flock($fp,LOCK_EX|LOCK_NB)) return;
            if (!self::enabled()) return;
            if (!get_option(self::REVISION,'')) update_option(self::REVISION,wp_generate_uuid4(),false);
            $revision=(string)get_option(self::REVISION,'');
            if ($revision==='' || (!$force && get_option(self::APPLIED,'')===$revision)) return;
            $budget=ResourceBudget::for_warm();
            if (!$budget->allows()) return;
            $state=get_option(self::PROGRESS,[]);
            $valid=is_array($state)&&($state['revision']??null)===$revision
                && is_array($state['ids']??null)&&count($state['ids'])<=20
                && array_values($state['ids'])===$state['ids']
                && count(array_filter($state['ids'],static function($id): bool {return is_int($id)&&$id>0;}))===count($state['ids'])
                && is_int($state['next']??null)&&$state['next']>=0&&$state['next']<=count($state['ids']);
            if (!$valid) $state=['revision'=>$revision,'ids'=>self::latest(20),'next'=>0];
            $initial=$state['next']; $total=count($state['ids']);
            while ($state['next']<$total && $budget->allows()) {
                $id=$state['ids'][$state['next']];
                $post=get_post($id);
                if (self::eligible($post)) {
                    $data=self::project($post);
                    // Oversized records retain native fallback, never block the generation.
                    $size=strlen($data['content'])+strlen($data['excerpt'])+strlen($data['title'])+strlen($data['slug']);
                    if ($size<SnapshotStorage::MAX_BYTES) {
                        $json=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
                        if (is_string($json) && strlen($json)<SnapshotStorage::MAX_BYTES-1024
                            && !$store->write_if_missing('article:'.$id,self::revision($data),$data,86400)) break;
                        unset($json);
                    }
                    unset($data);
                }
                unset($post);
                ++$state['next']; $budget->completed();
            }
            // An old APPLIED UUID cannot acknowledge a concurrent new generation.
            if (!self::enabled() || (string)get_option(self::REVISION,'')!==$revision) return;
            if ($state['next']===$total) {
                update_option(self::APPLIED,$revision,false);
                delete_option(self::PROGRESS);
            } elseif ($state['next']!==$initial || !$valid) {
                // Manual rewarm of an already applied generation must also resume.
                if (get_option(self::APPLIED,'')===$revision) delete_option(self::APPLIED);
                update_option(self::PROGRESS,$state,false);
            }
        } finally { fclose($fp); }
    }

    public static function diagnostics(): array {
        $store = self::storage();
        return $store ? array_merge($store->diagnostics(),[
            'pending'=>get_option(self::APPLIED,'')!==get_option(self::REVISION,''),
            'public_configured'=>PublicDelivery::configured()!==null,
            'edge_configured'=>SnapshotCacheAdapter::configured(),
        ]) : [];
    }

    public static function purge(): bool {
        if (!PublicDelivery::disable()) return false;
        self::invalidate();
        delete_option(self::PROGRESS);
        PublicDelivery::schedule();
        $store = SnapshotStorage::configured();
        return $store ? $store->clear() : false;
    }

    public static function save_settings(): void {
        if (!current_user_can('manage_options')) wp_die('Forbidden',403);
        check_admin_referer('ncg_snapshot_settings');
        $operation = isset($_POST['operation']) && is_string($_POST['operation']) ? $_POST['operation'] : '';
        if ($operation==='warm_profile') {
            $profile=$_POST['warm_profile']??'';
            if (!is_string($profile)||!isset(ResourceBudget::profiles()[$profile])) wp_die('Invalid warm profile.',400);
            update_option(ResourceBudget::OPTION,$profile,false);
            wp_safe_redirect(Dashboard::url('cache')); exit;
        }
        if (in_array($operation,['purge','warm','public_refresh'],true)) {
            if ($operation === 'purge' && !self::purge()) wp_die('Snapshot storage busy or unavailable.',503);
            if ($operation === 'warm') self::warm();
            if ($operation === 'public_refresh') {
                PublicDelivery::schedule();
                if (!PublicDelivery::refresh()) wp_die('Public snapshot producer disabled or unavailable.',503);
            }
            wp_safe_redirect(Dashboard::url('cache'));
            exit;
        }
        $enable = !empty($_POST['enabled']) && SnapshotStorage::configured() !== null;
        if (!$enable && !PublicDelivery::disable()) wp_die('Cannot revoke public snapshots. Disable the HTTP route first.',503);
        if (!$enable) {
            update_option(self::ENABLED,0,false);
            wp_clear_scheduled_hook(self::WARM);
        wp_clear_scheduled_hook(self::RECONCILE);
        delete_option(self::PROGRESS);
            SnapshotCacheAdapter::disable();
            $store = SnapshotStorage::configured();
            if ($store) $store->clear();
        } else {
            update_option(self::ENABLED,1,false);
            self::invalidate();
            PublicDelivery::schedule();
        }
        wp_safe_redirect(Dashboard::url('cache'));
        exit;
    }

    public static function deactivate(): void {
        if (!PublicDelivery::disable()) wp_die('Cannot revoke public snapshots. Disable the HTTP route first.',503);
        wp_clear_scheduled_hook(self::WARM);
        wp_clear_scheduled_hook(self::RECONCILE);
        delete_option(self::PROGRESS);
        SnapshotCacheAdapter::disable();
        update_option(self::ENABLED,0,false);
    }
}

final class SnapshotCLI {
    /** Warm the latest 20 articles. */
    public function warm(): void {
        if (!SnapshotEngine::enabled()) \WP_CLI::error('Enable private snapshot storage first.');
        SnapshotEngine::warm();
        \WP_CLI::success('Warm attempt completed; inspect status.');
    }
    /** Refresh explicitly approved public bundle. */
    public function public_refresh(): void {
        PublicDelivery::schedule();
        if (!PublicDelivery::refresh()) \WP_CLI::error('Public delivery disabled, busy or unavailable.');
        \WP_CLI::success('Public bundle refreshed.');
    }
    /** Show configured private site directory to the operator. */
    public function directory(): void {
        $storage=SnapshotStorage::configured();
        if (!$storage) \WP_CLI::error('Private storage unavailable.');
        \WP_CLI::log($storage->directory());
    }
    /** Compare bounded native and snapshot read paths in this CLI process. */
    public function benchmark(): void {
        if (!SnapshotEngine::enabled()) \WP_CLI::error('Enable private snapshots first.');
        $args=['post_type'=>'post','post_status'=>'publish','has_password'=>false,
            'posts_per_page'=>20,'ignore_sticky_posts'=>true,'no_found_rows'=>true,
            'orderby'=>['date'=>'DESC','ID'=>'DESC'],'update_post_meta_cache'=>false,
            'update_post_term_cache'=>false,'suppress_filters'=>true];
        SnapshotEngine::warm();
        $measure=static function(callable $fn): array {
            $samples=[];$queries=0;
            for ($i=0;$i<20;$i++) {
                $q=get_num_queries();$start=hrtime(true);
                $fn();
                $samples[]=(hrtime(true)-$start)/1000000;
                $queries+=get_num_queries()-$q;
            }
            sort($samples);
            return ['p50_ms'=>round($samples[9],3),'p95_ms'=>round($samples[18],3),'total_queries'=>$queries];
        };
        \WP_CLI::log(wp_json_encode(['native'=>$measure(static function() use($args) {get_posts($args);}),
            'snapshot'=>$measure(static function() {SnapshotEngine::latest(20);}),
            'scope'=>'warm same-process CLI only; not HTTP, CPU or load test']));
    }
    /** Inspect private storage. */
    public function status(): void {
        \WP_CLI::log(wp_json_encode(SnapshotEngine::diagnostics()));
    }
    /** Invalidate and clear the bounded private cache. */
    public function purge(): void {
        if (!SnapshotEngine::purge()) \WP_CLI::error('Storage unavailable or busy.');
        \WP_CLI::success('Private snapshot slots cleared.');
    }
}
