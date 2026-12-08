<?php
declare(strict_types=1);
session_start();
?>
<!DOCTYPE html>
<html lang="en" data-theme="nordic-frost" data-mode="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ReadVerse — Global Library &amp; Reading Books</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,700;1,600&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<!-- Top Navigation Bar -->
<header class="topbar">
    <div class="topbar-inner">
        <div class="brand" onclick="App.switchTab('catalog')">
            <div class="brand-logo" aria-hidden="true">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/>
                    <path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>
                </svg>
            </div>
            <div class="brand-text">
                <h1>ReadVerse</h1>
                <span>Global Library &amp; Reading Books</span>
            </div>
        </div>

        <div class="topbar-actions">
            <!-- Export CSV + PDF -->
            <div class="export-group auth-only hidden">
                <a href="api/export.php?format=csv" class="btn btn-ghost btn-sm" title="Export Reading Data as CSV">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    CSV Report
                </a>
                <a href="api/export.php?format=pdf" target="_blank" class="btn btn-ghost btn-sm" title="Generate Printable PDF Report">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                    PDF Report
                </a>
            </div>

            <!-- Import Goodreads / StoryGraph / ReadVerse -->
            <button class="btn btn-ghost btn-sm auth-only hidden" onclick="App.openModal('import-modal')">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                Import Library
            </button>

            <!-- Subscription Plan Pill -->
            <button id="plan-pill-btn" class="plan-pill auth-only hidden" onclick="App.openPlansModal()">
                <span id="current-plan-label">Free Plan</span>
            </button>

            <!-- Light / Night Mode Toggle (Left of Theme Icon) -->
            <button id="mode-toggle-btn" class="icon-btn" onclick="App.toggleColorMode()" title="Toggle Light / Night Mode" aria-label="Toggle Light or Night Mode">
                <svg id="icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
                <svg id="icon-moon" class="hidden" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
            </button>

            <!-- Theme Icon + Dropdown Menu -->
            <div class="theme-dropdown-wrap">
                <button id="theme-menu-btn" class="icon-btn" onclick="App.toggleThemeMenu(event)" title="Color Themes" aria-label="Color Themes">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/><circle cx="8.5" cy="7.5" r=".5" fill="currentColor"/><circle cx="6.5" cy="12.5" r=".5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/></svg>
                </button>
                <div id="theme-dropdown" class="theme-dropdown hidden">
                    <div class="dropdown-header">Select Color Theme</div>
                    <button class="theme-option active" data-theme-val="nordic-frost" onclick="App.setTheme('nordic-frost')">
                        <span class="swatch" style="background:#0284c7;"></span> Nordic Frost
                    </button>
                    <button class="theme-option" data-theme-val="royal-gold" onclick="App.setTheme('royal-gold')">
                        <span class="swatch" style="background:#d97706;"></span> Royal Gold
                    </button>
                    <button class="theme-option" data-theme-val="cyberpunk" onclick="App.setTheme('cyberpunk')">
                        <span class="swatch" style="background:#e11d48;"></span> Cyberpunk Neon
                    </button>
                    <button class="theme-option" data-theme-val="emerald-forest" onclick="App.setTheme('emerald-forest')">
                        <span class="swatch" style="background:#059669;"></span> Emerald Forest
                    </button>
                    <button class="theme-option" data-theme-val="amethyst-dusk" onclick="App.setTheme('amethyst-dusk')">
                        <span class="swatch" style="background:#7c3aed;"></span> Amethyst Dusk
                    </button>
                    <button class="theme-option" data-theme-val="crimson-velvet" onclick="App.setTheme('crimson-velvet')">
                        <span class="swatch" style="background:#be123c;"></span> Crimson Velvet
                    </button>
                    <button class="theme-option" data-theme-val="oceanic-teal" onclick="App.setTheme('oceanic-teal')">
                        <span class="swatch" style="background:#0d9488;"></span> Oceanic Teal
                    </button>
                    <button class="theme-option" data-theme-val="amber-sunset" onclick="App.setTheme('amber-sunset')">
                        <span class="swatch" style="background:#ea580c;"></span> Amber Sunset
                    </button>
                    <button class="theme-option" data-theme-val="midnight-aurora" onclick="App.setTheme('midnight-aurora')">
                        <span class="swatch" style="background:linear-gradient(135deg,#6366f1,#06b6d4);"></span> Midnight Aurora
                    </button>
                    <button class="theme-option" data-theme-val="rose-quartz" onclick="App.setTheme('rose-quartz')">
                        <span class="swatch" style="background:linear-gradient(135deg,#db2777,#f43f5e);"></span> Rose Quartz
                    </button>
                </div>
            </div>

            <!-- Guest vs Authenticated User Controls -->
            <button id="open-auth-btn" class="btn btn-primary btn-sm guest-only" onclick="App.openModal('auth-modal')">
                Sign In / Register
            </button>

            <div id="user-badge" class="user-badge auth-only hidden">
                <button type="button" class="profile-trigger-btn" onclick="App.openProfileModal()" title="Open My Profile">
                    <span id="user-avatar-initial" class="avatar-dot">R</span>
                    <span id="user-display-name">Reader</span>
                    <span class="profile-tag">Profile</span>
                </button>
                <button class="btn-link" onclick="App.logout()">Logout</button>
            </div>
        </div>
    </div>
</header>

<!-- Main Content Workspace -->
<main class="container">

    <!-- Main Navigation Tabs -->
    <nav class="nav-tabs" role="tablist">
        <button class="nav-tab active" data-tab="catalog" onclick="App.switchTab('catalog')">
            Catalog &amp; Discovery
        </button>
        <button class="nav-tab" data-tab="shelves" onclick="App.switchTab('shelves')">
            My Shelf <span id="shelf-total-badge" class="pill-count">0</span>
        </button>
        <button class="nav-tab" data-tab="friends" onclick="App.switchTab('friends')">
            Friends &amp; Chat <span id="friend-req-badge" class="pill-count hidden">0</span>
        </button>
        <button class="nav-tab" data-tab="analytics" onclick="App.switchTab('analytics')">
            Analytics, Vocabulary &amp; Quotes
        </button>
    </nav>

    <!-- TAB 1: CATALOG & INFINITE SCROLL -->
    <section id="tab-catalog" class="tab-panel active">
        <div class="catalog-toolbar">
            <!-- Left: Categories + Featured Golden Discovery Pills -->
            <div class="toolbar-left-group">
            <div class="category-drawer-wrap">
                <button type="button" class="btn btn-ghost btn-sm" onclick="Catalog.toggleCategoryDrawer(event)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
                        <line x1="3" y1="6" x2="21" y2="6"/>
                        <line x1="3" y1="12" x2="21" y2="12"/>
                        <line x1="3" y1="18" x2="21" y2="18"/>
                    </svg>
                    Categories
                    <span id="selected-cat-count" class="pill-count hidden">0</span>
                </button>

                <div id="category-drawer" class="category-drawer hidden">
                    <div class="drawer-head">
                        <strong>Filter by Genre (Multiple)</strong>
                        <button type="button" class="btn-text-sm" onclick="Catalog.clearCategories()">Clear all</button>
                    </div>
                    <div id="category-checklist" class="category-checklist"></div>
                </div>
            </div>

            <button type="button" id="btn-toggle-highlights" class="btn-featured-gold" onclick="Catalog.toggleToolbarPanel('highlights')">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l2.9 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l7.1-1.01L12 2z"/></svg>
                Trending &amp; Famous
            </button>

            <button type="button" id="btn-toggle-recs" class="btn-featured-gold auth-only hidden" onclick="Catalog.toggleToolbarPanel('recommendations')">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 3l1.9 5.8h6.1l-4.9 3.6 1.9 5.8-5-3.6-5 3.6 1.9-5.8-4.9-3.6h6.1z"/></svg>
                For You
            </button>
            </div>

            <!-- Right: Compact Search Input -->
            <div class="compact-search-box">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="text" id="catalog-search-input" placeholder="Search exact title, author, or ISBN..." autocomplete="off" onkeydown="if(event.key==='Enter') Catalog.resetAndSearch()">
                <button type="button" id="clear-search-btn" class="btn-clear-search hidden" onclick="Catalog.clearSearch()" title="Clear search">&times;</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="Catalog.resetAndSearch()">Search</button>
            </div>
        </div>

        <div id="active-categories-bar" class="active-cat-chips hidden"></div>

        <!-- Author Spotlight Banner (shown when searching an author) -->
        <div id="author-spotlight-banner" class="author-spotlight hidden">
            <div class="author-spotlight-left">
                <div class="author-spotlight-badge">Author Match</div>
                <h3 id="spotlight-author-name">Author</h3>
                <p class="muted-text">Explore biography, photo, all synced works, and your reading completion %</p>
            </div>
            <button type="button" id="spotlight-author-btn" class="btn btn-primary btn-sm">View Author &amp; All Books</button>
        </div>

        <!-- Personalized Genre Recommendations -->
        <div id="recommendations-section" class="rec-banner hidden">
            <div class="rec-header">
                <div>
                    <h3>Recommended For Your Shelf</h3>
                    <p id="rec-subtitle">Matched dynamically from your reading genres</p>
                </div>
            </div>
            <div id="recommendations-grid" class="rec-grid"></div>
        </div>

                <!-- Discover Highlights: Trending This Week, Most Famous Books & Famous Authors -->
        <div id="discover-highlights" class="rec-banner hidden">
            <div class="highlights-head">
                <div>
                    <h3>Curated Discovery</h3>
                    <p class="muted-text" style="margin:0;font-size:12.5px;">Trending this week, timeless classics, and celebrated authors</p>
                </div>
                <div class="highlights-tabs">
                    <button type="button" class="hl-tab active" data-hl="trending" onclick="Catalog.switchHighlightTab('trending')">Trending This Week</button>
                    <button type="button" class="hl-tab" data-hl="famous_books" onclick="Catalog.switchHighlightTab('famous_books')">Most Famous Books</button>
                    <button type="button" class="hl-tab" data-hl="famous_authors" onclick="Catalog.switchHighlightTab('famous_authors')">Famous Authors</button>
                </div>
            </div>
            <div id="highlights-grid" class="rec-grid"></div>
        </div>

        <!-- Catalog Books Grid -->
        <div id="catalog-grid" class="books-grid"></div>

        <!-- Infinite Scroll Sentinel & Status -->
        <div id="scroll-sentinel" class="scroll-sentinel">
            <span id="scroll-status-text">Scroll down to load more books automatically...</span>
        </div>
    </section>

    <!-- TAB 2: MY SHELF & ALL-TIME TOP 3 FAVORITES -->
    <section id="tab-shelves" class="tab-panel hidden">
        <div id="shelves-guest-notice" class="empty-state guest-only">
            <h3>Sign in to organize your personal shelves</h3>
            <p>Track your To Be Read list, log reading progress, and showcase your All-Time Top 3 Favorite books.</p>
            <button class="btn btn-primary" onclick="App.openModal('auth-modal')">Sign In / Create Account</button>
        </div>

        <div class="auth-only hidden">
            <!-- All-Time Top 3 Favorite Books Showcase -->
            <div class="favorites-showcase">
                <div class="section-head">
                    <div>
                        <h2>All-Time Top 3 Favorite Books</h2>
                        <p>Pin the three books that shaped you most to your profile showcase</p>
                    </div>
                </div>
                <div id="top3-grid" class="top3-grid">
                    <!-- Rendered dynamically for Rank #1, #2, #3 -->
                </div>
            </div>

            <!-- 3 Drag-and-Drop Shelves -->
            <div class="shelves-board">
                <div class="shelf-column" data-status="tbr" ondragover="Catalog.allowDrop(event)" ondrop="Catalog.handleDrop(event, 'tbr')">
                    <div class="shelf-col-header">
                        <h3>To Be Read (TBR)</h3>
                        <span id="count-tbr" class="pill-count">0</span>
                    </div>
                    <div id="shelf-list-tbr" class="shelf-dropzone"></div>
                </div>

                <div class="shelf-column" data-status="reading" ondragover="Catalog.allowDrop(event)" ondrop="Catalog.handleDrop(event, 'reading')">
                    <div class="shelf-col-header">
                        <h3>Currently Reading</h3>
                        <span id="count-reading" class="pill-count">0</span>
                    </div>
                    <div id="shelf-list-reading" class="shelf-dropzone"></div>
                </div>

                <div class="shelf-column" data-status="finished" ondragover="Catalog.allowDrop(event)" ondrop="Catalog.handleDrop(event, 'finished')">
                    <div class="shelf-col-header">
                        <h3>Finished</h3>
                        <span id="count-finished" class="pill-count">0</span>
                    </div>
                    <div id="shelf-list-finished" class="shelf-dropzone"></div>
                </div>
            </div>
        </div>
    </section>

    <!-- TAB 3: FRIENDS, REQUESTS (ACCEPT/DISMISS), CHAT & BOOK RECOMMENDATIONS -->
    <section id="tab-friends" class="tab-panel hidden">
        <div class="empty-state guest-only">
            <h3>Connect with fellow readers</h3>
            <p>Sign in to send friend requests, compare reading taste match, chat, and recommend books directly.</p>
            <button class="btn btn-primary" onclick="App.openModal('auth-modal')">Sign In / Create Account</button>
        </div>

        <div class="friends-layout auth-only hidden">
            <!-- Left Column: Requests, Friends List, Discover Readers -->
            <div class="friends-sidebar">
                <div class="card-box">
                    <h3>Incoming Friend Requests</h3>
                    <div id="incoming-requests-list" class="stack-list">
                        <p class="muted-text">No pending requests.</p>
                    </div>
                </div>

                <div class="card-box">
                    <h3>My Friends</h3>
                    <div id="friends-list" class="stack-list">
                        <p class="muted-text">No friends added yet.</p>
                    </div>
                </div>

                <div class="card-box">
                    <h3>Discover Readers</h3>
                    <div class="inline-search">
                        <input type="text" id="friend-search-input" placeholder="Search username...">
                        <button class="btn btn-ghost btn-sm" onclick="SocialStats.loadFriends()">Find</button>
                    </div>
                    <div id="discover-users-list" class="stack-list"></div>
                </div>
            </div>

            <!-- Right Column: Friend Chat & Direct Book Recommendation -->
            <div class="friends-chat-panel card-box">
                <div id="chat-empty-state" class="chat-placeholder">
                    <h3>Select a friend to open chat</h3>
                    <p>Send messages or recommend a book directly from your library.</p>
                </div>

                <div id="chat-active-box" class="chat-active hidden">
                    <div class="chat-header">
                        <div>
                            <h3 id="chat-friend-name">Friend</h3>
                            <span id="chat-taste-badge" class="taste-badge">Taste Match: --%</span>
                        </div>
                    </div>

                    <div id="chat-messages-stream" class="chat-stream"></div>

                    <div class="chat-composer">
                        <div class="rec-attach-row">
                            <select id="chat-rec-book-select">
                                <option value="">Attach a book recommendation (optional)...</option>
                            </select>
                        </div>
                        <div class="chat-input-row">
                            <input type="text" id="chat-message-input" placeholder="Write a message or book note..." onkeydown="if(event.key==='Enter') SocialStats.sendChatMessage()">
                            <button class="btn btn-primary" onclick="SocialStats.sendChatMessage()">Send</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- TAB 4: ANALYTICS (NO HEATMAP), VOCABULARY BANK & QUOTE CARD STUDIO -->
    <section id="tab-analytics" class="tab-panel hidden">
        <div class="empty-state guest-only">
            <h3>Track your reading analytics and saved insights</h3>
            <p>Sign in to view your genre breakdown, monthly reading pace, personal vocabulary bank, and quote card generator.</p>
            <button class="btn btn-primary" onclick="App.openModal('auth-modal')">Sign In / Create Account</button>
        </div>

        <div class="auth-only hidden">
            <!-- KPI Cards -->
            <div class="kpi-grid">
                <div class="kpi-card">
                    <span class="kpi-label">To Be Read</span>
                    <strong id="kpi-tbr" class="kpi-val">0</strong>
                </div>
                <div class="kpi-card">
                    <span class="kpi-label">Currently Reading</span>
                    <strong id="kpi-reading" class="kpi-val">0</strong>
                </div>
                <div class="kpi-card">
                    <span class="kpi-label">Finished Books</span>
                    <strong id="kpi-finished" class="kpi-val">0</strong>
                </div>
                <div class="kpi-card">
                    <span class="kpi-label">Total Pages Read</span>
                    <strong id="kpi-pages" class="kpi-val">0</strong>
                </div>
                <div class="kpi-card">
                    <span class="kpi-label">Saved Quotes</span>
                    <strong id="kpi-quotes" class="kpi-val">0</strong>
                </div>
                <div class="kpi-card">
                    <span class="kpi-label">Vocabulary Bank</span>
                    <strong id="kpi-vocab" class="kpi-val">0</strong>
                </div>
            </div>

            <!-- Genre Breakdown & Monthly Reading Pace -->
            <div class="analytics-two-col">
                <div class="card-box">
                    <h3>Genre Distribution</h3>
                    <p class="muted-text">Breakdown of books across your favorite genres</p>
                    <div id="genre-bars-container" class="bars-container"></div>
                </div>

                <div class="card-box">
                    <h3>Monthly Reading Pace (Last 6 Months)</h3>
                    <p class="muted-text">Total pages completed per month</p>
                    <div id="monthly-pace-container" class="pace-chart"></div>
                </div>
            </div>

            <!-- Personal Vocabulary Bank & Canvas Quote Card Generator -->
            <div class="analytics-two-col">
                <div class="card-box">
                    <div class="section-head-inline">
                        <div>
                            <h3>Personal Vocabulary Bank</h3>
                            <p class="muted-text">Words saved while reading (Premium &amp; Ultra)</p>
                        </div>
                    </div>
                    <div id="vocab-list-container" class="vocab-list"></div>
                </div>

                <div class="card-box">
                    <h3>Shareable Quote Card Studio</h3>
                    <p class="muted-text">Render any saved highlight onto an HTML5 Canvas card and export as PNG</p>
                    <div class="canvas-controls">
                        <select id="quote-select-box" onchange="SocialStats.renderQuoteCanvas()">
                            <option value="">Select a saved quote...</option>
                        </select>
                        <select id="quote-bg-style" onchange="SocialStats.renderQuoteCanvas()">
                            <option value="nordic">Nordic Frost Card</option>
                            <option value="midnight">Midnight Ink Card</option>
                            <option value="royal">Royal Gold Card</option>
                            <option value="emerald">Emerald Dusk Card</option>
                            <option value="crimson">Crimson Velvet Card</option>
                        </select>
                        <button class="btn btn-primary btn-sm" onclick="SocialStats.downloadQuotePng()">Download HD PNG</button>
                    </div>
                    <canvas id="quote-canvas" width="1080" height="560"></canvas>
                </div>
            </div>
        </div>
    </section>
</main>

<!-- MODAL 1: AUTHENTICATION (REGISTER AUTO-LOGIN + LOGIN + OAUTH LOGOS) -->
<div id="auth-modal" class="modal-backdrop hidden">
    <div class="modal-card modal-sm">
        <div class="modal-header">
            <h3 id="auth-modal-title">Create Your ReadVerse Account</h3>
            <button class="modal-close" onclick="App.closeModal('auth-modal')">&times;</button>
        </div>

        <div class="auth-switch-tabs">
            <button id="tab-btn-register" class="auth-tab active" onclick="App.switchAuthMode('register')">Register (Auto-Login)</button>
            <button id="tab-btn-login" class="auth-tab" onclick="App.switchAuthMode('login')">Sign In</button>
        </div>

        <!-- Register Form -->
        <form id="register-form" onsubmit="App.submitRegister(event)">
            <div class="form-group">
                <label>Username</label>
                <input type="text" id="reg-username" required minlength="3" placeholder="e.g. alex_reader">
            </div>
            <div class="form-group">
                <label>Email Address</label>
                <input type="email" id="reg-email" required placeholder="you@example.com">
            </div>
            <div class="form-group">
                <label>Password</label>
                <input type="password" id="reg-password" required minlength="6" placeholder="Minimum 6 characters">
            </div>
            <button type="submit" class="btn btn-primary btn-block">Create Account &amp; Enter</button>
        </form>

        <!-- Login Form -->
        <form id="login-form" class="hidden" onsubmit="App.submitLogin(event)">
            <div class="form-group">
                <label>Email or Username</label>
                <input type="text" id="login-identity" required placeholder="Enter email or username">
            </div>
            <div class="form-group">
                <label>Password</label>
                <input type="password" id="login-password" required placeholder="Enter password">
            </div>
            <button type="submit" class="btn btn-primary btn-block">Sign In</button>
        </form>

        <div class="oauth-divider"><span>Or continue with</span></div>

        <div class="oauth-grid">
            <button type="button" class="btn-oauth" onclick="App.oauthConnect('google')">
                <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                    <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17z"/>
                    <path fill="#34A853" d="M12 24c3.3 0 6.08-1.09 8.1-2.96l-3.88-3.05c-1.09.73-2.48 1.16-4.22 1.16-3.25 0-6-2.19-6.98-5.14H1.01v3.14C3.05 21.2 7.21 24 12 24z"/>
                    <path fill="#FBBC05" d="M5.02 14.01c-.25-.73-.39-1.52-.39-2.34s.14-1.61.39-2.34V6.19H1.01C.37 7.47 0 8.91 0 11.67s.37 4.2 1.01 5.48l4.01-3.14z"/>
                    <path fill="#EA4335" d="M12 4.75c1.79 0 3.4.62 4.67 1.83l3.5-3.5C18.07 1.19 15.3 0 12 0 7.21 0 3.05 2.8 1.01 6.86l4.01 3.14C6 6.94 8.75 4.75 12 4.75z"/>
                </svg>
                Google
            </button>

            <button type="button" class="btn-oauth" onclick="App.oauthConnect('github')">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" clip-rule="evenodd" d="M12 0C5.37 0 0 5.37 0 12c0 5.31 3.435 9.795 8.205 11.385.6.105.825-.255.825-.57 0-.285-.015-1.23-.015-2.235-3.015.555-3.795-.735-4.035-1.41-.135-.345-.72-1.41-1.23-1.695-.42-.225-1.02-.78-.015-.795.945-.015 1.62.87 1.845 1.23 1.08 1.815 2.805 1.305 3.495.99.105-.78.42-1.305.765-1.605-2.67-.3-5.46-1.335-5.46-5.925 0-1.305.465-2.385 1.23-3.225-.12-.3-.54-1.53.12-3.18 0 0 1.005-.315 3.3 1.23.96-.27 1.98-.405 3-.405s2.04.135 3 .405c2.295-1.56 3.3-1.23 3.3-1.23.66 1.65.24 2.88.12 3.18.765.84 1.23 1.905 1.23 3.225 0 4.605-2.805 5.625-5.475 5.925.435.375.81 1.095.81 2.22 0 1.605-.015 2.895-.015 3.3 0 .315.225.69.825.57A12.02 12.02 0 0 0 24 12c0-6.63-5.37-12-12-12z"/>
                </svg>
                GitHub
            </button>

            <button type="button" class="btn-oauth" onclick="App.oauthConnect('goodreads')">
                <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                    <rect width="24" height="24" rx="5" fill="#F4F1EA"/>
                    <text x="12" y="17.5" text-anchor="middle" font-family="Georgia,serif" font-size="16" font-weight="bold" fill="#553B08">g</text>
                </svg>
                Goodreads
            </button>

            <button type="button" class="btn-oauth" onclick="App.oauthConnect('storygraph')">
                <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                    <rect x="3" y="4" width="4" height="16" rx="1" fill="#0d9488"/>
                    <rect x="9.5" y="4" width="4" height="16" rx="1" fill="#14b8a6"/>
                    <rect x="16" y="4" width="4" height="16" rx="1" transform="rotate(-12 18 12)" fill="#0f766e"/>
                </svg>
                The StoryGraph
            </button>
        </div>
    </div>
</div>

<!-- MODAL 2: SUBSCRIPTION PLANS (FREE, PREMIUM, ULTRA WITH ACTIVE HIGHLIGHT) -->
<div id="plans-modal" class="modal-backdrop hidden">
    <div class="modal-card modal-lg">
        <div class="modal-header">
            <div>
                <h3>Choose Your ReadVerse Experience</h3>
                <p class="muted-text">Upgrade anytime to unlock full audiobooks, ambient soundscapes, karaoke sync, and parallel reading.</p>
            </div>
            <button class="modal-close" onclick="App.closeModal('plans-modal')">&times;</button>
        </div>

        <div class="plans-grid">
            <!-- FREE -->
            <div class="plan-card" data-plan-slug="free">
                <div class="active-plan-ribbon hidden">Active Plan</div>
                <div>
                    <div class="plan-tier">Free</div>
                    <div class="plan-price">$0 <span>/ forever</span></div>
                    <ul class="plan-features">
                        <li>Unlimited 150k+ Catalog Search</li>
                        <li>Summary Audio Listening (TTS)</li>
                        <li>Click Word for Simple Definition</li>
                        <li>Drag &amp; Drop Shelves + Top 3 Favorites</li>
                    </ul>
                </div>
                <button class="btn btn-ghost btn-block plan-action-btn" onclick="App.selectPlan('free')">Select Free</button>
            </div>

            <!-- PREMIUM -->
            <div class="plan-card featured" data-plan-slug="premium">
                <div class="active-plan-ribbon hidden">Active Plan</div>
                <div class="plan-badge">Most Popular</div>
                <div>
                    <div class="plan-tier">Premium</div>
                    <div class="plan-price">$4.99 <span>/ month</span></div>
                    <ul class="plan-features">
                        <li>Everything in Free</li>
                        <li>Full Audiobook Player + Speed &amp; Sleep Timer</li>
                        <li>Web Audio Ambient Mixer (Rain, Fireplace, Cafe)</li>
                        <li>Instant Translation + Personal Vocabulary Bank</li>
                    </ul>
                </div>
                <button class="btn btn-primary btn-block plan-action-btn" onclick="App.selectPlan('premium')">Activate Premium</button>
            </div>

            <!-- ULTRA -->
            <div class="plan-card" data-plan-slug="ultra">
                <div class="active-plan-ribbon hidden">Active Plan</div>
                <div>
                    <div class="plan-tier">Ultra</div>
                    <div class="plan-price">$9.99 <span>/ month</span></div>
                    <ul class="plan-features">
                        <li>Everything in Premium</li>
                        <li>Karaoke Read-Along (Live Sentence Sync + Bookmarks)</li>
                        <li>Dynamic Genre Background Music Synth</li>
                        <li>Split-Screen Parallel Bilingual Reader</li>
                    </ul>
                </div>
                <button class="btn btn-primary btn-block plan-action-btn" onclick="App.selectPlan('ultra')">Activate Ultra</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL 3: IMPORT LIBRARY (GOODREADS, THE STORYGRAPH & READVERSE CSV) -->
<div id="import-modal" class="modal-backdrop hidden">
    <div class="modal-card modal-sm">
        <div class="modal-header">
            <h3>Import Books from External Platforms</h3>
            <button class="modal-close" onclick="App.closeModal('import-modal')">&times;</button>
        </div>
        <form id="import-csv-form" onsubmit="Catalog.submitCsvImport(event)">
            <div class="form-group">
                <label>Source Platform</label>
                <select id="import-platform">
                    <option value="goodreads">Goodreads Library Export (.csv)</option>
                    <option value="storygraph">The StoryGraph Export (.csv)</option>
                    <option value="readverse">ReadVerse (.csv)</option>
                </select>
            </div>
            <div class="form-group">
                <label>Select CSV File</label>
                <input type="file" id="import-csv-file" accept=".csv" required>
            </div>
            <p class="muted-text" style="font-size:12px;margin-bottom:14px;">
                Books are matched automatically and placed into your To Be Read, Currently Reading, or Finished shelves.
            </p>
            <button type="submit" class="btn btn-primary btn-block">Import Books Now</button>
        </form>
    </div>
</div>

<!-- MODAL 4: DEDICATED MY PROFILE MODAL -->
<div id="profile-modal" class="modal-backdrop hidden">
    <div class="modal-card modal-lg">
        <div class="modal-header">
            <div class="profile-hero-head">
                <div id="prof-avatar-lg" class="profile-hero-avatar">R</div>
                <div>
                    <h2 id="prof-username" style="font-size:22px;margin:0;">Reader</h2>
                    <p id="prof-meta" class="muted-text">reader@readverse.app &bull; Free Plan</p>
                    <button type="button" class="btn btn-ghost btn-sm" style="margin-top:6px;" onclick="App.openAvatarModal()">Change Avatar</button>
                </div>
            </div>
            <button class="modal-close" onclick="App.closeModal('profile-modal')">&times;</button>
        </div>

        <div class="profile-section">
            <div class="profile-sec-head">
                <h3>All-Time Top 3 Favorite Books</h3>
                <button type="button" class="btn btn-ghost btn-sm" onclick="App.closeModal('profile-modal'); App.switchTab('shelves');">Manage in My Shelf</button>
            </div>
            <div id="profile-top3-grid" class="top3-grid"></div>
        </div>

        <div class="profile-two-col">
            <div class="profile-section">
                <div class="profile-sec-head">
                    <h3>My Shelf Summary</h3>
                    <button type="button" class="btn-text-sm" onclick="App.closeModal('profile-modal'); App.switchTab('shelves');">Open Shelf &rarr;</button>
                </div>
                <div id="profile-shelf-summary" class="stack-list"></div>
            </div>

            <div class="profile-section">
                <div class="profile-sec-head">
                    <h3>Friends &amp; Chat</h3>
                    <button type="button" class="btn-text-sm" onclick="App.closeModal('profile-modal'); App.switchTab('friends');">All Friends &rarr;</button>
                </div>
                <div id="profile-friends-summary" class="stack-list"></div>
            </div>
        </div>

        <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:6px;">
            <button type="button" class="btn btn-ghost btn-sm" onclick="App.closeModal('profile-modal'); App.openPlansModal();">Subscription Plan</button>
            <button type="button" class="btn btn-primary btn-sm" onclick="App.closeModal('profile-modal'); App.logout();">Sign Out</button>
        </div>
    </div>
</div>

<!-- MODAL 4A: AVATAR PICKER & PREMIUM CUSTOM UPLOAD -->
<div id="avatar-modal" class="modal-backdrop hidden">
    <div class="modal-card modal-sm">
        <div class="modal-header">
            <div>
                <h3>Choose Your Avatar</h3>
                <p class="muted-text" style="font-size:12px;">Pick an illustrated emblem or upload your own photo</p>
            </div>
            <button class="modal-close" onclick="App.closeModal('avatar-modal')">&times;</button>
        </div>

        <div id="avatar-picker-grid" class="avatar-picker-grid"></div>

        <div class="avatar-upload-box">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                <strong style="font-size:13px;">Upload from Device</strong>
                <span class="tier-tag">Premium+</span>
            </div>
            <form id="custom-avatar-form" onsubmit="App.uploadCustomAvatar(event)" style="display:flex;gap:8px;align-items:center;">
                <input type="file" id="custom-avatar-file" accept="image/*" style="font-size:12px;flex:1;">
                <button type="submit" class="btn btn-primary btn-sm">Upload</button>
            </form>
        </div>
    </div>
</div>

<!-- MODAL 4B: FRIEND PROFILE MODAL -->
<div id="friend-profile-modal" class="modal-backdrop hidden">
    <div class="modal-card modal-lg">
        <div class="modal-header">
            <div class="profile-hero-head">
                <div id="fp-avatar" class="profile-hero-avatar">F</div>
                <div>
                    <h2 id="fp-username" style="font-size:22px;margin:0;">Friend</h2>
                    <p id="fp-meta" class="muted-text">Plan &bull; Taste Match: --%</p>
                </div>
            </div>
            <button class="modal-close" onclick="App.closeModal('friend-profile-modal')">&times;</button>
        </div>

        <div id="fp-stats-row" class="kpi-grid" style="margin-bottom:16px;"></div>

        <div class="profile-section">
            <div class="profile-sec-head">
                <h3>All-Time Top 3 Favorites</h3>
            </div>
            <div id="fp-top3-grid" class="top3-grid"></div>
        </div>

        <div class="profile-section">
            <div class="profile-sec-head">
                <h3>Reading Shelves</h3>
                <span id="fp-shelf-counts" class="muted-text" style="font-size:12px;"></span>
            </div>
            <div id="fp-books-grid" class="author-books-grid"></div>
        </div>

        <div style="display:flex;justify-content:flex-end;gap:10px;">
            <button type="button" id="fp-open-chat-btn" class="btn btn-primary btn-sm">Open Chat with Friend</button>
        </div>
    </div>
</div>

<!-- MODAL 4C: AUTHOR PROFILE & BIBLIOGRAPHY MODAL -->
<div id="author-modal" class="modal-backdrop hidden">
    <div class="modal-card modal-lg">
        <div class="modal-header">
            <div class="author-hero-head">
                <img id="author-modal-photo" src="" alt="Author" class="author-photo">
                <div>
                    <h2 id="author-modal-name" style="font-size:23px;margin:0;">Author Name</h2>
                    <p id="author-modal-dates" class="muted-text" style="margin-top:2px;"></p>
                </div>
            </div>
            <button class="modal-close" onclick="App.closeModal('author-modal')">&times;</button>
        </div>

        <div class="profile-section">
            <p id="author-modal-bio" style="font-size:13.5px;line-height:1.6;"></p>
            <div class="author-progress-box">
                <div class="author-progress-top">
                    <strong>Your Reading Completion for This Author</strong>
                    <span id="author-progress-label" class="tier-tag">0 / 0 books (0%)</span>
                </div>
                <div class="progress-bar-bg" style="height:9px;">
                    <div id="author-progress-fill" class="progress-bar-fill" style="width:0%"></div>
                </div>
            </div>
        </div>

        <div class="profile-section" style="margin-bottom:0;">
            <div class="profile-sec-head">
                <h3>All Books by This Author</h3>
                <span id="author-books-count" class="muted-text" style="font-size:12px;"></span>
            </div>
            <div id="author-books-grid" class="author-books-grid"></div>
        </div>
    </div>
</div>

<!-- MODAL 5: TOP 3 FAVORITE PICKER MODAL -->
<div id="top3-picker-modal" class="modal-backdrop hidden">
    <div class="modal-card modal-sm">
        <div class="modal-header">
            <h3 id="picker-modal-title">Select Book for Top #1</h3>
            <button class="modal-close" onclick="App.closeModal('top3-picker-modal')">&times;</button>
        </div>
        <div class="form-group">
            <input type="text" id="top3-picker-search" placeholder="Search catalog by title or author..." oninput="Catalog.searchTop3Picker()">
        </div>
        <div id="top3-picker-results" class="stack-list" style="max-height:340px;overflow-y:auto;"></div>
    </div>
</div>

<!-- MODAL 6: BOOK DETAIL, IMMERSIVE READER, AUDIOBOOK & TRANSLATION STUDIO -->
<div id="book-modal" class="modal-backdrop hidden">
    <div class="modal-card modal-xl">
        <div class="modal-header">
            <div>
                <h3 id="modal-book-title">Book Title</h3>
                <p id="modal-book-meta" class="muted-text">Author &bull; Genre &bull; Pages</p>
            </div>
            <button class="modal-close" onclick="Reader.closeBookModal()">&times;</button>
        </div>

        <div class="book-modal-body">
            <!-- Left Column: Cover, Shelf Controls, Top 3 Pin, Recommend to Friend -->
            <div class="book-modal-left">
                <img id="modal-book-cover" src="" alt="Book Cover" class="modal-cover">

                <div class="modal-action-group auth-only hidden">
                    <label>Shelf Status</label>
                    <div class="shelf-btn-row">
                        <button class="btn btn-ghost btn-sm" onclick="Catalog.setShelfStatus(Reader.currentBook.id, 'tbr')">TBR</button>
                        <button class="btn btn-ghost btn-sm" onclick="Catalog.setShelfStatus(Reader.currentBook.id, 'reading')">Reading</button>
                        <button class="btn btn-ghost btn-sm" onclick="Catalog.setShelfStatus(Reader.currentBook.id, 'finished')">Finished</button>
                    </div>
                </div>

                <div class="modal-action-group auth-only hidden">
                    <label>Pin to All-Time Top 3</label>
                    <div class="shelf-btn-row">
                        <button class="btn btn-ghost btn-sm" onclick="Catalog.pinFavorite(Reader.currentBook.id, 1)">#1</button>
                        <button class="btn btn-ghost btn-sm" onclick="Catalog.pinFavorite(Reader.currentBook.id, 2)">#2</button>
                        <button class="btn btn-ghost btn-sm" onclick="Catalog.pinFavorite(Reader.currentBook.id, 3)">#3</button>
                    </div>
                </div>

                <div class="modal-action-group auth-only hidden">
                    <label>Recommend to a Friend</label>
                    <div class="inline-search">
                        <select id="modal-friend-select">
                            <option value="">Choose friend...</option>
                        </select>
                        <button class="btn btn-primary btn-sm" onclick="SocialStats.recommendFromModal()">Send</button>
                    </div>
                </div>
            </div>

            <!-- Right Column: Description, Audiobook/Karaoke Player, Ambient Mixer, Reader -->
            <div class="book-modal-right">
                <div class="book-desc-box">
                    <h4>Synopsis</h4>
                    <p id="modal-book-desc">Loading book details...</p>
                </div>

                <!-- Audio & Karaoke Studio Bar -->
                <div class="studio-panel">
                    <div class="studio-top">
                        <strong>Audio &amp; Reading Studio</strong>
                        <span id="audio-tier-hint" class="tier-tag">Free: Summary TTS</span>
                    </div>

                    <div class="audio-controls-row">
                        <button id="btn-play-summary" class="btn btn-ghost btn-sm" onclick="Reader.playAudio('summary')">
                            Listen Summary (Free)
                        </button>
                        <button id="btn-play-full" class="btn btn-primary btn-sm" onclick="Reader.playAudio('full')">
                            Full Audiobook (Premium+)
                        </button>
                        <button id="btn-play-karaoke" class="btn btn-primary btn-sm" onclick="Reader.playAudio('karaoke')">
                            Karaoke Sync (Ultra)
                        </button>
                        <button class="btn btn-ghost btn-sm" onclick="Reader.stopAudio()">Stop</button>

                        <select id="audio-speed-select" title="Playback Speed (Premium+)" onchange="Reader.changeSpeed()">
                            <option value="1">1.0x</option>
                            <option value="1.25">1.25x</option>
                            <option value="1.5">1.5x</option>
                            <option value="0.85">0.85x</option>
                        </select>
                        <select id="sleep-timer-select" title="Sleep Timer (Premium+)" onchange="Reader.setSleepTimer()">
                            <option value="0">Sleep: Off</option>
                            <option value="5">5 min</option>
                            <option value="15">15 min</option>
                            <option value="30">30 min</option>
                        </select>
                    </div>

                    <!-- Ambient Focus Mixer (Premium+) & Dynamic Music (Ultra) -->
                    <div class="ambient-row">
                        <span class="ambient-label">Focus Soundscapes (Premium+):</span>
                        <button class="ambient-chip" data-sound="rain" onclick="Reader.toggleAmbient('rain')">Rain</button>
                        <button class="ambient-chip" data-sound="fireplace" onclick="Reader.toggleAmbient('fireplace')">Fireplace</button>
                        <button class="ambient-chip" data-sound="cafe" onclick="Reader.toggleAmbient('cafe')">Cafe</button>
                        <button class="ambient-chip ultra-chip" data-sound="dynamic" onclick="Reader.toggleDynamicMusic()">Dynamic Genre Music (Ultra)</button>
                    </div>
                </div>

                <!-- Interactive Reader Excerpt + Split-Screen Parallel Toggle (Ultra) -->
                <div class="reader-workspace">
                    <div class="reader-toolbar">
                        <div class="reader-tools-left">
                            <button class="btn btn-ghost btn-sm" onclick="Reader.saveSelectedHighlight()">Highlight &amp; Save Quote</button>
                            <button class="btn btn-ghost btn-sm" onclick="Reader.lookupSelectedWord(false)">Define Word</button>
                            <button class="btn btn-ghost btn-sm" onclick="Reader.lookupSelectedWord(true)">Translate &amp; Save to Vocab (Premium+)</button>
                        </div>
                        <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                            <select id="reader-target-lang" title="Translation Language" onchange="Reader.onLanguageChange()" style="width:auto;padding:5px 8px;font-size:12px;">
                                <option value="az">Azerbaijani (AZ)</option>
                                <option value="tr">Turkish (TR)</option>
                                <option value="es">Spanish (ES)</option>
                                <option value="fr">French (FR)</option>
                                <option value="de">German (DE)</option>
                                <option value="ru">Russian (RU)</option>
                                <option value="it">Italian (IT)</option>
                                <option value="ar">Arabic (AR)</option>
                                <option value="en">English (EN)</option>
                            </select>
                            <button id="btn-split-screen" class="btn btn-ghost btn-sm" onclick="Reader.toggleSplitScreen()">
                                Split-Screen Bilingual (Ultra)
                            </button>
                        </div>
                    </div>

                    <!-- Word Lookup Result Banner -->
                    <div id="word-lookup-banner" class="lookup-banner hidden"></div>

                    <!-- Text Panes -->
                    <div id="reader-panes" class="reader-panes">
                        <div id="reader-original-text" class="reader-pane"></div>
                        <div id="reader-parallel-pane" class="reader-pane parallel-pane hidden"></div>
                    </div>
                </div>

                <!-- Saved Quotes for This Book -->
                <div class="modal-quotes-section">
                    <h4>Your Saved Highlights in This Book</h4>
                    <div id="modal-quotes-list" class="stack-list"></div>
                </div>
                <!-- Reader Reviews & Ratings -->
                <div class="modal-reviews-section" style="margin-top:16px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                        <h4>Reader Reviews</h4>
                        <span id="modal-reviews-avg" class="tier-tag">No ratings yet</span>
                    </div>
                    <form id="add-review-form" class="auth-only hidden" onsubmit="Reader.submitReview(event)" style="display:flex;gap:8px;margin-bottom:10px;flex-wrap:wrap;">
                        <select id="review-rating-select" style="width:auto;font-size:12.5px;">
                            <option value="5">★★★★★ (5)</option>
                            <option value="4">★★★★☆ (4)</option>
                            <option value="3">★★★☆☆ (3)</option>
                            <option value="2">★★☆☆☆ (2)</option>
                            <option value="1">★☆☆☆☆ (1)</option>
                        </select>
                        <input type="text" id="review-text-input" placeholder="Share your thoughts on this book..." style="flex:1;min-width:180px;">
                        <button type="submit" class="btn btn-primary btn-sm">Post Review</button>
                    </form>
                    <div id="modal-reviews-list" class="stack-list"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Toast Notification Container -->
<div id="toast-container" class="toast-container"></div>

<script src="assets/js/app.js"></script>
<script src="assets/js/catalog.js"></script>
<script src="assets/js/reader.js"></script>
<script src="assets/js/social_stats.js"></script>
</body>
</html>