<?php
// Loaded first by every entry point (web, CLI, tests). Keep it tiny: it runs on every request.
declare(strict_types=1);

const LITE_VERSION = '1.0.0';
define('LITE_ROOT', dirname(__DIR__));
define('LITE_START', hrtime(true));

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Lite\\')) {
        $file = LITE_ROOT . '/core/' . strtr(substr($class, 5), '\\', '/') . '.php';
        if (is_file($file)) {
            require $file;
        }
        return;
    }
    if (str_starts_with($class, 'LitePlugin\\')) {
        // LitePlugin\GoogleSheets\Sync -> <plugin dir google-sheets>/src/Sync.php
        [, $ns, $rest] = explode('\\', $class, 3) + [2 => ''];
        $key = strtolower(preg_replace('/(?<!^)([A-Z])/', '-$1', $ns));
        $dir = Lite\App::pluginDir($key);
        if ($dir !== null && is_file($file = $dir . '/src/' . strtr($rest, '\\', '/') . '.php')) {
            require $file;
        }
    }
});

require LITE_ROOT . '/core/helpers.php';
