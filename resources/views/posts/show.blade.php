@extends('layouts.app')

@section('title', 'Post details')
@section('kicker', 'Scheduled post')
@section('subtitle', 'Schedule, targets, and every delivery attempt for this post.')

@section('actions')
    <a class="btn btn-sm btn-ghost" href="{{ route('posts.index') }}">← All posts</a>
    <a class="btn btn-sm btn-ghost" href="{{ route('posts.edit', $post) }}">Edit</a>

    @if ($post->isActive())
        <form class="btn-form" method="POST" action="{{ route('posts.pause', $post) }}">
            @csrf
            <button type="submit" class="btn btn-sm btn-ghost">Pause</button>
        </form>
    @elseif ($post->isPaused())
        <form class="btn-form" method="POST" action="{{ route('posts.resume', $post) }}">
            @csrf
            <button type="submit" class="btn btn-sm btn-ghost">Resume</button>
        </form>
    @endif

    @if (! $post->isPaused())
        <form class="btn-form" method="POST" action="{{ route('posts.run-now', $post) }}">
            @csrf
            <button type="submit" class="btn btn-sm">Run now</button>
        </form>
    @endif

    <form class="btn-form" method="POST" action="{{ route('posts.destroy', $post) }}" onsubmit="return confirm('Delete this post and its delivery history? This cannot be undone.');">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-sm btn-ghost">Delete</button>
    </form>
@endsection

@section('content')
    <div class="grid-2">
        <div class="stack">
            <section class="card">
                <div class="card-head">
                    <h2>Content</h2>
                    <span class="badge badge-{{ $post->status }}">{{ ucfirst($post->status) }}</span>
                </div>
                <div class="content-box">{{ $post->content }}</div>
                <div class="chips" style="margin-top: 1rem;">
                    <span class="chip chip-sm">{{ \Illuminate\Support\Str::length($post->content) }} characters</span>
                    <span class="chip chip-sm">{{ $post->schedule_type === 'recurring' ? 'Recurring' : 'One-time' }}</span>
                    <span class="chip chip-sm">{{ $post->intervalLabel() }}</span>
                </div>
                @if ($post->connections->contains(fn ($connection) => $connection->platform === 'discord'))
                    @php($embed = \App\Services\DiscordEmbedConfig::normalize($post->discord_embed ?? []))
                    @php($hasStructuredEmbed = true)
                    <div class="discord-embed-summary">
                        <span class="cat-label">Discord embed appearance</span>
                        <div class="discord-preview" style="--embed-accent: {{ $embed['color'] }};">
                            @if ($embed['title'])<div class="discord-preview-title">{{ $embed['title'] }}</div>@endif
                            @if ($embed['description'])<div class="discord-preview-description">{{ $embed['description'] }}</div>@endif
                            <div class="discord-preview-fields">
                                @foreach ([
                                    ['Configuration', $post->connections->where('platform', 'discord')->pluck('name')->join(', ') ?: 'Selected Discord destination', true],
                                    ['Status', 'Attempt 1 of 3', true],
                                    ['Total Sent', (string) $post->deliveries->where('status', \App\Models\Delivery::STATUS_DELIVERED)->count(), true],
                                    ['Delay', \App\Services\DiscordEmbedConfig::delayForPost($post), false],
                                    ['Message Preview', $post->content, false],
                                ] as [$label, $value, $inline])
                                    @if ($value)<div class="discord-preview-field {{ $inline ? 'is-inline' : '' }}"><strong>{{ $label }}</strong><span>{{ $value }}</span></div>@endif
                                @endforeach
                            </div>
                            @if ($embed['image_url'])<img class="discord-preview-image" src="{{ $embed['image_url'] }}" alt="Configured Discord embed image" loading="lazy">@endif
                            @if ($embed['thumbnail_url'])<img class="discord-preview-thumbnail" src="{{ $embed['thumbnail_url'] }}" alt="Configured Discord embed thumbnail" loading="lazy">@endif
                            @if ($embed['footer'])<div class="discord-preview-footer">{{ $embed['footer'] }}</div>@endif
                        </div>
                        <p class="field-help">X targets continue to receive plain text; this appearance applies to Discord targets only.</p>
                    </div>
                @endif
            </section>

            <section class="card">
                <div class="card-head">
                    <h2>Delivery history</h2>
                    <span class="meta">{{ $deliveries->total() }} attempt(s)</span>
                </div>

                @if ($deliveries->isEmpty())
                    <div class="empty" style="border: 0; box-shadow: none;">
                        <span class="empty-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                        </span>
                        <h3>No delivery attempts yet</h3>
                        <p>Deliveries appear here once the scheduler runs this post, or when you press Run now.</p>
                    </div>
                @else
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                            <tr>
                                <th>Platform</th>
                                <th>Destination</th>
                                <th>Status</th>
                                <th>Attempts</th>
                                <th>Response</th>
                                <th>Created (UTC)</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($deliveries as $delivery)
                                <tr>
                                    <td>
                                        <span class="chip chip-sm chip-{{ $delivery->platform }}">
                                            <span class="chip-dot"></span>{{ $delivery->platformLabel() }}
                                        </span>
                                    </td>
                                    <td>
                                        <strong>{{ $delivery->connection_name }}</strong>
                                        @if (! $delivery->connection_id)
                                            <div class="muted small">Connection removed</div>
                                        @endif
                                    </td>
                                    <td><span class="badge badge-{{ $delivery->status }}">{{ $delivery->statusLabel() }}</span></td>
                                    <td class="nowrap">{{ $delivery->attempts }} / 3</td>
                                    <td class="wrap-cell">
                                        @if ($delivery->response_code)
                                            <span class="mono small">HTTP {{ $delivery->response_code }}</span>
                                        @endif
                                        @if ($delivery->error_message)
                                            <div class="small" style="font-weight: 700; margin-top: 0.2rem;">{{ $delivery->error_message }}</div>
                                        @endif
                                        @if ($delivery->response_body)
                                            <details style="margin-top: 0.35rem;">
                                                <summary class="small link" style="cursor: pointer;">Response body</summary>
                                                <div class="response-box">{{ $delivery->response_body }}</div>
                                            </details>
                                        @endif
                                        @if (! $delivery->response_code && ! $delivery->error_message && ! $delivery->response_body)
                                            <span class="muted small">Waiting for worker…</span>
                                        @endif
                                    </td>
                                    <td class="nowrap muted small">
                                        {{ $delivery->created_at->format('d M Y, H:i:s') }}
                                        @if ($delivery->delivered_at)
                                            <div>Delivered {{ $delivery->delivered_at->format('H:i:s') }}</div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{ $deliveries->links('partials.pagination') }}
                @endif
            </section>
        </div>

        <div class="stack">
            <section class="card">
                <div class="card-head">
                    <h2>Schedule</h2>
                    <span class="meta">{{ $post->isRecurring() ? 'Recurring' : 'One-time' }}</span>
                </div>
                <dl class="kv">
                    <dt>Status</dt>
                    <dd><span class="badge badge-{{ $post->status }}">{{ ucfirst($post->status) }}</span></dd>
                    <dt>Schedule type</dt>
                    <dd>{{ $post->isRecurring() ? 'Recurring interval' : 'One-time post' }}</dd>
                    <dt>First scheduled</dt>
                    <dd>{{ optional($post->scheduled_at)->format('d M Y, H:i') }} UTC</dd>
                    @if ($post->isRecurring())
                        <dt>Interval</dt>
                        <dd>{{ $post->intervalLabel() }}</dd>
                        <dt>Random offset</dt>
                        <dd>{{ $post->random_offset_seconds > 0 ? '0–'.$post->random_offset_seconds.' seconds after each interval' : 'None' }}</dd>
                    @endif
                    <dt>Next run</dt>
                    <dd>
                        @if ($post->next_run_at && $post->isActive())
                            {{ $post->next_run_at->format('d M Y, H:i') }} UTC
                        @else
                            —
                        @endif
                    </dd>
                    <dt>Last run</dt>
                    <dd>{{ $post->last_run_at ? $post->last_run_at->format('d M Y, H:i') . ' UTC' : '—' }}</dd>
                    <dt>Runs</dt>
                    <dd>
                        {{ $post->runs_count }}{{ $post->max_runs ? ' of '.$post->max_runs : '' }} scheduled run(s)
                        @if ($post->remainingRuns() !== null)
                            <div class="muted small">{{ $post->remainingRuns() }} remaining</div>
                        @endif
                    </dd>
                    <dt>Created</dt>
                    <dd>{{ $post->created_at->format('d M Y, H:i') }} UTC</dd>
                </dl>
            </section>

            <section class="card">
                <div class="card-head">
                    <h2>Targets</h2>
                    <span class="meta">{{ $post->connections->count() }} connection(s)</span>
                </div>

                @if ($post->connections->isEmpty())
                    <p class="muted small">This post has no connections attached. Edit it to pick at least one target.</p>
                @else
                    <div class="chips">
                        @foreach ($post->connections as $connection)
                            <span class="chip chip-sm chip-{{ $connection->platform }} {{ $connection->is_active ? '' : 'is-off' }}" title="{{ $connection->maskedSecret() }}">
                                <span class="chip-dot"></span>{{ $connection->name }} · {{ $connection->platformLabel() }}
                            </span>
                        @endforeach
                    </div>
                    <p class="field-help" style="margin-top: 0.8rem;">Run now and each scheduled run only deliver to targets whose connection is active at that moment.</p>
                @endif
            </section>
        </div>
    </div>
@endsection
