(async function () {
    // Detect bootstrap state
    try {
        const me = await API.get('/api/auth/me.php');
        if (me.ok) {
            if (me.authenticated) {
                window.location.href = 'dashboard.html';
                return;
            }
            if (!me.bootstrap) {
                // Admin already exists → invite code required
                document.getElementById('invite-field').classList.remove('hidden');
                document.getElementById('signup-title').textContent = 'Join as admin';
                document.getElementById('signup-subtitle').textContent = 'Enter the invite code shared by an existing admin';
            } else {
                document.getElementById('signup-title').textContent = 'Set up first admin';
                document.getElementById('signup-subtitle').textContent = 'You are creating the very first account';
            }
        }
    } catch (e) { console.warn(e); }

    const form = document.getElementById('signup-form');
    const btn = document.getElementById('signup-btn');

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const payload = {
            name: document.getElementById('name').value.trim(),
            email: document.getElementById('email').value.trim(),
            password: document.getElementById('password').value,
            invite_code: document.getElementById('invite_code').value.trim(),
        };
        if (!payload.name || !payload.email || !payload.password) {
            UI.toast('Please fill in all fields.', 'error');
            return;
        }
        UI.setButtonLoading(btn, true);
        const res = await API.post('/api/auth/signup.php', payload);
        UI.setButtonLoading(btn, false);
        if (!res.ok) {
            UI.toast(res.message || 'Signup failed.', 'error');
            return;
        }
        UI.toast('Account created! Redirecting to sign in…', 'success');
        setTimeout(() => { window.location.href = 'login.html'; }, 800);
    });
})();