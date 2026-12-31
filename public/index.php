<?php

declare(strict_types=1);

$factory = require dirname(__DIR__) . '/core/bootstrap.php';
$request = \Milagu\Core\Http\Request::fromGlobals();

$installer = new \Milagu\Core\Install\Installer(MILAGU_ROOT);
if (!$installer->isInstalled()) {
    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
        session_start();
    }
    if ($request->path === '/install') {
        $installer->handle($request)->send();
        exit;
    }
    \Milagu\Core\Http\Response::redirect('/install')->send();
    exit;
}

if ($request->path === '/install') {
    $installer->handle($request)->send();
    exit;
}

$app = $factory();
$response = $app->handle($request);
$response->send();
