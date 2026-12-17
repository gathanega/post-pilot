<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Services\DiscordEmbedConfig;
use App\Services\PostRunner;
use App\Services\Publishers\PublisherManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PostController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $status = $request->query('status');

        $query = $user->posts()
            ->with('connections')
            ->withCount('deliveries')
            ->latest();

        if (in_array($status, [Post::STATUS_ACTIVE, Post::STATUS_PAUSED, Post::STATUS_COMPLETED], true)) {
            $query->where('status', $status);
        }

        $posts = $query->paginate(10)->withQueryString();

        $statusCounts = $user->posts()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('posts.index', compact('posts', 'status', 'statusCounts'));
    }

    public function create(Request $request): View
    {
        $post = new Post;
        $connections = $request->user()->connections()->orderBy('name')->get();

        return view('posts.form', compact('post', 'connections'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $schedule = $this->scheduleAttributes($data, null);

        $post = $request->user()->posts()->create(array_merge(
            [
                'content' => trim($data['content']),
                'discord_embed' => DiscordEmbedConfig::forStorage($data['discord_embed'] ?? []),
            ],
            $schedule,
        ));

        $post->connections()->sync($data['connection_ids']);

        return redirect()->route('posts.show', $post)
            ->with('status', 'Scheduled post created.');
    }

    public function show(Request $request, Post $post): View
    {
        $this->authorizeOwner($request, $post);

        $post->load('connections');
        $deliveries = $post->deliveries()->latest()->paginate(15);

        return view('posts.show', compact('post', 'deliveries'));
    }

    public function edit(Request $request, Post $post): View
    {
        $this->authorizeOwner($request, $post);

        $connections = $request->user()->connections()->orderBy('name')->get();

        return view('posts.form', compact('post', 'connections'));
    }

    public function update(Request $request, Post $post): RedirectResponse
    {
        $this->authorizeOwner($request, $post);

        $data = $this->validated($request);
        $schedule = $this->scheduleAttributes($data, $post);

        $attributes = array_merge([
            'content' => trim($data['content']),
            'discord_embed' => DiscordEmbedConfig::forStorage($data['discord_embed'] ?? []),
        ], $schedule);

        // Rescheduling a completed post makes it active again.
        if ($post->isCompleted()) {
            $attributes['status'] = Post::STATUS_ACTIVE;
        }

        $post->update($attributes);
        $post->connections()->sync($data['connection_ids']);

        return redirect()->route('posts.show', $post)
            ->with('status', 'Post updated.');
    }

    public function destroy(Request $request, Post $post): RedirectResponse
    {
        $this->authorizeOwner($request, $post);

        $post->delete();

        return redirect()->route('posts.index')->with('status', 'Post deleted.');
    }

    public function pause(Request $request, Post $post): RedirectResponse
    {
        $this->authorizeOwner($request, $post);

        if ($post->isActive()) {
            $post->update(['status' => Post::STATUS_PAUSED]);
        }

        return back()->with('status', 'Post paused.');
    }

    public function resume(Request $request, Post $post): RedirectResponse
    {
        $this->authorizeOwner($request, $post);

        if (! $post->isPaused()) {
            return back();
        }

        $next = $post->next_run_at && $post->next_run_at->isFuture()
            ? $post->next_run_at
            : now();

        $post->update([
            'status' => Post::STATUS_ACTIVE,
            'next_run_at' => $next,
        ]);

        return back()->with('status', 'Post resumed.');
    }

    public function runNow(Request $request, Post $post, PostRunner $runner): RedirectResponse
    {
        $this->authorizeOwner($request, $post);

        if ($post->isPaused()) {
            return back()->with('error', 'Resume this post before running it now.');
        }

        $activeConnections = $post->connections()->where('connections.is_active', true)->count();

        if ($activeConnections === 0) {
            return back()->with('error', 'This post has no active connections to deliver to.');
        }

        $count = $runner->runNow($post);

        return back()->with('status', "Queued for immediate delivery to {$count} connection(s).");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'content' => ['required', 'string', 'max:5000'],
            ...DiscordEmbedConfig::rules(),
            'connection_ids' => ['required', 'array', 'min:1'],
            'connection_ids.*' => [
                'integer',
                Rule::exists('connections', 'id')->where('user_id', $request->user()->id),
            ],
            'schedule_mode' => ['required', Rule::in(['immediate', 'once', 'recurring'])],
            'scheduled_at' => [
                'nullable',
                'date',
                Rule::requiredIf(fn () => $request->input('schedule_mode') !== 'immediate' && blank($request->input('scheduled_at_utc'))),
            ],
            'scheduled_at_utc' => ['nullable', 'date'],
            'interval_value' => ['nullable', 'required_if:schedule_mode,recurring', 'integer', 'min:1', 'max:10000'],
            'interval_unit' => ['nullable', 'required_if:schedule_mode,recurring', Rule::in(['minutes', 'hours', 'days'])],
            'random_offset_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'max_runs' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ], DiscordEmbedConfig::messages(), DiscordEmbedConfig::attributes());

        // Enforce the content limit of every selected platform up front.
        $connections = $request->user()->connections()->whereIn('id', $data['connection_ids'])->get();
        $manager = app(PublisherManager::class);
        $length = mb_strlen(trim($data['content']));

        foreach ($connections as $connection) {
            $publisher = $manager->for($connection->platform);
            if ($length > $publisher->maxLength()) {
                throw ValidationException::withMessages([
                    'content' => 'Content is '.$length.' characters — '.$connection->platformLabel()
                        .' allows a maximum of '.$publisher->maxLength().' characters.',
                ]);
            }
        }

        return $data;
    }

    /**
     * Translate the form's schedule inputs into post attributes.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function scheduleAttributes(array $data, ?Post $existing): array
    {
        $mode = $data['schedule_mode'];
        $offset = (int) ($data['random_offset_seconds'] ?? 0);
        $maxRuns = isset($data['max_runs']) && $data['max_runs'] !== null ? (int) $data['max_runs'] : null;

        if ($mode === 'immediate') {
            return [
                'schedule_type' => Post::TYPE_ONCE,
                'scheduled_at' => now(),
                'interval_seconds' => null,
                'random_offset_seconds' => 0,
                'max_runs' => 1,
                'next_run_at' => now(),
            ];
        }

        // The browser sends a UTC ISO timestamp; fall back to the raw input.
        $raw = ! empty($data['scheduled_at_utc']) ? $data['scheduled_at_utc'] : ($data['scheduled_at'] ?? null);
        $scheduled = $raw ? Carbon::parse($raw)->utc() : null;

        if (! $scheduled || $scheduled->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages([
                'scheduled_at' => 'The scheduled time must be in the future.',
            ]);
        }

        if ($mode === 'once') {
            return [
                'schedule_type' => Post::TYPE_ONCE,
                'scheduled_at' => $scheduled,
                'interval_seconds' => null,
                'random_offset_seconds' => 0,
                'max_runs' => 1,
                'next_run_at' => $scheduled,
            ];
        }

        $value = (int) $data['interval_value'];
        $seconds = $value * match ($data['interval_unit']) {
            'hours' => 3600,
            'days' => 86400,
            default => 60,
        };

        if ($seconds < 60) {
            throw ValidationException::withMessages([
                'interval_value' => 'The interval must be at least 1 minute.',
            ]);
        }

        if ($offset >= $seconds) {
            throw ValidationException::withMessages([
                'random_offset_seconds' => 'The random offset must be smaller than the interval.',
            ]);
        }

        if ($maxRuns !== null && $existing && $maxRuns <= $existing->runs_count) {
            throw ValidationException::withMessages([
                'max_runs' => 'Max runs must be greater than the '.$existing->runs_count.' run(s) already completed.',
            ]);
        }

        return [
            'schedule_type' => Post::TYPE_RECURRING,
            'scheduled_at' => $scheduled,
            'interval_seconds' => $seconds,
            'random_offset_seconds' => $offset,
            'max_runs' => $maxRuns,
            'next_run_at' => $scheduled,
        ];
    }

    private function authorizeOwner(Request $request, Post $post): void
    {
        abort_unless($post->user_id === $request->user()->id, 403);
    }
}
