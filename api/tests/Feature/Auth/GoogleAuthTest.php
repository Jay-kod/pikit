<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_google_login_requires_id_token(): void
    {
        $response = $this->postJson('/api/v1/auth/google', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['id_token']);
    }

    public function test_google_login_rejects_invalid_token(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
                'error_description' => 'Invalid Value',
            ], 400),
        ]);

        $response = $this->postJson('/api/v1/auth/google', [
            'id_token' => 'invalid_token_sample',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['id_token']);
    }

    public function test_google_login_registers_new_user_and_issues_token(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/tokeninfo*' => Http::response([
                'iss' => 'https://accounts.google.com',
                'sub' => 'google_sub_123456789',
                'email' => 'jay@example.com',
                'email_verified' => 'true',
                'name' => 'Jay Developer',
                'picture' => 'https://example.com/avatar.jpg',
                'exp' => (string) (time() + 3600),
            ], 200),
        ]);

        $response = $this->postJson('/api/v1/auth/google', [
            'id_token' => 'valid_mock_token',
            'device_name' => 'Pixel 7',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'token',
                'user' => [
                    'id',
                    'google_id',
                    'name',
                    'email',
                    'avatar_url',
                    'role',
                    'status',
                    'is_profile_complete',
                ],
                'is_profile_complete',
            ])
            ->assertJson([
                'is_profile_complete' => false,
                'user' => [
                    'email' => 'jay@example.com',
                    'role' => UserRole::CUSTOMER->value,
                    'status' => UserStatus::ACTIVE->value,
                ],
            ]);

        $this->assertDatabaseHas('users', [
            'google_id' => 'google_sub_123456789',
            'email' => 'jay@example.com',
            'name' => 'Jay Developer',
        ]);
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::factory()->create([
            'google_id' => 'sub_987654321',
            'email' => 'logout_test@example.com',
        ]);

        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/auth/logout');

        $response->assertOk()
            ->assertJson(['message' => 'Logged out successfully.']);

        $this->assertCount(0, $user->fresh()->tokens);
    }
}
