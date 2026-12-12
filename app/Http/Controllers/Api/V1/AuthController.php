<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\SellerLeadConverted;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CustomerAddress;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\User;
use App\Models\VendorKycDocument;
use App\Models\VendorProfile;
use App\Notifications\MarketplaceAlertNotification;
use App\Services\EmailOtpService;
use App\Services\MediaStorageService;
use App\Services\OrderService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function __construct(
        protected MediaStorageService $mediaStorage,
        protected OrderService $orderService,
        protected EmailOtpService $emailOtpService
    ) {}

    public function sendSignupOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20', 'unique:users,phone'],
            'name' => ['nullable', 'string', 'max:150'],
            'purpose' => ['nullable', 'in:customer_signup,vendor_signup'],
        ], [
            'email.unique' => 'An account with this email address already exists. Please sign in instead.',
            'phone.unique' => 'This mobile number is already registered with another account.',
        ]);

        $purpose = $validated['purpose'] ?? EmailOtpService::PURPOSE_CUSTOMER_SIGNUP;
        $code = $this->emailOtpService->issueOtp(
            email: $validated['email'],
            purpose: $purpose,
            recipientName: (string) ($validated['name'] ?? 'Valued Patron'),
            ttlMinutes: 15,
            ip: $request->ip()
        );

        $payload = [
            'message' => "A 6-digit verification OTP has been sent to {$validated['email']}. Valid for 15 minutes.",
            'expires_in_minutes' => 15,
        ];

        if (app()->environment('local', 'testing') && in_array(config('mail.default'), ['log', 'array'], true)) {
            $payload['dev_otp'] = $code;
        }

        return response()->json($payload);
    }

    public function verifySignupOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:150'],
            'otp' => ['required', 'string', 'max:12'],
            'purpose' => ['nullable', 'in:customer_signup,vendor_signup'],
        ]);

        $purpose = $validated['purpose'] ?? EmailOtpService::PURPOSE_CUSTOMER_SIGNUP;
        $record = $this->emailOtpService->verifyOtp(
            email: $validated['email'],
            purpose: $purpose,
            code: $validated['otp'],
            consume: false
        );

        return response()->json([
            'verified' => true,
            'verification_token' => $record->verification_token,
            'message' => 'Email verified! Creating your account now.',
        ]);
    }

    public function registerCustomer(Request $request): JsonResponse
    {
        $maxAdultDob = Carbon::now('Asia/Kolkata')->subYears(18)->toDateString();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20', 'unique:users,phone'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'date_of_birth' => ['required', 'date', 'before_or_equal:' . $maxAdultDob],
            'accept_terms' => ['nullable', 'boolean'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'max:15'],
            'address_line_1' => ['nullable', 'string', 'max:200'],
            'address_line_2' => ['nullable', 'string', 'max:100'],
            'email_otp' => ['required_without:email_otp_token', 'nullable', 'string', 'max:12'],
            'email_otp_token' => ['nullable', 'string', 'max:120'],
        ], [
            'date_of_birth.before_or_equal' => 'You must be at least 18 years old to register.',
            'email_otp.required_without' => 'Please enter the 6-digit Email OTP sent to your email address.',
        ]);

        $otpRecord = $this->emailOtpService->validateRegistrationProof(
            email: $validated['email'],
            purpose: EmailOtpService::PURPOSE_CUSTOMER_SIGNUP,
            otpCode: $validated['email_otp'] ?? null,
            verificationToken: $validated['email_otp_token'] ?? null
        );

        $user = DB::transaction(function () use ($validated, $otpRecord) {
            $nowIst = Carbon::now('Asia/Kolkata');
            $rawLine1 = $validated['address_line_1'] ?? null;
            $rawLine2 = $validated['address_line_2'] ?? null;
            $normalizedLines = CustomerAddress::normalizeAddressLines($rawLine1, $rawLine2, 100);
            $fullAddress = trim(implode(', ', array_filter([
                $normalizedLines['address_line_1'],
                $normalizedLines['address_line_2'],
            ])));

            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'],
                'password' => $validated['password'],
                'status' => 'active',
                'address' => $fullAddress !== '' ? $fullAddress : null,
                'city' => $validated['city'] ?? null,
                'state' => $validated['state'] ?? null,
                'pincode' => $validated['pincode'] ?? null,
                'date_of_birth' => $validated['date_of_birth'],
                'terms_accepted_at' => $nowIst,
                'email_verified_at' => $nowIst,
            ]);
            $user->assignRole('customer');
            $user->ensureReferralCode();
            $this->emailOtpService->consumeRecord($otpRecord);

            if (! empty($validated['pincode']) || ! empty($validated['address_line_1'])) {
                CustomerAddress::create([
                    'user_id' => $user->id,
                    'label' => 'Home',
                    'recipient_name' => $validated['name'],
                    'phone' => $validated['phone'],
                    'address_line_1' => $normalizedLines['address_line_1'] !== '' ? $normalizedLines['address_line_1'] : ($validated['city'] ?? 'Primary Delivery Address'),
                    'address_line_2' => $normalizedLines['address_line_2'],
                    'city' => $validated['city'] ?? '',
                    'state' => $validated['state'] ?? '',
                    'pincode' => $validated['pincode'] ?? '',
                    'is_default' => true,
                ]);
            }

            return $user;
        });

        $token = $this->issueRoleToken($user, 'customer-spa');

        return response()->json([
            'message' => 'Email verified! Welcome to RIYANSH LIVING — your customer account is ready.',
            'token' => $token,
            'user' => $this->formatUserPayload($user),
        ], 201);
    }

    public function registerVendor(Request $request): JsonResponse
    {
        $maxAdultDob = Carbon::now('Asia/Kolkata')->subYears(18)->toDateString();

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'business_name' => ['required', 'string', 'max:180'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'mobile_number' => ['required', 'string', 'max:20', 'unique:users,phone'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'date_of_birth' => ['required', 'date', 'before_or_equal:' . $maxAdultDob],
            'accept_terms' => ['accepted'],
            'business_address' => ['required', 'string', 'max:500'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'pincode' => ['required', 'string', 'max:15'],
            'business_type' => ['required', 'string', 'max:80'],
            'gstin' => ['nullable', 'string', 'max:20'],
            'pan_number' => ['nullable', 'string', 'max:20'],
            'profile_image' => ['nullable', 'image', 'max:2048'],
            'business_logo' => ['nullable', 'image', 'max:2048'],
            'kyc_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:4096'],
            'kyc_document_type' => ['nullable', 'string', 'max:60'],
            'email_otp' => ['required_without:email_otp_token', 'nullable', 'string', 'max:12'],
            'email_otp_token' => ['nullable', 'string', 'max:120'],
        ], [
            'date_of_birth.before_or_equal' => 'You must be at least 18 years old to register as a vendor.',
            'accept_terms.accepted' => 'You must accept the Terms & Conditions and Privacy Policy.',
            'email_otp.required_without' => 'Please enter the 6-digit Email OTP sent to your business email address.',
        ]);

        $otpRecord = $this->emailOtpService->validateRegistrationProof(
            email: $validated['email'],
            purpose: EmailOtpService::PURPOSE_VENDOR_SIGNUP,
            otpCode: $validated['email_otp'] ?? null,
            verificationToken: $validated['email_otp_token'] ?? null
        );

        $result = DB::transaction(function () use ($request, $validated, $otpRecord) {
            $nowIst = Carbon::now('Asia/Kolkata');
            $profileImagePath = $request->hasFile('profile_image')
                ? $this->mediaStorage->storePublicMedia($request->file('profile_image'), 'vendors/profiles')
                : null;

            $businessLogoPath = $request->hasFile('business_logo')
                ? $this->mediaStorage->storePublicMedia($request->file('business_logo'), 'vendors/logos')
                : null;

            $user = User::create([
                'name' => $validated['full_name'],
                'email' => $validated['email'],
                'phone' => $validated['mobile_number'],
                'password' => $validated['password'],
                'avatar_path' => $profileImagePath,
                'status' => 'active',
                'address' => $validated['business_address'],
                'city' => $validated['city'],
                'state' => $validated['state'],
                'pincode' => $validated['pincode'],
                'date_of_birth' => $validated['date_of_birth'],
                'terms_accepted_at' => $nowIst,
                'email_verified_at' => $nowIst,
                'phone_verified_at' => $nowIst,
            ]);
            $user->assignRole('vendor');
            $this->emailOtpService->consumeRecord($otpRecord);

            $vendorCode = 'RL-VND-' . strtoupper(Str::random(6));

            $vendor = VendorProfile::create([
                'user_id' => $user->id,
                'vendor_code' => $vendorCode,
                'full_name' => $validated['full_name'],
                'business_name' => $validated['business_name'],
                'business_type' => $validated['business_type'],
                'email' => $validated['email'],
                'mobile_number' => $validated['mobile_number'],
                'business_address' => $validated['business_address'],
                'city' => $validated['city'],
                'state' => $validated['state'],
                'pincode' => $validated['pincode'],
                'gstin' => $validated['gstin'] ?? null,
                'pan_number' => $validated['pan_number'] ?? null,
                'profile_image' => $profileImagePath,
                'business_logo' => $businessLogoPath,
                'approval_status' => 'pending',
                'kyc_status' => $request->hasFile('kyc_document') ? 'submitted' : 'pending',
                'email_verified' => true,
                'mobile_verified' => true,
                'verification_code' => null,
            ]);

            if ($request->hasFile('kyc_document')) {
                $docFile = $request->file('kyc_document');
                $privatePath = $docFile->store('private/kyc/' . $vendor->id, 'local');
                VendorKycDocument::create([
                    'vendor_profile_id' => $vendor->id,
                    'document_type' => $validated['kyc_document_type'] ?? 'PAN / Business Proof',
                    'document_number' => $validated['pan_number'] ?? $validated['gstin'] ?? null,
                    'file_path' => $privatePath,
                    'original_name' => $docFile->getClientOriginalName(),
                    'mime_type' => $docFile->getClientMimeType(),
                    'status' => 'pending',
                ]);
            }

            $baseSlug = Str::slug($validated['business_name']);
            $slug = $baseSlug ?: 'vendor-shop';
            $suffix = 1;
            while (Shop::where('slug', $slug)->exists()) {
                $slug = $baseSlug . '-' . $suffix++;
            }

            $shop = Shop::create([
                'vendor_profile_id' => $vendor->id,
                'name' => $validated['business_name'],
                'slug' => $slug,
                'logo_path' => $businessLogoPath,
                'contact_email' => $validated['email'],
                'contact_phone' => $validated['mobile_number'],
                'address' => $validated['business_address'],
                'city' => $validated['city'],
                'state' => $validated['state'],
                'pincode' => $validated['pincode'],
                'status' => 'inactive',
                'status_reason' => 'Awaiting Super Admin approval.',
            ]);

            ShopSetting::create(['shop_id' => $shop->id]);

            ActivityLog::record($user->id, 'vendor.registered', $vendor, "Vendor {$vendor->business_name} registered with verified email.");

            $user->notify(new MarketplaceAlertNotification(
                'Vendor Registration Received',
                "Thank you for registering {$vendor->business_name} on RIYANSH LIVING. Your business email is verified and your application is under Super Admin review.",
                'vendor_registration'
            ));

            $admins = User::whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))->get();
            foreach ($admins as $admin) {
                $admin->notify(new MarketplaceAlertNotification(
                    'New Vendor Registration Pending Review',
                    "{$vendor->business_name} ({$vendor->full_name}, {$vendor->city}) applied to join RIYANSH LIVING.",
                    'admin_vendor_registration',
                    ['vendor_profile_id' => $vendor->id]
                ));
            }

            return compact('user', 'vendor');
        });

        SellerLeadConverted::dispatch(
            $result['user'],
            $result['vendor'],
            'registered',
            $request->input('lead_ref') ? trim((string) $request->input('lead_ref')) : null
        );

        $token = $this->issueRoleToken($result['user'], 'vendor-spa');

        return response()->json([
            'message' => 'Vendor registration submitted successfully. Awaiting Super Admin KYC approval.',
            'token' => $token,
            'user' => $this->formatUserPayload($result['user']),
        ], 201);
    }

    public function verifyContact(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:12'],
        ]);

        $user = $request->user();
        $vendor = $user->vendorProfile;

        if (! $vendor) {
            return response()->json(['message' => 'Vendor profile not found.'], 404);
        }

        $verifyFailKey = 'verify_contact_fail:' . $user->id;
        if (RateLimiter::tooManyAttempts($verifyFailKey, 5)) {
            $seconds = RateLimiter::availableIn($verifyFailKey);
            return response()->json([
                'message' => "Too many invalid verification attempts. Please try again in {$seconds} seconds.",
                'retry_after' => $seconds,
            ], 429);
        }

        if (! $vendor->verification_code || ! hash_equals((string) $vendor->verification_code, trim($validated['code']))) {
            RateLimiter::hit($verifyFailKey, 900);
            return response()->json(['message' => 'Invalid verification code.'], 422);
        }

        RateLimiter::clear($verifyFailKey);
        $now = Carbon::now('Asia/Kolkata');
        $user->update(['email_verified_at' => $now, 'phone_verified_at' => $now]);
        $vendor->update([
            'email_verified' => true,
            'mobile_verified' => true,
            'verification_code' => null,
        ]);

        return response()->json([
            'message' => 'Email and mobile verified successfully.',
            'user' => $this->formatUserPayload($user->fresh()),
        ]);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'max:160'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        $identifier = strtolower(trim($validated['email']));
        $lockKey = 'login_fail:' . sha1($identifier . '|' . $request->ip());

        if (RateLimiter::tooManyAttempts($lockKey, 5)) {
            $seconds = RateLimiter::availableIn($lockKey);
            ActivityLog::record(
                null,
                'auth.login_locked',
                null,
                'Locked out brute-force login attempts for ' . substr($identifier, 0, 120) . ' from IP ' . $request->ip()
            );

            return response()->json([
                'message' => "Too many failed login attempts. Sign-in temporarily locked for {$seconds} seconds.",
                'retry_after' => $seconds,
            ], 429);
        }

        $user = User::with('roles')
            ->where('email', trim($validated['email']))
            ->orWhere('phone', trim($validated['email']))
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            RateLimiter::hit($lockKey, 900);
            ActivityLog::record(
                $user?->id,
                'auth.login_failed',
                $user,
                'Failed login attempt for identifier: ' . substr($identifier, 0, 120) . ' from IP ' . $request->ip()
            );

            return response()->json(['message' => 'Invalid login credentials.'], 401);
        }

        if ($user->status !== 'active') {
            return response()->json(['message' => 'Your account is suspended or inactive. Please contact support via our Help Desk (/help-desk).'], 403);
        }

        RateLimiter::clear($lockKey);
        $token = $this->issueRoleToken($user, 'riyansh-spa');
        ActivityLog::record($user->id, 'auth.login', $user, 'User signed in from IP ' . $request->ip());

        return response()->json([
            'token' => $token,
            'user' => $this->formatUserPayload($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->formatUserPayload($request->user()),
        ]);
    }

    public function sessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentId = $user->currentAccessToken()?->id;
        $tokens = $user->tokens()
            ->latest()
            ->limit(25)
            ->get()
            ->map(fn ($t) => [
                'id' => $t->id,
                'name' => $t->name,
                'last_used_at' => $t->last_used_at?->toIso8601String(),
                'expires_at' => $t->expires_at?->toIso8601String(),
                'created_at' => $t->created_at?->toIso8601String(),
                'is_current' => $currentId !== null && (int) $t->id === (int) $currentId,
            ]);

        return response()->json([
            'active_sessions_count' => $user->tokens()->count(),
            'sessions' => $tokens,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Signed out successfully.']);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $user = $request->user();
        $revoked = $user->tokens()->delete();
        ActivityLog::record($user->id, 'auth.logout_all', $user, "Signed out all active sessions ({$revoked} tokens revoked)");

        return response()->json([
            'message' => 'Signed out from all active devices cleanly.',
            'revoked_tokens' => $revoked,
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'phone' => ['sometimes', 'string', 'max:20', 'unique:users,phone,' . $user->id],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'max:15'],
        ]);

        $user->update($validated);

        return response()->json([
            'message' => 'Profile updated.',
            'user' => $this->formatUserPayload($user->fresh()),
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = $request->user();
        if (! Hash::check($validated['current_password'], $user->password)) {
            return response()->json(['message' => 'Current password does not match.'], 422);
        }

        $user->update(['password' => $validated['password']]);
        $currentTokenId = $user->currentAccessToken()?->id;
        if ($currentTokenId) {
            $user->tokens()->where('id', '!=', $currentTokenId)->delete();
        }
        ActivityLog::record($user->id, 'auth.password_changed', $user, 'User changed account password and revoked other sessions');

        return response()->json(['message' => 'Password updated and other sessions signed out cleanly.']);
    }

    public function deleteAccount(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        if (! Hash::check($validated['current_password'], $user->password)) {
            return response()->json(['message' => 'Current password does not match.'], 422);
        }

        if ($user->hasRole('super_admin')) {
            return response()->json(['message' => 'Super Admin account cannot be self-deleted.'], 403);
        }

        $reason = trim((string) ($validated['reason'] ?? '')) ?: 'Account deleted by user';

        DB::transaction(function () use ($user, $reason): void {
            ActivityLog::record($user->id, 'auth.account_deleted', $user, "Account self-deleted: {$reason}");

            $vendor = $user->vendorProfile()->with('shop')->first();
            if ($vendor) {
                $vendor->products()->update(['status' => 'inactive']);
                if ($vendor->shop) {
                    $vendor->shop->update([
                        'status' => 'suspended',
                        'status_reason' => 'Vendor closed account',
                    ]);
                    $vendor->shop->delete();
                }
                $archivedVendorEmail = substr("deleted_{$vendor->id}_{$vendor->email}", 0, 145);
                $archivedMobile = substr("del_{$vendor->id}_" . preg_replace('/\D+/', '', (string) $vendor->mobile_number), 0, 20);
                $vendor->update([
                    'approval_status' => 'suspended',
                    'email' => $archivedVendorEmail,
                    'mobile_number' => $archivedMobile,
                ]);
                $vendor->delete();
            }

            $cart = $user->cart()->first();
            if ($cart) {
                $cart->items()->delete();
                $cart->delete();
            }
            $user->wishlists()->delete();
            $user->tokens()->delete();

            $archivedEmail = substr("deleted_{$user->id}_{$user->email}", 0, 145);
            $archivedPhone = $user->phone
                ? substr("del_{$user->id}_" . preg_replace('/\D+/', '', (string) $user->phone), 0, 20)
                : null;

            $user->update([
                'status' => 'deleted',
                'email' => $archivedEmail,
                'phone' => $archivedPhone,
            ]);
            $user->delete();
        });

        return response()->json([
            'message' => 'Your account and profile have been deleted cleanly.',
        ]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:160'],
        ]);

        $raw = trim($validated['identifier']);
        $user = User::where('email', $raw)
            ->orWhere('phone', $raw)
            ->first();

        if (! $user) {
            return response()->json([
                'message' => 'If an account matches that email or mobile number, a 6-digit Email OTP has been sent to the registered email address.',
            ]);
        }

        RateLimiter::clear('reset_otp_fail:' . sha1(strtolower($raw)));
        RateLimiter::clear('reset_otp_fail:' . sha1(strtolower($user->email)));

        $code = (string) random_int(100000, 999999);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            [
                'token' => Hash::make($code),
                'created_at' => Carbon::now('Asia/Kolkata'),
            ]
        );

        $this->emailOtpService->sendPasswordResetOtpMail($user->email, $user->name, $code, 30);

        ActivityLog::record($user->id, 'auth.password_reset_requested', $user, 'Requested 6-digit Email OTP for password reset');

        $payload = [
            'message' => 'A 6-digit Email OTP has been sent to your registered email address.',
            'expires_in_minutes' => 30,
        ];

        // Expose reset code ONLY when running tests or using non-production log/array mail driver
        if (app()->environment('local', 'testing') && in_array(config('mail.default'), ['log', 'array'], true)) {
            $payload['dev_reset_code'] = $code;
        }

        return response()->json($payload);
    }

    public function verifyForgotPasswordOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:160'],
            'token' => ['required', 'string', 'max:40'],
        ]);

        $check = $this->validateResetOtpOrFail($validated['identifier'], $validated['token']);
        if ($check instanceof JsonResponse) {
            return $check;
        }

        return response()->json([
            'verified' => true,
            'message' => 'Email OTP verified! Please set your new password.',
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:160'],
            'token' => ['required', 'string', 'max:40'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = $this->validateResetOtpOrFail($validated['identifier'], $validated['token']);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $raw = trim($validated['identifier']);
        RateLimiter::clear('reset_otp_fail:' . sha1(strtolower($raw)));
        RateLimiter::clear('reset_otp_fail:' . sha1(strtolower($user->email)));

        $user->update(['password' => $validated['password']]);
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        $user->tokens()->delete();

        ActivityLog::record($user->id, 'auth.password_reset', $user, 'Password reset completed via Email OTP');

        return response()->json([
            'message' => 'Password reset successful! You can now sign in with your new password.',
        ]);
    }

    protected function validateResetOtpOrFail(string $rawIdentifier, string $code): User|JsonResponse
    {
        $raw = trim($rawIdentifier);
        $failKey = 'reset_otp_fail:' . sha1(strtolower($raw));

        if (RateLimiter::tooManyAttempts($failKey, 5)) {
            $seconds = RateLimiter::availableIn($failKey);
            return response()->json([
                'message' => "Too many invalid reset attempts. Please request a new reset code after {$seconds} seconds.",
                'retry_after' => $seconds,
            ], 429);
        }

        $user = User::where('email', $raw)
            ->orWhere('phone', $raw)
            ->first();

        if (! $user) {
            RateLimiter::hit($failKey, 900);
            return response()->json(['message' => 'Invalid reset request or account not found.'], 422);
        }

        $record = DB::table('password_reset_tokens')->where('email', $user->email)->first();
        if (! $record || ! Hash::check(trim($code), $record->token)) {
            RateLimiter::hit($failKey, 900);
            if (RateLimiter::tooManyAttempts($failKey, 5)) {
                DB::table('password_reset_tokens')->where('email', $user->email)->delete();
                return response()->json([
                    'message' => 'Too many invalid reset code attempts. Reset code invalidated — please request a new code.',
                    'retry_after' => RateLimiter::availableIn($failKey),
                ], 429);
            }
            return response()->json(['message' => 'Invalid password reset Email OTP.'], 422);
        }

        if ($record->created_at && Carbon::parse($record->created_at, 'Asia/Kolkata')->addMinutes(30)->isPast()) {
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();

            return response()->json(['message' => 'Reset code has expired. Please request a new code.'], 422);
        }

        return $user;
    }

    protected function issueRoleToken(User $user, string $deviceName): string
    {
        $user->loadMissing('roles');
        $expiresAt = match (true) {
            $user->hasRole('super_admin') => Carbon::now()->addHours(12),
            $user->hasRole('vendor') => Carbon::now()->addHours(24),
            default => Carbon::now()->addDays(7),
        };

        return $user->createToken($deviceName, ['*'], $expiresAt)->plainTextToken;
    }

    protected function formatUserPayload(User $user): array
    {
        $user->loadMissing('roles', 'vendorProfile.shop');
        $vendor = $user->vendorProfile;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'avatar_path' => $user->avatar_path,
            'status' => $user->status,
            'address' => $user->address,
            'city' => $user->city,
            'state' => $user->state,
            'pincode' => $user->pincode,
            'date_of_birth' => $user->date_of_birth?->format('Y-m-d'),
            'terms_accepted_at' => $user->terms_accepted_at?->toIso8601String(),
            'wallet_balance' => (float) ($user->wallet_balance ?? 0),
            'referral_code' => $user->ensureReferralCode(),
            'roles' => $user->roles->pluck('name')->values(),
            'primary_role' => $user->primaryRole(),
            'vendor_profile' => $vendor ? [
                'id' => $vendor->id,
                'vendor_code' => $vendor->vendor_code,
                'business_name' => $vendor->business_name,
                'approval_status' => $vendor->approval_status,
                'kyc_status' => $vendor->kyc_status,
                'email_verified' => $vendor->email_verified,
                'mobile_verified' => $vendor->mobile_verified,
                'rejection_reason' => $vendor->rejection_reason,
                'shop' => $vendor->shop,
            ] : null,
        ];
    }
}
