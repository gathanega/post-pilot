@extends('layouts.app')

@section('title', $post->exists ? 'Edit post' : 'New scheduled post')
@section('kicker', 'Composer')
@section('subtitle', 'Write once and deliver to Discord webhooks and X automatically.')

@section('actions')
    <a class="btn btn-sm btn-ghost" href="{{ $post->exists ? route('posts.show', $post) : route('posts.index') }}">← Back</a>
@endsection

@section('content')
    @php
        $selectedIds = array_map('intval', (array) old('connection_ids', $post->exists ? $post->connections->pluck('id')->all() : []));

        $mode = old('schedule_mode', $post->exists
            ? ($post->isRecurring() ? 'recurring' : ($post->isCompleted() ? 'immediate' : 'once'))
            : 'once');

        // Prefill the interval from the stored interval_seconds.
        $defaultValue = 1;
        $defaultUnit = 'hours';
        if ($post->exists && $post->interval_seconds) {
            if ($post->interval_seconds % 86400 === 0) {
                $defaultValue = intdiv($post->interval_seconds, 86400);
                $defaultUnit = 'days';
            } elseif ($post->interval_seconds % 3600 === 0) {
                $defaultValue = intdiv($post->interval_seconds, 3600);
                $defaultUnit = 'hours';
            } else {
                $defaultValue = max(1, intdiv($post->interval_seconds, 60));
                $defaultUnit = 'minutes';
            }
        }

        $intervalValue = old('interval_value', $defaultValue);
        $intervalUnit = old('interval_unit', $defaultUnit);
        $randomOffset = old('random_offset_seconds', $post->exists ? $post->random_offset_seconds : 0);
        $maxRuns = old('max_runs', $post->exists ? $post->max_runs : '');
        $defaultDiscordEmbed = $post->exists ? ($post->discord_embed ?? []) : [
            'image_url' => 'https://media.discordapp.net/attachments/1249724973258506333/1299891787560652861/standard.gif?ex=6b252650&is=6b23d4d0&hm=63208e30ba937694cd55b9e6b41c966de7971d5b0e6863a7cc8955c48aa4a46a',
            'thumbnail_url' => 'https://media.discordapp.net/attachments/1287071520300208138/1312626375215153192/Logotoko.jpg?ex=6b2555d3&is=6b240453&hm=9534c732366f413552ee51139b9e40faccc27269588e0dd31ab62e2c23883e1f&format=webp&width=640&height=640',
        ];
        $discordEmbed = \App\Services\DiscordEmbedConfig::normalize(old('discord_embed', $defaultDiscordEmbed));
        $hasStructuredEmbed = true;
        $previouslySent = $post->exists
            ? $post->deliveries()->where('status', \App\Models\Delivery::STATUS_DELIVERED)->count()
            : 0;

        // When there is no old input (fresh page or initial edit), seed the
        // datetime-local field from a UTC instant and let JS localise it.
        $seedUtc = null;
        if (! old('scheduled_at') && ! old('scheduled_at_utc')) {
            if ($post->exists && $post->isRecurring() && $post->next_run_at && $post->next_run_at->isFuture()) {
                $seedUtc = $post->next_run_at->toIso8601String();
            } elseif ($post->exists && $post->isOnce() && $post->next_run_at && $post->next_run_at->isFuture()) {
                $seedUtc = $post->next_run_at->toIso8601String();
            } else {
                $seedUtc = now()->addHour()->startOfMinute()->toIso8601String();
            }
        }

        $hasX = $connections->contains(fn ($c) => $c->platform === 'x');
    @endphp

    <form method="POST"
          action="{{ $post->exists ? route('posts.update', $post) : route('posts.store') }}"
          id="post-form"
          data-has-x="{{ $hasX ? '1' : '0' }}"
          novalidate>
        @csrf
        @if ($post->exists)
            @method('PUT')
        @endif

        <div class="form-grid">
            <div class="stack">
                <section class="card">
                    <div class="card-head">
                        <h2>Post content</h2>
                        <span class="meta">Plain text</span>
                    </div>

                    <div class="field" style="margin-bottom: 0;">
                        <label class="label" for="content">What do you want to publish?</label>
                        <textarea class="textarea {{ $errors->has('content') ? 'is-invalid' : '' }}"
                                  id="content"
                                  name="content"
                                  maxlength="5000"
                                  placeholder="Write your announcement, update, or promo…"
                                  aria-describedby="content-help"
                                  aria-invalid="{{ $errors->has('content') ? 'true' : 'false' }}"
                                  required>{{ old('content', $post->content) }}</textarea>
                        @error('content')<p class="field-err">{{ $message }}</p>@enderror
                        <div class="char-meta" id="content-help" style="margin-top: 0.55rem;">
                            <span id="char-detail"><span id="char-count">0</span> / <span id="char-limit">2000</span> characters</span>
                            <span>Limits: X 280 · Discord 2000 · <span id="char-targets">select targets to see the strictest limit</span></span>
                        </div>
                    </div>
                </section>

                <section class="card">
                    <div class="card-head">
                        <h2>Discord embed appearance</h2>
                        <span class="meta">Live preview</span>
                    </div>
                    <p class="field-help" style="margin-bottom: 1rem;">Status, delivery count, and delay are filled from PostPilot's schedule and delivery history when the webhook is sent. X connections still receive plain text.</p>

                    <div class="field">
                        <label class="label" for="discord-embed-title">Embed title <span class="hint">optional</span></label>
                        <input class="input {{ $errors->has('discord_embed.title') ? 'is-invalid' : '' }}"
                               id="discord-embed-title" name="discord_embed[title]" type="text"
                               maxlength="256" value="{{ old('discord_embed.title', $discordEmbed['title']) }}"
                               placeholder="e.g. Weekly market update">
                        @error('discord_embed.title')<p class="field-err">{{ $message }}</p>@enderror
                    </div>

                    <div class="field">
                        <label class="label" for="discord-embed-description">Summary <span class="hint">optional</span></label>
                        <textarea class="textarea" id="discord-embed-description" name="discord_embed[description]" maxlength="4096" placeholder="Short text below the title">{{ old('discord_embed.description', $discordEmbed['description']) }}</textarea>
                        @error('discord_embed.description')<p class="field-err">{{ $message }}</p>@enderror
                    </div>

                    <div class="field">
                        <label class="label" for="discord-embed-color">Accent color</label>
                        <div class="embed-color-row">
                            <input class="input embed-color-input {{ $errors->has('discord_embed.color') ? 'is-invalid' : '' }}"
                                   id="discord-embed-color" name="discord_embed[color]" type="color"
                                   value="{{ old('discord_embed.color', $discordEmbed['color']) }}" aria-label="Discord embed accent color">
                            <select class="select" id="discord-embed-preset" aria-label="Choose an accent color preset">
                                <option value="">Custom color</option>
                                @foreach (\App\Services\DiscordEmbedConfig::presets() as $label => $color)
                                    <option value="{{ $color }}" @selected(strtoupper($discordEmbed['color']) === $color)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        @error('discord_embed.color')<p class="field-err">{{ $message }}</p>@enderror
                        <p class="field-help">The color strip shown along the left edge of the Discord embed.</p>
                    </div>

                    <div class="field">
                        <label class="label" for="discord-embed-image">Image URL <span class="hint">optional, HTTPS</span></label>
                        <input class="input {{ $errors->has('discord_embed.image_url') ? 'is-invalid' : '' }}"
                               id="discord-embed-image" name="discord_embed[image_url]" type="url"
                               maxlength="2048" value="{{ old('discord_embed.image_url', $discordEmbed['image_url']) }}"
                               placeholder="https://example.com/image.jpg" autocomplete="url">
                        @error('discord_embed.image_url')<p class="field-err">{{ $message }}</p>@enderror
                        <p class="field-help">Use a public HTTPS image URL that Discord can fetch. The image is displayed by Discord; it is not uploaded by PostPilot.</p>
                    </div>

                    <div class="field">
                        <label class="label" for="discord-embed-thumbnail">Thumbnail URL <span class="hint">optional, HTTPS</span></label>
                        <input class="input {{ $errors->has('discord_embed.thumbnail_url') ? 'is-invalid' : '' }}" id="discord-embed-thumbnail" name="discord_embed[thumbnail_url]" type="url" maxlength="2048" value="{{ old('discord_embed.thumbnail_url', $discordEmbed['thumbnail_url']) }}" placeholder="https://example.com/logo.png" autocomplete="url">
                        @error('discord_embed.thumbnail_url')<p class="field-err">{{ $message }}</p>@enderror
                    </div>

                    <div class="field" style="margin-bottom: 0;">
                        <label class="label" for="discord-embed-footer">Footer <span class="hint">optional</span></label>
                        <input class="input {{ $errors->has('discord_embed.footer') ? 'is-invalid' : '' }}"
                               id="discord-embed-footer" name="discord_embed[footer]" type="text"
                               maxlength="2048" value="{{ old('discord_embed.footer', $discordEmbed['footer']) }}"
                               placeholder="e.g. Posted with PostPilot">
                        @error('discord_embed.footer')<p class="field-err">{{ $message }}</p>@enderror
                    </div>

                    <div class="discord-preview-wrap">
                        <span class="cat-label">Discord preview</span>
                        <div class="discord-preview" id="discord-embed-preview" style="--embed-accent: {{ $discordEmbed['color'] }};">
                            <div class="discord-preview-title" id="discord-preview-title" @if (!$discordEmbed['title']) hidden @endif>{{ $discordEmbed['title'] }}</div>
                            <div class="discord-preview-description" id="discord-preview-description" @if (! $discordEmbed['description']) hidden @endif>{{ old('discord_embed.description', $discordEmbed['description']) }}</div>
                            <div class="discord-preview-fields" id="discord-preview-fields">
                                @foreach (['configuration' => 'Configuration', 'status' => 'Status', 'total_sent' => 'Total Sent', 'delay' => 'Delay', 'content' => 'Message Preview'] as $key => $label)
                                    @php($value = match ($key) {
                                        'content' => old('content', $post->content),
                                        'configuration' => $connections->whereIn('id', $selectedIds)->where('platform', 'discord')->pluck('name')->join(', ') ?: 'Select a Discord destination',
                                        'status' => 'Attempt 1 of 3',
                                        'total_sent' => (string) $previouslySent,
                                        'delay' => $mode === 'recurring'
                                            ? 'Base: '.((int) $intervalValue * match ($intervalUnit) { 'days' => 86400, 'hours' => 3600, default => 60 }).'s + random 0–'.(int) $randomOffset.'s'
                                            : 'One-time post · no repeat delay',
                                    })
                                    <div class="discord-preview-field {{ in_array($key, ['configuration', 'status', 'total_sent'], true) ? 'is-inline' : '' }}" data-preview-field="{{ $key }}" @if ((! $value && $key !== 'total_sent') || ($key === 'content' && ! $hasStructuredEmbed)) hidden @endif><strong>{{ $label }}</strong><span>{{ $value }}</span></div>
                                @endforeach
                            </div>
                            <img class="discord-preview-image" id="discord-preview-image" alt="Embed image preview" @if (!$discordEmbed['image_url']) hidden @else src="{{ $discordEmbed['image_url'] }}" @endif>
                            <img class="discord-preview-thumbnail" id="discord-preview-thumbnail" alt="Embed thumbnail preview" @if (!$discordEmbed['thumbnail_url']) hidden @else src="{{ $discordEmbed['thumbnail_url'] }}" @endif>
                            <div class="discord-preview-footer" id="discord-preview-footer" @if (!$discordEmbed['footer']) hidden @endif>{{ $discordEmbed['footer'] }}</div>
                        </div>
                    </div>
                </section>

                <section class="card">
                    <div class="card-head">
                        <h2>Publish targets</h2>
                        <a class="link small" href="{{ route('connections.index') }}">Manage connections</a>
                    </div>

                    @if ($connections->isEmpty())
                        <div class="empty" style="border: 0; box-shadow: none;">
                            <span class="empty-icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 17H7A5 5 0 0 1 7 7h2"/><path d="M15 7h2a5 5 0 1 1 0 10h-2"/><path d="M8 12h8"/></svg>
                            </span>
                            <h3>No connections yet</h3>
                            <p>Add a Discord webhook URL or an X access token first, then come back to schedule your post.</p>
                            <a class="btn btn-sm" href="{{ route('connections.index') }}">Add a connection</a>
                        </div>
                    @else
                        <div class="check-grid">
                            @foreach ($connections as $connection)
                                <label class="check-card">
                                    <input type="checkbox"
                                           name="connection_ids[]"
                                           value="{{ $connection->id }}"
                                           data-platform="{{ $connection->platform }}"
                                           data-name="{{ $connection->name }}"
                                           @checked(in_array($connection->id, $selectedIds, true))>
                                    <span class="check-box" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>
                                    </span>
                                    <span class="check-body">
                                        <strong>{{ $connection->name }}</strong>
                                        <span class="cat-label">{{ $connection->platformLabel() }} · {{ $connection->maskedSecret() }}</span>
                                        @if (! $connection->is_active)
                                            <span class="small" style="color: var(--mute);">Disabled — skipped during delivery</span>
                                        @endif
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error('connection_ids')<p class="field-err" style="margin-top: 0.6rem;">{{ $message }}</p>@enderror
                        @error('connection_ids.*')<p class="field-err" style="margin-top: 0.6rem;">{{ $message }}</p>@enderror
                        <p class="field-help" style="margin-top: 0.7rem;">One delivery is attempted per selected active connection. Disabled connections are skipped.</p>
                    @endif
                </section>
            </div>

            <div class="stack">
                <section class="card">
                    <div class="card-head">
                        <h2>Schedule</h2>
                        <span class="meta">Times in your timezone</span>
                    </div>

                    <div class="radio-row" role="radiogroup" aria-label="Schedule mode">
                        <label class="radio-card">
                            <input type="radio" name="schedule_mode" value="immediate" @checked($mode === 'immediate')>
                            <strong>Now</strong>
                            <small>Queue immediately once</small>
                        </label>
                        <label class="radio-card">
                            <input type="radio" name="schedule_mode" value="once" @checked($mode === 'once')>
                            <strong>Once</strong>
                            <small>Publish at one set time</small>
                        </label>
                        <label class="radio-card">
                            <input type="radio" name="schedule_mode" value="recurring" @checked($mode === 'recurring')>
                            <strong>Recurring</strong>
                            <small>Repeat on an interval</small>
                        </label>
                    </div>
                    @error('schedule_mode')<p class="field-err">{{ $message }}</p>@enderror

                    <div class="field" data-mode-field="once recurring" @if (! in_array($mode, ['once', 'recurring'], true)) hidden @endif>
                        <label class="label" for="scheduled_at">
                            <span id="scheduled-label">{{ $mode === 'recurring' ? 'First run' : 'Publish at' }}</span>
                            <span class="hint">your local time</span>
                        </label>
                        <input class="input {{ $errors->has('scheduled_at') || $errors->has('scheduled_at_utc') ? 'is-invalid' : '' }}"
                               id="scheduled_at"
                               name="scheduled_at"
                               type="datetime-local"
                               value="{{ old('scheduled_at') }}"
                               @if ($seedUtc) data-seed-utc="{{ $seedUtc }}" @endif
                               @if ($mode !== 'immediate') required @endif>
                        <input type="hidden" name="scheduled_at_utc" id="scheduled_at_utc" value="{{ old('scheduled_at_utc') }}">
                        <p class="field-help" id="scheduled-help">{{ $mode === 'recurring' ? 'The first run happens at this time; later runs follow the interval below.' : 'Stored in UTC and executed by the scheduler within the same minute.' }}</p>
                        @error('scheduled_at')<p class="field-err">{{ $message }}</p>@enderror
                        @error('scheduled_at_utc')<p class="field-err">{{ $message }}</p>@enderror
                    </div>

                    <div class="field" data-mode-field="recurring" @if ($mode !== 'recurring') hidden @endif>
                        <label class="label" for="interval_value">Repeat every</label>
                        <div class="row-2">
                            <input class="input {{ $errors->has('interval_value') ? 'is-invalid' : '' }}"
                                   id="interval_value"
                                   name="interval_value"
                                   type="number"
                                   min="1"
                                   max="10000"
                                   step="1"
                                   inputmode="numeric"
                                   value="{{ $intervalValue }}"
                                   @if ($mode === 'recurring') required @endif>
                            <select class="select {{ $errors->has('interval_unit') ? 'is-invalid' : '' }}" id="interval_unit" name="interval_unit">
                                <option value="minutes" @selected($intervalUnit === 'minutes')>Minutes</option>
                                <option value="hours" @selected($intervalUnit === 'hours')>Hours</option>
                                <option value="days" @selected($intervalUnit === 'days')>Days</option>
                            </select>
                        </div>
                        @error('interval_value')<p class="field-err">{{ $message }}</p>@enderror
                        @error('interval_unit')<p class="field-err">{{ $message }}</p>@enderror
                        <p class="field-help">Minimum interval is 1 minute. The scheduler runs every minute, so the effective interval is rounded up to the next minute tick.</p>
                    </div>

                    <div class="field" data-mode-field="recurring" @if ($mode !== 'recurring') hidden @endif>
                        <label class="label" for="random_offset_seconds">
                            Random offset
                            <span class="hint">optional · seconds</span>
                        </label>
                        <input class="input {{ $errors->has('random_offset_seconds') ? 'is-invalid' : '' }}"
                               id="random_offset_seconds"
                               name="random_offset_seconds"
                               type="number"
                               min="0"
                               max="86400"
                               step="1"
                               inputmode="numeric"
                               value="{{ $randomOffset }}">
                        @error('random_offset_seconds')<p class="field-err">{{ $message }}</p>@enderror
                        <p class="field-help">After each run, PostPilot waits the interval plus a random 0–N seconds. Must be smaller than the interval. Use 0 to keep runs strictly on schedule.</p>
                    </div>

                    <div class="field" data-mode-field="recurring" @if ($mode !== 'recurring') hidden @endif style="margin-bottom: 0;">
                        <label class="label" for="max_runs">
                            Max runs
                            <span class="hint">optional · blank = unlimited</span>
                        </label>
                        <input class="input {{ $errors->has('max_runs') ? 'is-invalid' : '' }}"
                               id="max_runs"
                               name="max_runs"
                               type="number"
                               min="1"
                               max="1000000"
                               step="1"
                               inputmode="numeric"
                               placeholder="Unlimited"
                               value="{{ $maxRuns }}">
                        @error('max_runs')<p class="field-err">{{ $message }}</p>@enderror
                        <p class="field-help">
                            The post is marked completed after this many scheduled runs.
                            @if ($post->exists && $post->runs_count > 0)
                                Already completed: <strong>{{ $post->runs_count }}</strong> run(s).
                            @endif
                        </p>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn" id="post-submit" @disabled($connections->isEmpty())>
                            {{ $post->exists ? 'Save changes' : 'Schedule post' }}
                        </button>
                        <a class="btn btn-ghost" href="{{ $post->exists ? route('posts.show', $post) : route('posts.index') }}">Cancel</a>
                    </div>
                    @if ($connections->isEmpty())
                        <p class="field-help">Add at least one connection to schedule a post.</p>
                    @endif
                </section>

                <section class="card card-flat">
                    <div class="card-head"><h2>How delivery works</h2></div>
                    <ol class="steps">
                        <li>
                            <div>
                                <strong>Scheduler claims due posts</strong>
                                <span><span class="mono">posts:dispatch</span> runs every minute and creates a delivery record per active connection.</span>
                            </div>
                        </li>
                        <li>
                            <div>
                                <strong>Queue worker delivers &amp; retries</strong>
                                <span>Failed attempts retry after 30s and 3 minutes; after the third failure the delivery is marked failed.</span>
                            </div>
                        </li>
                        <li>
                            <div>
                                <strong>Every attempt is logged</strong>
                                <span>Open the post or Deliveries page to inspect response codes, bodies, and error messages.</span>
                            </div>
                        </li>
                    </ol>
                </section>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
    <script>
    (function () {
        var form = document.getElementById('post-form');
        if (!form) return;

        var content = document.getElementById('content');
        var countEl = document.getElementById('char-count');
        var limitEl = document.getElementById('char-limit');
        var detailEl = document.getElementById('char-detail');
        var targetsEl = document.getElementById('char-targets');
        var boxes = Array.prototype.slice.call(form.querySelectorAll('input[name="connection_ids[]"]'));

        function updateCounter() {
            var checked = boxes.filter(function (b) { return b.checked; });
            var platforms = checked.map(function (b) { return b.dataset.platform; });
            var limit = 2000;
            var targetText = 'select targets to see the strictest limit';

            if (checked.length > 0) {
                if (platforms.indexOf('x') !== -1) {
                    limit = 280;
                    targetText = platforms.indexOf('discord') !== -1 ? 'Discord + X selected → X limit applies to the post' : 'X selected';
                } else {
                    targetText = 'Discord selected';
                }
            }

            var length = Array.from(content.value).length;
            countEl.textContent = String(length);
            limitEl.textContent = String(limit);
            targetsEl.textContent = targetText;
            detailEl.classList.toggle('over', length > limit);
            detailEl.setAttribute('aria-live', 'polite');
        }

        boxes.forEach(function (b) { b.addEventListener('change', updateCounter); });
        content.addEventListener('input', updateCounter);
        updateCounter();

        // The live card mirrors the title, description, color, image and
        // footer sent by DiscordEmbedConfig to the Discord webhook.
        var embedTitle = document.getElementById('discord-embed-title');
        var embedSummary = document.getElementById('discord-embed-description');
        var embedColor = document.getElementById('discord-embed-color');
        var embedImage = document.getElementById('discord-embed-image');
        var embedThumbnail = document.getElementById('discord-embed-thumbnail');
        var embedFooter = document.getElementById('discord-embed-footer');
        var embedPreset = document.getElementById('discord-embed-preset');
        var preview = document.getElementById('discord-embed-preview');
        var previewTitle = document.getElementById('discord-preview-title');
        var previewDescription = document.getElementById('discord-preview-description');
        var previewImage = document.getElementById('discord-preview-image');
        var previewFooter = document.getElementById('discord-preview-footer');

        function updateEmbedPreview() {
            if (!preview) return;
            var title = embedTitle.value.trim();
            var footer = embedFooter.value.trim();
            var image = embedImage.value.trim();
            // Delivery facts are generated at send time, so an embed with a
            // title, image, or footer is structured even without a summary.
            var hasStructured = true;
            preview.style.setProperty('--embed-accent', /^#[0-9a-f]{6}$/i.test(embedColor.value) ? embedColor.value : '#5865F2');
            previewTitle.textContent = title;
            previewTitle.hidden = !title;
            previewDescription.textContent = embedSummary.value.trim();
            previewDescription.hidden = !embedSummary.value.trim();
            previewFooter.textContent = footer;
            previewFooter.hidden = !footer;
            try {
                var parsed = new URL(image);
                var safe = parsed.protocol === 'https:';
                previewImage.hidden = !safe;
                if (safe && previewImage.src !== parsed.href) previewImage.src = parsed.href;
                if (!safe) previewImage.removeAttribute('src');
            } catch (e) {
                previewImage.hidden = true;
                previewImage.removeAttribute('src');
            }
            try {
                var thumbnailUrl = new URL(embedThumbnail.value.trim());
                var safeThumbnail = thumbnailUrl.protocol === 'https:';
                previewThumbnail.hidden = !safeThumbnail;
                if (safeThumbnail && previewThumbnail.src !== thumbnailUrl.href) previewThumbnail.src = thumbnailUrl.href;
                if (!safeThumbnail) previewThumbnail.removeAttribute('src');
            } catch (e) {
                previewThumbnail.hidden = true;
                previewThumbnail.removeAttribute('src');
            }
            var selectedDiscordNames = boxes.filter(function (box) {
                return box.checked && box.dataset.platform === 'discord';
            }).map(function (box) { return box.dataset.name; });
            var mode = currentMode();
            var delayText = 'One-time post · no repeat delay';
            if (mode === 'recurring') {
                var intervalValue = parseInt(document.getElementById('interval_value').value || '1', 10);
                var intervalUnit = document.getElementById('interval_unit').value;
                var multiplier = intervalUnit === 'days' ? 86400 : (intervalUnit === 'hours' ? 3600 : 60);
                var baseSeconds = intervalValue * multiplier;
                var randomSeconds = parseInt(document.getElementById('random_offset_seconds').value || '0', 10);
                delayText = 'Base: ' + baseSeconds + 's\n+ Random: 0–' + randomSeconds + 's\n= Total: ' + baseSeconds + '–' + (baseSeconds + randomSeconds) + 's';
            }
            document.querySelectorAll('[data-preview-field]').forEach(function (field) {
                var key = field.dataset.previewField;
                var input = key === 'content' ? content : document.getElementById('discord-embed-' + key);
                var value = key === 'content' ? content.value.trim()
                    : key === 'configuration' ? (selectedDiscordNames.join(', ') || 'Select a Discord destination')
                        : key === 'status' ? 'Attempt 1 of 3'
                            : key === 'total_sent' ? '{{ $previouslySent }}'
                                : key === 'delay' ? delayText
                                    : (input ? input.value.trim() : '');
                field.querySelector('span').textContent = value;
                field.hidden = (!value && key !== 'total_sent') || (key === 'content' && !hasStructured);
            });
        }

        var previewThumbnail = document.getElementById('discord-preview-thumbnail');
        [embedTitle, embedSummary, embedColor, embedImage, embedThumbnail, embedFooter].forEach(function (input) {
            input.addEventListener('input', updateEmbedPreview);
            input.addEventListener('change', updateEmbedPreview);
        });
        content.addEventListener('input', updateEmbedPreview);
        boxes.forEach(function (box) { box.addEventListener('change', updateEmbedPreview); });
        ['interval_value', 'interval_unit', 'random_offset_seconds'].forEach(function (id) {
            var input = document.getElementById(id);
            if (input) {
                input.addEventListener('input', updateEmbedPreview);
                input.addEventListener('change', updateEmbedPreview);
            }
        });
        document.querySelectorAll('[id^="discord-embed-"]').forEach(function (input) {
            input.addEventListener('input', updateEmbedPreview);
            input.addEventListener('change', updateEmbedPreview);
        });
        embedPreset.addEventListener('change', function () {
            if (!embedPreset.value) return;
            embedColor.value = embedPreset.value;
            updateEmbedPreview();
        });
        embedColor.addEventListener('input', function () { embedPreset.value = ''; });
        updateEmbedPreview();

        // ---- datetime-local (local timezone) → hidden UTC ISO field ----
        var localInput = document.getElementById('scheduled_at');
        var utcInput = document.getElementById('scheduled_at_utc');
        var seed = localInput ? localInput.dataset.seedUtc : null;

        function pad(n) { return String(n).padStart(2, '0'); }

        function toLocalInputValue(date) {
            return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate())
                + 'T' + pad(date.getHours()) + ':' + pad(date.getMinutes());
        }

        function syncUtc() {
            if (!localInput || !utcInput) return;
            if (!localInput.value) {
                utcInput.value = '';
                return;
            }
            var d = new Date(localInput.value);
            if (isNaN(d.getTime())) {
                utcInput.value = '';
                return;
            }
            utcInput.value = d.toISOString();
        }

        if (localInput && seed) {
            var seeded = new Date(seed);
            if (!isNaN(seeded.getTime())) {
                localInput.value = toLocalInputValue(seeded);
                syncUtc();
            }
        } else if (localInput && localInput.value) {
            syncUtc();
        }

        if (localInput) {
            localInput.addEventListener('input', syncUtc);
            localInput.addEventListener('change', syncUtc);
        }

        // ---- schedule mode visibility ----
        var modeRadios = Array.prototype.slice.call(form.querySelectorAll('input[name="schedule_mode"]'));
        var modeFields = Array.prototype.slice.call(form.querySelectorAll('[data-mode-field]'));
        var scheduledLabel = document.getElementById('scheduled-label');
        var scheduledHelp = document.getElementById('scheduled-help');

        function currentMode() {
            var checked = modeRadios.filter(function (r) { return r.checked; })[0];
            return checked ? checked.value : 'once';
        }

        function applyMode() {
            var mode = currentMode();
            modeFields.forEach(function (field) {
                var visible = field.dataset.modeField.split(' ').indexOf(mode) !== -1;
                field.hidden = !visible;
            });
            if (localInput) {
                localInput.required = mode !== 'immediate';
            }
            if (scheduledLabel) {
                scheduledLabel.textContent = mode === 'recurring' ? 'First run' : 'Publish at';
            }
        if (scheduledHelp) {
            scheduledHelp.textContent = mode === 'recurring'
                ? 'The first run happens at this time; later runs follow the interval below.'
                : 'Stored in UTC and executed by the scheduler within the same minute.';
        }
        updateEmbedPreview();
    }

        modeRadios.forEach(function (r) { r.addEventListener('change', applyMode); });
        applyMode();
    })();
    </script>
@endpush
