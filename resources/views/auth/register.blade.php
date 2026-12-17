@extends('layouts.auth')

@section('title', 'Create account')
@section('kicker', 'Get started')
@section('subtitle', 'Start scheduling posts for Discord and X. No credit card required.')

@section('form')
    <form class="card auth-card" method="POST" action="{{ route('register') }}" novalidate id="register-form">
        @csrf

        <div class="field">
            <label class="label" for="name">Username</label>
            <input class="input" id="name" name="name" type="text" value="{{ old('name') }}" placeholder="yourname" autocomplete="username" maxlength="255" required @if ($errors->has('name')) aria-invalid="true" @endif>
            @error('name')<p class="field-err">{{ $message }}</p>@enderror
        </div>

        <div class="field">
            <label class="label" for="email">Email</label>
            <input class="input" id="email" name="email" type="email" value="{{ old('email') }}" placeholder="you@example.com" autocomplete="email" maxlength="255" required @if ($errors->has('email')) aria-invalid="true" @endif>
            @error('email')<p class="field-err">{{ $message }}</p>@enderror
        </div>

        <div class="field">
            <label class="label" for="password">Password <span class="hint">min. 6 characters</span></label>
            <input class="input" id="password" name="password" type="password" placeholder="••••••••" autocomplete="new-password" minlength="6" required @if ($errors->has('password')) aria-invalid="true" @endif>
            @error('password')<p class="field-err">{{ $message }}</p>@enderror
        </div>

        <div class="field">
            <label class="label" for="password_confirmation">Confirm password</label>
            <input class="input" id="password_confirmation" name="password_confirmation" type="password" placeholder="Repeat your password" autocomplete="new-password" minlength="6" required>
        </div>

        <div class="field">
            <label class="check" for="terms">
                <input type="checkbox" id="terms" name="terms" value="1" @checked(old('terms')) required>
                <span>I agree to the Terms of Service and Refund Policy.</span>
            </label>
            @error('terms')<p class="field-err">{{ $message }}</p>@enderror
        </div>

        <button type="submit" class="btn btn-block" id="register-submit" @disabled(! old('terms'))>Create account</button>

        <p class="auth-switch">Already have an account? <a class="link" href="{{ route('login') }}">Sign in</a></p>
    </form>
@endsection

@push('scripts')
    <script>
    (function () {
        var terms = document.getElementById('terms');
        var submit = document.getElementById('register-submit');
        if (!terms || !submit) return;
        function sync() { submit.disabled = !terms.checked; }
        terms.addEventListener('change', sync);
        sync();
    })();
    </script>
@endpush
