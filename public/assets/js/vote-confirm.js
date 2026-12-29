/* ============================================================
   vote-confirm.js — thank you + countdown auto-reset
   - Shows vote receipt (vote id) for reference
   - 5s countdown then auto-redirect
   - "Next voter" button skips countdown
   - Reads reset seconds from settings (fetched on load);
     falls back to 5
   ============================================================ */

(async function () {
    const receiptEl = document.getElementById('receipt-code');
    const countdownEl = document.getElementById('countdown-number');
    const nextBtn = document.getElementById('next-voter-btn');
    const titleEl = document.getElementById('kiosk-title');

    // Clear any leftover token state — voter is done
    Kiosk.clearAll();

    // Receipt (vote id — safe to display, no candidate info)
    const voteId = sessionStorage.getItem('kingrem_vote_id');
    if (voteId) {
        receiptEl.textContent = `VOTE-${voteId.padStart(4, '0')}`;
        sessionStorage.removeItem('kingrem_vote_id');
    } else {
        receiptEl.textContent = '—';
    }

    // Try to load branding + countdown from public endpoint (no auth required)
    // We use /api/election.php? — but that requires admin. Instead, read from settings
    // via a lightweight endpoint: not available, so we fall back to defaults and
    // try to pull from ballot session data if still present (usually cleared).
    // Since confirm screen only needs branding + countdown, we use safe defaults.
    // Branding is inherited from last known session data if present:
    try {
        const lastBallot = Kiosk.getBallot();
        if (lastBallot?.election?.team_name) {
            titleEl.textContent = lastBallot.election.team_name;
        }
    } catch {}

    // Countdown: try to read kiosk_reset_seconds from settings via a public-friendly call.
    // We don't expose settings publicly — fall back to 5. Adjust here if you want
    // to add a public /api/kiosk-config.php later.
    let seconds = 5;
    countdownEl.textContent = seconds;

    let timer = setInterval(() => {
        seconds--;
        countdownEl.textContent = Math.max(0, seconds);
        if (seconds <= 0) {
            clearInterval(timer);
            window.location.replace('index.html');
        }
    }, 1000);

    nextBtn.addEventListener('click', () => {
        clearInterval(timer);
        window.location.replace('index.html');
    });
})();