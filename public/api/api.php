<?php

use App\Http\Controllers\FormApiController;
use App\Http\Middleware\FormsApiAuthMiddleware;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Direct entry point for /api/api.php requests.
 * Bootstraps Laravel and enforces FormsApiAuthMiddleware before dispatching to FormApiController::apiPhpGateway.
 */
require __DIR__ . '/../../vendor/autoload.php';

$app = require_once __DIR__ . '/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$request = Request::capture();
$app->instance('request', $request);
$response = $app->make(FormsApiAuthMiddleware::class)->handle(
    $request,
    fn (Request $req) => $app->make(FormApiController::class)->apiPhpGateway($req)
);

if ($response instanceof Response) {
    $response->send();
} else {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($response);
}

$kernel->terminate($request, $response instanceof Response ? $response : response()->json($response));
