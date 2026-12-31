<?php

declare(strict_types=1);

use Milagu\Core\App;

if (!defined('MILAGU_CODE_ROOT')) {
    define('MILAGU_CODE_ROOT', dirname(__DIR__));
}
if (!defined('MILAGU_ROOT')) {
    define('MILAGU_ROOT', defined('MILAGU_DATA_ROOT') ? (string) MILAGU_DATA_ROOT : MILAGU_CODE_ROOT);
}

spl_autoload_register(function (string $class): void {
    $prefixes = [
        'Milagu\\Core\\' => MILAGU_CODE_ROOT . '/core/',
        'Milagu\\Modules\\Cms\\' => MILAGU_CODE_ROOT . '/modules/cms/',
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

return static fn (): App => App::boot(MILAGU_ROOT, MILAGU_CODE_ROOT);
