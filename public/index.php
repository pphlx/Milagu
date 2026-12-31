<?php

declare(strict_types=1);

$dataRoot = dirname(__DIR__);
if (!defined('MILAGU_DATA_ROOT')) {
    define('MILAGU_DATA_ROOT', $dataRoot);
}

// Resolve active atomic release pointer (written by DeployReceiver at releases/active.php).
// Falls back cleanly to direct checkout when no atomic release has been deployed.
$bootstrapFile = $dataRoot . '/core/bootstrap.php';
$activePointer = $dataRoot . '/releases/active.php';
if (is_file($activePointer)) {
    $candidateId = include $activePointer;
    if (is_string($candidateId) && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{1,63}$/', $candidateId) === 1) {
        $candidateBootstrap = $dataRoot . '/releases/' . $candidateId . '/core/bootstrap.php';
        if (is_file($candidateBootstrap)) {
            $bootstrapFile = $candidateBootstrap;
            if (!defined('MILAGU_RELEASE_ID')) {
                define('MILAGU_RELEASE_ID', $candidateId);
            }
        }
    }
}

$factory = require $bootstrapFile;
$request = \Milagu\Core\Http\Request::fromGlobals();

$installer = new \Milagu\Core\Install\Installer(MILAGU_ROOT);
if (!$installer->isInstalled()) {
    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443'),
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

try {
    $app = $factory();
    $response = $app->handle($request);
    $response->send();
} catch (\Throwable $e) {
    error_log('[Milagu] Unhandled exception: ' . $e->getMessage());
    \Milagu\Core\Http\Response::html('<h1>500 — Internal Server Error</h1><p>Something went wrong. Please try again later.</p>', 500)->send();
}
