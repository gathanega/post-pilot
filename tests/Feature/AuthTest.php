<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_from_protected_pages(): void
    {
        $this->get('/')->assertRedirect(route('login'));

        foreach (['/dashboard', '/posts', '/posts/create', '/connections', '/deliveries'] as $uri) {
            $this->get($uri)->assertRedirect(route('login'));
        }
    }

    public function test_login_and_register_pages_render(): void
    {
        $this->get('/login')->assertOk()->assertSee('Welcome back')->assertSee('PostPilot');
        $this->get('/register')->assertOk()->assertSee('Create account')->assertSee('PostPilot');
    }

    public function test_registration_creates_an_account_and_logs_the_user_in(): void
    {
        $response = $this->post('/register', [
            'name' => 'Rani Putri',
            'email' => 'rani@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'terms' => '1',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'name' => 'Rani Putri',
            'email' => 'rani@example.com',
        ]);
    }

    public function test_registration_validates_required_fields_and_terms(): void
    {
        $this->post('/register', [])->assertSessionHasErrors(['name', 'email', 'password', 'terms']);
        $this->assertGuest();
    }

    public function test_registration_rejects_duplicate_email_and_mismatched_password(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->post('/register', [
            'name' => 'Someone',
            'email' => 'taken@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'terms' => '1',
        ])->assertSessionHasErrors('email');

        $this->post('/register', [
            'name' => 'Someone',
            'email' => 'new@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'different',
            'terms' => '1',
        ])->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
        $this->assertGuest();
    }

    public function test_user_can_login_and_logout(): void
    {
        $user = User::factory()->create([
            'email' => 'login@example.com',
            'password' => 'secret123',
        ]);

        $this->post('/login', [
            'email' => 'login@example.com',
            'password' => 'secret123',
            'remember' => '1',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_login_fails_with_wrong_password(): void
    {
        User::factory()->create([
            'email' => 'login@example.com',
            'password' => 'secret123',
        ]);

        $this->post('/login', [
            'email' => 'login@example.com',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_authenticated_user_is_redirected_away_from_guest_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/login')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/register')->assertRedirect('/dashboard');
        $this->actingAs($user)->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_dashboard_renders_stats_and_empty_states(): void
    {
        $user = User::factory()->create(['name' => 'Dimas Pratama']);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('Dimas Pratama')
            ->assertSee('Active posts')
            ->assertSee('Upcoming runs')
            ->assertSee('Recent deliveries')
            ->assertSee('Nothing scheduled');
    }
}
