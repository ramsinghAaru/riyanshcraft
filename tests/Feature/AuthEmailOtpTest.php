<?php

namespace Tests\Feature;

use App\Mail\AuthOtpMail;
use App\Models\User;
use Database\Seeders\PlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class AuthEmailOtpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlatformSeeder::class);
    }

    public function test_customer_and_vendor_signup_require_email_otp_and_render_branded_html_template(): void
    {
        Mail::fake();

        // 1. Customer signup without OTP is blocked (422)
        $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Aarti Kulkarni',
            'email' => 'aarti.otp@example.com',
            'phone' => '9826012345',
            'date_of_birth' => '1994-06-15',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email_otp']);

        // 2. Request Customer Signup OTP -> sends branded HTML template
        $otpRes = $this->postJson('/api/v1/auth/signup/send-otp', [
            'email' => 'aarti.otp@example.com',
            'phone' => '9826012345',
            'name' => 'Aarti Kulkarni',
            'purpose' => 'customer_signup',
        ])->assertOk();

        $custOtp = (string) $otpRes->json('dev_otp');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $custOtp);

        Mail::assertSent(AuthOtpMail::class, function (AuthOtpMail $mail) use ($custOtp) {
            $html = $mail->render();

            return $mail->hasTo('aarti.otp@example.com')
                && $mail->purpose === 'customer_signup'
                && str_contains($html, $custOtp)
                && str_contains($html, 'RIYANSH LIVING')
                && str_contains($html, '#10271D')
                && str_contains($html, '#765438')
                && str_contains($html, 'ONE-TIME VERIFICATION CODE');
        });

        // 3. Wrong OTP is rejected cleanly (422)
        $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Aarti Kulkarni',
            'email' => 'aarti.otp@example.com',
            'phone' => '9826012345',
            'date_of_birth' => '1994-06-15',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'email_otp' => '000000',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email_otp']);

        // 4. Correct OTP completes Customer Signup cleanly and marks email_verified_at
        $regRes = $this->postJson('/api/v1/auth/register/customer', [
            'name' => 'Aarti Kulkarni',
            'email' => 'aarti.otp@example.com',
            'phone' => '9826012345',
            'date_of_birth' => '1994-06-15',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'email_otp' => $custOtp,
            'accept_terms' => true,
        ])->assertCreated()
            ->assertJsonPath('user.primary_role', 'customer');

        $this->assertNotNull(User::where('email', 'aarti.otp@example.com')->firstOrFail()->email_verified_at);

        // 5. Vendor Signup without OTP fails; Vendor Signup with verified verification_token succeeds
        $this->postJson('/api/v1/auth/register/vendor', [
            'full_name' => 'Vikram Joshi',
            'business_name' => 'Bagh Indigo Crafts',
            'email' => 'vikram.atelier@example.com',
            'mobile_number' => '9826054321',
            'date_of_birth' => '1991-02-10',
            'accept_terms' => true,
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
            'business_address' => '12 Weaver Lane',
            'city' => 'Dhar',
            'state' => 'Madhya Pradesh',
            'pincode' => '454001',
            'business_type' => 'Proprietorship',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email_otp']);

        $vOtp = (string) $this->postJson('/api/v1/auth/signup/send-otp', [
            'email' => 'vikram.atelier@example.com',
            'phone' => '9826054321',
            'name' => 'Vikram Joshi',
            'purpose' => 'vendor_signup',
        ])->assertOk()->json('dev_otp');

        $verifyRes = $this->postJson('/api/v1/auth/signup/verify-otp', [
            'email' => 'vikram.atelier@example.com',
            'otp' => $vOtp,
            'purpose' => 'vendor_signup',
        ])->assertOk()->assertJsonPath('verified', true);

        $vToken = (string) $verifyRes->json('verification_token');
        $this->assertNotEmpty($vToken);

        $this->postJson('/api/v1/auth/register/vendor', [
            'full_name' => 'Vikram Joshi',
            'business_name' => 'Bagh Indigo Crafts',
            'email' => 'vikram.atelier@example.com',
            'mobile_number' => '9826054321',
            'date_of_birth' => '1991-02-10',
            'accept_terms' => true,
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
            'business_address' => '12 Weaver Lane',
            'city' => 'Dhar',
            'state' => 'Madhya Pradesh',
            'pincode' => '454001',
            'business_type' => 'Proprietorship',
            'email_otp_token' => $vToken,
        ])->assertCreated()
            ->assertJsonPath('user.vendor_profile.email_verified', true);
    }

    public function test_forgot_password_email_otp_verification_and_reset_flow(): void
    {
        Mail::fake();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();

        $forgotRes = $this->postJson('/api/v1/auth/forgot-password', [
            'identifier' => $customer->email,
        ])->assertOk();

        $code = (string) $forgotRes->json('dev_reset_code');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        Mail::assertSent(AuthOtpMail::class, function (AuthOtpMail $mail) use ($customer, $code) {
            $html = $mail->render();

            return $mail->hasTo($customer->email)
                && $mail->purpose === 'forgot_password'
                && str_contains($html, $code)
                && str_contains($html, 'ACCOUNT SECURITY RECOVERY');
        });

        // Wrong OTP fails verify-otp step
        $this->postJson('/api/v1/auth/forgot-password/verify-otp', [
            'identifier' => $customer->email,
            'token' => '000000',
        ])->assertStatus(422);

        // Valid OTP verifies cleanly in Step 2
        $this->postJson('/api/v1/auth/forgot-password/verify-otp', [
            'identifier' => $customer->email,
            'token' => $code,
        ])->assertOk()->assertJsonPath('verified', true);

        // Complete Step 3 Password Reset & Sign In with new password
        $this->postJson('/api/v1/auth/reset-password', [
            'identifier' => $customer->email,
            'token' => $code,
            'password' => 'ResetPass#2026',
            'password_confirmation' => 'ResetPass#2026',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'email' => $customer->email,
            'password' => 'ResetPass#2026',
        ])->assertOk();
    }

    public function test_signup_reports_a_delivery_failure_without_issuing_an_otp(): void
    {
        Mail::shouldReceive('to')->with('signup@example.com')
            ->once()->andThrow(new TransportException('Mail server unavailable'));

        $this->postJson('/api/v1/auth/signup/send-otp', [
            'email' => 'signup@example.com',
            'purpose' => 'customer_signup',
        ])->assertServiceUnavailable()
            ->assertJsonPath('message', 'We could not send your email verification code. Please try again.');

        $this->assertDatabaseMissing('email_otps', ['email' => 'signup@example.com']);
    }

    public function test_password_reset_resend_failure_preserves_the_previous_code(): void
    {
        Mail::fake();
        $customer = User::where('email', 'customer@riyanshliving.com')->firstOrFail();
        $identifier = ['identifier' => $customer->phone];

        $code = $this->postJson('/api/v1/auth/forgot-password', $identifier)
            ->assertOk()->json('dev_reset_code');
        Mail::assertSent(AuthOtpMail::class, fn (AuthOtpMail $mail) => $mail->hasTo($customer->email));

        Mail::shouldReceive('to')->with($customer->email)
            ->once()->andThrow(new TransportException('Mail server unavailable'));

        $this->postJson('/api/v1/auth/forgot-password', $identifier)
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'We could not send your email verification code. Please try again.');

        $this->postJson('/api/v1/auth/forgot-password/verify-otp', $identifier + ['token' => $code])
            ->assertOk()->assertJsonPath('verified', true);
    }
}
