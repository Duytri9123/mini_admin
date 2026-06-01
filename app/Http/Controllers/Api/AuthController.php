<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\FcmTokenRequest;
use App\Http\Requests\Auth\GoogleLoginRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * AuthController — registration, login, Google sign-in, logout, profile, FCM.
 *
 * Issues Sanctum personal-access tokens (design 6.1). New accounts get the
 * baseline `user` role (design 8).
 *
 * Requirements: 1.1, 1.2, 1.3, 1.6, 9.4
 * Design: 6.1 Auth
 */
class AuthController extends Controller
{
    private const OTP_TTL_MINUTES = 5;
    private const ONBOARDING_TTL_MINUTES = 15;

    /** POST /auth/register — create account + issue token (Req 1.1). */
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::create([
            'name' => $data['name'],
            'username' => $data['username'] ?? null,
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'display_name' => $data['display_name'] ?? $data['name'],
            'role' => 'user',
            'status' => 'active',
        ]);
        $user->assignRole('user');

        return $this->respondWithToken($user, $request->input('device_name', 'app-mini'), 201);
    }

    /** POST /auth/login — verify credentials + issue token (Req 1.2, 1.3). */
    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], (string) $user->password)) {
            // 422 with a field error (Req 1.3 — invalid credentials).
            throw ValidationException::withMessages([
                'email' => ['Thông tin đăng nhập không chính xác.'],
            ]);
        }

        if ($user->status === 'banned') {
            throw ValidationException::withMessages([
                'email' => ['Tài khoản đã bị khóa.'],
            ]);
        }

        $user->forceFill(['last_active_at' => now()])->save();

        return $this->respondWithToken($user, $data['device_name'] ?? 'app-mini');
    }

    /** POST /auth/phone/request-otp — start phone-first auth. */
    public function requestPhoneOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^(\+84|0)[0-9]{9,10}$/'],
        ]);

        $phone = $this->normalizePhone($data['phone']);
        // TODO: Thay bằng SMS thật khi có kết nối OTP. Hiện tại dùng mã cố định để test.
        $otp = config('app.debug') ? '666666' : (string) random_int(100000, 999999);

        Cache::put($this->otpCacheKey($phone), [
            'otp' => $otp,
            'phone' => $phone,
            'expires_at' => now()->addMinutes(self::OTP_TTL_MINUTES)->toIso8601String(),
        ], now()->addMinutes(self::OTP_TTL_MINUTES));

        $payload = [
            'message' => 'Mã OTP đã được gửi.',
            'data' => [
                'phone' => $phone,
                'expiresIn' => self::OTP_TTL_MINUTES * 60,
            ],
        ];

        if (config('app.debug')) {
            $payload['data']['debugOtp'] = $otp;
        }

        return response()->json($payload);
    }

    /** POST /auth/phone/verify-otp — login existing user or request profile step. */
    public function verifyPhoneOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^(\+84|0)[0-9]{9,10}$/'],
            'otp' => ['required', 'digits_between:4,6'],
            'device_name' => ['sometimes', 'string', 'max:120'],
        ]);

        $phone = $this->normalizePhone($data['phone']);
        $this->assertValidOtp($phone, $data['otp']);

        $user = User::where('phone', $phone)->first();

        if (! $user || $this->needsPhoneProfile($user)) {
            $onboardingToken = Str::random(48);
            Cache::put($this->onboardingCacheKey($onboardingToken), [
                'phone' => $phone,
                'user_id' => $user?->id,
            ], now()->addMinutes(self::ONBOARDING_TTL_MINUTES));

            return response()->json([
                'data' => [
                    'requires_profile' => true,
                    'onboarding_token' => $onboardingToken,
                    'phone' => $phone,
                ],
            ]);
        }

        $user->forceFill([
            'phone_verified_at' => $user->phone_verified_at ?? now(),
            'last_active_at' => now(),
        ])->save();

        return $this->respondWithToken($user, $data['device_name'] ?? 'app-mini');
    }

    /** POST /auth/phone/complete-profile — create/update phone user with age/gender. */
    public function completePhoneProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^(\+84|0)[0-9]{9,10}$/'],
            'display_name' => ['required', 'string', 'min:2', 'max:50'],
            'age' => ['required', 'integer', 'min:13', 'max:100'],
            'gender' => ['required', 'in:male,female,other,prefer_not_to_say'],
            'otp' => ['nullable', 'digits_between:4,6'],
            'onboarding_token' => ['nullable', 'string', 'max:120'],
            'device_name' => ['sometimes', 'string', 'max:120'],
        ]);

        $phone = $this->normalizePhone($data['phone']);
        $this->assertProfileCompletionAllowed(
            $phone,
            $data['otp'] ?? null,
            $data['onboarding_token'] ?? null,
        );

        $user = User::where('phone', $phone)->first();
        if (! $user) {
            $tail = substr($phone, -4);
            $user = User::create([
                'name' => $data['display_name'],
                'username' => $this->makePhoneUsername($phone),
                'phone' => $phone,
                'phone_verified_at' => now(),
                'email' => $this->makePhoneEmail($phone),
                'password' => Hash::make(Str::random(40)),
                'display_name' => $data['display_name'],
                'age' => $data['age'],
                'gender' => $data['gender'],
                'role' => 'user',
                'status' => 'active',
                'last_active_at' => now(),
            ]);
            $user->assignRole('user');
        } else {
            $user->forceFill([
                'display_name' => $data['display_name'],
                'name' => $data['display_name'],
                'age' => $data['age'],
                'gender' => $data['gender'],
                'phone_verified_at' => $user->phone_verified_at ?? now(),
                'last_active_at' => now(),
            ])->save();
        }

        if (! empty($data['onboarding_token'])) {
            Cache::forget($this->onboardingCacheKey($data['onboarding_token']));
        }

        return $this->respondWithToken($user, $data['device_name'] ?? 'app-mini');
    }

    /** POST /auth/google — verify Google ID token, find-or-create user (Req 1.6). */
    public function google(GoogleLoginRequest $request): JsonResponse
    {
        $idToken = $request->validated()['id_token'];

        $payload = $this->verifyGoogleIdToken($idToken);
        if ($payload === null) {
            throw ValidationException::withMessages([
                'id_token' => ['Google token không hợp lệ.'],
            ]);
        }

        $user = User::where('email', $payload['email'])->first();
        if (! $user) {
            $user = User::create([
                'name' => $payload['name'] ?? $payload['email'],
                'email' => $payload['email'],
                'password' => Hash::make(Str::random(40)),
                'display_name' => $payload['name'] ?? null,
                'avatar_url' => $payload['picture'] ?? null,
                'role' => 'user',
                'status' => 'active',
                'email_verified_at' => now(),
            ]);
            $user->assignRole('user');
        }

        return $this->respondWithToken($user, $request->input('device_name', 'app-mini'));
    }

    /** GET /auth/me — current user + role (Req 1.x). */
    public function me(Request $request): JsonResponse
    {
        return UserResource::make($request->user())->response();
    }

    /** POST /auth/logout — revoke the current token (Req 1.x). */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        if ($token) {
            $token->delete();
        }

        return response()->json(['message' => 'Đã đăng xuất.']);
    }

    /** POST /auth/fcm-token — store the device push token (Req 9.4). */
    public function storeFcmToken(FcmTokenRequest $request): JsonResponse
    {
        $request->user()->forceFill([
            'fcm_token' => $request->validated()['fcm_token'],
        ])->save();

        return response()->json(['message' => 'Đã lưu FCM token.']);
    }

    /** Build the standard auth response: token + user. */
    private function respondWithToken(User $user, string $deviceName, int $status = 200): JsonResponse
    {
        $token = $user->createToken($deviceName)->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'tokenType' => 'Bearer',
                'user' => UserResource::make($user),
            ],
        ], $status);
    }

    private function normalizePhone(string $phone): string
    {
        $raw = preg_replace('/[\s\.\-]/', '', $phone) ?? $phone;

        if (str_starts_with($raw, '0')) {
            return '+84'.substr($raw, 1);
        }

        return $raw;
    }

    private function assertValidOtp(string $phone, string $otp): void
    {
        // TODO: Xóa khi có kết nối SMS thật. Mã 666666 luôn hợp lệ khi debug.
        if (config('app.debug') && $otp === '666666') {
            return;
        }

        $cached = Cache::get($this->otpCacheKey($phone));

        if (! is_array($cached) || ($cached['otp'] ?? null) !== $otp) {
            throw ValidationException::withMessages([
                'otp' => ['OTP không đúng hoặc đã hết hạn.'],
            ]);
        }
    }

    private function assertProfileCompletionAllowed(string $phone, ?string $otp, ?string $onboardingToken): void
    {
        if ($onboardingToken) {
            $cached = Cache::get($this->onboardingCacheKey($onboardingToken));
            if (is_array($cached) && ($cached['phone'] ?? null) === $phone) {
                return;
            }
        }

        if ($otp) {
            $this->assertValidOtp($phone, $otp);

            return;
        }

        throw ValidationException::withMessages([
            'otp' => ['Vui lòng xác thực OTP trước khi hoàn thiện hồ sơ.'],
        ]);
    }

    private function needsPhoneProfile(User $user): bool
    {
        return $user->age === null || $user->gender === null;
    }

    private function otpCacheKey(string $phone): string
    {
        return 'rls:phone-otp:'.$phone;
    }

    private function onboardingCacheKey(string $token): string
    {
        return 'rls:phone-onboarding:'.$token;
    }

    private function makePhoneEmail(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?: Str::random(8);

        return "phone-{$digits}@rls.local";
    }

    private function makePhoneUsername(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?: Str::random(8);

        return 'u'.$digits;
    }

    /**
     * Verify a Google ID token via Google's tokeninfo endpoint and confirm the
     * audience matches our GOOGLE_CLIENT_ID. Returns the claims or null.
     *
     * @return array{email: string, name?: string, picture?: string}|null
     */
    private function verifyGoogleIdToken(string $idToken): ?array
    {
        $clientId = config('services.google.client_id');

        try {
            $response = Http::asForm()->get('https://oauth2.googleapis.com/tokeninfo', [
                'id_token' => $idToken,
            ]);
        } catch (\Throwable $e) {
            return null;
        }

        if (! $response->ok()) {
            return null;
        }

        $claims = $response->json();

        if (! is_array($claims) || empty($claims['email'])) {
            return null;
        }

        // Audience must match our client id (guards against token reuse).
        if ($clientId && isset($claims['aud']) && $claims['aud'] !== $clientId) {
            return null;
        }

        return [
            'email' => $claims['email'],
            'name' => $claims['name'] ?? null,
            'picture' => $claims['picture'] ?? null,
        ];
    }
}
