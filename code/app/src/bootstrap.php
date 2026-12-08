<?php
declare(strict_types=1);

// Loads the banner configurator. Every page in public/ includes this through public/boot.php.

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Banner\\')) {
        $file = __DIR__ . '/' . substr($class, 7) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
require_once __DIR__ . '/App.php'; // also defines Banner\h()

$hooks = dirname(__DIR__) . '/hooks.php';
if (is_file($hooks)) {
    require_once $hooks;
}
