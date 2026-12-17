@extends('layouts.app')

@section('title', 'Connections')
@section('kicker', 'Destinations')
@section('subtitle', 'Discord webhooks and X access tokens used by your scheduled posts.')

@section('actions')
    <a class="btn btn-sm btn-ghost" href="{{ route('posts.create') }}">New scheduled post</a>
@endsection

@section('content')
    @php
        $platform = old('platform', 'discord');
    @endphp

    <div class="grid-2">
        <div class="stack">
            <section class="card">
                <div class="card-head">
                    <h2>Your connections</h2>
                    <span class="meta">{{ $connections->count() }} total</span>
                </div>

                @if ($connections->isEmpty())
                    <div class="empty" style="border: 0; box-shadow: none;">
                        <span class="empty-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 17H7A5 5 0 0 1 7 7h2"/><path d="M15 7h2a5 5 0 1 1 0 10h-2"/><path d="M8 12h8"/></svg>
                        </span>
                        <h3>No connections yet</h3>
                        <p>Add a Discord webhook URL or an X user-context access token using the form. Credentials are encrypted before they touch the database.</p>
                    </div>
                @else
                    @foreach ($connections as $connection)
                        <div class="conn-row">
                            <div class="conn-main">
                                <div class="chips">
                                    <span class="chip chip-sm chip-{{ $connection->platform }}">
                                        <span class="chip-dot"></span>{{ $connection->platformLabel() }}
                                    </span>
                                    <strong style="font-size: 1rem;">{{ $connection->name }}</strong>
                                    @if ($connection->is_active)
                                        <span class="badge badge-active">Active</span>
                                    @else
                                        <span class="badge badge-paused">Disabled</span>
                                    @endif
                                </div>
                                <div class="muted small">
                                    Secret: <span class="mono">{{ $connection->maskedSecret() }}</span>
                                    · Attached to {{ $connection->posts_count }} post(s)
                                    · Added {{ $connection->created_at->format('d M Y') }}
                                </div>
                            </div>
                            <div class="conn-actions">
                                <form class="btn-form" method="POST" action="{{ route('connections.toggle', $connection) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-xs btn-ghost">{{ $connection->is_active ? 'Disable' : 'Enable' }}</button>
                                </form>
                                <form class="btn-form" method="POST" action="{{ route('connections.destroy', $connection) }}"
                                      onsubmit="return confirm('Remove “{{ addslashes($connection->name) }}”? Existing delivery logs are kept, but scheduled posts will stop sending to this target.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-xs btn-ghost">Remove</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                @endif
            </section>

            <section class="card card-flat">
                <div class="card-head"><h2>Credential handling</h2></div>
                <ul class="steps" style="list-style: none; padding: 0; margin: 0;">
                    <li>
                        <div>
                            <strong>Encrypted at rest</strong>
                            <span>Secrets are encrypted with your APP_KEY using Laravel's encrypted casts and are never shown again in full — only a masked suffix.</span>
                        </div>
                    </li>
                    <li>
                        <div>
                            <strong>Validated hosts</strong>
                            <span>Discord webhook URLs are restricted to official Discord hosts and webhook paths. X tokens are sent only to api.x.com.</span>
                        </div>
                    </li>
                    <li>
                        <div>
                            <strong>Safe retries</strong>
                            <span>Delivery jobs use a 45 second timeout and stop retrying if a connection was disabled or removed.</span>
                        </div>
                    </li>
                </ul>
            </section>
        </div>

        <div class="stack">
            <section class="card">
                <div class="card-head">
                    <h2>Add a connection</h2>
                    <span class="meta">Encrypted</span>
                </div>

                <form method="POST" action="{{ route('connections.store') }}" id="connection-form" novalidate>
                    @csrf

                    <div class="field">
                        <label class="label" for="name">Display name</label>
                        <input class="input {{ $errors->has('name') ? 'is-invalid' : '' }}"
                               id="name"
                               name="name"
                               type="text"
                               value="{{ old('name') }}"
                               placeholder="e.g. Announcements channel"
                               maxlength="100"
                               required>
                        @error('name')<p class="field-err">{{ $message }}</p>@enderror
                    </div>

                    <div class="field">
                        <label class="label" for="platform">Platform</label>
                        <select class="select {{ $errors->has('platform') ? 'is-invalid' : '' }}" id="platform" name="platform" required>
                            <option value="discord" @selected($platform === 'discord')>Discord — webhook URL</option>
                            <option value="x" @selected($platform === 'x')>X (Twitter) — API access token</option>
                        </select>
                        @error('platform')<p class="field-err">{{ $message }}</p>@enderror
                    </div>

                    <div class="field" data-platform-field="discord" @if ($platform !== 'discord') hidden @endif>
                        <label class="label" for="webhook_url">Discord webhook URL</label>
                        <input class="input mono {{ $errors->has('webhook_url') ? 'is-invalid' : '' }}"
                               id="webhook_url"
                               name="webhook_url"
                               type="url"
                               value="{{ old('webhook_url') }}"
                               placeholder="https://discord.com/api/webhooks/…"
                               autocomplete="off"
                               spellcheck="false"
                               @if ($platform === 'discord') required @endif>
                        @error('webhook_url')<p class="field-err">{{ $message }}</p>@enderror
                        <p class="field-help">In Discord: Server Settings → Integrations → Webhooks → New Webhook → Copy Webhook URL. Only discord.com / discordapp.com webhook URLs are accepted.</p>
                    </div>

                    <div class="field" data-platform-field="x" @if ($platform !== 'x') hidden @endif>
                        <label class="label" for="access_token">X API access token</label>
                        <input class="input mono {{ $errors->has('access_token') ? 'is-invalid' : '' }}"
                               id="access_token"
                               name="access_token"
                               type="password"
                               value="{{ old('access_token') }}"
                               placeholder="OAuth 2.0 user-context access token"
                               autocomplete="off"
                               spellcheck="false"
                               @if ($platform === 'x') required @endif>
                        @error('access_token')<p class="field-err">{{ $message }}</p>@enderror
                        <p class="field-help">Create an app in the X developer portal and generate an OAuth 2.0 <strong>user context</strong> access token with tweet read &amp; write scopes. Post text is limited to 280 characters on X.</p>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn">Save connection</button>
                    </div>
                </form>
            </section>

            <section class="card card-flat">
                <div class="card-head"><h2>Good to know</h2></div>
                <p class="small muted" style="margin-bottom: 0.75rem;">Discord webhooks post as the webhook's configured name and channel; X posts are published as the authenticated account. Make sure the token has not expired or been revoked — failed deliveries show the exact API error in the delivery log.</p>
                <a class="link small" href="{{ route('deliveries.index') }}">Open delivery log →</a>
            </section>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
    (function () {
        var platform = document.getElementById('platform');
        if (!platform) return;

        var fields = Array.prototype.slice.call(document.querySelectorAll('[data-platform-field]'));

        function apply() {
            fields.forEach(function (field) {
                var visible = field.dataset.platformField === platform.value;
                field.hidden = !visible;
                field.querySelectorAll('input').forEach(function (input) {
                    input.required = visible;
                    input.disabled = !visible;
                });
            });
        }

        platform.addEventListener('change', apply);
        apply();
    })();
    </script>
@endpush
