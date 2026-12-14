(function () {
    const chart = document.querySelector('.rf-status-chart, .rf-status-bars');
    if (!chart) {
        return;
    }

    const points = chart.querySelectorAll('.rf-status-point');
    let pinned = null;
    let hovered = null;
    let focused = null;

    function update() {
        const active = hovered ?? focused ?? pinned;
        points.forEach((point) => point.setAttribute('aria-expanded', String(point === active)));
    }

    function clear() {
        pinned = hovered = focused = null;
        update();
    }

    points.forEach((point) => {
        point.addEventListener('pointerenter', (event) => {
            if (event.pointerType !== 'touch') {
                hovered = point;
                update();
            }
        });
        point.addEventListener('pointerleave', () => {
            hovered = null;
            update();
        });
        point.addEventListener('focus', () => {
            if (point.matches(':focus-visible')) {
                focused = point;
                update();
            }
        });
        point.addEventListener('blur', () => {
            focused = null;
            update();
        });
        const togglePoint = () => {
            pinned = pinned === point ? null : point;
            hovered = focused = null;
            update();
        };
        point.addEventListener('click', togglePoint);
        point.addEventListener('keydown', (event) => {
            if (point.tagName !== 'BUTTON' && (event.key === 'Enter' || event.key === ' ')) {
                event.preventDefault();
                togglePoint();
            }
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            clear();
        }
    });
    document.addEventListener('pointerdown', (event) => {
        if (!chart.contains(event.target)) {
            clear();
        }
    });
})();

(function () {
    if (!window.IntersectionObserver || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }
    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            const gauge = entry.target.matches('.rf-utilisation-gauge');
            if (entry.intersectionRatio >= 0.2) {
                if (gauge) {
                    if (!entry.target.classList.contains('rf-chart-enter')) {
                        entry.target.dispatchEvent(new Event('rf-gauge-animate'));
                    }
                } else {
                    entry.target.classList.add('rf-chart-enter');
                    observer.unobserve(entry.target);
                }
            } else if (!entry.isIntersecting && gauge) {
                entry.target.classList.remove('rf-chart-enter');
            }
        });
    }, {threshold: [0, 0.2]});
    document.querySelectorAll('.rf-status-chart, .rf-status-bars, .rf-utilisation-gauge, .rf-distribution-grid').forEach((chart) => observer.observe(chart));
})();

document.querySelectorAll('.rf-utilisation-interaction').forEach((gauge) => {
    const button = gauge.querySelector('.rf-utilisation-gauge-button');
    const figure = gauge.closest('.rf-utilisation-gauge');
    const tile = gauge.closest('article');
    const percentage = button.querySelector('text');
    const finalText = percentage.textContent.trim();
    const finalValue = Number.parseFloat(finalText);
    const decimals = finalText.match(/\.(\d+)%$/)?.[1].length ?? 0;
    const filledSegments = button.querySelectorAll('.is-filled, .is-partial').length;
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const tooltipOnHover = gauge.dataset.tooltipOnHover !== 'false';
    let animating = false;
    let pinned = false;
    const showDetails = (visible) => button.setAttribute('aria-expanded', String(visible));

    function animateGauge() {
        if (motion.matches || animating || !filledSegments) {
            return;
        }
        animating = true;
        figure.classList.remove('rf-chart-enter');
        percentage.textContent = (0).toFixed(decimals) + '%';
        requestAnimationFrame(() => {
            const duration = 560 + 55 * (filledSegments - 1);
            void figure.offsetWidth;
            figure.classList.add('rf-chart-enter');
            const started = performance.now();
            function countUp(now) {
                const progress = Math.min(1, Math.max(0, (now - started) / duration));
                percentage.textContent = progress === 1 ? finalText : (finalValue * progress).toFixed(decimals) + '%';
                if (progress < 1 && !motion.matches) {
                    requestAnimationFrame(countUp);
                } else {
                    percentage.textContent = finalText;
                    animating = false;
                }
            }
            requestAnimationFrame(countUp);
        });
    }

    figure.addEventListener('rf-gauge-animate', animateGauge);
    tile.addEventListener('pointerenter', (event) => {
        if (event.pointerType !== 'touch') {
            animateGauge();
        }
    });
    gauge.addEventListener('pointerenter', (event) => {
        if (tooltipOnHover && event.pointerType !== 'touch') {
            showDetails(true);
        }
    });
    gauge.addEventListener('pointerleave', () => showDetails(pinned || button.matches(':focus-visible')));
    button.addEventListener('focus', () => {
        if (button.matches(':focus-visible')) {
            showDetails(true);
            animateGauge();
        }
    });
    button.addEventListener('blur', () => showDetails(pinned || (tooltipOnHover && gauge.matches(':hover'))));
    button.addEventListener('click', () => {
        pinned = !pinned;
        showDetails(pinned);
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            pinned = false;
            showDetails(false);
        }
    });
    document.addEventListener('pointerdown', (event) => {
        if (!gauge.contains(event.target)) {
            pinned = false;
            showDetails(false);
        }
    });
});

(function () {
    const chart = document.getElementById('reference-eol-timeline');
    const dialog = document.getElementById('rf-timeline-dialog');
    if (!chart || !dialog) {
        return;
    }

    [chart, document.getElementById('reference-warranty')].filter(Boolean).forEach((panel) => {
        const periods = panel.querySelectorAll('.rf-timeline-period');
        periods.forEach((period) => {
            period.addEventListener('click', () => {
                const select = period.getAttribute('aria-pressed') !== 'true';
                periods.forEach((button) => button.setAttribute('aria-pressed', String(select && button === period)));
            });
        });
    });

    const expand = chart.querySelector('.rf-timeline-expand');
    const expandLabel = expand.getAttribute('aria-label');
    const icon = expand.querySelector('i');
    const chartLinks = chart.querySelectorAll('nav a');
    if (typeof dialog.showModal !== 'function') {
        return;
    }

    function openChart() {
        dialog.append(chart);
        expand.setAttribute('aria-label', expand.dataset.closeLabel);
        icon.className = 'fa-solid fa-xmark';
        chartLinks.forEach((link) => {
            const url = new URL(link.href);
            url.searchParams.set('expand_chart', '1');
            link.href = url.href;
        });
        dialog.showModal();
        expand.focus();
    }

    expand.hidden = false;
    expand.addEventListener('click', () => {
        if (dialog.open) {
            dialog.close();
        } else {
            openChart();
        }
    });
    dialog.addEventListener('close', () => {
        dialog.before(chart);
        expand.setAttribute('aria-label', expandLabel);
        icon.className = 'fa-solid fa-up-right-and-down-left-from-center';
        chartLinks.forEach((link) => {
            const url = new URL(link.href);
            url.searchParams.delete('expand_chart');
            link.href = url.href;
        });
        const url = new URL(window.location.href);
        if (url.searchParams.has('expand_chart')) {
            url.searchParams.delete('expand_chart');
            history.replaceState(history.state, '', url);
        }
        expand.focus();
    });
    if (new URLSearchParams(window.location.search).get('expand_chart') === '1') {
        openChart();
    }
})();

(function () {
    const distribution = document.querySelector('[data-distribution]');
    if (!distribution) {
        return;
    }

    const statuses = distribution.querySelectorAll('[data-distribution-status]');
    const segments = distribution.querySelectorAll('[data-distribution-segment]');
    const defaultStatus = '1';
    const swatch = distribution.querySelector('[data-distribution-swatch]');
    const currentLabel = distribution.querySelector('[data-distribution-current]');
    let pinnedStatus = defaultStatus;
    let hoveredStatus = null;
    let focusedStatus = null;

    function updateHighlight() {
        const active = hoveredStatus ?? focusedStatus ?? pinnedStatus;
        statuses.forEach((button) => {
            const status = button.dataset.distributionStatus;
            button.setAttribute('aria-pressed', String(status === pinnedStatus));
            if (status === active && currentLabel) {
                swatch.className = button.querySelector('i').className;
                currentLabel.textContent = button.textContent.trim();
            }
        });
        segments.forEach((segment) => segment.classList.toggle('is-active', segment.dataset.distributionSegment === active));
    }

    statuses.forEach((button) => {
        const status = button.dataset.distributionStatus;
        button.addEventListener('pointerenter', (event) => {
            if (event.pointerType !== 'touch') {
                hoveredStatus = status;
                updateHighlight();
            }
        });
        button.addEventListener('pointerleave', () => {
            hoveredStatus = null;
            updateHighlight();
        });
        button.addEventListener('focus', () => {
            if (button.matches(':focus-visible')) {
                focusedStatus = status;
                updateHighlight();
            }
        });
        button.addEventListener('blur', () => {
            focusedStatus = null;
            updateHighlight();
        });
        button.addEventListener('click', () => {
            pinnedStatus = pinnedStatus === status ? defaultStatus : status;
            hoveredStatus = focusedStatus = null;
            updateHighlight();
        });
    });

    let openDetail = null;
    let pinnedDetail = null;

    function showDetail(detail) {
        if (openDetail) {
            openDetail.tooltip.hidden = true;
            openDetail.button.setAttribute('aria-expanded', 'false');
        }
        openDetail = detail;
        if (detail) {
            detail.tooltip.hidden = false;
            detail.button.setAttribute('aria-expanded', 'true');
        }
    }

    distribution.querySelectorAll('.rf-distribution-row').forEach((row) => {
        const button = row.querySelector('.rf-distribution-bar');
        const detail = {button, tooltip: row.querySelector('.rf-distribution-tooltip')};
        row.addEventListener('pointerenter', (event) => {
            if (event.pointerType !== 'touch') {
                showDetail(detail);
            }
        });
        row.addEventListener('pointerleave', () => {
            if (openDetail === detail && !button.matches(':focus-visible')) {
                showDetail(pinnedDetail);
            }
        });
        button.addEventListener('focus', () => {
            if (button.matches(':focus-visible')) {
                showDetail(detail);
            }
        });
        button.addEventListener('blur', () => {
            if (openDetail === detail && !row.matches(':hover')) {
                showDetail(pinnedDetail);
            }
        });
        button.addEventListener('click', () => {
            pinnedDetail = pinnedDetail === detail ? null : detail;
            showDetail(pinnedDetail);
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && openDetail) {
            pinnedDetail = null;
            showDetail(null);
        }
    });
    document.addEventListener('pointerdown', (event) => {
        if (openDetail && !event.target.closest('.rf-distribution-row')) {
            pinnedDetail = null;
            showDetail(null);
        }
    });
})();
