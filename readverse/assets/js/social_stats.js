const SocialStats = {
    activeFriendId: null,
    friendsCache: [],
    quotesCache: [],

    // =========================================================================
    // 1. FRIENDS, PROFILES, REQUESTS, CHAT & DIRECT BOOK RECOMMENDATIONS
    // =========================================================================
    async loadFriends() {
        if (!App.user) return;
        const q = document.getElementById('friend-search-input')?.value.trim() || '';
        const { data } = await App.api(`api/friends.php?action=overview&q=${encodeURIComponent(q)}`);
        if (!data.ok) return;

        this.friendsCache = data.friends || [];

        const reqBadge = document.getElementById('friend-req-badge');
        const reqCount = (data.requests || []).length;
        reqBadge.textContent = reqCount;
        reqBadge.classList.toggle('hidden', reqCount === 0);

        // Incoming Friend Requests (Accept / Dismiss)
        const reqBox = document.getElementById('incoming-requests-list');
        reqBox.innerHTML = reqCount ? data.requests.map(r => `
            <div class="user-row">
                <div style="display:flex;align-items:center;gap:8px;">
                    <span class="avatar-dot">${App.renderAvatarSvg(r.avatar_key)}</span>
                    <div>
                        <strong style="font-size:13px;">${Catalog.escape(r.username)}</strong>
                        <div class="muted-text" style="font-size:11px;">${Catalog.escape(r.plan_name)}</div>
                    </div>
                </div>
                <div style="display:flex;gap:5px;">
                    <button class="btn btn-primary btn-sm" onclick="SocialStats.respondRequest(${r.request_id}, 'accepted')">Accept</button>
                    <button class="btn btn-ghost btn-sm" onclick="SocialStats.respondRequest(${r.request_id}, 'dismissed')">Dismiss</button>
                </div>
            </div>
        `).join('') : `<p class="muted-text">No pending requests.</p>`;

        // Accepted Friends (with View Profile + Open Chat)
        const fBox = document.getElementById('friends-list');
        fBox.innerHTML = this.friendsCache.length ? this.friendsCache.map(f => `
            <div class="user-row clickable ${this.activeFriendId === f.friend_id ? 'active' : ''}"
                 onclick="SocialStats.openChat(${f.friend_id}, '${Catalog.escape(f.username)}', ${f.taste_match})">
                <div style="display:flex;align-items:center;gap:9px;min-width:0;">
                    <span class="avatar-dot">${App.renderAvatarSvg(f.avatar_key)}</span>
                    <div style="min-width:0;">
                        <strong style="font-size:13.5px;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${Catalog.escape(f.username)}</strong>
                        <div class="muted-text" style="font-size:11.5px;">Taste Match: ${f.taste_match}%</div>
                    </div>
                </div>
                <div style="display:flex;align-items:center;gap:5px;flex-shrink:0;">
                    <button type="button" class="btn btn-ghost btn-sm" onclick="event.stopPropagation(); SocialStats.openFriendProfile(${f.friend_id})">Profile</button>
                    ${f.unread_count > 0 ? `<span class="pill-count">${f.unread_count}</span>` : `<span class="meta-tag">Chat</span>`}
                </div>
            </div>
        `).join('') : `<p class="muted-text">No friends added yet.</p>`;

        // Discover Users
        const dBox = document.getElementById('discover-users-list');
        dBox.innerHTML = (data.discover || []).length ? data.discover.map(u => `
            <div class="user-row">
                <div style="display:flex;align-items:center;gap:8px;">
                    <span class="avatar-dot">${App.renderAvatarSvg(u.avatar_key)}</span>
                    <div>
                        <strong style="font-size:13px;">${Catalog.escape(u.username)}</strong>
                        <div class="muted-text" style="font-size:11px;">${Catalog.escape(u.plan_name)}</div>
                    </div>
                </div>
                <div style="display:flex;gap:5px;">
                    <button class="btn btn-ghost btn-sm" onclick="SocialStats.openFriendProfile(${u.id})">Profile</button>
                    <button class="btn btn-primary btn-sm" onclick="SocialStats.sendFriendRequest(${u.id})">+ Add</button>
                </div>
            </div>
        `).join('') : `<p class="muted-text">No other readers found.</p>`;

        this.populateModalFriendSelect();
    },

    async openFriendProfile(friendId) {
        const { data } = await App.api(`api/friends.php?action=profile&friend_id=${friendId}`);
        if (!data.ok) return App.toast(data.error || 'Could not load friend profile.');

        const p = data.profile;
        document.getElementById('fp-avatar').innerHTML = App.renderAvatarSvg(p.avatar_key);
        document.getElementById('fp-username').textContent = p.username;
        document.getElementById('fp-meta').textContent = `${p.plan_name} Plan • Taste Match: ${p.taste_match}%`;

        document.getElementById('fp-stats-row').innerHTML = `
            <div class="kpi-card"><span class="kpi-label">Finished</span><strong class="kpi-val">${data.counts.finished}</strong></div>
            <div class="kpi-card"><span class="kpi-label">Reading</span><strong class="kpi-val">${data.counts.reading}</strong></div>
            <div class="kpi-card"><span class="kpi-label">Pages Read</span><strong class="kpi-val">${data.stats.pages_read}</strong></div>
            <div class="kpi-card"><span class="kpi-label">Saved Quotes</span><strong class="kpi-val">${data.stats.quotes_count}</strong></div>
        `;

        const favMap = {};
        (data.favorites || []).forEach(f => { favMap[f.rank_position] = f; });
        document.getElementById('fp-top3-grid').innerHTML = [1, 2, 3].map(rank => {
            const fav = favMap[rank];
            if (!fav) {
                return `<div class="top3-slot"><div class="top3-info"><span class="top3-rank-pill">#${rank}</span><div class="muted-text" style="margin-top:4px;">Not pinned</div></div></div>`;
            }
            const coverSrc = Catalog.getCoverSrc(fav);
            const fallbackSrc = Catalog.buildFallbackCover(fav.title, fav.author);
            return `
                <div class="top3-slot filled">
                    <img src="${coverSrc}" alt="${Catalog.escape(fav.title)}" class="top3-cover-thumb"
                         onclick="App.closeModal('friend-profile-modal'); Reader.openBook(${fav.book_id});"
                         onload="if(this.naturalWidth<=2){Catalog.handleCoverFallback(this, '${fallbackSrc}');}"
                         onerror="Catalog.handleCoverFallback(this, '${fallbackSrc}');">
                    <div class="top3-info">
                        <span class="top3-rank-pill">#${rank} Favorite</span>
                        <div style="font-size:13.5px;font-weight:700;cursor:pointer;" onclick="App.closeModal('friend-profile-modal'); Reader.openBook(${fav.book_id});">${Catalog.escape(fav.title)}</div>
                        <div class="muted-text" style="font-size:12px;">${Catalog.escape(fav.author)}</div>
                    </div>
                </div>
            `;
        }).join('');

        document.getElementById('fp-shelf-counts').textContent =
            `Finished: ${data.counts.finished} • Reading: ${data.counts.reading} • TBR: ${data.counts.tbr}`;

        const booksBox = document.getElementById('fp-books-grid');
        booksBox.innerHTML = (data.books || []).length
            ? data.books.map(b => {
                Catalog.booksCache[b.book_id] = { id: b.book_id, title: b.title, author: b.author, genre: b.genre, page_count: b.page_count, cover_url: b.cover_url };
                const coverSrc = Catalog.getCoverSrc(b);
                const fallbackSrc = Catalog.buildFallbackCover(b.title, b.author);
                return `
                    <div class="author-book-mini" onclick="App.closeModal('friend-profile-modal'); Reader.openBook(${b.book_id});">
                        <img src="${coverSrc}" alt="${Catalog.escape(b.title)}"
                             onload="if(this.naturalWidth<=2){Catalog.handleCoverFallback(this, '${fallbackSrc}');}"
                             onerror="Catalog.handleCoverFallback(this, '${fallbackSrc}');">
                        <div style="min-width:0;">
                            <strong style="font-size:12.5px;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${Catalog.escape(b.title)}</strong>
                            <div class="muted-text" style="font-size:11px;">${Catalog.escape(b.author)}</div>
                            <span class="meta-tag" style="margin-top:4px;display:inline-block;">${Catalog.escape(b.status.toUpperCase())}</span>
                        </div>
                    </div>
                `;
            }).join('')
            : `<p class="muted-text">No books on shelves yet.</p>`;

        const chatBtn = document.getElementById('fp-open-chat-btn');
        chatBtn.onclick = () => {
            App.closeModal('friend-profile-modal');
            App.switchTab('friends');
            this.openChat(p.id, p.username, p.taste_match);
        };

        App.openModal('friend-profile-modal');
    },

    populateModalFriendSelect() {
        const sel = document.getElementById('modal-friend-select');
        if (!sel) return;
        sel.innerHTML = `<option value="">Choose friend...</option>` +
            this.friendsCache.map(f => `<option value="${f.friend_id}">${Catalog.escape(f.username)}</option>`).join('');
    },

    async sendFriendRequest(targetUserId) {
        const { data } = await App.api('api/friends.php', {
            method: 'POST',
            body: JSON.stringify({ action: 'send_request', target_user_id: targetUserId })
        });
        if (!data.ok) return App.toast(data.error || 'Could not send request.');
        App.toast(data.message);
        this.loadFriends();
    },

    async respondRequest(requestId, decision) {
        const { data } = await App.api('api/friends.php', {
            method: 'POST',
            body: JSON.stringify({ action: 'respond_request', request_id: requestId, decision })
        });
        if (!data.ok) return App.toast(data.error || 'Action failed.');
        App.toast(data.message);
        this.loadFriends();
    },

    async openChat(friendId, username, tasteMatch) {
        this.activeFriendId = friendId;
        document.getElementById('chat-empty-state').classList.add('hidden');
        document.getElementById('chat-active-box').classList.remove('hidden');
        document.getElementById('chat-friend-name').textContent = username;
        document.getElementById('chat-taste-badge').textContent = `Taste Match: ${tasteMatch}%`;

        const { data } = await App.api(`api/friends.php?action=messages&friend_id=${friendId}`);
        if (!data.ok) return;

        const stream = document.getElementById('chat-messages-stream');
        if (!data.messages.length) {
            stream.innerHTML = `<p class="muted-text" style="text-align:center;margin:auto;">Start a conversation or recommend a book below!</p>`;
            return;
        }

        stream.innerHTML = data.messages.map(m => {
            const isMine = Number(m.sender_id) === Number(App.user.id);
            const recHtml = m.rec_book_id ? `
                <div class="chat-rec-card" onclick="Reader.openBook(${m.rec_book_id})">
                    <strong>Recommended Book:</strong> ${Catalog.escape(m.rec_book_title)}<br>
                    <span>by ${Catalog.escape(m.rec_book_author)} (${Catalog.escape(m.rec_book_genre)})</span>
                </div>
            ` : '';
            return `
                <div class="chat-bubble ${isMine ? 'mine' : ''}">
                    <div>${Catalog.escape(m.message)}</div>
                    ${recHtml}
                </div>
            `;
        }).join('');
        stream.scrollTop = stream.scrollHeight;
        this.loadFriends();
    },

    async sendChatMessage() {
        if (!this.activeFriendId) return;
        const input = document.getElementById('chat-message-input');
        const bookSel = document.getElementById('chat-rec-book-select');
        const message = input.value.trim();
        const recBookId = bookSel.value ? parseInt(bookSel.value, 10) : null;

        if (!message && !recBookId) return;

        const { data } = await App.api('api/friends.php', {
            method: 'POST',
            body: JSON.stringify({
                action: 'send_message',
                friend_id: this.activeFriendId,
                recommended_book_id: recBookId,
                message
            })
        });

        if (!data.ok) return App.toast(data.error || 'Message failed.');
        input.value = '';
        bookSel.value = '';
        const name = document.getElementById('chat-friend-name').textContent;
        const matchText = document.getElementById('chat-taste-badge').textContent.replace(/\D/g, '') || '50';
        this.openChat(this.activeFriendId, name, matchText);
    },

    async recommendFromModal() {
        if (!Reader.currentBook) return;
        const friendId = parseInt(document.getElementById('modal-friend-select').value || '0', 10);
        if (!friendId) return App.toast('Select a friend first.');

        const { data } = await App.api('api/friends.php', {
            method: 'POST',
            body: JSON.stringify({
                action: 'send_message',
                friend_id: friendId,
                recommended_book_id: Reader.currentBook.id,
                message: `I think you would love "${Reader.currentBook.title}"!`
            })
        });
        if (!data.ok) return App.toast(data.error || 'Could not send recommendation.');
        App.toast(data.message);
    },

    // =========================================================================
    // 2. ANALYTICS, VOCABULARY BANK & HTML5 CANVAS QUOTE GENERATOR
    // =========================================================================
    async loadAnalytics() {
        if (!App.user) return;
        const [{ data: stats }, { data: vocab }] = await Promise.all([
            App.api('api/analytics.php'),
            App.api('api/reader.php?action=vocabulary')
        ]);

        if (stats.ok) {
            document.getElementById('kpi-tbr').textContent = stats.kpis.tbr;
            document.getElementById('kpi-reading').textContent = stats.kpis.reading;
            document.getElementById('kpi-finished').textContent = stats.kpis.finished;
            document.getElementById('kpi-pages').textContent = stats.kpis.pages_completed;
            document.getElementById('kpi-quotes').textContent = stats.kpis.quotes_saved;
            document.getElementById('kpi-vocab').textContent = stats.kpis.vocab_saved;

            this.renderGenreDistribution(stats.genres || []);
            this.renderMonthlyPace(stats.monthly_pace || []);
            this.quotesCache = stats.quotes || [];
            this.populateQuoteSelect();
        }

        if (vocab.ok) {
            this.renderVocabularyBank(vocab.words || []);
        }
    },

    renderGenreDistribution(genres) {
        const box = document.getElementById('genre-bars-container');
        if (!genres.length) {
            box.innerHTML = `<p class="muted-text">Add books to your shelves to view genre distribution.</p>`;
            return;
        }
        const palette = [
            'linear-gradient(90deg,#0284c7,#38bdf8)',
            'linear-gradient(90deg,#7c3aed,#c084fc)',
            'linear-gradient(90deg,#059669,#34d399)',
            'linear-gradient(90deg,#d97706,#fbbf24)',
            'linear-gradient(90deg,#e11d48,#fb7185)',
            'linear-gradient(90deg,#0d9488,#2dd4bf)'
        ];
        const maxCount = Math.max(...genres.map(g => Number(g.book_count)), 1);
        box.innerHTML = genres.map((g, i) => {
            const pct = Math.round((Number(g.book_count) / maxCount) * 100);
            const grad = palette[i % palette.length];
            return `
                <div class="genre-bar-row">
                    <div class="genre-bar-top">
                        <strong>${Catalog.escape(g.genre)}</strong>
                        <span>${g.book_count} books (${g.total_pages}p)</span>
                    </div>
                    <div class="genre-bar-track"><div class="genre-bar-fill" style="width:${pct}%;background:${grad};"></div></div>
                </div>
            `;
        }).join('');
    },

    renderMonthlyPace(pace) {
        const box = document.getElementById('monthly-pace-container');
        if (!pace.length) {
            box.innerHTML = `<p class="muted-text">Log reading pages to visualize your monthly reading pace.</p>`;
            return;
        }
        const pacePalette = [
            'linear-gradient(180deg,#38bdf8,#0284c7)',
            'linear-gradient(180deg,#a78bfa,#7c3aed)',
            'linear-gradient(180deg,#34d399,#059669)',
            'linear-gradient(180deg,#fbbf24,#d97706)',
            'linear-gradient(180deg,#fb7185,#e11d48)',
            'linear-gradient(180deg,#2dd4bf,#0d9488)'
        ];
        const maxPages = Math.max(...pace.map(p => Number(p.pages_read)), 1);
        box.innerHTML = pace.map((p, i) => {
            const heightPct = Math.max(10, Math.round((Number(p.pages_read) / maxPages) * 100));
            const grad = pacePalette[i % pacePalette.length];
            return `
                <div class="pace-col">
                    <span class="pace-num">${p.pages_read}p</span>
                    <div class="pace-bar" style="height:${heightPct}%;background:${grad};"></div>
                    <span class="pace-label">${Catalog.escape(p.month_label)}</span>
                </div>
            `;
        }).join('');
    },

    renderVocabularyBank(words) {
        const box = document.getElementById('vocab-list-container');
        if (!words.length) {
            box.innerHTML = `<p class="muted-text">No saved vocabulary words yet. Highlight a word while reading to build your bank.</p>`;
            return;
        }
        box.innerHTML = words.map(w => `
            <div class="user-row">
                <div>
                    <strong>${Catalog.escape(w.word)}</strong> &rarr; <span>${Catalog.escape(w.translation)}</span>
                    ${w.book_title ? `<div class="muted-text" style="font-size:11px;">from ${Catalog.escape(w.book_title)}</div>` : ''}
                </div>
                <button class="btn-link" onclick="SocialStats.deleteWord(${w.id})">Remove</button>
            </div>
        `).join('');
    },

    async deleteWord(wordId) {
        await App.api('api/reader.php', {
            method: 'POST',
            body: JSON.stringify({ action: 'delete_word', word_id: wordId })
        });
        this.loadAnalytics();
    },

    populateQuoteSelect() {
        const sel = document.getElementById('quote-select-box');
        sel.innerHTML = this.quotesCache.length
            ? this.quotesCache.map((q, idx) => `<option value="${idx}">${Catalog.escape(q.book_title)} — “${Catalog.escape(q.quote_text.slice(0, 42))}...”</option>`).join('')
            : `<option value="">Save a quote in the book reader first...</option>`;
        this.renderQuoteCanvas();
    },

    renderQuoteCanvas() {
        const canvas = document.getElementById('quote-canvas');
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        const W = canvas.width;
        const H = canvas.height;
        const style = document.getElementById('quote-bg-style')?.value || 'nordic';
        const idx = document.getElementById('quote-select-box')?.value;
        const item = (idx !== '' && this.quotesCache[idx]) ? this.quotesCache[idx] : {
            quote_text: 'A room without books is like a body without a soul.',
            book_title: 'ReadVerse Quote Studio',
            book_author: 'Your Personal Library'
        };

        const palettes = {
            nordic:   { bg1: '#0369a1', bg2: '#0f172a', glow: 'rgba(56,189,248,0.28)', text: '#ffffff', sub: '#bae6fd', accent: '#38bdf8' },
            midnight: { bg1: '#1e1b4b', bg2: '#090d16', glow: 'rgba(129,140,248,0.26)', text: '#f8fafc', sub: '#c7d2fe', accent: '#818cf8' },
            royal:    { bg1: '#92400e', bg2: '#1c1917', glow: 'rgba(251,191,36,0.25)', text: '#fef3c7', sub: '#fde68a', accent: '#fbbf24' },
            emerald:  { bg1: '#065f46', bg2: '#022c22', glow: 'rgba(52,211,153,0.26)', text: '#ecfdf5', sub: '#a7f3d0', accent: '#34d399' },
            crimson:  { bg1: '#9f1239', bg2: '#1f0710', glow: 'rgba(251,113,133,0.25)', text: '#fff1f2', sub: '#fecdd3', accent: '#fb7185' }
        };
        const pal = palettes[style] || palettes.nordic;

        // 1. Rich diagonal background gradient
        const grad = ctx.createLinearGradient(0, 0, W, H);
        grad.addColorStop(0, pal.bg1);
        grad.addColorStop(1, pal.bg2);
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, W, H);

        // 2. Soft ambient radial spotlight
        const rad = ctx.createRadialGradient(W * 0.2, H * 0.18, 20, W * 0.2, H * 0.18, W * 0.65);
        rad.addColorStop(0, pal.glow);
        rad.addColorStop(1, 'transparent');
        ctx.fillStyle = rad;
        ctx.fillRect(0, 0, W, H);

        // 3. Subtle inner editorial frame
        ctx.strokeStyle = 'rgba(255,255,255,0.18)';
        ctx.lineWidth = 2;
        ctx.strokeRect(32, 32, W - 64, H - 64);

        // 4. Stylized watermark quotation mark
        ctx.fillStyle = 'rgba(255,255,255,0.12)';
        ctx.font = 'bold 170px Georgia, serif';
        ctx.fillText('“', 64, 178);

        // 5. Crisp quote text wrapping
        ctx.fillStyle = pal.text;
        ctx.font = 'italic 38px "Playfair Display", Georgia, serif';
        const words = `“${item.quote_text}”`.split(' ');
        const lines = [];
        let line = '';
        for (const w of words) {
            const test = line + w + ' ';
            if (ctx.measureText(test).width > W - 180 && line !== '') {
                lines.push(line.trim());
                line = w + ' ';
                if (lines.length >= 5) break;
            } else {
                line = test;
            }
        }
        if (lines.length < 5 && line.trim()) lines.push(line.trim());

        let y = 165;
        for (const ln of lines) {
            ctx.fillText(ln, 96, y);
            y += 54;
        }

        // 6. Accent divider bar
        ctx.fillStyle = pal.accent;
        ctx.fillRect(96, H - 128, 72, 4);

        // 7. Book title, author & ReadVerse Studio badge
        ctx.fillStyle = pal.sub;
        ctx.font = 'bold 24px "Plus Jakarta Sans", sans-serif';
        ctx.fillText(`${item.book_title} — ${item.book_author}`, 96, H - 82);

        ctx.fillStyle = 'rgba(255,255,255,0.55)';
        ctx.font = 'bold 18px "Plus Jakarta Sans", sans-serif';
        ctx.fillText('READVERSE • QUOTE STUDIO', W - 340, H - 82);
    },

    downloadQuotePng() {
        const canvas = document.getElementById('quote-canvas');
        const link = document.createElement('a');
        link.download = 'readverse_quote_card.png';
        link.href = canvas.toDataURL('image/png');
        link.click();
    }
};