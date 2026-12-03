<?php
declare(strict_types=1);

namespace App\Services;

/** Ed25519 signatures for license answers. The vendor signs with a private key that never leaves its server; customer copies only hold the public key. */
final class LicenseSigner
{
    /** @return array{public:string,secret:string} base64 strings */
    public static function generateKeyPair(): array
    {
        $kp = sodium_crypto_sign_keypair();
        return [
            'public' => base64_encode(sodium_crypto_sign_publickey($kp)),
            'secret' => base64_encode(sodium_crypto_sign_secretkey($kp)),
        ];
    }

    /** @param array<string,mixed> $payload @return array{payload:string,signature:string} */
    public static function sign(array $payload, string $secretB64): array
    {
        $secret = base64_decode($secretB64, true);
        if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new \RuntimeException('The license private key is missing or malformed.');
        }
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        return ['payload' => $json, 'signature' => base64_encode(sodium_crypto_sign_detached($json, $secret))];
    }

    /** @return ?array<string,mixed> the payload when the signature is valid, otherwise null */
    public static function open(string $payloadJson, string $signatureB64, string $publicB64): ?array
    {
        $pub = base64_decode($publicB64, true);
        $sig = base64_decode($signatureB64, true);
        if ($pub === false || $sig === false || strlen($pub) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return null;
        }
        if (!sodium_crypto_sign_verify_detached($sig, $payloadJson, $pub)) {
            return null;
        }
        $data = json_decode($payloadJson, true);
        return is_array($data) ? $data : null;
    }
}
