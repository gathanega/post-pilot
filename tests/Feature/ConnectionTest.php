<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ConnectionTest extends TestCase
{
    use RefreshDatabase;

    private function validWebhook(): string
    {
        return 'https://discord.com/api/webhooks/123456789012345678/AbCdEfGhIjKlMnOpQrStUvWxYz-1234';
    }

    public function test_user_can_add_a_discord_connection_and_credentials_are_encrypted(): void
    {
        $user = User::factory()->create();
        $url = $this->validWebhook();

        $response = $this->actingAs($user)->post('/connections', [
            'name' => 'Announcements',
            'platform' => 'discord',
            'webhook_url' => $url,
        ]);

        $response->assertRedirect(route('connections.index'))->assertSessionHas('status');

        $connection = Connection::firstOrFail();
        $this->assertSame($user->id, $connection->user_id);
        $this->assertSame('Announcements', $connection->name);
        $this->assertSame('discord', $connection->platform);
        $this->assertTrue($connection->is_active);
        $this->assertSame($url, $connection->credentials['webhook_url']);

        // The raw database value must not contain the plaintext webhook URL.
        $raw = (string) DB::table('connections')->where('id', $connection->id)->value('credentials');
        $this->assertNotSame('', $raw);
        $this->assertStringNotContainsString('https://discord.com', $raw);
        $this->assertStringNotContainsString('AbCdEfGhIjKlMnOpQrStUvWxYz', $raw);
    }

    public function test_user_can_add_an_x_connection_and_secret_is_masked_in_the_ui(): void
    {
        $user = User::factory()->create();
        $token = 'x-secret-access-token-1234567890';

        $this->actingAs($user)->post('/connections', [
            'name' => 'Main X account',
            'platform' => 'x',
            'access_token' => $token,
        ])->assertRedirect(route('connections.index'));

        $connection = Connection::firstOrFail();
        $this->assertSame($token, $connection->credentials['access_token']);
        $this->assertSame('…567890', $connection->maskedSecret());

        $raw = (string) DB::table('connections')->where('id', $connection->id)->value('credentials');
        $this->assertStringNotContainsString($token, $raw);

        $this->actingAs($user)
            ->get('/connections')
            ->assertOk()
            ->assertSee('Main X account')
            ->assertSee('…567890')
            ->assertDontSee($token);
    }

    public function test_connection_validation_rejects_invalid_payloads(): void
    {
        $user = User::factory()->create();

        $invalidDiscordUrls = [
            'https://evil.example/api/webhooks/123/abc',
            'http://discord.com/api/webhooks/123/abc',
            'https://discord.com/channels/123/456',
            'not-a-url',
        ];

        foreach ($invalidDiscordUrls as $url) {
            $this->actingAs($user)->post('/connections', [
                'name' => 'Bad Discord',
                'platform' => 'discord',
                'webhook_url' => $url,
            ])->assertSessionHasErrors('webhook_url');
        }

        $this->actingAs($user)->post('/connections', [
            'name' => 'Missing token',
            'platform' => 'x',
        ])->assertSessionHasErrors('access_token');

        $this->actingAs($user)->post('/connections', [
            'name' => 'Bad platform',
            'platform' => 'facebook',
            'webhook_url' => $this->validWebhook(),
        ])->assertSessionHasErrors('platform');

        $this->actingAs($user)->post('/connections', [
            'platform' => 'discord',
            'webhook_url' => $this->validWebhook(),
        ])->assertSessionHasErrors('name');

        $this->assertDatabaseCount('connections', 0);
    }

    public function test_user_can_toggle_and_remove_own_connection(): void
    {
        $user = User::factory()->create();
        $connection = $user->connections()->create([
            'name' => 'Announcements',
            'platform' => 'discord',
            'credentials' => ['webhook_url' => $this->validWebhook()],
            'is_active' => true,
        ]);

        $this->actingAs($user)->post("/connections/{$connection->id}/toggle")->assertRedirect();
        $this->assertFalse($connection->fresh()->is_active);

        $this->actingAs($user)->post("/connections/{$connection->id}/toggle");
        $this->assertTrue($connection->fresh()->is_active);

        $this->actingAs($user)->delete("/connections/{$connection->id}")
            ->assertRedirect(route('connections.index'));
        $this->assertDatabaseMissing('connections', ['id' => $connection->id]);
    }

    public function test_user_cannot_modify_another_users_connection(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $connection = $owner->connections()->create([
            'name' => 'Private hook',
            'platform' => 'discord',
            'credentials' => ['webhook_url' => $this->validWebhook()],
            'is_active' => true,
        ]);

        $this->actingAs($intruder)->post("/connections/{$connection->id}/toggle")->assertForbidden();
        $this->actingAs($intruder)->delete("/connections/{$connection->id}")->assertForbidden();

        $this->assertDatabaseHas('connections', ['id' => $connection->id, 'is_active' => true]);
        $this->actingAs($intruder)->get('/connections')->assertOk()->assertDontSee('Private hook');
    }

    public function test_connections_index_renders_for_owner(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/connections')->assertOk()->assertSee('No connections yet');

        $user->connections()->create([
            'name' => 'My hook',
            'platform' => 'discord',
            'credentials' => ['webhook_url' => $this->validWebhook()],
            'is_active' => true,
        ]);

        $this->actingAs($user)->get('/connections')
            ->assertOk()
            ->assertSee('My hook')
            ->assertSee('Discord')
            ->assertSee('Active');
    }
}
