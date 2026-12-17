@extends('layouts.auth')

@section('title', 'Welcome back')
@section('kicker', 'Sign in')
@section('subtitle', 'Sign in to manage your scheduled Discord and X posts.')

@section('form')
    <form class="card auth-card" method="POST" action="{{ route('login') }}" novalidate>
        @csrf

        <div class="field">
            <label class="label" for="email">Email</label>
            <input class="input" id="email" name="email" type="email" value="{{ old('email') }}" placeholder="you@example.com" autocomplete="email" required autofocus @if ($errors->has('email')) aria-invalid="true" @endif>
            @error('email')<p class="field-err">{{ $message }}</p>@enderror
        </div>

        <div class="field">
            <label class="label" for="password">Password</label>
            <input class="input" id="password" name="password" type="password" placeholder="Your password" autocomplete="current-password" required>
            @error('password')<p class="field-err">{{ $message }}</p>@enderror
        </div>

        <div class="field">
            <label class="check" for="remember">
                <input type="checkbox" id="remember" name="remember" value="1" @checked(old('remember'))>
                <span>Keep me signed in on this device</span>
            </label>
        </div>

        <button type="submit" class="btn btn-block">Sign in</button>

        <p class="auth-switch">New to PostPilot? <a class="link" href="{{ route('register') }}">Create an account</a></p>
    </form>
@endsection
