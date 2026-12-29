/* ============================================================
   candidates.js — Coordinator candidates management
   - List (grid of cards)
   - Add (multipart with photo, required)
   - Edit (PUT JSON for fields + optional photo replace)
   - Delete (with confirm; blocked by API if votes exist)
   ============================================================ */

(async function () {
    const boot = await App.init();
    if (!boot) return;

    const container = document.getElementById('candidates-container');
    const addBtn = document.getElementById('add-candidate-btn');

    // Local cache of the last loaded list (used by edit/delete lookups)
    let cache = [];

    // ---- Load ----
    async function load() {
        container.innerHTML = `<div class="skeleton" style="height:180px;margin-top:10px;"></div>`;
        const res = await API.get('/api/candidates.php');
        if (!res.ok) {
            container.innerHTML = `
                <div class="empty-state">
                    <h3>Error</h3>
                    <p>${UI.escapeHtml(res.message || 'Could not load candidates')}</p>
                </div>
            `;
            return;
        }
        cache = res.candidates || [];
        render();
    }

    // ---- Render ----
    function render() {
        if (cache.length === 0) {
            container.innerHTML = `
                <div class="card">
                    <div class="empty-state">
                        <span class="emoji">👥</span>
                        <h3>No candidates yet</h3>
                        <p>Add at least 2 candidates before starting the election.</p>
                        <button class="btn mt-2" id="empty-add-btn">Add first candidate</button>
                    </div>
                </div>
            `;
            document.getElementById('empty-add-btn')?.addEventListener('click', () => openForm());
            return;
        }

        container.innerHTML = `<div class="candidates-grid">${cache.map(candidateCardHtml).join('')}</div>`;

        container.querySelectorAll('[data-candidate-id]').forEach(card => {
            const id = Number(card.dataset.candidateId);
            const candidate = cache.find(c => c.id === id);
            card.querySelector('[data-act="edit"]').addEventListener('click', () => openForm(candidate));
            card.querySelector('[data-act="delete"]').addEventListener('click', () => removeCandidate(candidate));
        });
    }

    function candidateCardHtml(c) {
        const photoUrl = `${API.BASE}/${c.photo_path}`;
        const inactiveBadge = Number(c.is_active) === 1
            ? ''
            : `<span class="badge badge-warning" style="margin-left:6px;">inactive</span>`;
        const manifestoPreview = c.manifesto
            ? `<p class="muted mt-1" style="font-size:13px;">
                   ${UI.escapeHtml(c.manifesto).slice(0, 100)}${c.manifesto.length > 100 ? '…' : ''}
               </p>`
            : '';
        return `
            <div class="candidate-card" data-candidate-id="${c.id}">
                <img class="photo" src="${photoUrl}" alt="${UI.escapeHtml(c.full_name)}">
                <div class="info">
                    <p class="name">${UI.escapeHtml(c.full_name)}${inactiveBadge}</p>
                    <div class="nickname">"${UI.escapeHtml(c.nickname)}"</div>
                    ${manifestoPreview}
                </div>
                <div class="actions">
                    <button class="btn btn-secondary btn-sm" data-act="edit">Edit</button>
                    <button class="btn btn-ghost btn-sm" data-act="delete" style="color:var(--danger);">Delete</button>
                </div>
            </div>
        `;
    }

    // ---- Add / Edit form ----
    function openForm(candidate = null) {
        const isEdit = !!candidate;
        const currentPhotoUrl = isEdit ? `${API.BASE}/${candidate.photo_path}` : '';

        const m = UI.modal({
            title: isEdit ? 'Edit candidate' : 'Add candidate',
            size: 'md',
            body: `
                <div class="field">
                    <label class="label">Full name</label>
                    <input class="input" id="f-fullname"
                           value="${UI.escapeHtml(candidate?.full_name || '')}"
                           placeholder="e.g. John Doe">
                </div>
                <div class="field">
                    <label class="label">Nickname</label>
                    <input class="input" id="f-nickname"
                           value="${UI.escapeHtml(candidate?.nickname || '')}"
                           placeholder="e.g. J-Doe">
                </div>
                <div class="field">
                    <label class="label">Photo</label>
                    <input class="file-input" type="file" id="f-photo"
                           accept="image/jpeg,image/png,image/webp">
                    <div class="field-hint">
                        JPG, PNG or WEBP · max 2 MB ·
                        ${isEdit ? 'leave empty to keep current photo' : 'required'}
                    </div>
                    <div id="photo-preview" style="margin-top:10px;">
                        ${currentPhotoUrl
                            ? `<img src="${currentPhotoUrl}" alt="" style="width:120px;height:120px;object-fit:cover;border-radius:8px;">`
                            : ''}
                    </div>
                </div>
                <div class="field">
                    <label class="label">Manifesto <span class="faint">(optional)</span></label>
                    <textarea class="textarea" id="f-manifesto"
                              placeholder="A short pitch for the candidate">${UI.escapeHtml(candidate?.manifesto || '')}</textarea>
                </div>
            `,
            footer: `
                <button class="btn btn-secondary" data-act="cancel">Cancel</button>
                <button class="btn" data-act="save">${isEdit ? 'Save changes' : 'Add candidate'}</button>
            `,
        });

        m.query('[data-act="cancel"]').addEventListener('click', m.close);

        // Photo live preview
        const photoInput = m.query('#f-photo');
        const previewEl = m.query('#photo-preview');

        photoInput.addEventListener('change', () => {
            const file = photoInput.files[0];
            if (!file) {
                previewEl.innerHTML = currentPhotoUrl
                    ? `<img src="${currentPhotoUrl}" alt="" style="width:120px;height:120px;object-fit:cover;border-radius:8px;">`
                    : '';
                return;
            }
            const url = URL.createObjectURL(file);
            previewEl.innerHTML = `<img src="${url}" alt="" style="width:120px;height:120px;object-fit:cover;border-radius:8px;">`;
        });

        // Save
        const saveBtn = m.query('[data-act="save"]');
        saveBtn.addEventListener('click', async () => {
            const fullName = m.query('#f-fullname').value.trim();
            const nickname = m.query('#f-nickname').value.trim();
            const manifesto = m.query('#f-manifesto').value.trim();
            const file = m.query('#f-photo').files[0];

            if (!fullName || fullName.length < 2) {
                UI.toast('Enter candidate full name.', 'error');
                return;
            }
            if (!nickname) {
                UI.toast('Enter candidate nickname.', 'error');
                return;
            }
            if (!isEdit && !file) {
                UI.toast('Photo is required.', 'error');
                return;
            }

            UI.setButtonLoading(saveBtn, true);

            try {
                if (isEdit) {
                    // 1) Update text fields via PUT JSON
                    const upd = await API.put('/api/candidates.php', {
                        id: candidate.id,
                        full_name: fullName,
                        nickname,
                        manifesto,
                    });
                    if (!upd.ok) {
                        UI.toast(upd.message || 'Update failed.', 'error');
                        UI.setButtonLoading(saveBtn, false);
                        return;
                    }

                    // 2) Optional photo replacement (multipart)
                    if (file) {
                        const fd = new FormData();
                        fd.append('id', candidate.id);
                        fd.append('photo', file);
                        const up = await API.postForm('/api/candidates_photo.php', fd);
                        if (!up.ok) {
                            UI.toast(up.message || 'Photo upload failed.', 'error');
                            UI.setButtonLoading(saveBtn, false);
                            return;
                        }
                    }
                } else {
                    // Create via multipart (fields + photo)
                    const fd = new FormData();
                    fd.append('full_name', fullName);
                    fd.append('nickname', nickname);
                    if (manifesto) fd.append('manifesto', manifesto);
                    fd.append('photo', file);

                    const res = await API.postForm('/api/candidates.php', fd);
                    if (!res.ok) {
                        UI.toast(res.message || 'Create failed.', 'error');
                        UI.setButtonLoading(saveBtn, false);
                        return;
                    }
                }

                m.close();
                UI.toast(isEdit ? 'Candidate updated.' : 'Candidate added.', 'success');
                load();
            } catch (err) {
                console.error('[candidates] save failed', err);
                UI.toast('Something went wrong.', 'error');
                UI.setButtonLoading(saveBtn, false);
            }
        });
    }

    // ---- Delete ----
    async function removeCandidate(candidate) {
        if (!candidate) return;
        const ok = await UI.confirm({
            title: 'Delete candidate?',
            message: `This will permanently remove ${candidate.full_name}. This cannot be undone.`,
            confirmLabel: 'Delete',
            danger: true,
        });
        if (!ok) return;

        const res = await API.del('/api/candidates.php', { id: candidate.id });
        if (!res.ok) {
            UI.toast(res.message || 'Delete failed.', 'error');
            return;
        }
        UI.toast('Candidate deleted.', 'success');
        load();
    }

    // ---- Bindings ----
    addBtn.addEventListener('click', () => openForm());

    // ---- Init ----
    load();
})();