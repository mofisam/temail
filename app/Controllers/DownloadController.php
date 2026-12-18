<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\Release;
use App\Services\Crypto;
use App\Services\PaymentService;
use App\Services\ReleaseRules;

/** HOSTED EDITION ONLY. Gives a buyer the self-hosted package. Gated by the paid receipt key or a signed, expiring link. */
final class DownloadController extends Controller
{
    /** GET /pay/download/{key}: the receipt key of a paid self-hosted purchase. */
    public function receipt(string $key): void
    {
        $p = PaymentService::byKey($key);
        if (!$p) {
            $this->abort(404, 'We could not find that payment.');
        }
        $why = ReleaseRules::paymentError($p, PaymentService::done($p));
        if ($why !== null) {
            $this->abort(403, $why);
        }
        $r = $this->release();
        // Count first (atomically), so a refresh storm cannot beat the cap.
        $n = Database::conn()->run('UPDATE payments SET downloads = downloads + 1 WHERE id = ? AND downloads < ?', [(int) $p['id'], ReleaseRules::MAX_DOWNLOADS]);
        if (!$n) {
            $this->abort(403, 'This receipt has reached its download limit. Please contact us and we will reset it.');
        }
        $this->send($r);
    }

    /** GET /download/{token}: a link the vendor made by hand (for example for a license granted without payment). */
    public function link(string $token): void
    {
        $id = ReleaseRules::verifyLink($token, Crypto::signingKey(), time());
        $r = $id ? Release::find($id) : null;
        if (!$r) {
            $this->abort(404, 'This download link is invalid or has expired. Ask us for a new one.');
        }
        $this->send($r);
    }

    private function release(): array
    {
        $r = Release::current();
        if (!$r) {
            $this->abort(503, 'The download is not ready yet. Please contact us and we will send it to you.');
        }
        return $r;
    }

    private function send(array $r): never
    {
        $path = Release::path($r);
        if ($path === null || !is_file($path)) {
            $this->abort(503, 'The download is not ready yet. Please contact us and we will send it to you.');
        }
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . ReleaseRules::fileLabel((string) $r['version']) . '"');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }
}
