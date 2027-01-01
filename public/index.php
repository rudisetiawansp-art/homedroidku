<?php

declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

use App\Core\App;
use App\Core\Request;

$app = new App(dirname(__DIR__));
$request = Request::fromGlobals();
$response = $app->handle($request);
$response->send();
