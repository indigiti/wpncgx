<?php
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;

/** Administrator-only transport. Read API/export do not invoke the collector. */
final class VisualAccess {
    public static function routes(): void {
        register_rest_route('ncg/v1','/visual-metrics',[
            'methods'=>'GET','permission_callback'=>static function(): bool {return current_user_can('manage_options');},
            'callback'=>static function() {
                try { $r=new \WP_REST_Response(VisualMetrics::payload()); }
                catch (\Throwable $e) { $r=new \WP_REST_Response(['error'=>'metrics_unavailable'],503); }
                $r->header('Cache-Control','private, no-store, max-age=0');return $r;
            }
        ]);
    }
    public static function export(): void {
        if (!current_user_can('manage_options')) wp_die('Forbidden',403);
        check_admin_referer('ncg_visual_export');
        $format=isset($_GET['format'])&&$_GET['format']==='csv'?'csv':'json';
        nocache_headers();
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="newsroom-metrics.'.$format.'"');
        if ($format==='json') {
            header('Content-Type: application/json; charset=utf-8');
            echo wp_json_encode(VisualMetrics::payload());exit;
        }
        header('Content-Type: text/csv; charset=utf-8');
        $fp=fopen('php://output','w');
        fputcsv($fp,array_merge(['utc'],VisualSchema::KEYS));
        foreach (VisualHistory::history() as $row) fputcsv($fp,array_merge([gmdate('c',$row['time'])],array_values($row['values'])));
        fclose($fp);exit;
    }
}
