<?php
/** Standalone public bundle reader/writer. No WordPress dependencies. */
declare(strict_types=1);
namespace NCG;

final class PublicBundle {
    public const MAX_BYTES = 2097152;
    public const LEASE = 120;
    private string $dir;
    public function __construct(string $dir) { $this->dir = $dir; }

    public static function open(string $dir): ?self {
        $real = realpath($dir);
        if ($real === false || $real !== rtrim($dir, '/') || !is_dir($real) ||
            (fileperms($real) & 0077) !== 0) return null;
        return new self($real);
    }

    /** @return resource|false */
    public function lock(bool $exclusive) {
        $path = $this->dir.'/public.lock';
        if (is_link($path)) return false;
        $fp = @fopen($path, $exclusive ? 'c' : 'r');
        if (!$fp) return false;
        if (!flock($fp, ($exclusive ? LOCK_EX : LOCK_SH) | LOCK_NB)) {
            fclose($fp); return false;
        }
        return $fp;
    }

    /** Caller holds exclusive lock. */
    public function revoke(): bool {
        $path = $this->dir.'/public-bundle.json';
        clearstatcache(true, $path);
        return (!is_file($path) && !is_link($path)) || @unlink($path);
    }

    /** Caller holds exclusive lock. */
    public function publish(array $data): bool {
        $now = time();
        $json = json_encode(['schema'=>1,'generated'=>$now,'expires'=>$now+self::LEASE,
            'data'=>$data], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($json) || strlen($json)>self::MAX_BYTES) return false;
        $tmp = $this->dir.'/public.pending';
        $dest = $this->dir.'/public-bundle.json';
        if (is_link($tmp) || is_link($dest)) return false;
        if (@file_put_contents($tmp,$json)!==strlen($json) ||
            !@chmod($tmp,0600) || !@rename($tmp,$dest)) {
            @unlink($tmp); return false;
        }
        return true;
    }

    /** Returns only a valid, unexpired bounded public bundle. */
    public function read(): ?array {
        $fp = $this->lock(false);
        if (!$fp) return null;
        try {
            $path=$this->dir.'/public-bundle.json';
            clearstatcache(true,$path);
            if (is_link($path) || !is_file($path)) return null;
            $file=@fopen($path,'rb');
            if (!$file) return null;
            try { $raw=stream_get_contents($file,self::MAX_BYTES+1); }
            finally { fclose($file); }
            if (!is_string($raw)||strlen($raw)>self::MAX_BYTES) return null;
            $v=json_decode($raw,true,32); $now=time();
            if (!is_array($v)||($v['schema']??null)!==1||
                !is_int($v['generated']??null)||!is_int($v['expires']??null)||
                $v['generated']>$now||$v['expires']<=$now||
                $v['expires']-$v['generated']!==self::LEASE||!is_array($v['data']??null)) return null;
            return $v;
        } finally { fclose($fp); }
    }
}
