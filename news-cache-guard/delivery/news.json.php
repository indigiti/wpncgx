<?php
/** Standalone JSON endpoint. Host must set NCG_PUBLIC_SITE_DIR explicitly.
 * Never accept a filesystem path or site identifier from the request.
 */
declare(strict_types=1);
require_once __DIR__.'/../includes/class-ncg-public-bundle.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');
$method=$_SERVER['REQUEST_METHOD']??'';
if (!in_array($method,['GET','HEAD'],true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}
if (($_SERVER['QUERY_STRING']??'')!=='') { http_response_code(400); exit; }
$dir=getenv('NCG_PUBLIC_SITE_DIR');
$bundle=is_string($dir)&&$dir!==''?\NCG\PublicBundle::open($dir):null;
$value=$bundle?$bundle->read():null;
if ($value===null) {
    http_response_code(503);
    header('Retry-After: 10');
    if ($method==='GET') echo '{"error":"snapshot_unavailable"}';
    exit;
}
header('X-NCG-Snapshot: HIT');
if ($method==='GET') echo json_encode($value,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
