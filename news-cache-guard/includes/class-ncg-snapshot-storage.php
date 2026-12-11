<?php
/** Private, bounded filesystem read-model cache. */
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;

final class SnapshotStorage {
    public const MAX_BYTES = 524288;
    public const SLOTS = 256;
    private string $dir;
    private function __construct(string $dir) { $this->dir = $dir; }

    public static function configured(): ?self {
        if (!defined('NCG_SNAPSHOT_DIR') || !is_string(NCG_SNAPSHOT_DIR)) return null;
        $root = realpath(NCG_SNAPSHOT_DIR);
        if ($root === false || !is_dir($root) || !is_writable($root) ||
            (fileperms($root) & 0077) !== 0) return null;
        foreach ([ABSPATH, defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR : ABSPATH,
            (string)($_SERVER['DOCUMENT_ROOT'] ?? '')] as $public) {
            if ($public === '') continue;
            $public = realpath($public);
            if ($public === false) return null;
            $public = rtrim($public, DIRECTORY_SEPARATOR);
            if ($root === $public || strpos($root, $public . DIRECTORY_SEPARATOR) === 0) return null;
        }
        $dir = $root . DIRECTORY_SEPARATOR . hash('sha256', realpath(ABSPATH) . ':' . get_current_blog_id());
        if (is_link($dir)) return null;
        if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) return null;
        if (is_link($dir) || realpath($dir) !== $dir || (fileperms($dir) & 0077) !== 0) return null;
        return new self($dir);
    }

    public function directory(): string { return $this->dir; }

    private function path(string $key): string {
        return $this->dir . '/' . substr(hash('sha256', $key), 0, 2) . '.json';
    }

    private function read_file(string $path): ?array {
        if (is_link($path) || !is_file($path)) return null;
        $fp = @fopen($path, 'rb');
        if (!$fp) return null;
        try { $raw = stream_get_contents($fp, self::MAX_BYTES + 1); }
        finally { fclose($fp); }
        if (!is_string($raw) || strlen($raw) > self::MAX_BYTES) return null;
        $value = json_decode($raw, true, 32);
        return is_array($value) ? $value : null;
    }

    public function read(string $key, string $revision, int $ttl): ?array {
        $value = $this->read_file($this->path($key));
        if (!$value || ($value['key'] ?? null) !== $key || ($value['revision'] ?? null) !== $revision ||
            ($value['schema'] ?? null) !== 1 || !is_int($value['created'] ?? null) ||
            $value['created'] > time() || time() - $value['created'] >= $ttl ||
            !is_array($value['data'] ?? null)) return null;
        return $value['data'];
    }

    private function locked(callable $fn): bool {
        $path = $this->dir . '/lock';
        if (is_link($path)) return false;
        $fp = @fopen($path, 'c');
        if (!$fp) return false;
        try {
            if (!flock($fp, LOCK_EX | LOCK_NB)) return false;
            return (bool)$fn();
        } finally { fclose($fp); }
    }

    private function replace(string $path, array $value): bool {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_string($json) || strlen($json) > self::MAX_BYTES || is_link($path)) return false;
        $temp = $this->dir . '/pending';
        if (is_link($temp)) return false;
        if (@file_put_contents($temp, $json) !== strlen($json)) { @unlink($temp); return false; }
        if (!@chmod($temp, 0600) || !@rename($temp, $path)) { @unlink($temp); return false; }
        return true;
    }

    public function write(string $key, string $revision, array $data): bool {
        return $this->locked(function () use ($key, $revision, $data): bool {
            return $this->replace($this->path($key), [
                'schema'=>1, 'key'=>$key, 'revision'=>$revision, 'created'=>time(), 'data'=>$data,
            ]);
        });
    }

    /** Coalesce identical writes under the existing nonblocking writer lock. */
    public function write_if_missing(string $key,string $revision,array $data,int $ttl): bool {
        return $this->locked(function () use ($key,$revision,$data,$ttl): bool {
            if ($this->read($key,$revision,$ttl)===$data) return true;
            return $this->replace($this->path($key),[
                'schema'=>1,'key'=>$key,'revision'=>$revision,'created'=>time(),'data'=>$data,
            ]);
        });
    }

    public function remove(string $key): bool {
        return $this->locked(function () use ($key): bool {
            $path = $this->path($key);
            // Do not remove an unrelated colliding record.
            $value = $this->read_file($path);
            if (($value['key'] ?? null) !== $key) return true;
            return @unlink($path);
        });
    }

    public function clear(): bool {
        return $this->locked(function (): bool {
            $ok = true;
            for ($i = 0; $i < self::SLOTS; ++$i) {
                $path = $this->dir . '/' . sprintf('%02x.json', $i);
                if (is_file($path) || is_link($path)) $ok = @unlink($path) && $ok;
            }
            return $ok;
        });
    }

    /** Admin/CLI only; do not scan the disk on public requests. */
    public function diagnostics(): array {
        $count = 0; $bytes = 0;
        for ($i = 0; $i < self::SLOTS; ++$i) {
            $path = $this->dir . '/' . sprintf('%02x.json', $i);
            if (!is_link($path) && is_file($path)) { ++$count; $bytes += (int)@filesize($path); }
        }
        return ['records'=>$count, 'bytes'=>$bytes, 'max_records'=>self::SLOTS,
            'max_record_bytes'=>self::MAX_BYTES];
    }
}
