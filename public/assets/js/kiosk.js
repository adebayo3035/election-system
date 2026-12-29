/* ============================================================
   kiosk.js — shared kiosk helpers
   - Stores voting token between pages (sessionStorage)
   - Base path detection (same approach as api.js)
   - Small helper to show banners
   ============================================================ */

const Kiosk = (() => {
    // Determine API base path from current location
    // Pages live at <BASE>/vote/*.html  (or <BASE>/results/index.html)
    const path = window.location.pathname;
    let idx = path.lastIndexOf('/vote/');
    if (idx < 0) idx = path.lastIndexOf('/results/');
    if (idx < 0) idx = path.lastIndexOf('/admin/');
    const BASE = idx >= 0 ? path.slice(0, idx) : '';

    const TOKEN_KEY = 'kingrem_vote_token';
    const BALLOT_KEY = 'kingrem_vote_ballot'; // holds validated token + candidates

    function saveToken(code) {
        sessionStorage.setItem(TOKEN_KEY, code);
    }
    function getToken() {
        return sessionStorage.getItem(TOKEN_KEY) || '';
    }
    function clearToken() {
        sessionStorage.removeItem(TOKEN_KEY);
    }
    function saveBallot(data) {
        sessionStorage.setItem(BALLOT_KEY, JSON.stringify(data));
    }
    function getBallot() {
        try { return JSON.parse(sessionStorage.getItem(BALLOT_KEY) || 'null'); }
        catch { return null; }
    }
    function clearBallot() {
        sessionStorage.removeItem(BALLOT_KEY);
    }
    function clearAll() {
        clearToken();
        clearBallot();
    }

    // Fetch wrapper (no CSRF — voter endpoints don't use sessions)
    async function postJson(endpoint, body) {
        let res;
        try {
            res = await fetch(BASE + endpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify(body),
            });
        } catch (err) {
            console.error('[kiosk] network error', err);
            return { ok: false, error: 'network_error', message: 'Network error. Please ask the admin for help.' };
        }
        let data = null;
        try { data = await res.json(); } catch {}
        if (!data || typeof data !== 'object') {
            data = { ok: false, error: 'bad_response', message: 'Unexpected response from server.' };
        }
        data.status = res.status;
        return data;
    }

    async function getJson(endpoint) {
        let res;
        try {
            res = await fetch(BASE + endpoint, { credentials: 'same-origin' });
        } catch (err) {
            console.error('[kiosk] network error', err);
            return { ok: false, error: 'network_error', message: 'Network error.' };
        }
        let data = null;
        try { data = await res.json(); } catch {}
        if (!data || typeof data !== 'object') {
            data = { ok: false, error: 'bad_response', message: 'Unexpected response.' };
        }
        data.status = res.status;
        return data;
    }

    function photoUrl(photoPath) {
        if (!photoPath) return '';
        const path = String(photoPath);
        if (/^(https?:)?\/\//i.test(path)) return path;

        const relativePath = path.replace(/^\/+/, '');
        const basePath = BASE.replace(/^\/+|\/+$/g, '');
        if (path.startsWith('/') || (basePath && relativePath.startsWith(basePath + '/'))) {
            return '/' + relativePath;
        }
        return BASE.replace(/\/+$/, '') + '/' + relativePath;
    }

    function escapeHtml(s) {
        if (s === null || s === undefined) return '';
        return String(s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function showBanner(el, type, message) {
        if (!el) return;
        el.className = `kiosk-banner kiosk-banner-${type === 'error' ? 'error' : 'info'}`;
        el.textContent = message;
        el.classList.remove('hidden');
    }
    function hideBanner(el) {
        if (!el) return;
        el.classList.add('hidden');
        el.textContent = '';
    }

    return {
        BASE,
        saveToken, getToken, clearToken,
        saveBallot, getBallot, clearBallot, clearAll,
        postJson, getJson,
        photoUrl, escapeHtml, showBanner, hideBanner,
    };
})();

window.Kiosk = Kiosk;