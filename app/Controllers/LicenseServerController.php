<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Services\LicenseServer;

/** HOSTED EDITION ONLY. POST /api/license/v1/{activate|verify|deactivate}: public, no session, signed JSON answers. */
final class LicenseServerController extends Controller
{
    public function handle(string $action): void
    {
        header('Cache-Control: no-store');
        $raw = (string) file_get_contents('php://input', false, null, 0, 4097);
        [$status, $body] = LicenseServer::handle($action, $raw, Request::ip());
        $this->json($body, $status);
    }
}
