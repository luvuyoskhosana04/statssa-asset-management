(function () {
    'use strict';
    const navigation = document.querySelector('.dashboard-jump-nav');
    if (!navigation) return;

    const tabs = Array.from(navigation.querySelectorAll('a'));
    const panel = document.getElementById('dashboard-tab-content');
    const sections = panel.querySelectorAll('[data-dashboard-view]');

    function select(index) {
        tabs.forEach((tab, position) => {
            const selected = position === index;
            tab.setAttribute('aria-selected', String(selected));
            tab.classList.toggle('is-current', selected);
            tab.tabIndex = selected ? 0 : -1;
        });
        const selectedTab = tabs[index];
        panel.setAttribute('aria-labelledby', selectedTab.id);
        sections.forEach(section => {
            section.hidden = index !== 0 && section.dataset.dashboardView !== selectedTab.hash.slice(1);
        });
    }

    function syncWithUrl() {
        const index = tabs.findIndex(tab => tab.hash === window.location.hash);
        select(index < 0 ? 0 : index);
    }

    function activate(index) {
        const hash = tabs[index].hash;
        if (window.location.hash !== hash) window.history.pushState(null, '', hash);
        select(index);
    }

    navigation.setAttribute('role', 'tablist');
    panel.setAttribute('role', 'tabpanel');
    panel.tabIndex = 0;

    tabs.forEach((tab, index) => {
        tab.id = tab.hash.slice(1) + '-tab';
        tab.setAttribute('role', 'tab');
        tab.setAttribute('aria-controls', panel.id);

        tab.addEventListener('click', event => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            activate(index);
        });

        tab.addEventListener('keydown', event => {
            const direction = getComputedStyle(navigation).direction === 'rtl' ? -1 : 1;
            let next;
            switch (event.key) {
                case 'ArrowRight': next = (index + direction + tabs.length) % tabs.length; break;
                case 'ArrowLeft': next = (index - direction + tabs.length) % tabs.length; break;
                case 'Home': next = 0; break;
                case 'End': next = tabs.length - 1; break;
                case ' ': next = index; break;
                default: return;
            }
            event.preventDefault();
            activate(next);
            tabs[next].focus();
        });
    });

    syncWithUrl();
    window.addEventListener('popstate', syncWithUrl);
    window.addEventListener('hashchange', syncWithUrl);
})();
