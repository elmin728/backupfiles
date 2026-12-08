const App = {
    user: null,
    theme: localStorage.getItem('rv_theme') || 'nordic-frost',
    mode: localStorage.getItem('rv_mode') || 'light',

    AVATARS: [
        { key: 'book',     label: 'Book',     bg: 'linear-gradient(135deg,#0284c7,#38bdf8)', svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>' },
        { key: 'tree',     label: 'Tree',     bg: 'linear-gradient(135deg,#059669,#34d399)', svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22v-7"/><path d="M12 3l-6 7h4l-3 5h10l-3-5h4z"/></svg>' },
        { key: 'owl',      label: 'Owl',      bg: 'linear-gradient(135deg,#7c3aed,#c084fc)', svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="10" r="2"/><circle cx="15" cy="10" r="2"/><path d="M12 2c-4.5 0-8 3.2-8 8v7a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-7c0-4.8-3.5-8-8-8z"/><path d="M12 13l-1.5 2h3z"/></svg>' },
        { key: 'feather',  label: 'Quill',    bg: 'linear-gradient(135deg,#d97706,#fbbf24)', svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.24 12.24a6 6 0 0 0-8.49-8.49L5 10.5V19h8.5z"/><line x1="16" y1="8" x2="2" y2="22"/></svg>' },
        { key: 'compass',  label: 'Compass',  bg: 'linear-gradient(135deg,#0d9488,#2dd4bf)', svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg>' },
        { key: 'moon',     label: 'Moon',     bg: 'linear-gradient(135deg,#312e81,#6366f1)', svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>' },
        { key: 'coffee',   label: 'Coffee',   bg: 'linear-gradient(135deg,#9a3412,#f97316)', svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8h1a4 4 0 0 1 0 8h-1"/><path d="M2 8h16v9a4 4 0 0 1-4 4H6a4 4 0 0 1-4-4V8z"/><line x1="6" y1="1" x2="6" y2="4"/><line x1="10" y1="1" x2="10" y2="4"/><line x1="14" y1="1" x2="14" y2="4"/></svg>' },
        { key: 'mountain', label: 'Peak',     bg: 'linear-gradient(135deg,#0369a1,#06b6d4)', svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3l4 8 5-5 5 15H2L8 3z"/></svg>' },
        { key: 'lantern',  label: 'Lamp',     bg: 'linear-gradient(135deg,#be123c,#fb7185)', svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18h6"/><path d="M10 22h4"/><path d="M15.09 14c.18-.98.65-1.74 1.41-2.5A4.65 4.65 0 0 0 18 8 6 6 0 0 0 6 8c0 1 .23 2.23 1.5 3.5A4.61 4.61 0 0 1 8.91 14"/></svg>' },
        { key: 'crown',    label: 'Crown',    bg: 'linear-gradient(135deg,#b45309,#facc15)', svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 17l2-11 5 5 3-7 3 7 5-5 2 11z"/><rect x="3" y="19" width="18" height="2" rx="1"/></svg>' },
        { key: 'star',     label: 'Star',     bg: 'linear-gradient(135deg,#a21caf,#f472b6)', svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>' },
        { key: 'leaf',     label: 'Leaf',     bg: 'linear-gradient(135deg,#15803d,#84cc16)', svg: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg>' },
    ],

    renderAvatarSvg(avatarKey) {
        if (typeof avatarKey === 'string' && avatarKey.startsWith('custom:')) {
            const url = avatarKey.slice(7);
            return `<img src="${url}" alt="Avatar">`;
        }
        const found = this.AVATARS.find(a => a.key === avatarKey) || this.AVATARS[0];
        return `<span style="width:100%;height:100%;border-radius:50%;background:${found.bg};display:flex;align-items:center;justify-content:center;">${found.svg}</span>`;
    },

    async init() {
        this.applyThemeAndMode(this.theme, this.mode, false);
        document.addEventListener('click', (e) => {
            const themeWrap = document.querySelector('.theme-dropdown-wrap');
            if (themeWrap && !themeWrap.contains(e.target)) {
                document.getElementById('theme-dropdown')?.classList.add('hidden');
            }
            const catWrap = document.querySelector('.category-drawer-wrap');
            if (catWrap && !catWrap.contains(e.target)) {
                document.getElementById('category-drawer')?.classList.add('hidden');
            }
        });

        await this.checkSession();
        Catalog.init();
    },

    async api(url, options = {}) {
        try {
            const res = await fetch(url, {
                headers: options.body instanceof FormData ? {} : { 'Content-Type': 'application/json' },
                ...options
            });
            const text = await res.text();
            let data = {};
            try { data = JSON.parse(text); } catch (_) { data = { ok: false, error: 'Invalid server response' }; }
            return { status: res.status, data };
        } catch (err) {
            return { status: 0, data: { ok: false, error: 'Network error' } };
        }
    },

    toast(message) {
        const box = document.getElementById('toast-container');
        const el = document.createElement('div');
        el.className = 'toast';
        el.textContent = message;
        box.appendChild(el);
        setTimeout(() => el.remove(), 3400);
    },

    applyThemeAndMode(themeName, colorMode, syncServer = true) {
        this.theme = themeName;
        this.mode = colorMode;
        document.documentElement.setAttribute('data-theme', themeName);
        document.documentElement.setAttribute('data-mode', colorMode);
        localStorage.setItem('rv_theme', themeName);
        localStorage.setItem('rv_mode', colorMode);

        document.querySelectorAll('.theme-option').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.themeVal === themeName);
        });

        const sun = document.getElementById('icon-sun');
        const moon = document.getElementById('icon-moon');
        if (colorMode === 'night') {
            sun?.classList.add('hidden');
            moon?.classList.remove('hidden');
        } else {
            sun?.classList.remove('hidden');
            moon?.classList.add('hidden');
        }

        if (syncServer && this.user) {
            this.api('api/auth.php?action=preferences', {
                method: 'POST',
                body: JSON.stringify({ theme_name: themeName, color_mode: colorMode })
            });
        }
    },

    toggleColorMode() {
        const next = this.mode === 'light' ? 'night' : 'light';
        this.applyThemeAndMode(this.theme, next, true);
    },

    toggleThemeMenu(e) {
        e.stopPropagation();
        document.getElementById('theme-dropdown')?.classList.toggle('hidden');
    },

    setTheme(themeName) {
        this.applyThemeAndMode(themeName, this.mode, true);
        document.getElementById('theme-dropdown')?.classList.add('hidden');
    },

    openModal(id) {
        document.getElementById(id)?.classList.remove('hidden');
    },

    closeModal(id) {
        document.getElementById(id)?.classList.add('hidden');
    },

    openPlansModal() {
        this.syncPlanModalUI();
        this.openModal('plans-modal');
    },

    syncPlanModalUI() {
        const activeSlug = this.user?.plan_slug || 'free';
        document.querySelectorAll('.plan-card').forEach(card => {
            const slug = card.dataset.planSlug;
            const isActive = slug === activeSlug;
            card.classList.toggle('active-plan', isActive);
            card.querySelector('.active-plan-ribbon')?.classList.toggle('hidden', !isActive);

            const btn = card.querySelector('.plan-action-btn');
            if (btn) {
                btn.textContent = isActive
                    ? `Current Plan (${slug.charAt(0).toUpperCase() + slug.slice(1)})`
                    : `Switch to ${slug.charAt(0).toUpperCase() + slug.slice(1)}`;
            }
        });
    },

    openAvatarModal() {
        this.renderAvatarPicker();
        this.openModal('avatar-modal');
    },

    renderAvatarPicker() {
        const grid = document.getElementById('avatar-picker-grid');
        if (!grid) return;
        const current = this.user?.avatar_key || 'book';
        grid.innerHTML = this.AVATARS.map(av => `
            <button type="button" class="avatar-choice-btn ${av.key === current ? 'active' : ''}" onclick="App.selectAvatar('${av.key}')">
                <span class="avatar-choice-icon" style="background:${av.bg};">${av.svg}</span>
                <span>${av.label}</span>
            </button>
        `).join('');
    },

    async uploadCustomAvatar(e) {
        e.preventDefault();
        if (!this.user) return this.openModal('auth-modal');
        if (this.user.plan_slug === 'free') {
            this.toast('Custom local avatar upload requires Premium or Ultra.');
            return this.openPlansModal();
        }
        const input = document.getElementById('custom-avatar-file');
        if (!input?.files?.length) return this.toast('Choose an image file first.');
        const fd = new FormData();
        fd.append('avatar_file', input.files[0]);
        const { status, data } = await this.api('api/auth.php?action=upload_avatar', { method: 'POST', body: fd });
        if (status === 403 && data.error === 'PLAN_REQUIRED') {
            this.toast(data.message);
            return this.openPlansModal();
        }
        if (!data.ok) return this.toast(data.error || 'Upload failed.');
        this.user.avatar_key = data.avatar_key;
        document.getElementById('user-avatar-initial').innerHTML = this.renderAvatarSvg(data.avatar_key);
        document.getElementById('prof-avatar-lg').innerHTML = this.renderAvatarSvg(data.avatar_key);
        input.value = '';
        this.closeModal('avatar-modal');
        this.toast(data.message);
    },

    async selectAvatar(avatarKey) {
        if (!this.user) return;
        const { data } = await this.api('api/auth.php?action=avatar', {
            method: 'POST',
            body: JSON.stringify({ avatar_key: avatarKey })
        });
        if (!data.ok) return this.toast(data.error || 'Could not update avatar.');
        this.user.avatar_key = avatarKey;
        document.getElementById('user-avatar-initial').innerHTML = this.renderAvatarSvg(avatarKey);
        document.getElementById('prof-avatar-lg').innerHTML = this.renderAvatarSvg(avatarKey);
        this.renderAvatarPicker();
        this.toast(data.message);
    },

    async openProfileModal() {
        if (!this.user) return this.openModal('auth-modal');

        document.getElementById('prof-avatar-lg').innerHTML = this.renderAvatarSvg(this.user.avatar_key);
        document.getElementById('prof-username').textContent = this.user.username;
        document.getElementById('prof-meta').textContent = `${this.user.email} • ${this.user.plan_name} Plan`;
        this.renderAvatarPicker();

        // Render Top 3 inside Profile
        const top3Html = document.getElementById('top3-grid')?.innerHTML || '';
        document.getElementById('profile-top3-grid').innerHTML = top3Html;

        // Render Shelf Summary inside Profile
        const tbr = document.getElementById('count-tbr')?.textContent || '0';
        const reading = document.getElementById('count-reading')?.textContent || '0';
        const finished = document.getElementById('count-finished')?.textContent || '0';
        document.getElementById('profile-shelf-summary').innerHTML = `
            <div class="user-row"><span>To Be Read (TBR)</span><strong>${tbr} books</strong></div>
            <div class="user-row"><span>Currently Reading</span><strong>${reading} books</strong></div>
            <div class="user-row"><span>Finished</span><strong>${finished} books</strong></div>
        `;

        // Render Friends Summary inside Profile
        const friends = SocialStats.friendsCache || [];
        document.getElementById('profile-friends-summary').innerHTML = friends.length
            ? friends.slice(0, 5).map(f => `
                <div class="user-row clickable" onclick="App.closeModal('profile-modal'); SocialStats.openFriendProfile(${f.friend_id});">
                    <div style="display:flex;align-items:center;gap:9px;">
                        <span class="avatar-dot">${this.renderAvatarSvg(f.avatar_key)}</span>
                        <div>
                            <strong>${Catalog.escape(f.username)}</strong>
                            <div class="muted-text" style="font-size:11.5px;">Taste Match: ${f.taste_match}%</div>
                        </div>
                    </div>
                    <span class="meta-tag">View Profile</span>
                </div>
            `).join('')
            : `<p class="muted-text">No friends connected yet.</p>`;

        this.openModal('profile-modal');
    },

    switchTab(tabName) {
        document.querySelectorAll('.nav-tab').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.tab === tabName);
        });
        document.querySelectorAll('.tab-panel').forEach(panel => {
            panel.classList.toggle('hidden', panel.id !== `tab-${tabName}`);
        });

        if (tabName === 'shelves' && this.user) Catalog.loadShelves();
        if (tabName === 'friends' && this.user) SocialStats.loadFriends();
        if (tabName === 'analytics' && this.user) SocialStats.loadAnalytics();
    },

    switchAuthMode(mode) {
        const isReg = mode === 'register';
        document.getElementById('tab-btn-register').classList.toggle('active', isReg);
        document.getElementById('tab-btn-login').classList.toggle('active', !isReg);
        document.getElementById('register-form').classList.toggle('hidden', !isReg);
        document.getElementById('login-form').classList.toggle('hidden', isReg);
        document.getElementById('auth-modal-title').textContent = isReg
            ? 'Create Your ReadVerse Account'
            : 'Welcome Back to ReadVerse';
    },

    async checkSession() {
        const { data } = await this.api('api/auth.php?action=me');
        if (data.authenticated && data.user) {
            this.setAuthenticatedUser(data.user);
        } else {
            this.setGuestState();
        }
    },

    setAuthenticatedUser(user) {
        this.user = user;
        if (user.theme_name && user.color_mode) {
            this.applyThemeAndMode(user.theme_name, user.color_mode, false);
        }

        document.querySelectorAll('.guest-only').forEach(el => el.classList.add('hidden'));
        document.querySelectorAll('.auth-only').forEach(el => el.classList.remove('hidden'));

        document.getElementById('user-display-name').textContent = user.username;
        document.getElementById('user-avatar-initial').innerHTML = this.renderAvatarSvg(user.avatar_key);
        document.getElementById('current-plan-label').textContent = `${user.plan_name} Plan`;

        this.syncPlanModalUI();
        Catalog.loadRecommendations();
        Catalog.loadShelves();
        SocialStats.loadFriends();
    },

    setGuestState() {
        this.user = null;
        document.querySelectorAll('.auth-only').forEach(el => el.classList.add('hidden'));
        document.querySelectorAll('.guest-only').forEach(el => el.classList.remove('hidden'));
    },

    async submitRegister(e) {
        e.preventDefault();
        const username = document.getElementById('reg-username').value.trim();
        const email = document.getElementById('reg-email').value.trim();
        const password = document.getElementById('reg-password').value;

        const { data } = await this.api('api/auth.php?action=register', {
            method: 'POST',
            body: JSON.stringify({ username, email, password })
        });

        if (!data.ok) return this.toast(data.error || 'Registration failed.');
        this.closeModal('auth-modal');
        this.setAuthenticatedUser(data.user);
        Catalog.resetAndSearch();
        this.toast(data.message);
    },

    async submitLogin(e) {
        e.preventDefault();
        const identity = document.getElementById('login-identity').value.trim();
        const password = document.getElementById('login-password').value;

        const { data } = await this.api('api/auth.php?action=login', {
            method: 'POST',
            body: JSON.stringify({ identity, password })
        });

        if (!data.ok) return this.toast(data.error || 'Sign in failed.');
        this.closeModal('auth-modal');
        this.setAuthenticatedUser(data.user);
        Catalog.resetAndSearch();
        this.toast(data.message);
    },

    async oauthConnect(provider) {
        const { data } = await this.api('api/auth.php?action=oauth', {
            method: 'POST',
            body: JSON.stringify({ provider })
        });
        if (!data.ok) return this.toast(data.error || 'OAuth connection failed.');
        this.closeModal('auth-modal');
        this.setAuthenticatedUser(data.user);
        Catalog.resetAndSearch();
        this.toast(data.message);
    },

    async selectPlan(planSlug) {
        if (!this.user) return this.openModal('auth-modal');
        const { data } = await this.api('api/subscription.php', {
            method: 'POST',
            body: JSON.stringify({ plan_slug: planSlug })
        });
        if (!data.ok) return this.toast(data.error || 'Plan update failed.');
        await this.checkSession();
        this.syncPlanModalUI();
        this.toast(data.message);
    },

    async logout() {
        await this.api('api/auth.php?action=logout', { method: 'POST' });
        this.setGuestState();
        Catalog.resetAndSearch();
        this.toast('Signed out.');
    }
};

window.addEventListener('DOMContentLoaded', () => App.init());