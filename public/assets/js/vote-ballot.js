/* ============================================================
   vote-ballot.js — candidate selection + submit
   ============================================================ */

(async function () {
    const ballot = Kiosk.getBallot();
    const banner = document.getElementById('banner');
    const grid = document.getElementById('ballot-grid');
    const submitBtn = document.getElementById('submit-btn');
    const cancelBtn = document.getElementById('cancel-btn');
    const positionEl = document.getElementById('ballot-position');
    const subtitleEl = document.getElementById('kiosk-subtitle');
    const titleEl = document.getElementById('kiosk-title');

    // Guard: must have valid ballot from previous step
    if (!ballot || !ballot.token || !ballot.candidates || !ballot.position) {
        window.location.replace('index.html');
        return;
    }

    // Header info
    titleEl.textContent = ballot.election.team_name || 'Kingrem Election';
    subtitleEl.textContent = `${ballot.election.title || 'Election'} · ${ballot.election.year || ''}`;
    positionEl.textContent = ballot.position.name || 'Position';

    // Render candidates
    grid.innerHTML = ballot.candidates.map((c, i) => {
        const photoUrl = Kiosk.photoUrl(c.photo_url || c.photo_path);
        return `
            <div class="ballot-card" role="button" tabindex="0" data-id="${c.id}" aria-pressed="false">
                <img class="photo" src="${photoUrl}" alt="${Kiosk.escapeHtml(c.full_name)}"
                     onerror="this.onerror=null;this.style.background='var(--surface-2)';this.removeAttribute('src');">
                <div class="body">
                    <p class="name">${Kiosk.escapeHtml(c.full_name)}</p>
                    <p class="nickname">"${Kiosk.escapeHtml(c.nickname)}"</p>
                    ${c.manifesto ? `<p class="manifesto">${Kiosk.escapeHtml(c.manifesto)}</p>` : ''}
                </div>
            </div>
        `;
    }).join('');

    let selectedId = null;

    // Selection handling (click + keyboard)
    const cards = [...grid.querySelectorAll('.ballot-card')];
    function selectCard(card) {
        cards.forEach(c => {
            c.classList.remove('selected');
            c.setAttribute('aria-pressed', 'false');
        });
        card.classList.add('selected');
        card.setAttribute('aria-pressed', 'true');
        selectedId = Number(card.dataset.id);
        submitBtn.disabled = false;
    }

    cards.forEach(card => {
        card.addEventListener('click', () => selectCard(card));
        card.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                selectCard(card);
            }
        });
    });

    // Back button returns to token entry (clear everything to be safe)
    cancelBtn.addEventListener('click', () => {
        Kiosk.clearAll();
        window.location.replace('index.html');
    });

    // Submit
    submitBtn.addEventListener('click', async () => {
        Kiosk.hideBanner(banner);
        if (!selectedId) {
            Kiosk.showBanner(banner, 'error', 'Please select a candidate.');
            return;
        }

        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner"></span> Recording vote…';

        const res = await Kiosk.postJson('/api/vote/cast.php', {
            token: ballot.token,
            candidate_id: selectedId,
        });

        if (!res.ok) {
            const messages = {
                token_used: 'This token has already been used.',
                token_revoked: 'This token has been revoked.',
                token_expired: 'This token has expired.',
                election_not_active: 'Voting is not open right now.',
                invalid_candidate: 'That candidate could not be selected. Please try again.',
                invalid_token: 'Your token is no longer valid. Please restart.',
                missing_token: 'Please restart.',
                missing_candidate: 'Please select a candidate.',
                network_error: 'Network error. Please ask an admin for help.',
            };
            Kiosk.showBanner(banner, 'error', messages[res.error] || res.message || 'Could not record your vote.');

            // Recoverable errors: keep the page active
            if (res.error === 'invalid_token' || res.error === 'token_used' || res.error === 'token_revoked') {
                // Token is dead — go back to index
                setTimeout(() => {
                    Kiosk.clearAll();
                    window.location.replace('index.html');
                }, 2500);
            } else {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Submit vote';
            }
            return;
        }

        // Success — save vote id for the confirm page, clear ballot
        sessionStorage.setItem('kingrem_vote_id', String(res.vote_id));
        Kiosk.clearBallot();

        window.location.href = 'confirm.html';
    });
})();