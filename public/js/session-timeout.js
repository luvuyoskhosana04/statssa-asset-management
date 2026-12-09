(() => {
    const dialog = document.getElementById('session-timeout');
    if (!dialog || !dialog.showModal) {
        return;
    }

    const button = dialog.querySelector('.session-timeout-continue');
    const buttonLabel = button.textContent;
    const timer = document.getElementById('session-timeout-timer');
    const error = document.getElementById('session-timeout-error');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const idleMs = Number(dialog.dataset.idleSeconds) * 1000;
    const warningMs = Math.min(30_000, idleMs / 2);
    const renewalIntervalMs = Math.min(15_000, idleMs / 4);
    let deadline = Date.now() + idleMs + 1000 * (
        Number(dialog.dataset.lastActivity) - Number(dialog.dataset.serverTime)
    );
    let lastRenewal = Date.now();
    let scheduledRenewal;
    let requestPending = false;
    let retryAfter = 0;
    let previousFocus;

    async function checkSession(renew, explicit = false) {
        if (requestPending) {
            return;
        }

        requestPending = true;
        if (explicit) {
            button.disabled = true;
            button.textContent = dialog.dataset.continuing;
            error.hidden = true;
        }

        try {
            const response = await fetch(dialog.dataset.activityUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ renew }),
                signal: AbortSignal.timeout(8000),
            });

            if ([401, 419].includes(response.status)) {
                window.location.replace(dialog.dataset.loginUrl);
                return;
            }
            if (!response.ok) {
                throw new Error('Session request failed');
            }

            const { secondsRemaining } = await response.json();
            const now = Date.now();
            deadline = now + secondsRemaining * 1000;
            if (renew) {
                lastRenewal = now;
            }
            error.hidden = true;
            if (dialog.open && deadline - now > warningMs) {
                dialog.close();
                previousFocus?.focus({ preventScroll: true });
            }
        } catch {
            if (dialog.open) {
                error.hidden = false;
            }
        } finally {
            retryAfter = Date.now() + 5000;
            requestPending = false;
            if (explicit) {
                button.disabled = false;
                button.textContent = buttonLabel;
            }
        }
    }

    function tick() {
        const remaining = deadline - Date.now();
        if (remaining > warningMs) {
            return;
        }

        if (!dialog.open) {
            previousFocus = document.activeElement;
            dialog.showModal();
        }

        const seconds = Math.max(0, Math.ceil(remaining / 1000));
        timer.textContent = '0:' + String(seconds).padStart(2, '0');

        if (remaining <= 0 && Date.now() >= retryAfter) {
            void checkSession(false);
        }
    }

    function recordActivity(event) {
        if (!event.isTrusted || dialog.open || scheduledRenewal || Date.now() >= deadline - warningMs) {
            return;
        }

        scheduledRenewal = setTimeout(() => {
            scheduledRenewal = undefined;
            if (!dialog.open && Date.now() < deadline - warningMs) {
                void checkSession(true);
            }
        }, Math.max(0, renewalIntervalMs - (Date.now() - lastRenewal)));
    }

    dialog.addEventListener('cancel', event => event.preventDefault());
    button.addEventListener('click', () => void checkSession(true, true));
    for (const event of ['pointerdown', 'keydown', 'input', 'wheel', 'touchstart']) {
        document.addEventListener(event, recordActivity, { passive: true });
    }
    document.addEventListener('visibilitychange', tick);
    window.addEventListener('pageshow', tick);
    setInterval(tick, 250);
    tick();
})();
