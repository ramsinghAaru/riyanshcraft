<?php

namespace App\Services;

use App\Mail\AuthOtpMail;
use App\Models\EmailOtp;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class EmailOtpService
{
    public const PURPOSE_CUSTOMER_SIGNUP = 'customer_signup';

    public const PURPOSE_VENDOR_SIGNUP = 'vendor_signup';

    public const PURPOSE_FORGOT_PASSWORD = 'forgot_password';

    public function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    /**
     * Issue a 6-digit Email OTP and deliver the branded RIYANSH LIVING HTML email.
     */
    public function issueOtp(
        string $email,
        string $purpose,
        string $recipientName = 'Valued Patron',
        int $ttlMinutes = 15,
        ?string $ip = null,
        ?string $fixedCode = null
    ): string {
        $normalized = $this->normalizeEmail($email);
        $failKey = $this->failRateKey($purpose, $normalized);
        $code = $fixedCode ?? (string) random_int(100000, 999999);

        DB::transaction(function () use ($normalized, $purpose, $code, $recipientName, $ttlMinutes, $ip) {
            EmailOtp::updateOrCreate(
                ['email' => $normalized, 'purpose' => $purpose],
                [
                    'otp_hash' => Hash::make($code),
                    'verification_token' => null,
                    'attempts' => 0,
                    'verified_at' => null,
                    'consumed_at' => null,
                    'expires_at' => Carbon::now('Asia/Kolkata')->addMinutes($ttlMinutes),
                    'ip_address' => $ip,
                ]
            );

            $this->sendOtpMail($normalized, $recipientName, $code, $purpose, $ttlMinutes);
        });

        RateLimiter::clear($failKey);

        return $code;
    }

    /**
     * Verify a 6-digit OTP code cleanly with lockout protection.
     */
    public function verifyOtp(string $email, string $purpose, string $code, bool $consume = false): EmailOtp
    {
        $normalized = $this->normalizeEmail($email);
        $failKey = $this->failRateKey($purpose, $normalized);

        if (RateLimiter::tooManyAttempts($failKey, 5)) {
            $seconds = RateLimiter::availableIn($failKey);
            throw ValidationException::withMessages([
                'email_otp' => ["Too many invalid OTP attempts. Please request a new Email OTP after {$seconds} seconds."],
            ]);
        }

        $record = EmailOtp::where('email', $normalized)
            ->where('purpose', $purpose)
            ->first();

        if (! $record || $record->consumed_at !== null) {
            RateLimiter::hit($failKey, 900);
            throw ValidationException::withMessages([
                'email_otp' => ['Please request a fresh 6-digit Email OTP to verify your email address.'],
            ]);
        }

        if ($record->expires_at->isPast()) {
            RateLimiter::hit($failKey, 900);
            throw ValidationException::withMessages([
                'email_otp' => ['Your Email OTP has expired. Please click Resend Email OTP.'],
            ]);
        }

        if (! Hash::check(trim($code), $record->otp_hash)) {
            RateLimiter::hit($failKey, 900);
            $record->increment('attempts');
            if ($record->attempts >= 5) {
                $record->update(['consumed_at' => Carbon::now('Asia/Kolkata')]);
                throw ValidationException::withMessages([
                    'email_otp' => ['Too many wrong OTP attempts. Code invalidated — please request a new Email OTP.'],
                ]);
            }

            throw ValidationException::withMessages([
                'email_otp' => ['Invalid 6-digit Email OTP. Please check your inbox and try again.'],
            ]);
        }

        RateLimiter::clear($failKey);
        $now = Carbon::now('Asia/Kolkata');

        $record->update([
            'verified_at' => $record->verified_at ?? $now,
            'verification_token' => $record->verification_token ?: Str::random(48),
            'consumed_at' => $consume ? $now : null,
        ]);

        return $record->fresh();
    }

    /**
     * Validate signup OTP proof before creating a user/vendor, and return the record to consume inside transaction.
     */
    public function validateRegistrationProof(
        string $email,
        string $purpose,
        ?string $otpCode = null,
        ?string $verificationToken = null
    ): EmailOtp {
        $normalized = $this->normalizeEmail($email);
        $code = trim((string) $otpCode);
        $token = trim((string) $verificationToken);

        if ($code !== '') {
            return $this->verifyOtp($normalized, $purpose, $code, false);
        }

        if ($token !== '') {
            $record = EmailOtp::where('email', $normalized)
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->whereNotNull('verified_at')
                ->first();

            if ($record && ! $record->expires_at->isPast() && $record->verification_token && hash_equals($record->verification_token, $token)) {
                return $record;
            }
        }

        throw ValidationException::withMessages([
            'email_otp' => ['Valid 6-digit Email OTP verification is required before completing registration.'],
        ]);
    }

    public function consumeRecord(EmailOtp $record): void
    {
        $record->update([
            'verified_at' => $record->verified_at ?? Carbon::now('Asia/Kolkata'),
            'consumed_at' => Carbon::now('Asia/Kolkata'),
        ]);
    }

    public function sendPasswordResetOtpMail(string $email, string $recipientName, string $code, int $ttlMinutes = 30): void
    {
        $this->sendOtpMail($email, $recipientName, $code, self::PURPOSE_FORGOT_PASSWORD, $ttlMinutes);
    }

    protected function sendOtpMail(string $email, string $recipientName, string $code, string $purpose, int $ttlMinutes): void
    {
        try {
            Mail::to($this->normalizeEmail($email))->send(new AuthOtpMail(
                recipientName: trim($recipientName) ?: 'Valued Member',
                otpCode: $code,
                purpose: $purpose,
                expiryMinutes: $ttlMinutes
            ));
        } catch (TransportExceptionInterface $exception) {
            Log::warning('Auth OTP email delivery failed', [
                'purpose' => $purpose,
                'error' => $exception->getMessage(),
            ]);

            abort(503, 'We could not send your email verification code. Please try again.');
        }
    }

    protected function failRateKey(string $purpose, string $normalizedEmail): string
    {
        return "email_otp_fail:{$purpose}:".sha1($normalizedEmail);
    }
}
