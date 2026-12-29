(async function () {
  const boot = await App.init();
  if (!boot) return;
  const container = document.getElementById("results-container");

  const params = new URLSearchParams(window.location.search);
  const requestedId = params.get("election_id");
  const url = requestedId
    ? `/api/results.php?election_id=${requestedId}`
    : "/api/results.php";
  const res = await API.get(url);
  //   const res = await API.get("/api/results.php");
  if (!res.ok) {
    container.innerHTML = `
            <div class="card"><div class="empty-state">
                <span class="emoji">⏳</span>
                <h3>Results unavailable</h3>
                <p>${UI.escapeHtml(res.message || "The election has not ended yet.")}</p>
            </div></div>
        `;
    return;
  }

  const d = res;
  document.getElementById('results-subtitle').textContent =
    `${d.election.team_name} · ${d.election.title} · ${d.election.year}${d.election.type === 'by_election' ? ' · By-election' : ''}`;

  if (!d.positions || d.positions.length === 0) {
    container.innerHTML = `<div class="card"><div class="empty-state"><h3>No results recorded</h3></div></div>`;
    return;
  }

  container.innerHTML = d.positions
    .map((pos) => renderPosition(pos, d.ties || {}))
    .join("");

  function renderPosition(pos, ties) {
    const isTie = ties && ties[pos.position_id];
    const winner = pos.candidates.find((c) => c.is_winner);
    const total = pos.candidates.reduce((s, c) => s + c.votes, 0);

    let html = "";
    if (isTie) {
      html += `<div class="tie-banner">⚠️ Tie detected between: ${ties[pos.position_id].map(UI.escapeHtml).join(" & ")}. No automatic winner declared.</div>`;
    }

    if (winner && !isTie) {
      html += `
                <div class="winner-card">
                    <img src="${API.BASE}/${winner.photo_path}" alt="">
                    <div class="winner-label">${UI.escapeHtml(pos.position_name)} — Winner</div>
                    <div class="winner-name">${UI.escapeHtml(winner.candidate_name)}</div>
                    <div class="winner-nickname">"${UI.escapeHtml(winner.nickname)}"</div>
                    <div class="winner-votes">${UI.formatNumber(winner.votes)} votes · ${winner.percentage.toFixed(1)}% of ${total}</div>
                </div>
            `;
    }

    html += `
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">${UI.escapeHtml(pos.position_name)}</h2>
                    <span class="muted" style="font-size:13px;">${UI.formatNumber(total)} votes cast</span>
                </div>
                <div style="overflow-x:auto;">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Rank</th>
                                <th>Candidate</th>
                                <th style="text-align:right;">Votes</th>
                                <th style="text-align:right;">%</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${pos.candidates
                              .map(
                                (c) => `
                                <tr>
                                    <td><strong>#${c.rank_no}</strong>${c.is_winner ? " 🏆" : ""}</td>
                                    <td>
                                        <div class="row" style="gap:10px;">
                                            <img src="${API.BASE}/${c.photo_path}" alt="" style="width:36px;height:36px;border-radius:50%;object-fit:cover;">
                                            <div>
                                                <div style="font-weight:600;">${UI.escapeHtml(c.candidate_name)}</div>
                                                <div class="muted" style="font-size:12px;">"${UI.escapeHtml(c.nickname)}"</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td style="text-align:right;font-variant-numeric:tabular-nums;">${UI.formatNumber(c.votes)}</td>
                                    <td style="text-align:right;font-variant-numeric:tabular-nums;">${c.percentage.toFixed(1)}%</td>
                                </tr>
                            `,
                              )
                              .join("")}
                        </tbody>
                    </table>
                </div>
            </div>
        `;
    return html;
  }
})();
