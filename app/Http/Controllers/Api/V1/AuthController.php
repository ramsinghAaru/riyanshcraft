<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\CustomerAddress;
use App\Models\Shop;
use App\Models\ShopSetting;
use App\Models\User;
use App\Models\VendorKycDocument;
use App\Models\VendorProfile;
use App\Notifications\MarketplaceAlertNotification;
use App\Services\MediaStorageService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function __construct(
        protected MediaStorageService $mediaStorage
    ) {}
    public function registerCustomer(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20', 'unique:users,phone'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pincode' => ['nullable', 'string', 'max:15'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
        ]);

        $user = DB::transaction(function () use ($validated) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'],
                'password' => $validated['password'],
                'status' => 'active',
                'address' => $validated['address_line_1'] ?? null,
                'city' => $validated['city'] ?? null,
                'state' => $validated['state'] ?? null,
                'pincode' => $validated['pincode'] ?? null,
                'email_verified_at' => Carbon::now('Asia/Kolkata'),
            ]);
            $user->assignRole('customer');

            if (! empty($validated['pincode']) || ! empty($validated['address_line_1'])) {
                CustomerAddress::create([
                    'user_id' => $user->id,
                    'label' => 'Home',
                    'recipient_name' => $validated['name'],
                    'phone' => $validated['phone'],
                    'address_line_1' => $validated['address_line_1'] ?: ($validated['city'] ?? 'Primary Delivery Address'),
                    'city' => $validated['city'] ?? '',
                    'state' => $validated['state'] ?? '',
                    'pincode' => $validated['pincode'] ?? '',
                    'is_default' => true,
                ]);
            }

            return $user;
        });

        $token = $user->createToken('customer-spa')->plainTextToken;

        return response()->json([
            'message' => 'Welcome to RIYANSH LIVING! Your customer account is ready.',
            'token' => $token,
            'user' => $this->formatUserPayload($user),
        ], 201);
    }

    public function registerVendor(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'business_name' => ['required', 'string', 'max:180'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'mobile_number' => ['required', 'string', 'max:20', 'unique:users,phone'],
            'password' => ['required', 'confirmed', Password::min(8)],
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
        ]);

        $result = DB::transaction(function () use ($request, $validated) {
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
            ]);
            $user->assignRole('vendor');

            $verificationCode = (string) random_int(100000, 999999);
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
                'verification_code' => $verificationCode,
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

            ActivityLog::record($user->id, 'vendor.registered', $vendor, "Vendor {$vendor->business_name} registered.");

            $user->notify(new MarketplaceAlertNotification(
                'Vendor Registration Received',
                "Thank you for registering {$vendor->business_name} on RIYANSH LIVING. Verify your contact using code {$verificationCode} while Super Admin reviews your application.",
                'vendor_registration',
                ['verification_code' => $verificationCode]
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

            return compact('user', 'vendor', 'verificationCode');
        });

        $token = $result['user']->createToken('vendor-spa')->plainTextToken;

        return response()->json([
            'message' => 'Vendor registration submitted. Please verify your email/mobile and await Super Admin approval.',
            'token' => $token,
            'verification_hint' => app()->environment('local', 'testing') ? $result['verificationCode'] : null,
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

        if ($vendor->verification_code !== $validated['code']) {
            return response()->json(['message' => 'Invalid verification code.'], 422);
        }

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
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $user = User::with('roles')
            ->where('email', $validated['email'])
            ->orWhere('phone', $validated['email'])
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            ActivityLog::record(
                $user?->id,
                'auth.login_failed',
                $user,
                'Failed login attempt for identifier: ' . substr($validated['email'], 0, 120) . ' from IP ' . $request->ip()
            );

            return response()->json(['message' => 'Invalid login credentials.'], 401);
        }

        if ($user->status !== 'active') {
            return response()->json(['message' => 'Your account is suspended or inactive. Please contact support via our Help Desk (/help-desk).'], 403);
        }

        $token = $user->createToken('riyansh-spa')->plainTextToken;
        ActivityLog::record($user->id, 'auth.login', $user, 'User signed in');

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

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Signed out successfully.']);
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
        ActivityLog::record($user->id, 'auth.password_changed', $user, 'User changed account password');

        return response()->json(['message' => 'Password updated cleanly.']);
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
