<?php

namespace App\Mail;

use App\Models\PlatformSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AuthOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $brandName;

    public string $logoUrl;

    public string $ownerCompany;

    public string $adminAddress;

    public string $supportEmail;

    public string $legalBadge;

    public string $eyebrow;

    public string $heading;

    public string $introText;

    public function __construct(
        public string $recipientName,
        public string $otpCode,
        public string $purpose = 'customer_signup',
        public int $expiryMinutes = 15,
    ) {
        $this->brandName = (string) PlatformSetting::getValue('marketplace_name', config('marketplace.brand_name', 'RIYANSH LIVING'));
        $rawLogo = (string) PlatformSetting::getValue('brand_logo_url', '/images/riyansh-logo.png');
        $baseUrl = rtrim((string) config('app.url', 'https://riyanshliving.in'), '/');
        $this->logoUrl = str_starts_with($rawLogo, 'http') ? $rawLogo : $baseUrl . '/' . ltrim($rawLogo, '/');
        $this->ownerCompany = (string) PlatformSetting::getValue('owner_company', config('marketplace.owner_company', 'RIYANSH TECH SOLUTIONS'));
        $this->adminAddress = (string) PlatformSetting::getValue('admin_address', config('marketplace.admin_address', '14 Ahirkhedi, Hawabangla, Indore'));
        $this->supportEmail = (string) PlatformSetting::getValue('support_email', config('marketplace.admin_email', 'support@anubhavorbit.co.in'));
        $this->legalBadge = (string) PlatformSetting::getValue('footer_legal_badge', 'Consumer Protection (E-Commerce) Rules, 2020 • DPDP Act, 2023 • Made in India • IST');

        if ($this->purpose === 'vendor_signup') {
            $this->eyebrow = 'ATELIER VENDOR ONBOARDING';
            $this->heading = 'Verify Your Studio Business Email';
            $this->introText = "Use this 6-digit verification code to confirm your studio email and submit your vendor application on {$this->brandName}.";
        } elseif ($this->purpose === 'forgot_password') {
            $this->eyebrow = 'ACCOUNT SECURITY RECOVERY';
            $this->heading = 'Password Reset Email OTP';
            $this->introText = "We received a request to reset the password for your {$this->brandName} account. Enter the 6-digit OTP below to continue.";
        } else {
            $this->eyebrow = 'PATRON REGISTRY • EMAIL VERIFICATION';
            $this->heading = 'Verify Your Email Address';
            $this->introText = "Welcome to {$this->brandName}. Enter this 6-digit verification code to verify your email and activate your account.";
        }
    }

    public function envelope(): Envelope
    {
        $subject = match ($this->purpose) {
            'vendor_signup' => "{$this->otpCode} is your {$this->brandName} Vendor Registration Email OTP",
            'forgot_password' => "{$this->otpCode} is your {$this->brandName} Password Reset Email OTP",
            default => "{$this->otpCode} is your {$this->brandName} Signup Verification OTP",
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.otp_verification',
            text: 'emails.otp_verification_text',
        );
    }
}
