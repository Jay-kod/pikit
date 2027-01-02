<?php

namespace Tests\Feature\Auth;

use App\Enums\RiderStatus;
use App\Enums\UserRole;
use App\Enums\VehicleType;
use App\Models\Rider;
use App\Models\User;
use App\Notifications\CustomerAppNotification;
use App\Notifications\EmailVerificationOtpNotification;
use App\Notifications\WelcomeAccountNotification;
use App\Services\IntegrationCredentialService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class EmailPasswordAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_register_receive_welcome_then_verify_email_via_otp_on_login(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Email Customer',
            'email' => 'Email.Customer@example.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ])
            ->assertCreated()
            ->assertJsonPath('message', 'Your account was created. Sign in with your email and password to verify your email and continue.');

        $user = User::query()->where('email', 'email.customer@example.com')->firstOrFail();

        $this->assertNull($user->google_id);
        $this->assertSame(UserRole::CUSTOMER, $user->role);
        $this->assertTrue(Hash::check('StrongPass123', $user->password));
        $this->assertNull($user->email_verified_at);

        Notification::assertSentTo($user, WelcomeAccountNotification::class);
        Notification::assertSentTo($user, CustomerAppNotification::class);
        Notification::assertNotSentTo($user, EmailVerificationOtpNotification::class);

        $loginChallenge = $this->postJson('/api/v1/auth/email/login', [
            'email' => 'email.customer@example.com',
            'password' => 'StrongPass123',
            'device_name' => 'Browser',
        ])
            ->assertOk()
            ->assertJsonPath('requires_email_verification', true)
            ->assertJsonPath('email', 'email.customer@example.com')
            ->assertJsonPath('otp_length', 6)
            ->assertJsonMissingPath('token');

        $verificationToken = $loginChallenge->json('verification_token');
        $this->assertIsString($verificationToken);

        $this->postJson('/api/v1/auth/email/otp/send', [
            'verification_token' => $verificationToken,
        ])
            ->assertOk()
            ->assertJsonPath('otp_sent', true);

        $sentCode = null;
        Notification::assertSentTo(
            $user,
            EmailVerificationOtpNotification::class,
            function (EmailVerificationOtpNotification $notification) use (&$sentCode): bool {
                $sentCode = $notification->code;

                return strlen($sentCode) === 6 && ctype_digit($sentCode);
            },
        );
        $this->assertNotNull($sentCode);

        $wrongCode = $sentCode === '000000' ? '111111' : '000000';
        $this->postJson('/api/v1/auth/email/otp/verify', [
            'verification_token' => $verificationToken,
            'code' => $wrongCode,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        $this->assertNull($user->fresh()->email_verified_at);

        $this->postJson('/api/v1/auth/email/otp/verify', [
            'verification_token' => $verificationToken,
            'code' => $sentCode,
        ])
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('user.email', 'email.customer@example.com')
            ->assertJsonPath('user.is_email_verified', true)
            ->assertJsonPath('is_profile_complete', false)
            ->assertJsonStructure(['verified', 'token', 'user', 'is_profile_complete']);

        $this->assertNotNull($user->fresh()->email_verified_at);

        // Single-use challenge cannot be reused.
        $this->postJson('/api/v1/auth/email/otp/verify', [
            'verification_token' => $verificationToken,
            'code' => $sentCode,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);

        // Subsequent verified login succeeds directly with token.
        $this->postJson('/api/v1/auth/email/login', [
            'email' => 'EMAIL.CUSTOMER@example.com',
            'password' => 'StrongPass123',
            'device_name' => 'Browser',
        ])
            ->assertOk()
            ->assertJsonPath('user.email', 'email.customer@example.com')
            ->assertJsonMissingPath('requires_email_verification')
            ->assertJsonStructure(['token', 'user', 'is_profile_complete']);
    }

    public function test_unverified_rider_can_verify_email_via_otp_on_login_and_reach_dashboard(): void
    {
        Notification::fake();

        $rider = User::factory()->create([
            'role' => UserRole::RIDER,
            'email' => 'rider.otp@example.com',
            'password' => 'RiderPass123!',
            'email_verified_at' => null,
            'profile_completed_at' => now(),
        ]);

        $challenge = $this->postJson('/api/v1/auth/email/login', [
            'email' => $rider->email,
            'password' => 'RiderPass123!',
            'device_name' => 'android',
        ])
            ->assertOk()
            ->assertJsonPath('requires_email_verification', true)
            ->assertJsonPath('is_rider', true);

        $token = $challenge->json('verification_token');

        $this->postJson('/api/v1/auth/email/otp/send', [
            'verification_token' => $token,
        ])->assertOk();

        $sentCode = null;
        Notification::assertSentTo(
            $rider,
            EmailVerificationOtpNotification::class,
            function (EmailVerificationOtpNotification $notification) use (&$sentCode): bool {
                $sentCode = $notification->code;

                return true;
            },
        );

        $this->postJson('/api/v1/auth/email/otp/verify', [
            'verification_token' => $token,
            'code' => $sentCode,
        ])
            ->assertOk()
            ->assertJsonPath('verified', true)
            ->assertJsonPath('user.role', UserRole::RIDER->value)
            ->assertJsonPath('is_profile_complete', true)
            ->assertJsonStructure(['token', 'user']);

        $this->assertNotNull($rider->fresh()->email_verified_at);
    }

    public function test_pending_admin_created_rider_exposes_rider_identity_while_regular_customer_does_not(): void
    {
        Notification::fake();

        $pendingRiderUser = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'email' => 'pending.rider@example.com',
            'password' => 'RiderPass123!',
            'email_verified_at' => null,
            'profile_completed_at' => now(),
        ]);

        Rider::factory()->create([
            'user_id' => $pendingRiderUser->id,
            'status' => RiderStatus::PENDING,
            'is_available' => false,
            'vehicle_type' => VehicleType::BIKE,
        ]);

        $customer = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'email' => 'regular.customer@example.com',
            'password' => 'CustomerPass123!',
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        $challenge = $this->postJson('/api/v1/auth/email/login', [
            'email' => $pendingRiderUser->email,
            'password' => 'RiderPass123!',
        ])
            ->assertOk()
            ->assertJsonPath('requires_email_verification', true)
            ->assertJsonPath('is_rider', true);

        $verificationToken = $challenge->json('verification_token');

        $this->postJson('/api/v1/auth/email/otp/send', [
            'verification_token' => $verificationToken,
        ])->assertOk();

        $sentCode = null;
        Notification::assertSentTo(
            $pendingRiderUser,
            EmailVerificationOtpNotification::class,
            function (EmailVerificationOtpNotification $notification) use (&$sentCode): bool {
                $sentCode = $notification->code;

                return true;
            },
        );

        $verifyResponse = $this->postJson('/api/v1/auth/email/otp/verify', [
            'verification_token' => $verificationToken,
            'code' => $sentCode,
        ])
            ->assertOk()
            ->assertJsonPath('user.role', UserRole::CUSTOMER->value)
            ->assertJsonPath('user.has_rider_profile', true)
            ->assertJsonPath('user.rider_status', RiderStatus::PENDING->value)
            ->assertJsonPath('user.is_rider', true);

        $this->withToken($verifyResponse->json('token'))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.has_rider_profile', true)
            ->assertJsonPath('data.rider_status', RiderStatus::PENDING->value)
            ->assertJsonPath('data.is_rider', true);

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.has_rider_profile', false)
            ->assertJsonPath('data.rider_status', null)
            ->assertJsonPath('data.is_rider', false);
    }

    public function test_email_login_enforces_customer_and_rider_account_type_without_leaking_role_on_wrong_password(): void
    {
        $customer = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'email' => 'portal.customer@example.com',
            'password' => 'CustomerPass123!',
            'email_verified_at' => now(),
        ]);

        $pendingRider = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'email' => 'portal.pending.rider@example.com',
            'password' => 'RiderPass123!',
            'email_verified_at' => now(),
        ]);
        Rider::factory()->create([
            'user_id' => $pendingRider->id,
            'status' => RiderStatus::PENDING,
            'vehicle_type' => VehicleType::BIKE,
        ]);

        $approvedRider = User::factory()->create([
            'role' => UserRole::RIDER,
            'email' => 'portal.approved.rider@example.com',
            'password' => 'RiderPass123!',
            'email_verified_at' => now(),
        ]);
        Rider::factory()->approved()->create([
            'user_id' => $approvedRider->id,
            'vehicle_type' => VehicleType::BIKE,
        ]);

        // Wrong password returns generic credentials error regardless of account_type.
        $this->postJson('/api/v1/auth/email/login', [
            'email' => $customer->email,
            'password' => 'WrongPassword123!',
            'account_type' => 'rider',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');

        // Customer rejected on rider portal.
        $this->postJson('/api/v1/auth/email/login', [
            'email' => $customer->email,
            'password' => 'CustomerPass123!',
            'account_type' => 'rider',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonMissingPath('token')
            ->assertJsonMissingPath('requires_email_verification');

        // Pending and approved riders rejected on customer portal.
        $this->postJson('/api/v1/auth/email/login', [
            'email' => $pendingRider->email,
            'password' => 'RiderPass123!',
            'account_type' => 'customer',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonMissingPath('token');

        $this->postJson('/api/v1/auth/email/login', [
            'email' => $approvedRider->email,
            'password' => 'RiderPass123!',
            'account_type' => 'customer',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonMissingPath('token');

        // Matching portals succeed.
        $this->postJson('/api/v1/auth/email/login', [
            'email' => $customer->email,
            'password' => 'CustomerPass123!',
            'account_type' => 'customer',
        ])->assertOk()->assertJsonStructure(['token']);

        $this->postJson('/api/v1/auth/email/login', [
            'email' => $pendingRider->email,
            'password' => 'RiderPass123!',
            'account_type' => 'rider',
        ])->assertOk()->assertJsonPath('user.is_rider', true);

        $this->postJson('/api/v1/auth/email/login', [
            'email' => $approvedRider->email,
            'password' => 'RiderPass123!',
            'account_type' => 'rider',
        ])->assertOk()->assertJsonPath('user.role', UserRole::RIDER->value);
    }

    public function test_otp_enforces_resend_cooldown_and_maximum_failed_attempts(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'cooldown@example.com',
            'password' => 'StrongPass123',
            'email_verified_at' => null,
        ]);

        $challenge = $this->postJson('/api/v1/auth/email/login', [
            'email' => $user->email,
            'password' => 'StrongPass123',
        ])->assertOk();

        $token = $challenge->json('verification_token');

        $this->postJson('/api/v1/auth/email/otp/send', [
            'verification_token' => $token,
        ])->assertOk();

        $this->postJson('/api/v1/auth/email/otp/send', [
            'verification_token' => $token,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['verification_token']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/v1/auth/email/otp/verify', [
                'verification_token' => $token,
                'code' => '999999',
            ])->assertUnprocessable();
        }

        // After 5 failures, even a subsequent attempt fails until a new code is requested.
        $this->postJson('/api/v1/auth/email/otp/verify', [
            'verification_token' => $token,
            'code' => '999999',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code']);
    }

    public function test_email_login_rejects_an_incorrect_password_without_revealing_account_details(): void
    {
        $user = User::factory()->create([
            'email' => 'password@example.com',
            'password' => 'correct-password',
            'email_verified_at' => now(),
        ]);

        $this->postJson('/api/v1/auth/email/login', [
            'email' => $user->email,
            'password' => 'incorrect-password',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email'])
            ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_customer_can_request_and_complete_a_password_reset(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'email' => 'reset@example.com',
            'password' => 'old-password',
            'email_verified_at' => now(),
        ]);

        $this->postJson('/api/v1/auth/password/forgot', [
            'email' => 'RESET@example.com',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'If a customer account exists for that email, a password reset link has been sent.');

        Notification::assertSentTo($user, ResetPassword::class);

        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'reset@example.com',
            'token' => $token,
            'password' => 'NewStrongPass123!',
            'password_confirmation' => 'NewStrongPass123!',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Your password has been reset. You can now sign in.');

        $this->assertTrue(Hash::check('NewStrongPass123!', $user->fresh()->password));

        $this->postJson('/api/v1/auth/email/login', [
            'email' => 'reset@example.com',
            'password' => 'NewStrongPass123!',
        ])
            ->assertOk();
    }

    public function test_registration_rejects_an_existing_email_even_when_the_account_is_soft_deleted(): void
    {
        $existing = User::factory()->create([
            'email' => 'existing@example.com',
        ]);
        $existing->delete();

        $this->postJson('/api/v1/auth/register', [
            'name' => 'New Customer',
            'email' => 'existing@example.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_rejects_a_password_below_the_strength_threshold(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Weak Password Customer',
            'email' => 'weak@example.com',
            'password' => 'weak-password',
            'password_confirmation' => 'weak-password',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);

        $this->assertDatabaseMissing('users', ['email' => 'weak@example.com']);
    }

    public function test_password_reset_rejects_a_password_below_the_strength_threshold(): void
    {
        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'reset@example.com',
            'token' => 'unused-token',
            'password' => 'weak-password',
            'password_confirmation' => 'weak-password',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
    }

    public function test_local_simulated_verification_marks_the_email_and_signs_in(): void
    {
        $this->app['env'] = 'local';
        $user = User::factory()->create([
            'email' => 'simulate@example.com',
            'password' => 'StrongPass123',
            'email_verified_at' => null,
        ]);

        $this->postJson('/api/v1/auth/email/simulate-verification', [
            'email' => 'SIMULATE@example.com',
            'password' => 'StrongPass123',
            'device_name' => 'Browser',
        ])
            ->assertOk()
            ->assertJsonPath('user.email', 'simulate@example.com')
            ->assertJsonPath('user.is_email_verified', true)
            ->assertJsonStructure(['token', 'user', 'is_profile_complete']);

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_simulated_verification_requires_the_correct_password_and_local_environment(): void
    {
        $this->app['env'] = 'local';
        $user = User::factory()->create([
            'email' => 'simulate-wrong-password@example.com',
            'password' => 'StrongPass123',
            'email_verified_at' => null,
        ]);

        $this->postJson('/api/v1/auth/email/simulate-verification', [
            'email' => $user->email,
            'password' => 'WrongPassword123',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertNull($user->fresh()->email_verified_at);

        $this->app['env'] = 'production';
        $this->postJson('/api/v1/auth/email/simulate-verification', [
            'email' => $user->email,
            'password' => 'StrongPass123',
        ])
            ->assertNotFound();
    }

    public function test_prototype_email_simulation_is_limited_to_configured_customer_emails(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config([
            'pikit.verification_simulation.enabled' => true,
            'pikit.verification_simulation.emails' => ['prototype@example.com'],
        ]);

        $allowedCustomer = User::factory()->create([
            'email' => 'prototype@example.com',
            'password' => 'StrongPass123',
            'email_verified_at' => null,
        ]);

        $this->postJson('/api/v1/auth/email/simulate-verification', [
            'email' => 'PROTOTYPE@example.com',
            'password' => 'StrongPass123',
        ])
            ->assertOk()
            ->assertJsonPath('user.is_email_verified', true);

        $this->assertNotNull($allowedCustomer->fresh()->email_verified_at);

        $otherCustomer = User::factory()->create([
            'email' => 'other@example.com',
            'password' => 'StrongPass123',
            'email_verified_at' => null,
        ]);

        $this->postJson('/api/v1/auth/email/simulate-verification', [
            'email' => $otherCustomer->email,
            'password' => 'StrongPass123',
        ])->assertNotFound();

        $this->assertNull($otherCustomer->fresh()->email_verified_at);
    }

    public function test_approved_rider_can_login_and_reset_password_while_admin_is_rejected(): void
    {
        Notification::fake();

        $rider = User::factory()->create([
            'role' => UserRole::RIDER,
            'email' => 'rider.login@example.com',
            'password' => 'RiderPass123',
            'email_verified_at' => now(),
            'profile_completed_at' => now(),
        ]);

        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'email' => 'admin.blocked@example.com',
            'password' => 'AdminPass123',
            'email_verified_at' => now(),
        ]);

        $this->postJson('/api/v1/auth/email/login', [
            'email' => $rider->email,
            'password' => 'RiderPass123',
        ])
            ->assertOk()
            ->assertJsonPath('user.role', UserRole::RIDER->value)
            ->assertJsonPath('is_profile_complete', true);

        $this->postJson('/api/v1/auth/email/login', [
            'email' => $admin->email,
            'password' => 'AdminPass123',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/auth/password/forgot', [
            'email' => $rider->email,
        ])->assertOk();
        Notification::assertSentTo($rider, ResetPassword::class);

        $token = Password::broker()->createToken($rider);
        $this->postJson('/api/v1/auth/password/reset', [
            'email' => $rider->email,
            'token' => $token,
            'password' => 'NewRiderPass123!',
            'password_confirmation' => 'NewRiderPass123!',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewRiderPass123!', $rider->fresh()->password));
    }

    public function test_send_otp_returns_503_with_friendly_message_when_brevo_rejects_server_ip(): void
    {
        app(IntegrationCredentialService::class)->saveBrevoEmailSettings(
            'xkeysib-test-secret-otp-401-key',
            'noreply@pikit.test',
            'Pikit',
        );

        User::factory()->create([
            'name' => 'Mark Ishaya',
            'email' => 'mark.otp401@example.com',
            'password' => 'StrongPass123',
            'role' => UserRole::CUSTOMER,
            'email_verified_at' => null,
        ]);

        $challenge = $this->postJson('/api/v1/auth/email/login', [
            'email' => 'mark.otp401@example.com',
            'password' => 'StrongPass123',
        ])
            ->assertOk()
            ->assertJsonPath('requires_email_verification', true);

        $verificationToken = (string) $challenge->json('verification_token');

        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => Http::sequence()
                ->push(['message' => 'We have detected you are using an unrecognised IP address 162.220.234.101.'], 401)
                ->push(['messageId' => '<otp-retry-ok>'], 201),
        ]);

        $firstAttempt = $this->postJson('/api/v1/auth/email/otp/send', [
            'verification_token' => $verificationToken,
        ])
            ->assertStatus(503);

        $message = (string) $firstAttempt->json('message');
        $this->assertStringContainsString('temporarily unavailable', $message);
        $this->assertStringNotContainsString('Server Error', $message);
        $this->assertStringNotContainsString('xkeysib-', $message);
        $this->assertStringNotContainsString('162.220.234.101', $message);

        // Failed delivery must not lock the user into the 30s cooldown on immediate retry.
        $this->postJson('/api/v1/auth/email/otp/send', [
            'verification_token' => $verificationToken,
        ])
            ->assertOk()
            ->assertJsonPath('otp_sent', true);
    }
}
