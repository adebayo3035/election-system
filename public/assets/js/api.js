/* ============================================================
   api.js — single fetch wrapper for all admin endpoints
   - Base path derived from current page location
   - Sends session cookies
   - Adds X-CSRF-Token on write requests
   - Handles JSON + FormData
   - Normalizes errors to { ok:false, error, message, status }
   ============================================================ */

const API = (() => {
    // Admin pages live at <BASE>/admin/*.html
    // API lives at    <BASE>/api/*.php
    // Compute BASE from current path
    const path = window.location.pathname;
    const idx = path.lastIndexOf('/admin/');
    const BASE = idx >= 0 ? path.slice(0, idx) : '';

    let csrf = '';

    function setCsrf(token) { csrf = token || ''; }
    function getCsrf() { return csrf; }

    function buildUrl(endpoint) {
        // endpoint starts with '/api/...'
        return BASE + endpoint;
    }

    function randomRequestId() {
        return 'req-' + Math.random().toString(36).slice(2, 10) + Date.now().toString(36);
    }

    async function request(method, endpoint, body, opts = {}) {
        const headers = { 'X-Request-Id': randomRequestId() };
        if (csrf && method !== 'GET') headers['X-CSRF-Token'] = csrf;

        let fetchBody;
        if (body instanceof FormData) {
            fetchBody = body;
        } else if (body !== undefined && body !== null) {
            headers['Content-Type'] = 'application/json';
            fetchBody = JSON.stringify(body);
        }

        let response;
        try {
            response = await fetch(buildUrl(endpoint), {
                method,
                headers,
                credentials: 'same-origin',
                body: fetchBody,
            });
        } catch (networkErr) {
            console.error('[api] network error', networkErr);
            return { ok: false, error: 'network_error', message: 'Network error. Check your connection.', status: 0 };
        }

        let data = null;
        const ct = response.headers.get('content-type') || '';
        if (ct.includes('application/json')) {
            try { data = await response.json(); } catch { data = null; }
        }

        if (!data || typeof data !== 'object') {
            data = { ok: false, error: 'bad_response', message: `Unexpected response (${response.status})` };
        }
        data.status = response.status;

        if (!response.ok && data.ok !== false) {
            data.ok = false;
        }

        // Surface errors to console (handy in dev)
        if (!data.ok) {
            console.warn(`[api] ${method} ${endpoint} → ${response.status}`, data.error, data.message);
        }
        return data;
    }

    return {
        BASE,
        setCsrf, getCsrf,
        get:  (e)    => request('GET',    e),
        post: (e, b) => request('POST',   e, b),
        put:  (e, b) => request('PUT',    e, b),
        del:  (e, b) => request('DELETE', e, b),
        // For pages that need to pass FormData with CSRF, still works
        postForm: (e, formData) => request('POST', e, formData),
    };
})();

window.API = API;