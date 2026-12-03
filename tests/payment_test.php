<?php
declare(strict_types=1);

// Run: php tests/payment_test.php  (Paystack rules, webhook signature, client against a fake Paystack)
define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/app/bootstrap.php';

use App\Core\Config;
use App\Services\PaymentRules as R;
use App\Services\PaystackClient;

$fail = 0;
function check(string $name, bool $ok): void
{
    global $fail;
    echo ($ok ? '  ok   ' : '  FAIL ') . $name . "\n";
    if (!$ok) { $fail++; }
}

// money
check('naira to kobo', R::toMinor('49999.50') === 4999950 && R::toMinor(15000) === 1500000 && R::toMinor('0.1') === 10);
check('money format', R::money(1500000, 'NGN') === '₦15,000' && R::money(4999950, 'NGN') === '₦49,999.50' && R::money(500, 'USD') === '$5');
check('reference shape', (bool) preg_match('/^TM-\d{6}-[A-F0-9]{12}$/', R::newReference()) && R::newReference() !== R::newReference());

// checkout form
[$b, $e] = R::parseCheckout("  Ada   Obi ", ' ADA@Example.com ', 'selfhosted');
check('checkout parsed', $e === null && $b === ['name' => 'Ada Obi', 'email' => 'ada@example.com', 'edition' => 'selfhosted']);
check('edition defaults to hosted', R::parseCheckout('A', 'a@b.co', 'weird')[0]['edition'] === 'hosted');
check('rejects bad email', R::parseCheckout('A', 'nope', 'hosted')[0] === null);
check('rejects empty name', R::parseCheckout('  ', 'a@b.co', 'hosted')[0] === null);

// judging a Paystack verify answer
$pay = ['reference' => 'TM-1', 'amount_minor' => 1500000, 'currency' => 'NGN'];
$good = ['status' => 'success', 'reference' => 'TM-1', 'amount' => 1500000, 'currency' => 'NGN'];
check('exact payment accepted', R::judge($pay, $good)[0] === true);
check('underpayment refused', R::judge($pay, ['amount' => 100] + $good)[0] === false);
check('overpayment refused too (must match)', R::judge($pay, ['amount' => 1600000] + $good)[0] === false);
check('wrong currency refused', R::judge($pay, ['currency' => 'USD'] + $good)[0] === false);
check('other reference refused', R::judge($pay, ['reference' => 'TM-2'] + $good)[0] === false);
check('failed status refused', R::judge($pay, ['status' => 'failed'] + $good)[0] === false);
check('missing amount refused', R::judge($pay, ['status' => 'success', 'reference' => 'TM-1', 'currency' => 'NGN'])[0] === false);

// webhook signature
$body = '{"event":"charge.success","data":{"reference":"TM-1"}}';
$secret = 'sk_test_abc123';
$sig = hash_hmac('sha512', $body, $secret);
check('valid signature', R::webhookSignatureOk($body, $sig, $secret));
check('upper-case hex signature still valid', R::webhookSignatureOk($body, strtoupper($sig), $secret));
check('changed body refused', !R::webhookSignatureOk($body . ' ', $sig, $secret));
check('wrong key refused', !R::webhookSignatureOk($body, $sig, 'sk_test_other'));
check('missing signature refused', !R::webhookSignatureOk($body, '', $secret));
check('no secret configured refused', !R::webhookSignatureOk($body, hash_hmac('sha512', $body, ''), ''));

// client against a fake Paystack
Config::set('paystack.secret_key', 'sk_test_abc123');
Config::set('paystack.currency', 'ngn');
check('configured + test mode + currency', PaystackClient::configured() && PaystackClient::testMode() && PaystackClient::currency() === 'NGN');
$seen = [];
PaystackClient::$transport = function (string $method, string $url, ?string $json) use (&$seen): array {
    $seen[] = [$method, $url, $json];
    if (str_contains($url, '/transaction/initialize')) {
        return ['status' => 200, 'body' => json_encode(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc', 'reference' => 'TM-1']])];
    }
    if (str_contains($url, '/transaction/verify/TM-1')) {
        return ['status' => 200, 'body' => json_encode(['status' => true, 'data' => ['status' => 'success', 'reference' => 'TM-1', 'amount' => 1500000, 'currency' => 'NGN', 'id' => 99]])];
    }
    return ['status' => 404, 'body' => json_encode(['status' => false, 'message' => 'Transaction reference not found'])];
};
[$u, $err] = PaystackClient::initialize('a@b.co', 1500000, 'NGN', 'TM-1', 'https://temail.com/pay/return/k', ['plan' => 'Starter']);
$sent = json_decode((string) $seen[0][2], true);
check('initialize returns checkout url', $u === 'https://checkout.paystack.com/abc' && $err === null);
check('initialize sends amount in kobo + callback', $sent['amount'] === 1500000 && $sent['callback_url'] === 'https://temail.com/pay/return/k' && $sent['currency'] === 'NGN');
[$d, $err] = PaystackClient::verify('TM-1');
check('verify returns data', $d !== null && R::judge($pay, $d)[0] === true);
[$d, $err] = PaystackClient::verify('TM-404');
check('verify unknown reference gives message', $d === null && str_contains((string) $err, 'not found'));
PaystackClient::$transport = static fn() => null;
check('network down handled', PaystackClient::verify('TM-1')[0] === null && PaystackClient::initialize('a@b.co', 1, 'NGN', 'x', 'y', [])[0] === null);
PaystackClient::$transport = null;
Config::set('paystack.secret_key', 'not-a-key');
check('bad key not "configured"', !PaystackClient::configured());
Config::set('paystack.currency', 'EUR');
check('unsupported currency falls back to NGN', PaystackClient::currency() === 'NGN');

echo $fail === 0 ? "\nAll payment tests OK\n" : "\n$fail FAILED\n";
exit($fail === 0 ? 0 : 1);
