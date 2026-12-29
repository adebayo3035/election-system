(async function () {
    const boot = await App.init();
    if (!boot) return;

    let pollTimer = null;
    let paused = false;
    let pollSeconds = 4;

    async function fetchOnce() {
        const res = await API.get('/api/monitor.php');
        if (!res.ok) {
            UI.toast(res.message || 'Monitor fetch failed.', 'error', 3000);
            return;
        }
        render(res);
        document.getElementById('last-updated').textContent = new Date().toLocaleTimeString();
    }

    function render(d) {
        if (d.poll_seconds) pollSeconds = d.poll_seconds;
        document.getElementById('s-votes').textContent = UI.formatNumber(d.stats.votes_cast);
        document.getElementById('s-recent').textContent = `+${d.stats.recent_votes_60s} in last 60s`;
        document.getElementById('s-used').textContent = UI.formatNumber(d.stats.tokens_used);
        document.getElementById('s-used-sub').textContent = `of ${UI.formatNumber(d.stats.tokens_total)} tokens`;
        document.getElementById('s-turnout').textContent = `${d.stats.turnout_percent}%`;
        document.getElementById('s-turnout-sub').textContent = `${d.stats.tokens_used} used / ${d.stats.tokens_total}`;
        document.getElementById('s-unused').textContent = UI.formatNumber(d.stats.tokens_unused);

        const totalVotes = d.stats.votes_cast || 0;
        const bars = document.getElementById('vote-bars');
        if (!d.candidates.length) {
            bars.innerHTML = `<div class="empty-state"><span class="emoji">📊</span><h3>No candidates</h3><p>Add candidates to see live counts.</p></div>`;
            return;
        }
        bars.innerHTML = d.candidates.map(c => {
            const pct = totalVotes > 0 ? (c.votes / totalVotes) * 100 : 0;
            const photoUrl = `${API.BASE}/${c.photo_path}`;
            return `
                <div class="vote-bar-row">
                    <div class="vote-bar-cand">
                        <img src="${photoUrl}" alt="">
                        <div class="nm">${UI.escapeHtml(c.full_name)} <span class="faint">· ${UI.escapeHtml(c.nickname)}</span></div>
                    </div>
                    <div class="vote-bar-track"><div class="vote-bar-fill" style="width:${pct.toFixed(1)}%;"></div></div>
                    <div class="vote-bar-pct">${c.votes} · ${pct.toFixed(1)}%</div>
                </div>
            `;
        }).join('');
    }

    function startPolling() {
        stopPolling();
        if (paused) return;
        pollTimer = setInterval(fetchOnce, pollSeconds * 1000);
    }
    function stopPolling() {
        if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    }

    function updateStatus() {
        const pulse = document.getElementById('pulse');
        const status = document.getElementById('monitor-status');
        const btn = document.getElementById('toggle-poll-btn');
        if (paused) {
            pulse.classList.add('paused');
            status.textContent = 'Paused';
            btn.textContent = 'Resume';
        } else {
            pulse.classList.remove('paused');
            status.textContent = `Live · every ${pollSeconds}s`;
            btn.textContent = 'Pause';
        }
    }

    document.getElementById('toggle-poll-btn').addEventListener('click', () => {
        paused = !paused;
        if (paused) stopPolling(); else { fetchOnce(); startPolling(); }
        updateStatus();
    });
    document.getElementById('refresh-btn').addEventListener('click', fetchOnce);

    // Initial fetch, then start polling
    await fetchOnce();
    updateStatus();
    startPolling();
})();