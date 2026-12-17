@extends('layouts.app')

@section('title', 'Deliveries')
@section('kicker', 'Delivery log')
@section('subtitle', 'Every attempt to publish a post to Discord or X, including retries and API responses.')

@section('actions')
    <a class="btn btn-sm btn-ghost" href="{{ route('posts.index') }}">Scheduled posts</a>
    <a class="btn btn-sm" href="{{ route('posts.create') }}">New scheduled post</a>
@endsection

@section('content')
    @php
        $total = $statusCounts->sum();
        $statusFilters = [
            null => ['label' => 'All', 'count' => $total],
            'delivered' => ['label' => 'Delivered', 'count' => $statusCounts['delivered'] ?? 0],
            'queued' => ['label' => 'Queued', 'count' => $statusCounts['queued'] ?? 0],
            'failed' => ['label' => 'Failed', 'count' => $statusCounts['failed'] ?? 0],
        ];
        $platformFilters = [null => 'All platforms', 'discord' => 'Discord', 'x' => 'X (Twitter)'];
    @endphp

    <div class="filter-row" role="group" aria-label="Filter deliveries by status">
        @foreach ($statusFilters as $key => $filter)
            <a class="chip {{ $status === $key || ($key === null && ! $status) ? 'is-active' : '' }}"
               href="{{ route('deliveries.index', array_filter(['status' => $key, 'platform' => $platform], fn ($v) => $v !== null && $v !== '')) }}"
               @if ($status === $key || ($key === null && ! $status)) aria-current="true" @endif>
                {{ $filter['label'] }} <span class="count">{{ $filter['count'] }}</span>
            </a>
        @endforeach
    </div>

    <div class="filter-row" role="group" aria-label="Filter deliveries by platform">
        @foreach ($platformFilters as $key => $label)
            <a class="chip chip-sm {{ $platform === $key || ($key === null && ! $platform) ? 'is-active' : '' }}"
               href="{{ route('deliveries.index', array_filter(['status' => $status, 'platform' => $key], fn ($v) => $v !== null && $v !== '')) }}"
               @if ($platform === $key || ($key === null && ! $platform)) aria-current="true" @endif>
                @if ($key)
                    <span class="chip-dot" style="background: var(--fg);"></span>
                @endif
                {{ $label }}
            </a>
        @endforeach
    </div>

    <section class="card">
        @if ($deliveries->isEmpty())
            <div class="empty" style="border: 0; box-shadow: none;">
                <span class="empty-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
                </span>
                <h3>{{ $status || $platform ? 'No matching deliveries' : 'No deliveries yet' }}</h3>
                <p>When a scheduled post runs — or when you press Run now — each connection attempt is recorded here with its status and response.</p>
                <a class="btn btn-sm" href="{{ route('posts.create') }}">Create a post</a>
            </div>
        @else
            <div class="table-wrap">
                <table class="table table-wide">
                    <thead>
                    <tr>
                        <th>When (UTC)</th>
                        <th>Platform</th>
                        <th>Destination</th>
                        <th>Post</th>
                        <th>Status</th>
                        <th>Attempts</th>
                        <th>Response / error</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($deliveries as $delivery)
                        <tr>
                            <td class="nowrap">
                                <strong>{{ $delivery->created_at->format('d M Y') }}</strong>
                                <div class="muted small">{{ $delivery->created_at->format('H:i:s') }}</div>
                            </td>
                            <td>
                                <span class="chip chip-sm chip-{{ $delivery->platform }}">
                                    <span class="chip-dot"></span>{{ $delivery->platformLabel() }}
                                </span>
                            </td>
                            <td>
                                <strong>{{ $delivery->connection_name }}</strong>
                                @if ($delivery->connection_id)
                                    @if ($delivery->post)
                                        <div class="muted small">Post #{{ $delivery->post_id }}</div>
                                    @endif
                                @else
                                    <div class="muted small">Connection removed</div>
                                @endif
                            </td>
                            <td>
                                <div class="snippet">
                                    @if ($delivery->post)
                                        <a href="{{ route('posts.show', $delivery->post_id) }}">{{ \Illuminate\Support\Str::limit($delivery->content, 80) }}</a>
                                    @else
                                        {{ \Illuminate\Support\Str::limit($delivery->content, 80) }}
                                    @endif
                                </div>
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
                                    <span class="muted small">{{ $delivery->status === 'queued' ? 'Waiting for worker…' : '—' }}</span>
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

    <p class="field-help" style="margin-top: 1rem;">
        Processing: <span class="mono">php artisan schedule:work</span> dispatches due posts every minute, and <span class="mono">php artisan queue:work --tries=3</span> delivers them. On a server, run both as background services (see README).
    </p>
@endsection
