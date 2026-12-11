<?php
/** Cooperative budget for optional plugin-owned warming only. */
declare(strict_types=1);
namespace NCG;
if (!defined('ABSPATH')) exit;
final class ResourceBudget {
    public const OPTION='ncg_snapshot_warm_profile';
    private int $started;
    private int $initial;
    private int $seconds;
    private int $bytes;
    private int $hard;
    private int $items;
    private int $done=0;
    public static function profiles(): array {
        return ['conservative'=>[5,16,5],'balanced'=>[10,32,10],'performance'=>[20,64,20]];
    }
    public static function profile(): string {
        $p=get_option(self::OPTION,'balanced');
        return is_string($p)&&isset(self::profiles()[$p])?$p:'balanced';
    }
    public static function for_warm(): self {
        [$seconds,$mib,$items]=self::profiles()[self::profile()];
        return new self($seconds,$mib,$items,(string)ini_get('memory_limit'));
    }
    public static function limit_bytes(string $raw): int {
        $raw=trim($raw);
        if ($raw==='-1') return -1;
        if (!preg_match('/^([0-9]+)\s*([KMG]?)$/iD',$raw,$m)) return 0;
        $scale=[''=>1,'K'=>1024,'M'=>1048576,'G'=>1073741824][strtoupper($m[2])];
        return (int)min(PHP_INT_MAX,(float)$m[1]*$scale);
    }
    public function __construct(int $seconds,int $mib,int $items,string $limit) {
        $this->started=hrtime(true); $this->initial=memory_get_usage();
        $this->seconds=max(1,min(20,$seconds)); $this->bytes=max(8,min(64,$mib))*1048576;
        $this->items=max(1,min(20,$items)); $this->hard=self::limit_bytes($limit);
    }
    public function allows(): bool {
        return $this->done<$this->items && hrtime(true)-$this->started<$this->seconds*1000000000
            && memory_get_usage()-$this->initial<$this->bytes
            && ($this->hard===-1 || ($this->hard>0 && memory_get_usage(true)+16*1048576<$this->hard));
    }
    public function completed(): void { ++$this->done; }
}
