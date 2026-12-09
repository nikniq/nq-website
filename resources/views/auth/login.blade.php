@extends('layouts.app')
@section('title', __('Log in'))
@section('content')
<div class="auth-card">
    <h1>{{ __('Welcome back') }}</h1>
    <p class="sub">{{ __('Log in to see your favourites and scores.') }}</p>
    @include('auth._google')
    <button type="button" class="btn ghost passkey-btn" hidden data-passkey-login data-options="{{ route('passkeys.login.options') }}" data-url="{{ route('passkeys.login') }}">🔑 {{ __('Sign in with a passkey') }}</button>
    <div class="err" hidden data-passkey-error role="alert"></div>
    <form class="stack" method="post" action="{{ route('login') }}">@csrf
        <label>{{ __('Email') }} <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username webauthn"></label>
        @error('email')<div class="err">{{ $message }}</div>@enderror
        @if(request('resend'))
            <div class="row"><button class="btn sm ghost" type="submit" formaction="{{ route('register.resend') }}" formnovalidate>{{ __('Resend confirmation link') }}</button></div>
        @endif
        <label>{{ __('Password') }} <input type="password" name="password" required autocomplete="current-password"></label>
        <a href="{{ route('password.request') }}" style="font-size:.9rem;align-self:flex-start">{{ __('Forgot your password?') }}</a>
        <label class="inline"><input type="checkbox" name="remember" value="1"> {{ __('Remember me') }}</label>
        <div class="row"><button class="btn" type="submit">{{ __('Log in') }}</button> <span class="auth-switch">{!! __('New here? :link', ['link' => '<a href="'.e(route('register')).'">'.e(__('Create an account')).'</a>']) !!}</span></div>
    </form>
</div>
@push('head')<script src="/js/passkeys.js?v={{ @filemtime(public_path('js/passkeys.js')) }}" defer></script>@endpush
@endsection
