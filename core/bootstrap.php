<?php

declare(strict_types=1);

use Milagu\Core\App;

if (!defined('MILAGU_ROOT')) {
    define('MILAGU_ROOT', dirname(__DIR__));
}

spl_autoload_register(function (string $class): void {
    $prefixes = [
        'Milagu\\Core\\' => MILAGU_ROOT . '/core/',
        'Milagu\\Modules\\Cms\\' => MILAGU_ROOT . '/modules/cms/',
    ];

    foreach ($prefixes as $prefix => $baseDir) {
        if (!str_starts_with($class, $prefix)) {
            continue;
        }
        $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
        $file = $baseDir . $relative . '.php';
        if (is_file($file)) {
            require $file;
        }
        return;
    }
});

return static fn (): App => App::boot(MILAGU_ROOT);
