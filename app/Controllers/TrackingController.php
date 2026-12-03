<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Models\Suppression;
use App\Services\LinkTracker;

/**
 * PUBLIC endpoints hit by recipients' mail apps: open pixel, click redirect, unsubscribe.
 * No login, no session, no cookies. Everything is keyed by the recipient's random 128-bit tracking id.
 */
final class TrackingController extends Controller
{
    private const GIF = "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;";

    /** GET /t/o/{tid}.gif */
    public function open(string $tid): void
    {
        $tid = preg_replace('/\.gif$/i', '', $tid);
        if ($this->validId($tid) && ($r = $this->recipient($tid))) {
            $db = Database::conn();
            $db->run(
                "UPDATE campaign_recipients SET open_count = LEAST(open_count + 1, 60000), first_opened_at = COALESCE(first_opened_at, ?),
                        status = IF(status = 'sent', 'delivered', status), delivered_at = IF(status = 'sent', ?, delivered_at) WHERE id = ?",
                [now(), now(), $r['id']]
            );
            if ((int) $r['open_count'] < 20) { // image proxies can fire hundreds of times; keep the event log small
                $this->event($r, 'open', null);
            }
        }
        // Always answer with the pixel, found or not, so ids cannot be probed.
        header('Content-Type: image/gif');
        header('Content-Length: ' . strlen(self::GIF));
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        echo self::GIF;
        exit;
    }

    /** GET /t/c/{tid}/{lid} */
    public function click(string $tid, int $lid): void
    {
        $r = $this->validId($tid) ? $this->recipient($tid) : null;
        $link = $r ? Database::conn()->one('SELECT id, url FROM tracked_links WHERE id = ? AND campaign_id = ?', [$lid, $r['campaign_id']]) : null;
        if (!$r || !$link || !LinkTracker::trackable((string) $link['url'])) {
            $this->abort(404, 'This link is no longer available.');
        }
        $db = Database::conn();
        $db->run(
            "UPDATE campaign_recipients SET click_count = LEAST(click_count + 1, 60000),
                    open_count = IF(open_count = 0, 1, open_count), first_opened_at = COALESCE(first_opened_at, ?),
                    status = IF(status = 'sent', 'delivered', status), delivered_at = IF(status = 'sent', ?, delivered_at) WHERE id = ?",
            [now(), now(), $r['id']]
        );
        $db->run('UPDATE tracked_links SET click_total = click_total + 1 WHERE id = ?', [$link['id']]);
        $this->event($r, 'click', null, (int) $link['id']);

        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        header('Location: ' . $link['url'], true, 302);
        exit;
    }

    /** GET /u/{tid}: confirmation page (a mail scanner opening the link must not unsubscribe anyone). */
    public function unsubscribePage(string $tid): void
    {
        if ($tid === 'preview') {
            $this->page('tracking/unsubscribe', ['title' => 'Unsubscribe', 'email' => 'you@example.com', 'tid' => '', 'preview' => true]);
        }
        $r = $this->validId($tid) ? $this->recipient($tid) : null;
        if (!$r) {
            $this->abort(404, 'This unsubscribe link is not valid.');
        }
        $this->page('tracking/unsubscribe', ['title' => 'Unsubscribe', 'email' => $this->mask((string) $r['email']), 'tid' => $tid, 'preview' => false]);
    }

    /** POST /u/{tid}: from the confirmation button, or a mail app's one-click unsubscribe (RFC 8058). */
    public function unsubscribe(string $tid): void
    {
        $r = $this->validId($tid) ? $this->recipient($tid) : null;
        if (!$r) {
            $this->abort(404, 'This unsubscribe link is not valid.');
        }
        $db = Database::conn();
        $accountId = (int) $r['user_id'];

        $first = $db->run('UPDATE campaign_recipients SET unsubscribed_at = ? WHERE id = ? AND unsubscribed_at IS NULL', [now(), $r['id']]);
        if ($r['contact_id'] !== null) {
            $db->run("UPDATE contacts SET status = 'unsubscribed' WHERE id = ? AND user_id = ? AND status = 'subscribed'", [$r['contact_id'], $accountId]);
        }
        Suppression::add($accountId, (string) $r['email'], 'unsubscribed');
        if ($first === 1) {
            $this->event($r, 'unsubscribe', null);
        }
        $this->page('tracking/unsubscribed', ['title' => 'Unsubscribed', 'email' => $this->mask((string) $r['email'])]);
    }

    // ---------------------------------------------------------------------

    private function page(string $view, array $data): never
    {
        $this->view($view, $data, 'layouts/auth');
        exit;
    }

    private function validId(string $tid): bool
    {
        return (bool) preg_match('/^[a-f0-9]{32}$/', $tid);
    }

    /** @return ?array{id:int,campaign_id:int,contact_id:?int,email:string,open_count:int,user_id:int} */
    private function recipient(string $tid): ?array
    {
        return Database::conn()->one(
            'SELECT r.id, r.campaign_id, r.contact_id, r.email, r.open_count, c.user_id
               FROM campaign_recipients r JOIN campaigns c ON c.id = r.campaign_id WHERE r.tracking_id = ? LIMIT 1',
            [$tid]
        );
    }

    private function event(array $r, string $type, ?string $detail, ?int $linkId = null): void
    {
        $ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        Database::conn()->run(
            'INSERT INTO email_events (recipient_id, campaign_id, event_type, link_id, ip_address, user_agent, detail) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$r['id'], $r['campaign_id'], $type, $linkId, Request::ip(), $ua !== '' ? $ua : null, $detail]
        );
    }

    /** bob.smith@example.com -> b*******@example.com */
    private function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        return mb_substr($local, 0, 1) . str_repeat('*', max(1, mb_strlen($local) - 1)) . '@' . $domain;
    }
}
