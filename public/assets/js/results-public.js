/* ============================================================
   results-public.js — public results page
   - Fetches /api/results.php (works when public or admin)
   - Displays winner card + per-position breakdown
   - Handles not-ready and forbidden states gracefully
   ============================================================ */

(async function () {
  const container = document.getElementById("results-container");
  const titleEl = document.getElementById("pub-title");
  const subtitleEl = document.getElementById("pub-subtitle");
  const badgeEl = document.getElementById("pub-badge");

  const params = new URLSearchParams(window.location.search);
  const requestedId = params.get("election_id");
  const url = requestedId
    ? `/api/results.php?election_id=${requestedId}`
    : "/api/results.php";
  const res = await Kiosk.getJson(url);

  // const res = await Kiosk.getJson('/api/results.php');

  if (!res.ok) {
    const messages = {
      not_found: "No election has been configured yet.",
      forbidden: "Results are not public yet. Please check back later.",
      not_ready:
        "The election has not ended yet. Results will be published once voting closes.",
    };
    container.innerHTML = `
            <div class="card">
                <div class="empty-state">
                    <span class="emoji">⏳</span>
                    <h3>${res.error === "not_ready" ? "Results pending" : res.error === "forbidden" ? "Not public yet" : "Unavailable"}</h3>
                    <p>${Kiosk.escapeHtml(messages[res.error] || res.message || "Results are not available right now.")}</p>
                </div>
            </div>
        `;
    return;
  }

  const d = res;

  // Header
  titleEl.textContent = `${d.election.title} — Results`;
  subtitleEl.textContent = `${d.election.team_name} · ${d.election.year}`;
  badgeEl.style.display = "inline-block";
  if (d.election.ended_at) {
    badgeEl.textContent = `Final · ${new Date(d.election.ended_at.replace(" ", "T")).toLocaleDateString()}`;
  }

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
      html += `<div class="kiosk-banner kiosk-banner-info" style="margin-bottom:16px;">
                        ⚠️ Tie between: ${ties[pos.position_id].map(Kiosk.escapeHtml).join(" & ")}.
                        No automatic winner declared.
                    </div>`;
    }

    if (winner && !isTie) {
      const photoUrl = Kiosk.photoUrl(winner.photo_path);
      html += `
                <div class="pub-winner">
                    <img src="${photoUrl}" alt="">
                    <div class="winner-label">${Kiosk.escapeHtml(pos.position_name)} — Winner</div>
                    <div class="winner-name">${Kiosk.escapeHtml(winner.candidate_name)}</div>
                    <div class="winner-nickname">"${Kiosk.escapeHtml(winner.nickname)}"</div>
                    <div class="winner-votes">
                        ${winner.votes.toLocaleString()} votes · ${winner.percentage.toFixed(1)}% of ${total.toLocaleString()}
                    </div>
                </div>
            `;
    }

    html += `
            <div class="card" style="margin-bottom:22px;">
                <div class="card-header">
                    <h2 class="card-title">${Kiosk.escapeHtml(pos.position_name)}</h2>
                    <span class="muted" style="font-size:13px;">${total.toLocaleString()} votes cast</span>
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
                              .map((c) => {
                                const photoUrl = Kiosk.photoUrl(c.photo_path);
                                return `
                                    <tr>
                                        <td><strong>#${c.rank_no}</strong>${c.is_winner ? " 🏆" : ""}</td>
                                        <td>
                                            <div class="row" style="gap:10px;">
                                                <img src="${photoUrl}" alt=""
                                                     style="width:36px;height:36px;border-radius:50%;object-fit:cover;">
                                                <div>
                                                    <div style="font-weight:600;">${Kiosk.escapeHtml(c.candidate_name)}</div>
                                                    <div class="muted" style="font-size:12px;">"${Kiosk.escapeHtml(c.nickname)}"</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td style="text-align:right;font-variant-numeric:tabular-nums;">
                                            ${c.votes.toLocaleString()}
                                        </td>
                                        <td style="text-align:right;font-variant-numeric:tabular-nums;">
                                            ${c.percentage.toFixed(1)}%
                                        </td>
                                    </tr>
                                `;
                              })
                              .join("")}
                        </tbody>
                    </table>
                </div>
            </div>
        `;
    return html;
  }
})();
