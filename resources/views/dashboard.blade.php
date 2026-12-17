@extends('layouts.app')

@section('title', 'Dashboard')
@section('kicker', 'Overview')
@section('subtitle', 'Everything scheduled for your Discord channels and X account.')

@section('actions')
    <a class="btn btn-sm" href="{{ route('posts.create') }}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
        New scheduled post
    </a>
@endsection

@section('content')
    <div class="stat-grid">
        <div class="card stat">
            <div class="stat-label">Active posts</div>
            <div class="stat-value">{{ $stats['active_posts'] }}</div>
            <div class="stat-sub">{{ $stats['total_posts'] }} total scheduled</div>
        </div>
        <div class="card stat">
            <div class="stat-label">Connections</div>
            <div class="stat-value">{{ $stats['connections'] }}</div>
            <div class="stat-sub">{{ $stats['active_connections'] }} active target(s)</div>
        </div>
        <div class="card stat">
            <div class="stat-label">Delivered · 7 days</div>
            <div class="stat-value">{{ $stats['delivered'] }}</div>
            <div class="stat-sub">{{ $stats['queued'] }} queued right now</div>
        </div>
        <div class="card stat">
            <div class="stat-label">Failed · 7 days</div>
            <div class="stat-value">{{ $stats['failed'] }}</div>
            <div class="stat-sub {{ $stats['failed'] === 0 ? 'good' : '' }}">{{ $stats['failed'] > 0 ? 'Check the delivery log' : 'No failures — nice' }}</div>
        </div>
    </div>

    <div class="grid-2">
        <div class="stack">
            <section class="card">
                <div class="card-head">
                    <h2>Upcoming runs</h2>
                    <a class="link small" href="{{ route('posts.index') }}">All posts →</a>
                </div>

                @if ($upcoming->isEmpty())
                    <div class="empty">
                        <span class="empty-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                        </span>
                        <h3>Nothing scheduled</h3>
                        <p>Create a post and pick a time or a recurring interval — PostPilot will handle delivery.</p>
                        <a class="btn btn-sm" href="{{ route('posts.create') }}">New scheduled post</a>
                    </div>
                @else
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                            <tr>
                                <th>Post</th>
                                <th>Targets</th>
                                <th>Next run (UTC)</th>
                                <th>Status</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($upcoming as $post)
                                <tr>
                                    <td>
                                        <div class="snippet"><a href="{{ route('posts.show', $post) }}">{{ \Illuminate\Support\Str::limit($post->content, 90) }}</a></div>
                                    </td>
                                    <td>
                                        <div class="chips">
                                            @foreach ($post->connections as $connection)
                                                <span class="chip chip-sm chip-{{ $connection->platform }}"><span class="chip-dot"></span>{{ $connection->name }}</span>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td class="nowrap"><strong>{{ optional($post->next_run_at)->format('d M Y, H:i') }}</strong></td>
                                    <td><span class="badge badge-{{ $post->status }}">{{ ucfirst($post->status) }}</span></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="card">
                <div class="card-head">
                    <h2>Recent deliveries</h2>
                    <a class="link small" href="{{ route('deliveries.index') }}">Delivery log →</a>
                </div>

                @if ($recentDeliveries->isEmpty())
                    <p class="muted small">No deliveries yet. Once a scheduled post runs, every attempt shows up here.</p>
                @else
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                            <tr>
                                <th>Platform</th>
                                <th>Post</th>
                                <th>Status</th>
                                <th>When (UTC)</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($recentDeliveries as $delivery)
                                <tr>
                                    <td><span class="chip chip-sm chip-{{ $delivery->platform }}"><span class="chip-dot"></span>{{ $delivery->platformLabel() }}</span></td>
                                    <td>
                                        <div class="snippet">
                                            @if ($delivery->post)
                                                <a href="{{ route('posts.show', $delivery->post_id) }}">{{ \Illuminate\Support\Str::limit($delivery->content, 70) }}</a>
                                            @else
                                                {{ \Illuminate\Support\Str::limit($delivery->content, 70) }}
                                            @endif
                                        </div>
                                    </td>
                                    <td><span class="badge badge-{{ $delivery->status }}">{{ $delivery->statusLabel() }}</span></td>
                                    <td class="nowrap muted small">{{ $delivery->created_at->format('d M, H:i') }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        <div class="stack">
            <section class="card">
                <div class="card-head"><h2>Get started</h2></div>
                <ol class="steps">
                    <li>
                        <div>
                            <strong>Add a connection</strong>
                            <span>Paste a Discord webhook URL or an X API access token. Secrets are stored encrypted.</span>
                        </div>
                    </li>
                    <li>
                        <div>
                            <strong>Write &amp; schedule a post</strong>
                            <span>Publish now, once at a set time, or on a recurring interval with an optional random offset.</span>
                        </div>
                    </li>
                    <li>
                        <div>
                            <strong>Keep the workers running</strong>
                            <span>The scheduler queues due posts every minute and the queue worker delivers them with retries.</span>
                        </div>
                    </li>
                </ol>
                <div class="form-actions">
                    <a class="btn btn-sm btn-ghost" href="{{ route('connections.index') }}">Connections</a>
                    <a class="btn btn-sm" href="{{ route('posts.create') }}">New post</a>
                </div>
            </section>

            <section class="card">
                <div class="card-head"><h2>Worker commands</h2><span class="meta">local / VPS</span></div>
                <div class="code-box">php artisan schedule:work<br>php artisan queue:work --tries=3</div>
                <p class="field-help" style="margin-top:0.75rem">On a server use cron for <span class="mono">schedule:run</span> and Supervisor for <span class="mono">queue:work</span>. A Docker Compose setup is included in the repo.</p>
            </section>
        </div>
    </div>
@endsection
