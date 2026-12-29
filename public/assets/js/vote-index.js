/* ============================================================
   vote-index.js — token entry page
   ============================================================ */

(async function () {
    const form = document.getElementById('token-form');
    const input = document.getElementById('token-input');
    const btn = document.getElementById('continue-btn');
    const banner = document.getElementById('banner');
    const titleEl = document.getElementById('kiosk-title');
    const subEl = document.getElementById('kiosk-subtitle');
    const logoEl = document.getElementById('brand-logo');

    // On load: load branding from public settings? We don't have a public settings endpoint.
    // Instead, try /api/auth/me.php just to see if election info is exposed — but /election.php requires admin.
    // We'll rely on the token-validation response to include branding; for pre-validation
    // we show neutral text. The kiosk title will be replaced after validation on the ballot page.

    // Clear any stale session data from a previous voter
    Kiosk.clearAll();

    // Focus input on load (helps kiosk)
    setTimeout(() => input.focus(), 100);

    // Normalize token input as user types — auto-insert dashes after 3 and 7 chars
    input.addEventListener('input', () => {
        let v = input.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
        // Keep prefix 3 chars + 4 + 4 format
        if (v.length > 3) v = v.slice(0, 3) + '-' + v.slice(3);
        if (v.length > 8) v = v.slice(0, 8) + '-' + v.slice(8);
        if (v.length > 13) v = v.slice(0, 13);
        input.value = v;
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        Kiosk.hideBanner(banner);

        const token = input.value.trim().toUpperCase();
        if (!token) {
            Kiosk.showBanner(banner, 'error', 'Please enter your voting token.');
            input.focus();
            return;
        }

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner"></span> Checking…';

        const res = await Kiosk.postJson('/api/vote/validate.php', { token });

        btn.disabled = false;
        btn.textContent = 'Continue';

        if (!res.ok) {
            const messages = {
                missing_token: 'Please enter your voting token.',
                invalid_token: 'This token is not valid. Please check and try again.',
                token_used: 'This token has already been used.',
                token_revoked: 'This token has been revoked. Ask a coordinator for a new one.',
                token_expired: 'This token has expired.',
                election_not_active: 'Voting is not open right now.',
                rate_limited: 'Too many invalid attempts. Please wait a few minutes.',
                network_error: 'Network error. Please ask an admin for help.',
            };
            Kiosk.showBanner(banner, 'error', messages[res.error] || res.message || 'This token could not be used.');
            input.select();
            return;
        }

        // Success — store token + validated payload, go to ballot
        Kiosk.saveToken(res.token.code);
        Kiosk.saveBallot({
            token: res.token.code,
            election: res.election,
            position: res.position,
            candidates: res.candidates,
        });

        window.location.href = 'ballot.html';
    });

    // Focus input when page is re-shown (back button)
    window.addEventListener('pageshow', () => {
        setTimeout(() => input.focus(), 50);
    });
})();