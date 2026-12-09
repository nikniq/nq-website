<?php

namespace Tests\Feature;

use App\Models\Passkey;
use App\Models\User;
use App\Support\WebAuthn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasskeyTest extends TestCase
{
    use RefreshDatabase;

    private $key;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://nikniq.test']);
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    }

    private function spki(): string
    {
        $pem = openssl_pkey_get_details($this->key)['key'];

        return base64_decode(preg_replace('/-----[^-]+-----|\s/', '', $pem));
    }

    private function clientData(string $type, string $challenge, string $origin = 'https://nikniq.test'): string
    {
        return json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin]);
    }

    private function register(User $user, string $credId = 'cred-1'): void
    {
        $challenge = $this->actingAs($user)->postJson('/passkeys/options')->assertOk()->json('challenge');
        $authData = hash('sha256', 'nikniq.test', true).chr(0x45).pack('N', 0).str_repeat("\0", 16).pack('n', strlen($credId)).$credId;

        $this->postJson('/passkeys', [
            'id' => WebAuthn::b64url($credId),
            'clientDataJSON' => WebAuthn::b64url($this->clientData('webauthn.create', $challenge)),
            'authenticatorData' => WebAuthn::b64url($authData),
            'publicKey' => WebAuthn::b64url($this->spki()),
            'publicKeyAlgorithm' => -7,
            'transports' => ['internal'],
        ])->assertOk();
    }

    private function assertion(string $challenge, int $count, string $origin = 'https://nikniq.test', string $credId = 'cred-1'): array
    {
        $authData = hash('sha256', 'nikniq.test', true).chr(0x05).pack('N', $count);
        $clientData = $this->clientData('webauthn.get', $challenge, $origin);
        openssl_sign($authData.hash('sha256', $clientData, true), $sig, $this->key, OPENSSL_ALGO_SHA256);

        return ['id' => WebAuthn::b64url($credId), 'clientDataJSON' => WebAuthn::b64url($clientData), 'authenticatorData' => WebAuthn::b64url($authData), 'signature' => WebAuthn::b64url($sig)];
    }

    public function test_player_adds_a_passkey_and_signs_in_with_it(): void
    {
        $user = User::factory()->create();
        $this->register($user);
        $this->assertSame(1, $user->passkeys()->count());
        $this->get('/profile')->assertOk()->assertSee('Passkey');

        auth()->logout();
        $challenge = $this->postJson('/passkeys/login/options')->assertOk()->json('challenge');
        $this->postJson('/passkeys/login', $this->assertion($challenge, 1))->assertOk()->assertJsonPath('redirect', route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull(Passkey::first()->last_used_at);
    }

    public function test_wrong_origin_replayed_challenge_and_old_counter_are_rejected(): void
    {
        $user = User::factory()->create();
        $this->register($user);
        auth()->logout();

        $challenge = $this->postJson('/passkeys/login/options')->json('challenge');
        $this->postJson('/passkeys/login', $this->assertion($challenge, 1, 'https://evil.test'))->assertStatus(422);
        $this->postJson('/passkeys/login', $this->assertion($challenge, 1))->assertStatus(422); // challenge was used up
        $this->assertGuest();

        $challenge = $this->postJson('/passkeys/login/options')->json('challenge');
        $this->postJson('/passkeys/login', $this->assertion($challenge, 5))->assertOk();
        auth()->logout();
        $challenge = $this->postJson('/passkeys/login/options')->json('challenge');
        $this->postJson('/passkeys/login', $this->assertion($challenge, 5))->assertStatus(422);
    }

    public function test_tampered_signature_and_suspended_accounts_cannot_sign_in(): void
    {
        $user = User::factory()->create();
        $this->register($user);
        auth()->logout();

        $challenge = $this->postJson('/passkeys/login/options')->json('challenge');
        $body = $this->assertion($challenge, 1);
        $body['signature'] = WebAuthn::b64url(str_repeat('x', 70));
        $this->postJson('/passkeys/login', $body)->assertStatus(422);

        $user->suspend();
        $challenge = $this->postJson('/passkeys/login/options')->json('challenge');
        $this->postJson('/passkeys/login', $this->assertion($challenge, 2))->assertStatus(422);
        $this->assertGuest();
    }

    public function test_player_can_remove_only_their_own_passkey(): void
    {
        $owner = User::factory()->create();
        $this->register($owner);
        $passkey = Passkey::first();

        $this->actingAs(User::factory()->create())->delete('/passkeys/'.$passkey->id)->assertNotFound();
        $this->actingAs($owner)->delete('/passkeys/'.$passkey->id)->assertRedirect();
        $this->assertSame(0, Passkey::count());
    }
}
