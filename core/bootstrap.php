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
    if (str_starts_with($class, 'Milagu\\Core\\')) {
        $relative = str_replace('\\', '/', substr($class, strlen('Milagu\\Core\\')));
        $file = MILAGU_CODE_ROOT . '/core/' . $relative . '.php';
        if (is_file($file)) {
            require $file;
        }
        return;
    }

    // Dynamic PSR-4 mapping for any Module Contract v1 module:
    // Milagu\Modules\<StudlySlug>\... -> modules/<slug>/...
    if (str_starts_with($class, 'Milagu\\Modules\\')) {
        $rest = substr($class, strlen('Milagu\\Modules\\'));
        $parts = explode('\\', $rest, 2);
        if (count($parts) === 2) {
            $studly = $parts[0];
            $kebab = strtolower((string) preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', $studly));
            $relative = str_replace('\\', '/', $parts[1]);
            foreach ([$kebab, strtolower($studly)] as $slug) {
                $file = MILAGU_CODE_ROOT . '/modules/' . $slug . '/' . $relative . '.php';
                if (is_file($file)) {
                    require $file;
                    return;
                }
            }
        }
    }
});

return static fn (): App => App::boot(MILAGU_ROOT, MILAGU_CODE_ROOT);
