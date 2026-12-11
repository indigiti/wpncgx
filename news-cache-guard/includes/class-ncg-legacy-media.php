<?php
/** On-demand, no SQL or network: exact-host legacy media redirect generator. */
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;

final class LegacyMedia {
    public static function valid_host(string $host): bool {
        return strlen($host)<=253 && (bool)preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/D', $host);
    }

    public static function apache_rule(string $host): string {
        $host=strtolower(trim($host));
        if (!self::valid_host($host)) return '';
        $escaped=str_replace('.','\.',$host);
        return "<IfModule mod_rewrite.c>\nRewriteEngine On\n".
            "RewriteRule ^wp-content/uploads/https:/+".$escaped."/full/([a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\\.(?:jpg|jpeg|png|webp|gif))$ https://".$host."/full/$1 [R=302,L,NE,QSD]\n".
            "</IfModule>";
    }
}
