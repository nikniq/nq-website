<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Passkey;
use App\Support\Audit;
use App\Support\WebAuthn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class PasskeyController extends Controller
{
    public function registerOptions(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'challenge' => WebAuthn::challenge('register'),
            'rp' => ['id' => WebAuthn::rpId(), 'name' => config('portal.name')],
            'user' => ['id' => WebAuthn::b64url('nq-user-'.$user->id), 'name' => $user->email, 'displayName' => $user->name],
            'pubKeyCredParams' => array_map(fn ($alg) => ['type' => 'public-key', 'alg' => $alg], WebAuthn::ALGORITHMS),
            'excludeCredentials' => $user->passkeys()->pluck('credential_id')->map(fn ($id) => ['type' => 'public-key', 'id' => $id])->all(),
            'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'preferred'],
            'attestation' => 'none',
            'timeout' => 120000,
        ]);
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'max:1024'],
            'clientDataJSON' => ['required', 'string'],
            'authenticatorData' => ['required', 'string'],
            'publicKey' => ['required', 'string'],
            'publicKeyAlgorithm' => ['required', 'integer'],
            'transports' => ['nullable', 'array'],
            'name' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            [$credentialId, $pem, $count] = WebAuthn::verifyRegistration($data);
        } catch (RuntimeException $e) {
            return response()->json(['message' => __('That passkey could not be saved. Please try again.')], 422);
        }
        if (Passkey::where('credential_id', $credentialId)->exists()) {
            return response()->json(['message' => __('That passkey is already registered.')], 422);
        }

        $user = $request->user();
        $passkey = $user->passkeys()->create([
            'name' => trim((string) ($data['name'] ?? '')) ?: self::guessName($request),
            'credential_id' => $credentialId,
            'public_key' => $pem,
            'algorithm' => (int) $data['publicKeyAlgorithm'],
            'sign_count' => $count,
            'transports' => array_values(array_filter($data['transports'] ?? [], 'is_string')),
        ]);
        Audit::log('passkey_added', $user, ['name' => $passkey->name]);
        session()->flash('status', __('Passkey added. You can now sign in with it.'));

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, Passkey $passkey): RedirectResponse
    {
        abort_unless($passkey->user_id === $request->user()->id, 404);
        $passkey->delete();
        Audit::log('passkey_removed', $request->user(), ['name' => $passkey->name]);

        return redirect()->to(route('profile').'#passkeys')->with('status', __('Passkey removed.'));
    }

    public function loginOptions(): JsonResponse
    {
        return response()->json([
            'challenge' => WebAuthn::challenge('login'),
            'rpId' => WebAuthn::rpId(),
            'allowCredentials' => [],
            'userVerification' => 'preferred',
            'timeout' => 120000,
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'max:1024'],
            'clientDataJSON' => ['required', 'string'],
            'authenticatorData' => ['required', 'string'],
            'signature' => ['required', 'string'],
            'userHandle' => ['nullable', 'string'],
        ]);
        $fail = fn () => response()->json(['message' => __('That passkey was not recognised. Try another sign-in method.')], 422);

        $passkey = Passkey::where('credential_id', $data['id'])->first();
        $user = $passkey?->user; // null for suspended (soft-deleted) accounts
        if (! $user) {
            session()->forget(WebAuthn::SESSION_KEY);

            return $fail();
        }
        if (! empty($data['userHandle']) && $data['userHandle'] !== WebAuthn::b64url('nq-user-'.$user->id)) {
            return $fail();
        }

        try {
            $count = WebAuthn::verifyAssertion($data, $passkey->public_key, $passkey->sign_count);
        } catch (RuntimeException $e) {
            Audit::log('login_failed', $user, ['method' => 'passkey']);

            return $fail();
        }

        $passkey->forceFill(['sign_count' => $count, 'last_used_at' => now()])->save();
        Auth::login($user, true);
        $request->session()->regenerate();

        return response()->json(['redirect' => redirect()->intended(route('dashboard'))->getTargetUrl()]);
    }

    private static function guessName(Request $request): string
    {
        $ua = (string) $request->userAgent();
        foreach (['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Macintosh' => 'Mac', 'Windows' => 'Windows', 'CrOS' => 'Chromebook', 'Linux' => 'Linux'] as $needle => $label) {
            if (str_contains($ua, $needle)) {
                return __('Passkey on :device', ['device' => $label]);
            }
        }

        return __('Passkey');
    }
}
