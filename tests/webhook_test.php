<?php
declare(strict_types=1);

// Run: php tests/webhook_test.php  (webhook rules: address checks, signing, payload, retry timing, sending with a fake transport)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Services\WebhookRules as W;
use App\Services\WebhookService;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}

check('https address is accepted', W::urlError('https://example.com/hooks/temailbox?x=1') === null);
check('http, ftp and junk are refused', W::urlError('http://example.com/x') !== null && W::urlError('ftp://example.com') !== null && W::urlError('nonsense') !== null && W::urlError('') !== null);
check('user:password in address refused', W::urlError('https://bob:pw@example.com/') !== null);
check('bad port and # part refused', W::urlError('https://example.com:99999/') !== null && W::urlError('https://example.com/#x') !== null);
check('over-long address refused', W::urlError('https://example.com/' . str_repeat('a', 500)) !== null);

check('event picks keep only known types, in a fixed order', W::cleanEvents(['unsubscribe', 'hack', 'open', 'open']) === ['open', 'unsubscribe']);
check('events round-trip through the stored text', W::parseEvents('open, unsubscribe,nope') === ['open', 'unsubscribe']);

$secret = W::newSecret();
check('secret looks right and is random', str_starts_with($secret, 'whsec_') && strlen($secret) === 54 && $secret !== W::newSecret());

$body = '{"id":"evt_1"}';
$sig = W::signature($secret, $body, 1765191730);
check('signature verifies', W::verify($secret, $body, $sig, 1765191740));
check('changed body fails', !W::verify($secret, $body . ' ', $sig, 1765191740));
check('wrong secret fails', !W::verify('whsec_other', $body, $sig, 1765191740));
check('old request (replay) fails', !W::verify($secret, $body, $sig, 1765191730 + 301));
check('malformed header fails', !W::verify($secret, $body, 'v1=abc', 1765191740) && !W::verify($secret, $body, '', 1765191740));
check('tampered timestamp fails', !W::verify($secret, $body, preg_replace('/t=\d+/', 't=1765191731', $sig), 1765191740));

check('wait grows 1, 5, 15, 60, 180 minutes', array_map([W::class, 'backoffMinutes'], [1, 2, 3, 4, 5, 20]) === [1, 5, 15, 60, 180, 180]);
check('turns off after 12 failures in a row', !W::shouldDisable(11) && W::shouldDisable(12));
check('only 2xx counts as success', W::success(200) && W::success(204) && !W::success(301) && !W::success(404) && !W::success(500) && !W::success(0));

$p = W::payload(['id' => 1042, 'event_type' => 'click', 'created_at' => '2026-12-08 11:02:10', 'campaign_id' => 7, 'campaign_name' => 'Offer',
    'email' => 'ada@example.com', 'contact_id' => 31, 'link_url' => 'https://shop.example/x', 'detail' => null]);
check('payload has id, type, UTC time, campaign and recipient', $p['id'] === 'evt_1042' && $p['type'] === 'click' && $p['created_at'] === '2026-12-08T11:02:10+00:00'
    && $p['data']['campaign'] === ['id' => 7, 'name' => 'Offer'] && $p['data']['recipient']['email'] === 'ada@example.com' && $p['data']['recipient']['contact_id'] === 31);
check('link included only when there is one; detail only when present', $p['data']['link']['url'] === 'https://shop.example/x' && !isset($p['data']['detail'])
    && isset(W::payload(['id' => 2, 'event_type' => 'bounce_hard', 'created_at' => '2026-12-08 11:02:10', 'campaign_id' => 7, 'email' => 'a@b.co', 'detail' => '550 no'])['data']['detail']));

$seen = [];
WebhookService::$transport = static function (string $url, string $body, array $headers) use (&$seen): array {
    $seen = compact('url', 'body', 'headers');
    return [204, null];
};
[$st] = WebhookService::post('https://example.com/h', $secret, ['id' => 'evt_9', 'type' => 'open', 'created_at' => 'x', 'data' => []]);
$sigHeader = '';
foreach ($seen['headers'] as $h) {
    if (str_starts_with($h, 'X-TEmailBox-Signature: ')) { $sigHeader = substr($h, strlen('X-TEmailBox-Signature: ')); }
}
check('post sends signed JSON with the event name', $st === 204 && $seen['url'] === 'https://example.com/h' && W::verify($secret, $seen['body'], $sigHeader, time())
    && in_array('X-TEmailBox-Event: open', $seen['headers'], true) && json_decode($seen['body'], true)['id'] === 'evt_9');

// The real transport must not reach private addresses or plain http.
WebhookService::$transport = null;
[$s1, $e1] = WebhookService::post('http://example.com/h', $secret, ['id' => 'e', 'type' => 'open', 'created_at' => 'x', 'data' => []]);
[$s2, $e2] = WebhookService::post('https://127.0.0.1/h', $secret, ['id' => 'e', 'type' => 'open', 'created_at' => 'x', 'data' => []]);
check('real transport refuses http and loopback', $s1 === 0 && $e1 !== null && $s2 === 0 && $e2 !== null);

echo $fail === 0 ? "\nAll webhook tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
