import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

// Installable app + fast repeat loads. Production only: a service worker in dev
// would cache Vite's dev modules and hide hot reload.
if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {
            // Registration is a progressive enhancement; the till works without it.
        });
    });
}
