<?php

declare(strict_types=1);

namespace NCG;

if (!defined('ABSPATH')) exit;

/**
 * Purge only after WordPress finishes writing the article, metadata and terms.
 * Previously save_post + transition_post_status caused duplicate invalidations
 * for a single publication. wp_after_insert_post covers standard post saves,
 * REST updates and the wp_publish_post() cron path on supported WordPress 6.2+.
 */
final class Purger {
    public function boot(): void {
        add_action('wp_after_insert_post', [$this, 'on_after_insert'], 20, 4);
    }

    public function on_after_insert(int $postId, \WP_Post $post, bool $update, $before): void {
        if (wp_is_post_revision($postId) || wp_is_post_autosave($postId)) return;
        // Cover new publications, published edits and publication reversals.
        // Don't purge for ordinary draft changes or autosaves.
        if ($post->post_status !== 'publish' &&
            (!($before instanceof \WP_Post) || $before->post_status !== 'publish')) return;
        $this->purge_post($postId, $before instanceof \WP_Post ? $before : null);
    }

    private function purge_post(int $postId, ?\WP_Post $before = null): void {
        $settings = Settings::get_all();
        // The native cache owner handles its own invalidation. Do not compute archive
        // permalinks/terms for an absent LiteSpeed listener or inactive edge adapter.
        $local=has_action('litespeed_purge_url')!==false;
        $edge=class_exists(SnapshotCacheAdapter::class,false) && SnapshotCacheAdapter::configured() && SnapshotEngine::enabled();
        if (!empty($settings['cache_first']) && !$local && !$edge) {
            $this->allow_regeneration($postId);
            return;
        }
        $urls = [];
        // Slug changes, trashing and unpublishing can leave an old public
        // URL cached even when the new draft permalink is different.
        // Use the pre-update WP_Post without another database lookup.
        if ($before instanceof \WP_Post && $before->post_status === 'publish') {
            $oldUrl = get_permalink($before);
            if (is_string($oldUrl) && $oldUrl !== '') $urls[] = $oldUrl;
        }
        $url = get_permalink($postId);
        if (is_string($url) && $url !== '') $urls[] = $url;
        if (!empty($settings['purge_home'])) $urls[] = home_url('/');

        if (!empty($settings['purge_categories'])) {
            foreach (wp_get_post_categories($postId) as $termId) {
                $link = get_category_link((int)$termId);
                if (!is_wp_error($link) && is_string($link) && $link !== '') $urls[] = $link;
            }
        }
        if (!empty($settings['purge_feeds'])) $urls[] = get_feed_link();
        if (!empty($settings['purge_sitemap'])) {
            $urls[] = home_url('/wp-sitemap.xml');
            $urls[] = home_url('/sitemap_index.xml');
        }

        if (class_exists(SnapshotCacheAdapter::class,false))
            $urls=array_merge($urls,SnapshotCacheAdapter::previous($postId));
        // Avoid accidental duplicate URLs in a single saved article's purge set.
        foreach (array_unique(array_filter($urls, 'is_string')) as $target) {
            LiteSpeed::purge_url($target);
        }
        if (class_exists(SnapshotCacheAdapter::class, false)) SnapshotCacheAdapter::enqueue($urls);
        $this->allow_regeneration($postId);
    }

    private function allow_regeneration(int $postId): void {
        Counter::set_flag('regen_post_' . $postId, 'global', 180);
        Counter::stat('fresh_regeneration_permission');
    }
}
