const Catalog = {
    page: 1,
    query: '',
    selectedGenres: [],
    allGenres: [],
    loading: false,
    hasMore: true,
    requestSeq: 0,
    booksCache: {},
    highlightsData: null,
    activeHighlightTab: 'trending',
    draggedBookId: null,
    pickerTargetRank: 1,
    pickerTimer: null,

    init() {
        const input = document.getElementById('catalog-search-input');
        const clearBtn = document.getElementById('clear-search-btn');
        let timer = null;
        input?.addEventListener('input', () => {
            clearBtn?.classList.toggle('hidden', input.value.trim() === '');
            clearTimeout(timer);
            timer = setTimeout(() => this.resetAndSearch(), 320);
        });

        const sentinel = document.getElementById('scroll-sentinel');
        const observer = new IntersectionObserver((entries) => {
            if (entries[0].isIntersecting && !this.loading && this.hasMore) {
                this.fetchBooks(false);
            }
        }, { rootMargin: '220px' });

        if (sentinel) observer.observe(sentinel);
        this.fetchBooks(true);
    },

    clearSearch() {
        const input = document.getElementById('catalog-search-input');
        const clearBtn = document.getElementById('clear-search-btn');
        if (input) input.value = '';
        clearBtn?.classList.add('hidden');
        this.resetAndSearch();
    },

    // Rich palette SVG Cover Fallback Generator
    buildFallbackCover(title, author) {
        const safeTitle = String(title || 'ReadVerse').slice(0, 24);
        const safeAuthor = String(author || 'Classic Edition').slice(0, 24);
        const palettes = [
            ['#1e293b', '#0f172a', '#93c5fd'],
            ['#3b0764', '#1e1b4b', '#d8b4fe'],
            ['#064e3b', '#022c22', '#6ee7b7'],
            ['#7c2d12', '#451a03', '#fdba74'],
            ['#881337', '#4c0519', '#fda4af'],
            ['#134e4a', '#042f2e', '#5eead4'],
        ];
        let hash = 0;
        for (let i = 0; i < safeTitle.length; i++) {
            hash = (hash * 31 + safeTitle.charCodeAt(i)) >>> 0;
        }
        const [c1, c2, accent] = palettes[hash % palettes.length];
        const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="300" height="440" viewBox="0 0 300 440">
            <defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="${c1}"/><stop offset="100%" stop-color="${c2}"/></linearGradient></defs>
            <rect width="300" height="440" fill="url(#g)"/>
            <rect x="20" y="20" width="260" height="400" rx="8" fill="none" stroke="rgba(255,255,255,0.28)" stroke-width="1.5"/>
            <text x="150" y="185" fill="#ffffff" font-family="Georgia,serif" font-size="20" font-weight="bold" text-anchor="middle">${safeTitle.replace(/[<>&'"]/g, '')}</text>
            <text x="150" y="225" fill="${accent}" font-family="sans-serif" font-size="13" text-anchor="middle">${safeAuthor.replace(/[<>&'"]/g, '')}</text>
            <text x="150" y="395" fill="rgba(255,255,255,0.55)" font-family="sans-serif" font-size="11" letter-spacing="3" text-anchor="middle">READVERSE</text>
        </svg>`;
        return 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(svg).replace(/'/g, '%27');
    },

    buildAuthorFallbackPhoto(name) {
        const initials = String(name || 'A').split(/\s+/).slice(0, 2).map(w => w.charAt(0).toUpperCase()).join('');
        const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="160" height="160" viewBox="0 0 160 160">
            <defs><linearGradient id="ag" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#0284c7"/><stop offset="100%" stop-color="#1e293b"/></linearGradient></defs>
            <rect width="160" height="160" rx="80" fill="url(#ag)"/>
            <text x="80" y="92" fill="#ffffff" font-family="Georgia,serif" font-size="52" font-weight="bold" text-anchor="middle">${initials.replace(/[<>&'"]/g, '')}</text>
        </svg>`;
        return 'data:image/svg+xml;charset=UTF-8,' + encodeURIComponent(svg).replace(/'/g, '%27');
    },

    getCoverSrc(book) {
        return book.cover_url ? book.cover_url : this.buildFallbackCover(book.title, book.author);
    },

    handleCoverFallback(img, fallbackSrc) {
        if (!img.dataset.triedMedium && img.src.includes('covers.openlibrary.org') && img.src.includes('-L.jpg')) {
            img.dataset.triedMedium = '1';
            img.src = img.src.replace('-L.jpg', '-M.jpg');
            return;
        }
        img.onload = null;
        img.onerror = null;
        img.src = fallbackSrc;
    },

    toggleCategoryDrawer(e) {
        e.stopPropagation();
        document.getElementById('category-drawer')?.classList.toggle('hidden');
    },

    toggleGenreSelection(genreName) {
        const idx = this.selectedGenres.indexOf(genreName);
        if (idx >= 0) {
            this.selectedGenres.splice(idx, 1);
        } else {
            this.selectedGenres.push(genreName);
        }
        this.updateCategoryUI();
        this.resetAndSearch();
    },

    clearCategories() {
        this.selectedGenres = [];
        this.updateCategoryUI();
        this.resetAndSearch();
    },

    updateCategoryUI() {
        const countBadge = document.getElementById('selected-cat-count');
        countBadge.textContent = this.selectedGenres.length;
        countBadge.classList.toggle('hidden', this.selectedGenres.length === 0);

        document.querySelectorAll('#category-checklist input[type="checkbox"]').forEach(cb => {
            cb.checked = this.selectedGenres.includes(cb.value);
        });

        const activeBar = document.getElementById('active-categories-bar');
        if (!this.selectedGenres.length) {
            activeBar.classList.add('hidden');
            activeBar.innerHTML = '';
        } else {
            activeBar.classList.remove('hidden');
            activeBar.innerHTML = this.selectedGenres.map(g => `
                <span class="cat-chip">
                    ${this.escape(g)}
                    <button type="button" data-genre="${this.escape(g)}" onclick="Catalog.toggleGenreSelection(this.dataset.genre)">&times;</button>
                </span>
            `).join('');
        }
    },

    renderCategoryChecklist(genres) {
        this.allGenres = genres;
        const box = document.getElementById('category-checklist');
        if (!box) return;
        box.innerHTML = genres.map(g => {
            const checked = this.selectedGenres.includes(g) ? 'checked' : '';
            return `
                <label class="cat-check-item">
                    <input type="checkbox" value="${this.escape(g)}" ${checked} onchange="Catalog.toggleGenreSelection(this.value)">
                    <span>${this.escape(g)}</span>
                </label>
            `;
        }).join('');
    },

    resetAndSearch() {
        const input = document.getElementById('catalog-search-input');
        this.query = input ? input.value.trim() : '';
        document.getElementById('clear-search-btn')?.classList.toggle('hidden', this.query === '');
        this.page = 1;
        this.hasMore = true;
        this.loading = false;
        document.getElementById('catalog-grid').innerHTML = '';
        this.fetchBooks(true);
    },

    async fetchBooks(isReset) {
        if (!isReset && this.loading) return;
        this.loading = true;
        const seq = ++this.requestSeq;
        const statusEl = document.getElementById('scroll-status-text');
        if (statusEl) statusEl.textContent = 'Loading books...';

        const genresParam = this.selectedGenres.join(',');
        const url = `api/books.php?action=list&q=${encodeURIComponent(this.query)}&genres=${encodeURIComponent(genresParam)}&page=${this.page}&limit=12`;
        const { data } = await App.api(url);

        if (seq !== this.requestSeq) return;

        this.loading = false;
        if (!data.ok) {
            if (statusEl) statusEl.textContent = data.error || 'Could not load books.';
            return;
        }

        if (data.auto_synced > 0) {
            App.toast(`Synced ${data.auto_synced} matching books from Open Library.`);
        }

        if (isReset && Array.isArray(data.genres)) {
            this.renderCategoryChecklist(data.genres);
        }

        // Author Spotlight Banner when searching an author
        const spotlight = document.getElementById('author-spotlight-banner');
        if (isReset && this.query && data.matched_author) {
            spotlight?.classList.remove('hidden');
            document.getElementById('spotlight-author-name').textContent = data.matched_author;
            document.getElementById('spotlight-author-btn').onclick = () => this.openAuthorModal(data.matched_author);
        } else if (isReset) {
            spotlight?.classList.add('hidden');
        }

        if (isReset && data.highlights) {
            this.highlightsData = data.highlights;
            this.renderHighlights();
        }

        const grid = document.getElementById('catalog-grid');
        if (isReset) grid.innerHTML = '';

        if (isReset && !data.books.length) {
            grid.innerHTML = `<div class="empty-state" style="grid-column:1/-1;"><h3>No matching books found</h3><p>Try a different title, author, or clear your category filters.</p></div>`;
        } else {
            data.books.forEach(book => {
                this.booksCache[book.id] = book;
                grid.appendChild(this.createBookCard(book));
            });
        }

        this.hasMore = Boolean(data.has_more);
        this.page += 1;

        if (statusEl) {
            statusEl.textContent = this.hasMore
                ? 'Scroll down to load more books automatically...'
                : 'End of catalog results.';
        }
    },

    createBookCard(book) {
        const card = document.createElement('article');
        card.className = 'book-card';
        card.onclick = () => Reader.openBook(book.id);
        const coverSrc = this.getCoverSrc(book);
        const fallbackSrc = this.buildFallbackCover(book.title, book.author);

        card.innerHTML = `
            <div class="book-cover-wrap">
                <img src="${coverSrc}" alt="${this.escape(book.title)}" decoding="async"
                     onload="if(this.naturalWidth<=2){Catalog.handleCoverFallback(this, '${fallbackSrc}');}"
                     onerror="Catalog.handleCoverFallback(this, '${fallbackSrc}');">
            </div>
            <div class="book-card-body">
                <div>
                    <div class="book-title">${this.escape(book.title)}</div>
                    <span class="book-author-link" data-author="${this.escape(book.author)}"
                          onclick="event.stopPropagation(); Catalog.openAuthorModal(this.dataset.author);">${this.escape(book.author)}</span>
                    <div class="book-meta-tags">
                        ${book.avg_rating ? `<span class="meta-tag rating-tag">★ ${book.avg_rating}</span>` : ''}
                        <span class="meta-tag">${this.escape(book.genre || 'Fiction')}</span>
                        ${book.publish_year ? `<span class="meta-tag">${book.publish_year}</span>` : ''}
                        <span class="meta-tag">${book.page_count}p</span>
                    </div>
                </div>
                <div class="book-card-actions">
                    <button type="button" class="btn btn-primary btn-sm" style="flex:1" onclick="event.stopPropagation(); Reader.openBook(${book.id})">Open</button>
                    <button type="button" class="btn btn-ghost btn-sm" onclick="event.stopPropagation(); Catalog.setShelfStatus(${book.id}, 'tbr')">+ TBR</button>
                </div>
            </div>
        `;
        return card;
    },

    async openAuthorModal(authorName) {
        if (!authorName) return;
        const fallbackPhoto = this.buildAuthorFallbackPhoto(authorName);
        const photoEl = document.getElementById('author-modal-photo');
        photoEl.onload = null;
        photoEl.onerror = null;
        photoEl.src = fallbackPhoto;

        document.getElementById('author-modal-name').textContent = authorName;
        document.getElementById('author-modal-dates').textContent = 'Syncing author profile & bibliography...';
        document.getElementById('author-modal-bio').textContent = 'Loading biography and works from Open Library...';
        document.getElementById('author-progress-label').textContent = 'Calculating...';
        document.getElementById('author-progress-fill').style.width = '0%';
        document.getElementById('author-books-count').textContent = '';
        document.getElementById('author-books-grid').innerHTML = '<p class="muted-text">Loading books...</p>';

        App.openModal('author-modal');

        const { data } = await App.api(`api/books.php?action=author&name=${encodeURIComponent(authorName)}`);
        if (!data.ok) {
            document.getElementById('author-modal-bio').textContent = 'Could not load author details.';
            return;
        }

        const au = data.author;
        const st = data.stats;

        document.getElementById('author-modal-name').textContent = au.name;
        const dates = [au.birth_date ? `b. ${au.birth_date}` : '', au.death_date ? `d. ${au.death_date}` : ''].filter(Boolean).join(' • ');
        document.getElementById('author-modal-dates').textContent = dates || `${st.total_books} cataloged works`;
        document.getElementById('author-modal-bio').textContent = au.bio;

        if (au.photo_url) {
            photoEl.onload = () => { if (photoEl.naturalWidth <= 2) { photoEl.onerror = null; photoEl.src = fallbackPhoto; } };
            photoEl.onerror = () => { photoEl.onerror = null; photoEl.src = fallbackPhoto; };
            photoEl.src = au.photo_url;
        }

        document.getElementById('author-progress-label').textContent =
            `${st.finished_count} / ${st.total_books} books read (${st.read_percent}%)`;
        document.getElementById('author-progress-fill').style.width = `${st.read_percent}%`;
        document.getElementById('author-books-count').textContent =
            `${st.total_books} books • Reading: ${st.reading_count} • TBR: ${st.tbr_count}`;

        const grid = document.getElementById('author-books-grid');
        grid.innerHTML = data.books.length ? data.books.map(b => {
            this.booksCache[b.id] = b;
            const coverSrc = this.getCoverSrc(b);
            const fallbackSrc = this.buildFallbackCover(b.title, b.author);
            return `
                <div class="author-book-mini" onclick="App.closeModal('author-modal'); Reader.openBook(${b.id});">
                    <img src="${coverSrc}" alt="${this.escape(b.title)}"
                         onload="if(this.naturalWidth<=2){Catalog.handleCoverFallback(this, '${fallbackSrc}');}"
                         onerror="Catalog.handleCoverFallback(this, '${fallbackSrc}');">
                    <div style="min-width:0;">
                        <strong style="font-size:12.5px;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${this.escape(b.title)}</strong>
                        <div class="muted-text" style="font-size:11px;">${b.publish_year || ''} • ${b.page_count}p</div>
                        ${b.shelf_status ? `<span class="meta-tag" style="margin-top:4px;display:inline-block;">${this.escape(b.shelf_status.toUpperCase())}</span>` : ''}
                    </div>
                </div>
            `;
        }).join('') : `<p class="muted-text">No books found for this author.</p>`;
    },



    toggleToolbarPanel(panelName) {
        const hlBox = document.getElementById('discover-highlights');
        const recBox = document.getElementById('recommendations-section');
        const btnHl = document.getElementById('btn-toggle-highlights');
        const btnRec = document.getElementById('btn-toggle-recs');

        if (panelName === 'highlights') {
            const willShow = hlBox?.classList.contains('hidden');
            hlBox?.classList.toggle('hidden', !willShow);
            btnHl?.classList.toggle('active', willShow);
            if (willShow) {
                recBox?.classList.add('hidden');
                btnRec?.classList.remove('active');
            }
        } else if (panelName === 'recommendations') {
            if (!App.user) return App.openModal('auth-modal');
            const willShow = recBox?.classList.contains('hidden');
            recBox?.classList.toggle('hidden', !willShow);
            btnRec?.classList.toggle('active', willShow);
            if (willShow) {
                hlBox?.classList.add('hidden');
                btnHl?.classList.remove('active');
            }
        }
    },

    switchHighlightTab(tabName) {
        this.activeHighlightTab = tabName;
        document.querySelectorAll('.hl-tab').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.hl === tabName);
        });
        this.renderHighlights();
    },

    renderHighlights() {
        const grid = document.getElementById('highlights-grid');
        if (!grid || !this.highlightsData) return;

        if (this.activeHighlightTab === 'famous_authors') {
            const authors = this.highlightsData.famous_authors || [];
            grid.innerHTML = authors.map(a => `
                <div class="user-row clickable" data-author="${this.escape(a.author)}" onclick="Catalog.openAuthorModal(this.dataset.author)">
                    <div>
                        <strong style="font-size:13px;">${this.escape(a.author)}</strong>
                        <div class="muted-text" style="font-size:11.5px;">${a.book_count} featured work${Number(a.book_count) > 1 ? 's' : ''}</div>
                    </div>
                    <span class="meta-tag">Profile</span>
                </div>
            `).join('');
            return;
        }

        const list = this.highlightsData[this.activeHighlightTab] || [];
        grid.innerHTML = list.map(b => {
            this.booksCache[b.id] = b;
            return `
                <div class="user-row clickable" onclick="Reader.openBook(${b.id})">
                    <div style="min-width:0;">
                        <strong style="font-size:13px;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${this.escape(b.title)}</strong>
                        <div class="muted-text" style="font-size:11.5px;">${this.escape(b.author)} &bull; ${this.escape(b.genre)}</div>
                    </div>
                    <span class="meta-tag">Open</span>
                </div>
            `;
        }).join('');
    },

    async loadRecommendations() {
        if (!App.user) return;
        const { data } = await App.api('api/books.php?action=recommendations');
        const section = document.getElementById('recommendations-section');
        const grid = document.getElementById('recommendations-grid');
        if (!data.ok || !data.recommendations.length) {
            section?.classList.add('hidden');
            return;
        }
        if (data.matched_genres?.length) {
            document.getElementById('rec-subtitle').textContent = `Matched from your top genres: ${data.matched_genres.join(', ')}`;
        }
        grid.innerHTML = data.recommendations.slice(0, 5).map(b => {
            this.booksCache[b.id] = b;
            return `
                <div class="user-row clickable" onclick="Reader.openBook(${b.id})">
                    <div>
                        <strong style="font-size:13px;">${this.escape(b.title)}</strong>
                        <div class="muted-text" style="font-size:11.5px;">${this.escape(b.author)} &bull; ${this.escape(b.genre)}</div>
                    </div>
                    <span class="meta-tag">Open</span>
                </div>
            `;
        }).join('');
    },

    async setShelfStatus(bookId, status) {
        if (!App.user) return App.openModal('auth-modal');
        const { data } = await App.api('api/shelf.php', {
            method: 'POST',
            body: JSON.stringify({ action: 'upsert', book_id: bookId, status })
        });
        if (!data.ok) return App.toast(data.error || 'Could not update shelf.');
        App.toast(`Added to ${status.toUpperCase()} shelf.`);
        this.loadShelves();
        this.loadRecommendations();
    },

    async logReadingPages(bookId, pagesRead = 15) {
        const { data } = await App.api('api/shelf.php', {
            method: 'POST',
            body: JSON.stringify({ action: 'progress', book_id: bookId, pages_read: pagesRead })
        });
        if (!data.ok) return App.toast(data.error || 'Progress update failed.');
        App.toast(`Logged +${pagesRead} pages (${data.current_page}/${data.page_count}).`);
        this.loadShelves();
    },

    async removeFromShelf(bookId) {
        await App.api('api/shelf.php', {
            method: 'POST',
            body: JSON.stringify({ action: 'remove', book_id: bookId })
        });
        this.loadShelves();
    },

    openTop3Picker(rankPosition) {
        if (!App.user) return App.openModal('auth-modal');
        this.pickerTargetRank = rankPosition;
        document.getElementById('picker-modal-title').textContent = `Select Book for Top #${rankPosition}`;
        const input = document.getElementById('top3-picker-search');
        input.value = '';
        App.openModal('top3-picker-modal');
        this.searchTop3Picker();
    },

    searchTop3Picker() {
        clearTimeout(this.pickerTimer);
        this.pickerTimer = setTimeout(async () => {
            const q = document.getElementById('top3-picker-search').value.trim();
            const { data } = await App.api(`api/books.php?action=list&q=${encodeURIComponent(q)}&page=1&limit=10`);
            const box = document.getElementById('top3-picker-results');
            if (!data.ok || !data.books.length) {
                box.innerHTML = `<p class="muted-text">No matching books found.</p>`;
                return;
            }
            box.innerHTML = data.books.map(b => {
                this.booksCache[b.id] = b;
                return `
                    <div class="user-row">
                        <div style="display:flex;align-items:center;gap:10px;">
                            <img src="${this.getCoverSrc(b)}" alt="" style="width:36px;height:52px;object-fit:cover;border-radius:5px;"
                                 onload="if(this.naturalWidth<=2){Catalog.handleCoverFallback(this, '${this.buildFallbackCover(b.title, b.author)}');}"
                                 onerror="Catalog.handleCoverFallback(this, '${this.buildFallbackCover(b.title, b.author)}');">
                            <div>
                                <strong style="font-size:13px;">${this.escape(b.title)}</strong>
                                <div class="muted-text" style="font-size:11.5px;">${this.escape(b.author)}</div>
                            </div>
                        </div>
                        <button class="btn btn-primary btn-sm" onclick="Catalog.pinFavorite(${b.id}, ${this.pickerTargetRank}); App.closeModal('top3-picker-modal');">
                            Set #${this.pickerTargetRank}
                        </button>
                    </div>
                `;
            }).join('');
        }, 220);
    },

    async pinFavorite(bookId, rankPosition) {
        if (!App.user) return App.openModal('auth-modal');
        const { data } = await App.api('api/shelf.php', {
            method: 'POST',
            body: JSON.stringify({ action: 'set_favorite', book_id: bookId, rank_position: rankPosition })
        });
        if (!data.ok) return App.toast(data.error || 'Could not pin favorite.');
        App.toast(data.message);
        this.loadShelves();
    },

    async removeFavorite(rankPosition) {
        const { data } = await App.api('api/shelf.php', {
            method: 'POST',
            body: JSON.stringify({ action: 'remove_favorite', rank_position: rankPosition })
        });
        if (data.ok) {
            App.toast(data.message);
            this.loadShelves();
        }
    },

    async loadShelves() {
        if (!App.user) return;
        const { data } = await App.api('api/shelf.php');
        if (!data.ok) return;

        const { tbr, reading, finished } = data.shelves;
        [...tbr, ...reading, ...finished].forEach(b => {
            this.booksCache[b.book_id] = { id: b.book_id, title: b.title, author: b.author, genre: b.genre, page_count: b.page_count, cover_url: b.cover_url };
        });

        const total = tbr.length + reading.length + finished.length;
        document.getElementById('shelf-total-badge').textContent = total;
        document.getElementById('count-tbr').textContent = tbr.length;
        document.getElementById('count-reading').textContent = reading.length;
        document.getElementById('count-finished').textContent = finished.length;

        this.renderShelfColumn('shelf-list-tbr', tbr);
        this.renderShelfColumn('shelf-list-reading', reading);
        this.renderShelfColumn('shelf-list-finished', finished);
        this.renderTop3Favorites(data.favorites || []);

        const allUserBooks = [...reading, ...finished, ...tbr];
        const select = document.getElementById('chat-rec-book-select');
        if (select) {
            select.innerHTML = `<option value="">Attach a book recommendation (optional)...</option>` +
                allUserBooks.map(b => `<option value="${b.book_id}">${this.escape(b.title)} — ${this.escape(b.author)}</option>`).join('');
        }
    },

    renderShelfColumn(containerId, items) {
        const container = document.getElementById(containerId);
        if (!items.length) {
            container.innerHTML = `<p class="muted-text" style="text-align:center;padding:24px 8px;">Drag books here</p>`;
            return;
        }
        container.innerHTML = items.map(item => {
            const pct = Math.min(100, Math.round((item.current_page / Math.max(1, item.page_count)) * 100));
            return `
                <div class="shelf-item-card" draggable="true" ondragstart="Catalog.startDrag(${item.book_id})">
                    <div style="display:flex;justify-content:space-between;gap:6px;">
                        <strong style="font-size:13.5px;cursor:pointer;" onclick="Reader.openBook(${item.book_id})">${this.escape(item.title)}</strong>
                        <button class="btn-link" onclick="Catalog.removeFromShelf(${item.book_id})">&times;</button>
                    </div>
                    <span class="book-author-link" style="font-size:12px;" data-author="${this.escape(item.author)}" onclick="Catalog.openAuthorModal(this.dataset.author)">${this.escape(item.author)}</span>
                    <div class="progress-bar-bg"><div class="progress-bar-fill" style="width:${pct}%"></div></div>
                    <div style="display:flex;justify-content:space-between;align-items:center;font-size:11.5px;">
                        <span>${item.current_page} / ${item.page_count}p (${pct}%)</span>
                        <div style="display:flex;gap:4px;">
                            ${item.status !== 'finished' ? `<button class="btn btn-ghost btn-sm" onclick="Catalog.logReadingPages(${item.book_id}, 15)">+15p</button>` : ''}
                            <button class="btn btn-ghost btn-sm" onclick="Reader.openBook(${item.book_id})">Read</button>
                        </div>
                    </div>
                </div>
            `;
        }).join('');
    },

    renderTop3Favorites(favorites) {
        const grid = document.getElementById('top3-grid');
        const map = {};
        favorites.forEach(f => { map[f.rank_position] = f; });

        grid.innerHTML = [1, 2, 3].map(rank => {
            const fav = map[rank];
            if (!fav) {
                return `
                    <div class="top3-slot">
                        <div class="top3-info">
                            <span class="top3-rank-pill">Rank #${rank}</span>
                            <div class="muted-text" style="margin-top:4px;">Empty showcase slot</div>
                            <div class="top3-actions">
                                <button class="btn btn-primary btn-sm" onclick="Catalog.openTop3Picker(${rank})">+ Add Book</button>
                            </div>
                        </div>
                    </div>
                `;
            }
            this.booksCache[fav.book_id] = { id: fav.book_id, title: fav.title, author: fav.author, genre: fav.genre, cover_url: fav.cover_url, page_count: fav.page_count || 250 };
            const coverSrc = this.getCoverSrc(fav);
            const fallbackSrc = this.buildFallbackCover(fav.title, fav.author);
            return `
                <div class="top3-slot filled">
                    <img src="${coverSrc}" alt="${this.escape(fav.title)}" class="top3-cover-thumb"
                         onclick="Reader.openBook(${fav.book_id})"
                         onload="if(this.naturalWidth<=2){Catalog.handleCoverFallback(this, '${fallbackSrc}');}"
                         onerror="Catalog.handleCoverFallback(this, '${fallbackSrc}');">
                    <div class="top3-info">
                        <span class="top3-rank-pill">#${rank} Favorite</span>
                        <div style="font-size:14.5px;font-weight:700;cursor:pointer;" onclick="Reader.openBook(${fav.book_id})">${this.escape(fav.title)}</div>
                        <span class="book-author-link" style="font-size:12px;" data-author="${this.escape(fav.author)}" onclick="Catalog.openAuthorModal(this.dataset.author)">${this.escape(fav.author)}</span>
                        <div class="top3-actions">
                            <button class="btn btn-ghost btn-sm" onclick="Catalog.openTop3Picker(${rank})">Change</button>
                            <button class="btn btn-ghost btn-sm" style="color:#ef4444;" onclick="Catalog.removeFavorite(${rank})">Remove</button>
                        </div>
                    </div>
                </div>
            `;
        }).join('');
        const profGrid = document.getElementById('profile-top3-grid');
        if (profGrid) {
            profGrid.innerHTML = grid.innerHTML;
        }
    },

    startDrag(bookId) { this.draggedBookId = bookId; },
    allowDrop(e) { e.preventDefault(); },
    handleDrop(e, targetStatus) {
        e.preventDefault();
        if (this.draggedBookId) {
            this.setShelfStatus(this.draggedBookId, targetStatus);
            this.draggedBookId = null;
        }
    },

    async submitCsvImport(e) {
        e.preventDefault();
        const fileInput = document.getElementById('import-csv-file');
        const platform = document.getElementById('import-platform').value;
        if (!fileInput.files.length) return;

        const formData = new FormData();
        formData.append('platform', platform);
        formData.append('csv_file', fileInput.files[0]);

        const { data } = await App.api('api/import.php', {
            method: 'POST',
            body: formData
        });

        if (!data.ok) return App.toast(data.error || 'Import failed.');
        App.closeModal('import-modal');
        fileInput.value = '';
        App.toast(data.message);
        this.loadShelves();
        this.resetAndSearch();
    },

    escape(str) {
        return String(str ?? '').replace(/[&<>"']/g, m => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[m]));
    }
};