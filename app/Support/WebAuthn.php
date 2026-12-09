<?php

namespace App\Support;

use RuntimeException;

/**
 * Minimal WebAuthn (passkeys) relying party, no attestation ("none").
 *
 * The browser hands us the credential's public key as SPKI DER
 * (AuthenticatorAttestationResponse.getPublicKey()) and the raw
 * authenticator data, so no CBOR parsing is needed. Signatures are checked
 * with openssl: ES256 (-7) and RS256 (-257).
 */
class WebAuthn
{
    public const ALGORITHMS = [-7, -257];

    public const SESSION_KEY = 'webauthn.challenge';

    public static function rpId(): string
    {
        return (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: request()->getHost());
    }

    public static function origin(): string
    {
        $url = parse_url((string) config('app.url'));
        if (empty($url['host'])) {
            return request()->getSchemeAndHttpHost();
        }

        return ($url['scheme'] ?? 'https').'://'.$url['host'].(isset($url['port']) ? ':'.$url['port'] : '');
    }

    /** A fresh challenge, remembered in the session for one ceremony. */
    public static function challenge(string $purpose): string
    {
        $challenge = self::b64url(random_bytes(32));
        session()->put(self::SESSION_KEY, ['purpose' => $purpose, 'value' => $challenge, 'expires' => now()->addMinutes(5)->timestamp]);

        return $challenge;
    }

    public static function b64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function unb64url(string $text): string
    {
        $raw = base64_decode(strtr($text, '-_', '+/'), true);
        if ($raw === false) {
            throw new RuntimeException('Bad encoding.');
        }

        return $raw;
    }

    /**
     * Check a registration. Returns [credentialId (b64url), publicKeyPem, signCount].
     */
    public static function verifyRegistration(array $data): array
    {
        $authData = self::checkClient($data, 'webauthn.create', 'register');

        if (strlen($authData) < 55 || ! (ord($authData[32]) & 0x40)) {
            throw new RuntimeException('No credential data.');
        }
        $idLength = unpack('n', substr($authData, 53, 2))[1];
        $credentialId = substr($authData, 55, $idLength);
        if (strlen($credentialId) !== $idLength || ! hash_equals($credentialId, self::unb64url((string) ($data['id'] ?? '')))) {
            throw new RuntimeException('Credential id mismatch.');
        }

        if (! in_array((int) ($data['publicKeyAlgorithm'] ?? 0), self::ALGORITHMS, true)) {
            throw new RuntimeException('Unsupported algorithm.');
        }
        $der = self::unb64url((string) ($data['publicKey'] ?? ''));
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
        if (! openssl_pkey_get_public($pem)) {
            throw new RuntimeException('Bad public key.');
        }

        return [self::b64url($credentialId), $pem, unpack('N', substr($authData, 33, 4))[1]];
    }

    /** Check a sign-in assertion against the stored key. Returns the new sign count. */
    public static function verifyAssertion(array $data, string $publicKeyPem, int $storedCount): int
    {
        $authData = self::checkClient($data, 'webauthn.get', 'login');
        $clientData = self::unb64url((string) $data['clientDataJSON']);
        $signature = self::unb64url((string) ($data['signature'] ?? ''));

        if (openssl_verify($authData.hash('sha256', $clientData, true), $signature, $publicKeyPem, OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('Bad signature.');
        }

        $count = unpack('N', substr($authData, 33, 4))[1];
        if (($count !== 0 || $storedCount !== 0) && $count <= $storedCount) {
            throw new RuntimeException('Sign count went backwards: possible cloned authenticator.');
        }

        return $count;
    }

    /** Shared checks: challenge, type, origin, RP id hash and user presence. Returns raw authenticator data. */
    private static function checkClient(array $data, string $type, string $purpose): string
    {
        $expected = session()->pull(self::SESSION_KEY);
        if (! is_array($expected) || $expected['purpose'] !== $purpose || $expected['expires'] < now()->timestamp) {
            throw new RuntimeException('Challenge expired.');
        }

        $client = json_decode(self::unb64url((string) ($data['clientDataJSON'] ?? '')), true);
        if (! is_array($client) || ($client['type'] ?? null) !== $type
            || ! hash_equals($expected['value'], (string) ($client['challenge'] ?? ''))
            || ($client['origin'] ?? null) !== self::origin()) {
            throw new RuntimeException('Client data mismatch.');
        }

        $authData = self::unb64url((string) ($data['authenticatorData'] ?? ''));
        if (strlen($authData) < 37 || ! hash_equals(hash('sha256', self::rpId(), true), substr($authData, 0, 32))) {
            throw new RuntimeException('Wrong relying party.');
        }
        if (! (ord($authData[32]) & 0x01)) {
            throw new RuntimeException('User not present.');
        }

        return $authData;
    }
}
