<?php

declare(strict_types=1);

$factory = require dirname(__DIR__) . '/core/bootstrap.php';
$app = $factory();

$request = \Milagu\Core\Http\Request::fromGlobals();
$response = $app->handle($request);
$response->send();
