@extends('layouts/welcome')

@section('content')
    <div class="welcome-grid">
        <section class="welcome-copy" aria-labelledby="session-expired-heading">
            @include('auth.partials.session-expired-message')
            <a class="sign-in-button session-microsoft-sign-in" href="{{ route('saml.login') }}">
                {{ trans('auth/session-timeout.microsoft') }}
                <span class="button-arrow" aria-hidden="true">↗</span>
            </a>
        </section>
        <figure class="welcome-artwork">
            <img src="{{ asset('img/welcome-assets.png') }}?v=4" width="1254" height="1254" alt="{{ trans('auth/role-login.artwork_alt') }}" fetchpriority="high">
        </figure>
    </div>
@endsection
