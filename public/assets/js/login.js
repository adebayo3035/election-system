(async function () {
    // Check bootstrap state & session
    try {
        const me = await API.get('/api/auth/me.php');
        if (me.ok) {
            if (me.bootstrap) {
                // No admin exists — push user to signup
                document.getElementById('bootstrap-hint').classList.remove('hidden');
                document.getElementById('signup-link-wrap').classList.add('hidden');
            } else {
                document.getElementById('signup-link-wrap').classList.remove('hidden');
                if (me.authenticated) {
                    window.location.href = 'dashboard.html';
                    return;
                }
            }
            if (me.authenticated) {
                window.location.href = 'dashboard.html';
                return;
            }
        }
    } catch (e) {
        console.warn('me check failed', e);
    }

    const form = document.getElementById('login-form');
    const btn = document.getElementById('login-btn');

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const email = document.getElementById('email').value.trim();
        const password = document.getElementById('password').value;
        if (!email || !password) {
            UI.toast('Enter your email and password.', 'error');
            return;
        }
        UI.setButtonLoading(btn, true);
        try {
            const res = await API.post('/api/auth/login.php', { email, password });
            if (!res.ok) {
                UI.toast(res.message || 'Login failed.', 'error');
                UI.setButtonLoading(btn, false);
                return;
            }
            UI.toast('Welcome back!', 'success');
            window.location.href = 'dashboard.html';
        } catch (err) {
            UI.toast('Login failed. Please try again.', 'error');
            UI.setButtonLoading(btn, false);
        }
    });
})();