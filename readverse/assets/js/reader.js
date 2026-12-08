const Reader = {
    currentBook: null,
    openSeq: 0,
    karaokeTimer: null,
    sleepTimerId: null,
    audioCtx: null,
    activeSoundNode: null,
    activeSoundType: null,
    splitActive: false,

    hasPlanFeature(flagName) {
        return Boolean(App.user && Number(App.user[flagName]) === 1);
    },

    getTargetLang() {
        return document.getElementById('reader-target-lang')?.value || 'az';
    },

    getTargetLangName() {
        const sel = document.getElementById('reader-target-lang');
        return sel ? sel.options[sel.selectedIndex].text : 'Azerbaijani';
    },

    populateBookHeader(book) {
        this.currentBook = book;
        document.getElementById('modal-book-title').textContent = book.title;
        document.getElementById('modal-book-meta').innerHTML =
            `<span class="book-author-link" data-author="${Catalog.escape(book.author)}" onclick="Reader.closeBookModal(); Catalog.openAuthorModal(this.dataset.author);">${Catalog.escape(book.author)}</span> &bull; ${Catalog.escape(book.genre || 'Fiction')} &bull; ${book.page_count || 250} pages${book.avg_rating ? ` &bull; <span class="review-stars">★ ${book.avg_rating}</span>` : ''}`;

        const coverEl = document.getElementById('modal-book-cover');
        const fallbackSrc = Catalog.buildFallbackCover(book.title, book.author);
        coverEl.onload = () => { if (coverEl.naturalWidth <= 2) { Catalog.handleCoverFallback(coverEl, fallbackSrc); } };
        coverEl.onerror = () => { Catalog.handleCoverFallback(coverEl, fallbackSrc); };
        coverEl.src = Catalog.getCoverSrc(book);

        const planName = App.user ? App.user.plan_name : 'Free';
        document.getElementById('audio-tier-hint').textContent = `Current Tier: ${planName}`;
    },

    async openBook(bookId) {
        const seq = ++this.openSeq;
        this.splitActive = false;
        document.getElementById('reader-panes').classList.remove('split');
        document.getElementById('reader-parallel-pane').classList.add('hidden');
        document.getElementById('word-lookup-banner').classList.add('hidden');

        // Instant zero-lag modal open using cached card data if available
        const cached = Catalog.booksCache[bookId];
        if (cached) {
            this.populateBookHeader(cached);
            document.getElementById('modal-book-desc').textContent = cached.description || 'Loading synopsis...';
            this.renderExcerpt(cached.sample_excerpt || cached.description || `Opening "${cached.title}" by ${cached.author}...`);
            this.renderBookQuotes([]);
            SocialStats.populateModalFriendSelect();
            App.openModal('book-modal');
        }

        const { data } = await App.api(`api/books.php?action=detail&id=${bookId}`);
        if (seq !== this.openSeq) return;
        if (!data.ok) return App.toast(data.error || 'Could not load book.');

        Catalog.booksCache[data.book.id] = data.book;
        this.populateBookHeader(data.book);
        document.getElementById('modal-book-desc').textContent = data.book.description;
        this.renderExcerpt(data.book.sample_excerpt || data.book.description);
        this.renderBookQuotes(data.quotes || []);
        this.renderBookReviews(data.reviews || [], data.avg_rating || 0);
        SocialStats.populateModalFriendSelect();

        if (!cached) {
            App.openModal('book-modal');
        }
    },

    closeBookModal() {
        this.stopAudio();
        this.stopAmbient();
        App.closeModal('book-modal');
    },

    renderExcerpt(text) {
        const sentences = text.match(/[^.!?]+[.!?]+/g) || [text];
        const html = sentences.map((s, idx) =>
            `<span class="karaoke-sentence" data-line="${idx}">${Catalog.escape(s.trim())} </span>`
        ).join('');
        document.getElementById('reader-original-text').innerHTML = html;
    },

    // Audiobook Playback (Free: Summary TTS | Premium: Full Audiobook | Ultra: Karaoke Sync)
    playAudio(mode) {
        if (!this.currentBook) return;

        if (mode === 'full' && !this.hasPlanFeature('has_full_audiobook')) {
            App.toast('Full Audiobook Player requires Premium or Ultra.');
            return App.openPlansModal();
        }
        if (mode === 'karaoke' && !this.hasPlanFeature('has_karaoke_sync')) {
            App.toast('Karaoke Read-Along sync requires the Ultra plan.');
            return App.openPlansModal();
        }

        this.stopAudio();
        const textToSpeak = (mode === 'summary')
            ? this.currentBook.description
            : (this.currentBook.sample_excerpt || this.currentBook.description);

        if ('speechSynthesis' in window) {
            const utter = new SpeechSynthesisUtterance(textToSpeak);
            utter.lang = 'en-US';
            utter.rate = this.hasPlanFeature('has_full_audiobook')
                ? parseFloat(document.getElementById('audio-speed-select').value || '1')
                : 1.0;
            window.speechSynthesis.speak(utter);
        }

        if (mode === 'karaoke') {
            const lines = document.querySelectorAll('.karaoke-sentence');
            let idx = 0;
            if (lines.length) lines[0].classList.add('active-line');
            this.karaokeTimer = setInterval(() => {
                lines.forEach(l => l.classList.remove('active-line'));
                idx = (idx + 1) % Math.max(1, lines.length);
                lines[idx]?.classList.add('active-line');
            }, 2600);
        }

        App.toast(`Playing ${mode === 'summary' ? 'Summary TTS' : mode === 'full' ? 'Full Audiobook' : 'Karaoke Read-Along'}...`);
    },

    stopAudio() {
        if ('speechSynthesis' in window) {
            window.speechSynthesis.cancel();
        }
        clearInterval(this.karaokeTimer);
        document.querySelectorAll('.karaoke-sentence').forEach(l => l.classList.remove('active-line'));
    },

    changeSpeed() {
        if (!this.hasPlanFeature('has_full_audiobook')) {
            document.getElementById('audio-speed-select').value = '1';
            App.toast('Playback speed control requires Premium or Ultra.');
            return App.openPlansModal();
        }
        App.toast(`Audio speed set to ${document.getElementById('audio-speed-select').value}x`);
    },

    setSleepTimer() {
        if (!this.hasPlanFeature('has_full_audiobook')) {
            document.getElementById('sleep-timer-select').value = '0';
            App.toast('Sleep timer requires Premium or Ultra.');
            return App.openPlansModal();
        }
        clearTimeout(this.sleepTimerId);
        const mins = parseInt(document.getElementById('sleep-timer-select').value, 10);
        if (mins > 0) {
            this.sleepTimerId = setTimeout(() => {
                this.stopAudio();
                this.stopAmbient();
                App.toast('Sleep timer finished — audio paused.');
            }, mins * 60 * 1000);
            App.toast(`Sleep timer set for ${mins} minutes.`);
        }
    },

    // Web Audio API Ambient Soundscapes (Premium+) & Dynamic Music (Ultra)
    ensureAudioContext() {
        if (!this.audioCtx) {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            this.audioCtx = new Ctx();
        }
        if (this.audioCtx.state === 'suspended') {
            this.audioCtx.resume();
        }
    },

    toggleAmbient(type) {
        if (!this.hasPlanFeature('has_ambient_mixer')) {
            App.toast('Ambient Focus Mixer requires Premium or Ultra.');
            return App.openPlansModal();
        }
        if (this.activeSoundType === type) {
            this.stopAmbient();
            return;
        }
        this.stopAmbient();
        this.ensureAudioContext();

        const bufferSize = this.audioCtx.sampleRate * 2;
        const buffer = this.audioCtx.createBuffer(1, bufferSize, this.audioCtx.sampleRate);
        const output = buffer.getChannelData(0);
        let lastOut = 0.0;
        for (let i = 0; i < bufferSize; i++) {
            const white = Math.random() * 2 - 1;
            output[i] = (lastOut + (0.04 * white)) / 1.04;
            lastOut = output[i];
            output[i] *= type === 'rain' ? 0.14 : (type === 'fireplace' ? 0.10 : 0.07);
        }

        const source = this.audioCtx.createBufferSource();
        source.buffer = buffer;
        source.loop = true;
        source.connect(this.audioCtx.destination);
        source.start();

        this.activeSoundNode = source;
        this.activeSoundType = type;
        document.querySelectorAll('.ambient-chip').forEach(c => {
            c.classList.toggle('active', c.dataset.sound === type);
        });
        App.toast(`Ambient focus sound active: ${type.toUpperCase()}`);
    },

    toggleDynamicMusic() {
        if (!this.hasPlanFeature('has_dynamic_music')) {
            App.toast('Dynamic Genre Background Music requires the Ultra plan.');
            return App.openPlansModal();
        }
        if (this.activeSoundType === 'dynamic') {
            this.stopAmbient();
            return;
        }
        this.stopAmbient();
        this.ensureAudioContext();

        const osc = this.audioCtx.createOscillator();
        const gain = this.audioCtx.createGain();
        osc.type = 'sine';
        osc.frequency.value = 174;
        gain.gain.value = 0.03;
        osc.connect(gain);
        gain.connect(this.audioCtx.destination);
        osc.start();

        this.activeSoundNode = osc;
        this.activeSoundType = 'dynamic';
        document.querySelectorAll('.ambient-chip').forEach(c => {
            c.classList.toggle('active', c.dataset.sound === 'dynamic');
        });
        App.toast('Ultra Dynamic Genre Music enabled.');
    },

    stopAmbient() {
        if (this.activeSoundNode) {
            try { this.activeSoundNode.stop(); } catch (_) {}
            this.activeSoundNode = null;
        }
        this.activeSoundType = null;
        document.querySelectorAll('.ambient-chip').forEach(c => c.classList.remove('active'));
    },

    onLanguageChange() {
        if (this.splitActive) {
            this.loadParallelTranslation();
        }
    },

    async loadParallelTranslation() {
        const rightPane = document.getElementById('reader-parallel-pane');
        const lang = this.getTargetLang();
        const langName = this.getTargetLangName();
        rightPane.innerHTML = `<em>Translating into ${Catalog.escape(langName)}...</em>`;
        const sourceText = this.currentBook.sample_excerpt || this.currentBook.description;
        const { data } = await App.api('api/reader.php', {
            method: 'POST',
            body: JSON.stringify({
                action: 'lookup_word',
                word: sourceText.slice(0, 220),
                book_id: this.currentBook.id,
                save: false,
                lang
            })
        });
        rightPane.innerHTML = `<strong>Parallel Translation (${Catalog.escape(langName)}):</strong><p style="margin-top:8px;">${Catalog.escape(data.meaning || sourceText)}</p>`;
    },

    // Split-Screen Bilingual Parallel Reader (Ultra)
    async toggleSplitScreen() {
        if (!this.hasPlanFeature('has_parallel_reader')) {
            App.toast('Split-Screen Parallel Reader requires the Ultra plan.');
            return App.openPlansModal();
        }
        const panes = document.getElementById('reader-panes');
        const rightPane = document.getElementById('reader-parallel-pane');
        this.splitActive = !this.splitActive;

        panes.classList.toggle('split', this.splitActive);
        rightPane.classList.toggle('hidden', !this.splitActive);

        if (this.splitActive) {
            await this.loadParallelTranslation();
        }
    },

    // Word Definition & Vocabulary Bank Save
    async lookupSelectedWord(saveToBank) {
        if (!App.user) return App.openModal('auth-modal');
        const selected = window.getSelection().toString().trim().split(/\s+/)[0] || '';
        if (!selected) {
            return App.toast('Highlight or double-click a word in the text first.');
        }

        const lang = this.getTargetLang();
        const { status, data } = await App.api('api/reader.php', {
            method: 'POST',
            body: JSON.stringify({
                action: 'lookup_word',
                word: selected,
                book_id: this.currentBook.id,
                save: saveToBank,
                lang
            })
        });

        const banner = document.getElementById('word-lookup-banner');
        banner.classList.remove('hidden');
        banner.innerHTML = `<strong>${Catalog.escape(selected)} (${Catalog.escape(lang.toUpperCase())}):</strong> ${Catalog.escape(data.meaning || '')}`;

        if (status === 403 && data.error === 'PLAN_REQUIRED') {
            App.toast(data.message);
            return App.openPlansModal();
        }
        if (data.saved) {
            App.toast(`Saved "${data.word}" to Personal Vocabulary Bank.`);
        }
    },

    // Save Text Highlight / Quote
    async saveSelectedHighlight() {
        if (!App.user) return App.openModal('auth-modal');
        const selectedText = window.getSelection().toString().trim();
        if (!selectedText) {
            return App.toast('Select a sentence in the reading pane to save as a quote.');
        }

        const { data } = await App.api('api/reader.php', {
            method: 'POST',
            body: JSON.stringify({
                action: 'save_quote',
                book_id: this.currentBook.id,
                page_number: 1,
                quote_text: selectedText,
                highlight_color: '#fde047'
            })
        });

        if (!data.ok) return App.toast(data.error || 'Could not save quote.');
        App.toast(data.message);
        this.openBook(this.currentBook.id);
    },

    renderBookQuotes(quotes) {
        const list = document.getElementById('modal-quotes-list');
        if (!quotes.length) {
            list.innerHTML = `<p class="muted-text">No quotes highlighted yet. Select any passage above to save it.</p>`;
            return;
        }
        list.innerHTML = quotes.map(q => `
            <div class="user-row">
                <div style="font-size:13px;">“${Catalog.escape(q.quote_text)}”</div>
                <button class="btn-link" onclick="Reader.deleteQuote(${q.id})">Delete</button>
            </div>
        `).join('');
    },


    renderBookReviews(reviews, avgRating) {
        const avgEl = document.getElementById('modal-reviews-avg');
        const list = document.getElementById('modal-reviews-list');
        if (avgEl) {
            avgEl.textContent = reviews.length ? `★ ${avgRating} / 5 (${reviews.length} reviews)` : 'No ratings yet';
        }
        if (!list) return;
        if (!reviews.length) {
            list.innerHTML = `<p class="muted-text">No reader reviews yet. Be the first to share your thoughts!</p>`;
            return;
        }
        list.innerHTML = reviews.map(r => {
            const stars = '★'.repeat(Number(r.rating)) + '☆'.repeat(Math.max(0, 5 - Number(r.rating)));
            return `
                <div class="review-card">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
                        <strong>${Catalog.escape(r.reviewer_name)}</strong>
                        <span class="review-stars">${stars}</span>
                    </div>
                    <div class="muted-text" style="font-size:12.5px;">${Catalog.escape(r.review_text)}</div>
                </div>
            `;
        }).join('');
    },

    async submitReview(e) {
        e.preventDefault();
        if (!App.user || !this.currentBook) return App.openModal('auth-modal');
        const rating = parseInt(document.getElementById('review-rating-select').value, 10) || 5;
        const input = document.getElementById('review-text-input');
        const reviewText = input.value.trim();
        if (!reviewText) return App.toast('Write a short review first.');

        const { data } = await App.api('api/books.php', {
            method: 'POST',
            body: JSON.stringify({
                action: 'add_review',
                book_id: this.currentBook.id,
                rating,
                review_text: reviewText
            })
        });
        if (!data.ok) return App.toast(data.error || 'Could not post review.');
        input.value = '';
        App.toast(data.message);
        this.openBook(this.currentBook.id);
    },

    async deleteQuote(quoteId) {
        await App.api('api/reader.php', {
            method: 'POST',
            body: JSON.stringify({ action: 'delete_quote', quote_id: quoteId })
        });
        this.openBook(this.currentBook.id);
    }
};