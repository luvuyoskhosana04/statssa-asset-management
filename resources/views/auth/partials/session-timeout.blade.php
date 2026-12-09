@if (config('session.idle_timeout') > 0)
    <link rel="stylesheet" href="{{ asset('css/session-timeout.css') }}?v=2">
    <dialog id="session-timeout" class="session-timeout" role="alertdialog"
        aria-labelledby="session-timeout-title" aria-describedby="session-timeout-description"
        data-activity-url="{{ route('session.activity') }}" data-login-url="{{ route('login', ['expired' => 1]) }}"
        data-idle-seconds="{{ config('session.idle_timeout') }}"
        data-last-activity="{{ session(\App\Http\Middleware\ExpireIdleSession::LAST_ACTIVITY, now()->timestamp) }}"
        data-server-time="{{ now()->timestamp }}"
        data-continuing="{{ trans('auth/session-timeout.continuing') }}">
        <h2 id="session-timeout-title">{{ trans('auth/session-timeout.warning_title') }}</h2>
        <p id="session-timeout-description">{{ trans('auth/session-timeout.warning_description') }}</p>
        <div class="session-timeout-countdown">
            <span>{{ trans('auth/session-timeout.remaining') }}</span>
            <span id="session-timeout-timer" role="timer" aria-live="off"></span>
        </div>
        <p id="session-timeout-error" class="session-timeout-error" role="alert" hidden>{{ trans('auth/session-timeout.retry') }}</p>
        <button type="button" class="btn btn-primary session-timeout-continue" autofocus>{{ trans('auth/session-timeout.continue') }}</button>
    </dialog>
    <script defer src="{{ asset('js/session-timeout.js') }}?v=2" nonce="{{ csrf_token() }}"></script>
@endif
