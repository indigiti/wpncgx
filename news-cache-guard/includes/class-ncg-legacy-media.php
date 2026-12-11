<?php
/** Exact-host legacy media URL correction, with no scans or remote requests. */
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;

final class LegacyMedia {
    public static function valid_host(string $host): bool {
        return strlen($host)<=253 && (bool)preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}\z/D', $host);
    }

    public static function boot(): void {
        add_filter('wp_get_attachment_url',[self::class,'attachment_url'],999);
        add_filter('wp_get_attachment_image_src',[self::class,'image_src'],999);
        add_filter('wp_calculate_image_srcset',[self::class,'srcset'],999);
    }

    public static function repair_url(string $url,string $host,string $base): string {
        if (!self::valid_host($host) || $base==='') return $url;
        $prefix=rtrim($base,'/').'/';
        if (strpos($url,$prefix)!==0) return $url;
        $path=substr($url,strlen($prefix));
        $pattern='~\Ahttps:/+'.preg_quote($host,'~').'/full/([a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\.(?:jpg|jpeg|png|webp|gif))\z~D';
        return preg_match($pattern,$path,$m) ? 'https://'.$host.'/full/'.$m[1] : $url;
    }

    public static function attachment_url($url) {
        if (!is_string($url)||strpos($url,'/https:/')===false) return $url;
        $host=(string)Settings::get('legacy_media_host','');
        if (!self::valid_host($host)) return $url;
        $upload=wp_get_upload_dir();
        $base=(string)($upload['baseurl']??'');
        return self::repair_url($url,$host,$base);
    }

    public static function image_src($image) {
        if (is_array($image)&&isset($image[0])) $image[0]=self::attachment_url($image[0]);
        return $image;
    }

    public static function srcset($sources) {
        if (!is_array($sources)) return $sources;
        foreach ($sources as &$source) {
            if (is_array($source)&&isset($source['url'])) $source['url']=self::attachment_url($source['url']);
        }
        unset($source);
        return $sources;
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
