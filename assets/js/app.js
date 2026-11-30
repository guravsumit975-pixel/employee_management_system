// Confirmation dialogs for destructive forms
document.querySelectorAll('[data-confirm]').forEach(el =>
    el.addEventListener('submit', ev => { if (!confirm(el.dataset.confirm)) ev.preventDefault(); }));

// Auto-hide success messages
setTimeout(() => document.querySelectorAll('.alert-success').forEach(a => {
    if (window.bootstrap) bootstrap.Alert.getOrCreateInstance(a).close();
}), 4000);

// Dark mode toggle (remembered in this browser)
(function () {
    const btn = document.getElementById('themeToggle');
    const setIcon = () => { if (btn) btn.innerHTML = document.documentElement.dataset.bsTheme === 'dark'
        ? '<i class="bi bi-sun"></i>' : '<i class="bi bi-moon-stars"></i>'; };
    setIcon();
    if (btn) btn.addEventListener('click', () => {
        const next = document.documentElement.dataset.bsTheme === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.bsTheme = next;
        try { localStorage.setItem('ems-theme', next); } catch (e) {}
        setIcon();
        document.dispatchEvent(new CustomEvent('themechange', { detail: next }));
    });
})();

// Progressive Web App: install support + offline page
if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
    window.addEventListener('load', () => navigator.serviceWorker.register('sw.js').catch(() => {}));
}
