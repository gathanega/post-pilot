<?php

namespace App\Http\Controllers;

use App\Models\Connection;
use App\Services\Publishers\DiscordPublisher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ConnectionController extends Controller
{
    public function index(Request $request): View
    {
        $connections = $request->user()
            ->connections()
            ->withCount('posts')
            ->latest()
            ->get();

        return view('connections.index', compact('connections'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'platform' => ['required', Rule::in(Connection::PLATFORMS)],
            'webhook_url' => ['required_if:platform,discord', 'nullable', 'string', 'max:500'],
            'access_token' => ['required_if:platform,x', 'nullable', 'string', 'max:2000'],
        ]);

        if ($data['platform'] === Connection::PLATFORM_DISCORD) {
            $url = trim((string) $data['webhook_url']);

            if (! DiscordPublisher::isValidWebhookUrl($url)) {
                throw ValidationException::withMessages([
                    'webhook_url' => 'Enter a valid Discord webhook URL (https://discord.com/api/webhooks/…).',
                ]);
            }

            $credentials = ['webhook_url' => $url];
        } else {
            $credentials = ['access_token' => trim((string) $data['access_token'])];
        }

        $request->user()->connections()->create([
            'name' => trim($data['name']),
            'platform' => $data['platform'],
            'credentials' => $credentials,
            'is_active' => true,
        ]);

        return redirect()->route('connections.index')
            ->with('status', 'Connection added. Credentials are stored encrypted.');
    }

    public function toggle(Request $request, Connection $connection): RedirectResponse
    {
        $this->authorizeOwner($request, $connection);

        $connection->update(['is_active' => ! $connection->is_active]);

        return back()->with('status', $connection->is_active ? 'Connection enabled.' : 'Connection disabled.');
    }

    public function destroy(Request $request, Connection $connection): RedirectResponse
    {
        $this->authorizeOwner($request, $connection);

        $connection->delete();

        return redirect()->route('connections.index')->with('status', 'Connection removed.');
    }

    private function authorizeOwner(Request $request, Connection $connection): void
    {
        abort_unless($connection->user_id === $request->user()->id, 403);
    }
}
