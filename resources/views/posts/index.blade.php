@extends('layouts.app')

@section('title', 'Scheduled posts')
@section('kicker', 'Publishing')
@section('subtitle', 'One-time and recurring posts queued for Discord channels and X.')

@section('actions')
    <a class="btn btn-sm" href="{{ route('posts.create') }}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
        New scheduled post
    </a>
@endsection

@section('content')
    @php
        $total = $statusCounts->sum();
        $filters = [
            null => ['label' => 'All', 'count' => $total],
            'active' => ['label' => 'Active', 'count' => $statusCounts['active'] ?? 0],
            'paused' => ['label' => 'Paused', 'count' => $statusCounts['paused'] ?? 0],
            'completed' => ['label' => 'Completed', 'count' => $statusCounts['completed'] ?? 0],
        ];
    @endphp

    <div class="filter-row" role="group" aria-label="Filter posts by status">
        @foreach ($filters as $key => $filter)
            <a class="chip {{ $status === $key || ($key === null && ! $status) ? 'is-active' : '' }}"
               href="{{ $key ? route('posts.index', ['status' => $key]) : route('posts.index') }}"
               @if ($status === $key || ($key === null && ! $status)) aria-current="true" @endif>
                {{ $filter['label'] }} <span class="count">{{ $filter['count'] }}</span>
            </a>
        @endforeach
    </div>

    <section class="card">
        @if ($posts->isEmpty())
            <div class="empty" style="border: 0; box-shadow: none;">
                <span class="empty-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                </span>
                <h3>{{ $status ? 'No '.$status.' posts' : 'No scheduled posts yet' }}</h3>
                <p>Write a post, choose your Discord or X connections, then schedule it once or on a recurring interval.</p>
                <a class="btn btn-sm" href="{{ route('posts.create') }}">Create your first post</a>
            </div>
        @else
            <div class="table-wrap">
                <table class="table table-wide">
                    <thead>
                    <tr>
                        <th>Post</th>
                        <th>Targets</th>
                        <th>Schedule</th>
                        <th>Next run (UTC)</th>
                        <th>Status</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($posts as $post)
                        <tr>
                            <td>
                                <div class="snippet"><a href="{{ route('posts.show', $post) }}">{{ \Illuminate\Support\Str::limit($post->content, 96) }}</a></div>
                                <div class="muted small" style="margin-top: 0.2rem;">{{ $post->deliveries_count }} delivery attempt(s)</div>
                            </td>
                            <td>
                                <div class="chips">
                                    @forelse ($post->connections as $connection)
                                        <span class="chip chip-sm chip-{{ $connection->platform }} {{ $connection->is_active ? '' : 'is-off' }}" title="{{ $connection->platformLabel() }} · {{ $connection->is_active ? 'active' : 'disabled' }}">
                                            <span class="chip-dot"></span>{{ $connection->name }}
                                        </span>
                                    @empty
                                        <span class="muted small">No targets</span>
                                    @endforelse
                                </div>
                            </td>
                            <td>
                                <strong>{{ $post->intervalLabel() }}</strong>
                                @if ($post->isRecurring())
                                    <div class="muted small">
                                        @if ($post->random_offset_seconds > 0)
                                            +0–{{ $post->random_offset_seconds }}s random offset
                                        @else
                                            Fixed interval
                                        @endif
                                    </div>
                                    <div class="muted small">{{ $post->runs_count }} run(s){{ $post->max_runs ? ' of '.$post->max_runs : '' }}</div>
                                @else
                                    <div class="muted small">First run {{ optional($post->scheduled_at)->format('d M Y, H:i') }}</div>
                                @endif
                            </td>
                            <td class="nowrap">
                                @if ($post->next_run_at && $post->isActive())
                                    <strong>{{ $post->next_run_at->format('d M Y, H:i') }}</strong>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td><span class="badge badge-{{ $post->status }}">{{ ucfirst($post->status) }}</span></td>
                            <td>
                                <div class="inline-actions" style="justify-content: flex-end;">
                                    @if ($post->isActive())
                                        <form class="btn-form" method="POST" action="{{ route('posts.pause', $post) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-xs btn-ghost">Pause</button>
                                        </form>
                                    @elseif ($post->isPaused())
                                        <form class="btn-form" method="POST" action="{{ route('posts.resume', $post) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-xs btn-ghost">Resume</button>
                                        </form>
                                    @endif
                                    @if (! $post->isPaused())
                                        <form class="btn-form" method="POST" action="{{ route('posts.run-now', $post) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-xs btn-ghost">Run now</button>
                                        </form>
                                    @endif
                                    <a class="btn btn-xs btn-ghost" href="{{ route('posts.edit', $post) }}">Edit</a>
                                    <a class="btn btn-xs" href="{{ route('posts.show', $post) }}">View</a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            {{ $posts->links('partials.pagination') }}
        @endif
    </section>
@endsection
