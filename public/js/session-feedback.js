(function () {
    'use strict';
    const copy = document.currentScript.dataset;
    let registered = false;
    function showExpiredSession() {
        if (document.getElementById('ui-session-expired')) return;
        const notice = document.createElement('div');
        notice.id = 'ui-session-expired';
        notice.className = 'alert alert-warning';
        notice.setAttribute('role', 'alert');
        const title = document.createElement('strong');
        title.textContent = copy.message;
        const help = document.createElement('p');
        help.textContent = copy.help;
        const refresh = document.createElement('button');
        refresh.type = 'button';
        refresh.className = 'btn btn-default';
        refresh.textContent = copy.refresh;
        refresh.addEventListener('click', () => window.location.reload());
        notice.append(title, help, refresh);
        (document.getElementById('main') || document.body).prepend(notice);
    }
    function register() {
        if (registered || !window.Livewire?.interceptRequest) return;
        registered = true;
        window.Livewire.interceptRequest(({ onError }) => {
            onError(({ response, preventDefault }) => {
                if (response.status !== 419) return;
                preventDefault();
                showExpiredSession();
            });
        });
    }
    document.addEventListener('livewire:init', register);
    window.addEventListener('ui:session-expired', showExpiredSession);
    register();
})();
