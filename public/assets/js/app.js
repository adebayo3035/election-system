/* ============================================================
   app.js — shared admin shell bootstrap
   - Redirects to login if not authenticated
   - Loads settings, applies brand color + logo
   - Renders sidebar nav with active state
   - Logout handler
   ============================================================ */

const App = (() => {
  let currentAdmin = null;
  let settings = {};

  async function init({ requireAuth = true } = {}) {
    const me = await API.get("/api/auth/me.php");
    if (!me.ok) {
      UI.toast("Could not verify session. Try reloading.", "error");
      return null;
    }
    API.setCsrf(me.csrf_token);

    if (requireAuth && !me.authenticated) {
      window.location.replace("login.html");
      return null;
    }
    currentAdmin = me.admin;

    if (currentAdmin) {
      const s = await API.get("/api/settings.php");
      if (s.ok) {
        settings = s.settings;
        applySettings();
      }
      renderSidebar();
    }
    return { me, admin: currentAdmin, settings };
  }

  function applySettings() {
    // Brand color
    if (settings.brand_color) {
      document.documentElement.style.setProperty(
        "--brand",
        settings.brand_color,
      );
    }
    // Brand logo in sidebar
    const logoEl = document.querySelector(".brand-logo");
    if (logoEl) {
      if (settings.team_logo) {
        logoEl.innerHTML = `<img src="${API.BASE}/${settings.team_logo}" alt="logo">`;
      } else {
        logoEl.textContent = (settings.team_name || "K")
          .slice(0, 1)
          .toUpperCase();
      }
    }
    // Admin name
    const nameEl = document.querySelector(".admin-name");
    if (nameEl && currentAdmin) {
      nameEl.textContent = currentAdmin.name;
    }
    // Team name in sidebar brand
    const teamEl = document.querySelector(".brand-name");
    if (teamEl && settings.team_name) {
      teamEl.textContent = settings.team_name;
    }
  }

  function renderSidebar() {
    const path = window.location.pathname;
    const items = [
      { href: "dashboard.html", label: "Dashboard", icon: "▦" },
      { href: "candidates.html", label: "Candidates", icon: "👤" },
      { href: "tokens.html", label: "Tokens", icon: "🎫" },
      { href: "monitor.html", label: "Monitor", icon: "◉" },
      { href: "results.html", label: "Results", icon: "🏆" },
      { href: "settings.html", label: "Settings", icon: "⚙" },
    ];
    const nav = document.getElementById("sidebar-nav");
    if (!nav) return;
    nav.innerHTML = items
      .map((it) => {
        const active = path.endsWith(it.href) ? "active" : "";
        return `<a href="${it.href}" class="nav-item ${active}">
                <span class="nav-icon">${it.icon}</span>
                <span>${it.label}</span>
            </a>`;
      })
      .join("");
  }

  async function logout() {
    try {
      await API.post("/api/auth/logout.php");
    } catch (err) {
      console.warn("[app] logout API failed", err);
    }
    // Relative path works under any base path (e.g. /kingrem/public/admin/)
    window.location.replace("login.html");
  }

  function getSettings() {
    return settings;
  }
  function getAdmin() {
    return currentAdmin;
  }

  return { init, logout, getSettings, getAdmin, applySettings, renderSidebar };
})();

window.App = App;

// ---- Sidebar / logout binding (runs on DOM ready) ----
document.addEventListener("DOMContentLoaded", () => {
  document.addEventListener("click", async (e) => {
    const trigger = e.target.closest('[data-action="logout"]');
    if (!trigger) return;
    e.preventDefault();
    if (trigger.dataset.busy === "1") return;
    trigger.dataset.busy = "1";
    trigger.style.opacity = "0.6";
    trigger.style.pointerEvents = "none";
    await App.logout();
  });
});
