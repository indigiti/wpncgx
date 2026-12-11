<?php
// Static analysis symbol declarations only; never include in WordPress.
class WP_CLI {
    public static function add_command($name, $callable, $args = []) {}
    public static function error($message, $exit = true) {}
    public static function success($message) {}
    public static function log($message) {}
}
