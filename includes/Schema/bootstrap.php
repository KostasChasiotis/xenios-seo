<?php
namespace XeniosSEO\Schema;

if (! defined('ABSPATH')) { exit; }

// Plugin-local autoloading; no Composer dependency in production.
spl_autoload_register(static function (string $class): void {
    $prefix = __NAMESPACE__ . '\\';
    if (str_starts_with($class, $prefix)) {
        $relative = substr($class, strlen($prefix));
        if (preg_match('/^[A-Za-z0-9_\\\\]+$/D', $relative)) {
            $file = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
            if (is_file($file)) { require_once $file; }
        }
    }
});
