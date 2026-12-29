<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_receives_token(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Saeed ur Rehman',
            'email' => 'saeed@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['user' => ['id', 'name', 'email'], 'token']);

        $this->assertDatabaseHas('users', ['email' => 'saeed@example.com']);
    }

    public function test_user_can_login_and_logout(): void
    {
        User::factory()->create(['email' => 'a@example.com', 'password' => 'password123']);

        $token = $this->postJson('/api/login', [
            'email' => 'a@example.com',
            'password' => 'password123',
        ])->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/me')
            ->assertOk()->assertJsonPath('data.email', 'a@example.com');

        $this->withToken($token)->postJson('/api/logout')->assertOk();
    }

    public function test_login_rejects_wrong_password(): void
    {
        User::factory()->create(['email' => 'a@example.com', 'password' => 'password123']);

        $this->postJson('/api/login', [
            'email' => 'a@example.com',
            'password' => 'wrong-password',
        ])->assertUnprocessable();
    }

    public function test_guest_cannot_access_protected_routes(): void
    {
        $this->getJson('/api/cart')->assertUnauthorized();
        $this->getJson('/api/orders')->assertUnauthorized();
    }
}
