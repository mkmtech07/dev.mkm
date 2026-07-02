let previousUrl = document.referrer || null;

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

const isTrackablePath = (path) => {
    const value = `/${String(path || '').replace(/^\/+/, '')}`.toLowerCase();

    if (/^\/(admin|dashboard|login|register|logout|forgot-password|reset-password|verify-email|password|profile)(\/|$)/.test(value)) {
        return false;
    }

    if (/^\/(api|assets|build|storage|vendor)(\/|$)/.test(value)) {
        return false;
    }

    return ! /\.(css|js|map|png|jpe?g|gif|webp|svg|ico|woff2?|ttf|eot|pdf|zip)$/i.test(value);
};

export const trackPageView = (route) => {
    if (window.__MAINTENANCE_ACTIVE__) return;

    const path = route?.fullPath || window.location.pathname;
    if (! isTrackablePath(path)) return;

    const payload = {
        url: window.location.origin + path,
        path,
        page_title: document.title || null,
        referrer: previousUrl,
    };

    previousUrl = window.location.href;

    window.setTimeout(() => {
        fetch('/api/analytics/track', {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify(payload),
        }).catch(() => {
            // Analytics must never interrupt browsing.
        });
    }, 0);
};
