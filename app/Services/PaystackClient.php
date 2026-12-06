<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;

/** HOSTED EDITION ONLY. Thin wrapper over the two Paystack calls we need. Secret key comes from .env (PAYSTACK_SECRET_KEY). */
final class PaystackClient
{
    private const API = 'https://api.paystack.co';

    /** Tests replace the network with function(string $method, string $url, ?string $json): ?array{status:int,body:string}. */
    public static $transport = null;

    public static function secretKey(): string
    {
        return (string) Config::get('paystack.secret_key', '');
    }

    public static function configured(): bool
    {
        return preg_match('/^sk_(test|live)_[A-Za-z0-9]+$/', self::secretKey()) === 1;
    }

    public static function testMode(): bool
    {
        return str_starts_with(self::secretKey(), 'sk_test_');
    }

    public static function currency(): string
    {
        $c = strtoupper((string) Config::get('paystack.currency', 'NGN'));
        return in_array($c, PaymentRules::CURRENCIES, true) ? $c : 'NGN';
    }

    /** @return array{0:?string,1:?string} [authorization_url, error] */
    public static function initialize(string $email, int $amountMinor, string $currency, string $reference, string $callbackUrl, array $metadata): array
    {
        [$status, $body] = self::request('POST', '/transaction/initialize', json_encode([
            'email' => $email, 'amount' => $amountMinor, 'currency' => $currency, 'reference' => $reference,
            'callback_url' => $callbackUrl, 'metadata' => $metadata,
        ], JSON_UNESCAPED_SLASHES));
        if ($body === null) {
            return [null, 'Could not reach Paystack. Try again in a moment.'];
        }
        if ($status !== 200 || empty($body['status']) || empty($body['data']['authorization_url'])) {
            error_log('paystack initialize: HTTP ' . $status . ' ' . (string) ($body['message'] ?? ''));
            return [null, 'Paystack did not accept the payment request. Try again, or contact us if it keeps happening.'];
        }
        return [(string) $body['data']['authorization_url'], null];
    }

    /** @return array{0:?array<string,mixed>,1:?string} [Paystack data object, error] */
    public static function verify(string $reference): array
    {
        [$status, $body] = self::request('GET', '/transaction/verify/' . rawurlencode($reference), null);
        if ($body === null) {
            return [null, 'Could not reach Paystack.'];
        }
        if ($status !== 200 || empty($body['status']) || !is_array($body['data'] ?? null)) {
            return [null, (string) ($body['message'] ?? 'Paystack could not verify this payment.')];
        }
        return [$body['data'], null];
    }

    /** Ask Paystack to refund a whole transaction. @return ?string error text, null when Paystack accepted the refund */
    public static function refund(string $reference): ?string
    {
        [$status, $body] = self::request('POST', '/refund', json_encode(['transaction' => $reference], JSON_UNESCAPED_SLASHES));
        if ($body === null) {
            return 'Could not reach Paystack.';
        }
        if (!in_array($status, [200, 201], true) || empty($body['status'])) {
            return (string) ($body['message'] ?? 'Paystack refused the refund.');
        }
        return null;
    }

    /** @return array{0:int,1:?array<string,mixed>} */
    private static function request(string $method, string $path, ?string $json): array
    {
        $url = self::API . $path;
        if (self::$transport !== null) {
            $res = (self::$transport)($method, $url, $json);
        } else {
            $res = self::curl($method, $url, $json);
        }
        if ($res === null) {
            return [0, null];
        }
        $b = json_decode($res['body'], true);
        return [$res['status'], is_array($b) ? $b : []];
    }

    /** @return ?array{status:int,body:string} */
    private static function curl(string $method, string $url, ?string $json): ?array
    {
        if (!function_exists('curl_init') || self::secretKey() === '') {
            return null;
        }
        $ch = curl_init($url);
        $opts = [
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . self::secretKey(), 'Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ];
        if ($method === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = (string) $json;
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return $body === false || $status === 0 ? null : ['status' => $status, 'body' => (string) $body];
    }
}
