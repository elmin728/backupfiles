<?php
declare(strict_types=1);

function ensureDemoDatabaseSeeded(PDO $pdo): void {
    // 0. Ensure schema has avatar_key on users and is_curated on books (safe upgrade for existing DBs)
    try {
        $uCol = $pdo->query("SHOW COLUMNS FROM users LIKE 'avatar_key'")->fetch();
        if (!$uCol) {
            $pdo->exec("ALTER TABLE users ADD COLUMN avatar_key VARCHAR(255) NOT NULL DEFAULT 'book' AFTER active_plan_id");
        } elseif (stripos((string)$uCol['Type'], 'varchar(40)') !== false) {
            $pdo->exec("ALTER TABLE users MODIFY COLUMN avatar_key VARCHAR(255) NOT NULL DEFAULT 'book'");
        }
    } catch (Throwable $e) {}
    try {
        $colCheck = $pdo->query("SHOW COLUMNS FROM books LIKE 'is_curated'")->fetch();
        if (!$colCheck) {
            $pdo->exec("ALTER TABLE books ADD COLUMN is_curated TINYINT(1) NOT NULL DEFAULT 0 AFTER sample_excerpt, ADD INDEX idx_books_curated (is_curated)");
        }
    } catch (Throwable $e) {
        // Ignore if table doesn't exist yet
    }

    // Ensure subscription plans exist
    $pdo->exec("
        INSERT IGNORE INTO plans (id, name, slug, price_monthly, has_full_audiobook, has_karaoke_sync, has_ambient_mixer, has_dynamic_music, has_vocabulary_bank, has_parallel_reader)
        VALUES
            (1, 'Free', 'free', 0.00, 0, 0, 0, 0, 0, 0),
            (2, 'Premium', 'premium', 4.99, 1, 0, 1, 0, 1, 0),
            (3, 'Ultra', 'ultra', 9.99, 1, 1, 1, 1, 1, 1)
    ");

    
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS book_reviews (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                book_id INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NULL,
                reviewer_name VARCHAR(80) NOT NULL,
                rating TINYINT UNSIGNED NOT NULL DEFAULT 5,
                review_text TEXT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_reviews_book (book_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {}

    // Seed sample reviews if book_reviews is empty
    try {
        $revCount = (int)$pdo->query("SELECT COUNT(*) FROM book_reviews")->fetchColumn();
        if ($revCount === 0) {
            $curatedBooks = $pdo->query("SELECT id, title, genre FROM books ORDER BY is_curated DESC, id ASC LIMIT 40")->fetchAll();
            $sampleUsers  = $pdo->query("SELECT id, username FROM users WHERE username != 'elmin728' ORDER BY id ASC LIMIT 10")->fetchAll();
            if (!empty($curatedBooks) && !empty($sampleUsers)) {
                $reviewTemplates = [
                    [5, 'An unforgettable masterpiece—the pacing, atmosphere, and ideas stay with you long after the final page.'],
                    [5, 'One of the finest books in its genre. Every chapter rewards slow, thoughtful reading.'],
                    [4, 'Rich character depth and memorable prose. Definitely worth adding to your All-Time shelf.'],
                    [5, 'Brilliant world-building and razor-sharp insight. I recommended this to three friends already!'],
                    [4, 'Compelling from the very first page. A timeless read that feels surprisingly relevant today.'],
                ];
                $insRev = $pdo->prepare("INSERT INTO book_reviews (book_id, user_id, reviewer_name, rating, review_text) VALUES (?, ?, ?, ?, ?)");
                foreach ($curatedBooks as $bIdx => $cb) {
                    for ($k = 0; $k < 2; $k++) {
                        $u = $sampleUsers[($bIdx + $k * 3) % count($sampleUsers)];
                        $tpl = $reviewTemplates[($bIdx + $k) % count($reviewTemplates)];
                        $insRev->execute([$cb['id'], $u['id'], $u['username'], $tpl[0], $tpl[1]]);
                    }
                }
            }
        }
    } catch (Throwable $e) {}

    // Fast exit if rich demo data is already seeded (20+ curated books & farid_classics exists)
    $checkRich = $pdo->prepare("SELECT id FROM users WHERE username = 'farid_classics' LIMIT 1");
    $checkRich->execute();
    if ($checkRich->fetch()) {
        return;
    }

    $pdo->beginTransaction();
    try {
        $passHash = password_hash('elmin728', PASSWORD_DEFAULT);

        // 1. Create or fetch main user: elmin728 (Premium plan)
        $qElmin = $pdo->prepare("SELECT id FROM users WHERE username = 'elmin728' LIMIT 1");
        $qElmin->execute();
        $elminId = (int)$qElmin->fetchColumn();

        $insUser = $pdo->prepare("
            INSERT INTO users (username, email, password_hash, oauth_provider, active_plan_id, avatar_key, theme_name, color_mode)
            VALUES (?, ?, ?, 'local', ?, ?, ?, ?)
        ");

        if (!$elminId) {
            $insUser->execute(['elmin728', 'elmin728@readverse.app', $passHash, 2, 'compass', 'nordic-frost', 'light']);
            $elminId = (int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO subscriptions (user_id, plan_id, status, ends_at) VALUES (?, 2, 'active', DATE_ADD(NOW(), INTERVAL 30 DAY))")
                ->execute([$elminId]);
        }

        // 2. Create 10 realistic sample friends + 2 incoming pending request readers
        $friendsData = [
            ['ayla_reads',     'ayla@readverse.app',     3, 'amethyst-dusk'],
            ['murad_dev',      'murad@readverse.app',    2, 'royal-gold'],
            ['leyla_books',    'leyla@readverse.app',    1, 'emerald-forest'],
            ['kamran_lit',     'kamran@readverse.app',   3, 'oceanic-teal'],
            ['nigar_pages',    'nigar@readverse.app',    2, 'crimson-velvet'],
            ['rashad_scifi',   'rashad@readverse.app',   1, 'cyberpunk'],
            ['sabina_poems',   'sabina@readverse.app',   2, 'amber-sunset'],
            ['tural_history',  'tural@readverse.app',    1, 'nordic-frost'],
            ['deniz_novels',   'deniz@readverse.app',    3, 'royal-gold'],
            ['farid_classics', 'farid@readverse.app',    2, 'emerald-forest'],
        ];

        $pendingUsersData = [
            ['orxan_tech',     'orxan@readverse.app',    2, 'nordic-frost'],
            ['gunel_art',      'gunel@readverse.app',    3, 'amethyst-dusk'],
        ];

        $friendIds = [];
        $qUser = $pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
        $insSub = $pdo->prepare("INSERT INTO subscriptions (user_id, plan_id, status) VALUES (?, ?, 'active')");

        foreach (array_merge($friendsData, $pendingUsersData) as $idx => $fd) {
            $qUser->execute([$fd[0]]);
            $fid = (int)$qUser->fetchColumn();
            if (!$fid) {
                $avatars = ['owl', 'coffee', 'tree', 'feather', 'moon', 'lantern', 'leaf', 'mountain', 'crown', 'book', 'star', 'compass'];
                $av = $avatars[$idx % count($avatars)];
                $insUser->execute([$fd[0], $fd[1], $passHash, $fd[2], $av, $fd[3], ($idx % 2 === 0 ? 'light' : 'night')]);
                $fid = (int)$pdo->lastInsertId();
                $insSub->execute([$fid, $fd[2]]);
            }
            $friendIds[$fd[0]] = $fid;
        }

        // 3. Seed 20 high-quality curated books with normative genres & Open Library Large (-L.jpg) covers
        $booksData = [
            ['/works/OL45804W',    '9780451524935', '1984',                                  'George Orwell',         'Science Fiction',      1949, 328, 'https://covers.openlibrary.org/b/isbn/9780451524935-L.jpg', 'A dystopian masterpiece exploring surveillance, truth, and human freedom in Oceania.'],
            ['/works/OL27448W',    '9780547928227', 'The Hobbit',                            'J.R.R. Tolkien',        'Fantasy',              1937, 310, 'https://covers.openlibrary.org/b/isbn/9780547928227-L.jpg', 'Bilbo Baggins is swept into an epic quest to reclaim the lost Dwarf Kingdom of Erebor.'],
            ['/works/OL893415W',   '9780441172719', 'Dune',                                  'Frank Herbert',         'Science Fiction',      1965, 688, 'https://covers.openlibrary.org/b/isbn/9780441172719-L.jpg', 'On the desert planet Arrakis, young Paul Atreides navigates politics, prophecy, and survival.'],
            ['/works/OL14933414W', '9780140449136', 'Crime and Punishment',                  'Fyodor Dostoevsky',     'Classics',             1866, 671, 'https://covers.openlibrary.org/b/isbn/9780140449136-L.jpg', 'A profound psychological exploration of guilt, morality, and redemption in St. Petersburg.'],
            ['/works/OL468431W',   '9780743273565', 'The Great Gatsby',                      'F. Scott Fitzgerald',   'Classics',             1925, 180, 'https://covers.openlibrary.org/b/isbn/9780743273565-L.jpg', 'Jay Gatsby’s relentless pursuit of an elusive dream amid the glittering Jazz Age.'],
            ['/works/OL1168083W',  '9780061120084', 'To Kill a Mockingbird',                 'Harper Lee',            'Fiction',              1960, 324, 'https://covers.openlibrary.org/b/isbn/9780061120084-L.jpg', 'A timeless story of justice, empathy, and moral courage seen through young Scout Finch.'],
            ['/works/OL17352669W', '9780735211292', 'Atomic Habits',                         'James Clear',           'Psychology',           2018, 320, 'https://covers.openlibrary.org/b/isbn/9780735211292-L.jpg', 'Tiny, consistent behavioral shifts that compound into remarkable personal transformation.'],
            ['/works/OL17075811W', '9780062316097', 'Sapiens: A Brief History of Humankind', 'Yuval Noah Harari',     'History',              2011, 443, 'https://covers.openlibrary.org/b/isbn/9780062316097-L.jpg', 'How Homo sapiens evolved from an unremarkable ape to the dominant force on Earth.'],
            ['/works/OL796465W',   '9780062315007', 'The Alchemist',                         'Paulo Coelho',          'Philosophy',           1988, 208, 'https://covers.openlibrary.org/b/isbn/9780062315007-L.jpg', 'Santiago’s journey across the desert in search of his Personal Legend and inner wisdom.'],
            ['/works/OL262758W',   '9780141439518', 'Pride and Prejudice',                   'Jane Austen',           'Romance',              1813, 432, 'https://covers.openlibrary.org/b/isbn/9780141439518-L.jpg', 'Elizabeth Bennet and Mr. Darcy navigate wit, social expectations, and genuine affection.'],
            ['/works/OL18020194W', '9780525559474', 'The Midnight Library',                  'Matt Haig',             'Fiction',              2020, 304, 'https://covers.openlibrary.org/b/isbn/9780525559474-L.jpg', 'Between life and death lies a library where every book offers a chance to try another life.'],
            ['/works/OL24280W',    '9780307474278', 'The Da Vinci Code',                     'Dan Brown',             'Mystery & Thriller',   2003, 489, 'https://covers.openlibrary.org/b/isbn/9780307474278-L.jpg', 'A symbologist unravels cryptic clues hidden inside Renaissance masterpieces.'],
            ['/works/OL66554W',    '9780140449266', 'The Count of Monte Cristo',             'Alexandre Dumas',       'Classics',             1844, 1276,'https://covers.openlibrary.org/b/isbn/9780140449266-L.jpg', 'Betrayed and imprisoned, Edmond Dantès escapes to orchestrate an unforgettable reckoning.'],
            ['/works/OL14986729W', '9780374533557', 'Thinking, Fast and Slow',               'Daniel Kahneman',       'Psychology',           2011, 499, 'https://covers.openlibrary.org/b/isbn/9780374533557-L.jpg', 'An illuminating tour of the two systems that drive how we think, judge, and decide.'],
            ['/works/OL15323039W', '9780140449334', 'Meditations',                           'Marcus Aurelius',       'Philosophy',           180,  256, 'https://covers.openlibrary.org/b/isbn/9780140449334-L.jpg', 'Private Stoic reflections on duty, resilience, and inner calm by a Roman emperor.'],
            ['/works/OL15403288W', '9780553380163', 'A Brief History of Time',               'Stephen Hawking',       'Science & Technology', 1988, 212, 'https://covers.openlibrary.org/b/isbn/9780553380163-L.jpg', 'A landmark exploration of black holes, the Big Bang, and the nature of space and time.'],
            ['/works/OL16322346W', '9781501127625', 'Steve Jobs',                            'Walter Isaacson',       'Biography',            2011, 656, 'https://covers.openlibrary.org/b/isbn/9781501127625-L.jpg', 'The authorized biography of the visionary co-founder who reshaped technology and design.'],
            ['/works/OL82563W',    '9780439708180', 'Harry Potter and the Sorcerer\'s Stone','J.K. Rowling',          'Fantasy',              1997, 309, 'https://covers.openlibrary.org/b/isbn/9780439708180-L.jpg', 'An orphaned boy discovers his magical heritage and steps into Hogwarts School of Witchcraft.'],
            ['/works/OL102749W',   '9780307588371', 'Gone Girl',                             'Gillian Flynn',         'Mystery & Thriller',   2012, 432, 'https://covers.openlibrary.org/b/isbn/9780307588371-L.jpg', 'A razor-sharp psychological thriller about marriage, media frenzy, and hidden motives.'],
            ['/works/OL20600W',    '9780486280615', 'The Prophet',                           'Kahlil Gibran',         'Poetry',               1923, 128, 'https://covers.openlibrary.org/b/isbn/9780486280615-L.jpg', 'Poetic philosophical essays on love, work, sorrow, freedom, and the human spirit.'],
        ];

        $insBook = $pdo->prepare("
            INSERT INTO books (open_library_key, isbn, title, author, genre, publish_year, page_count, cover_url, description, sample_excerpt, is_curated)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE
                genre = VALUES(genre),
                cover_url = VALUES(cover_url),
                is_curated = 1
        ");

        $bookIds = [];
        $qBook = $pdo->prepare("SELECT id FROM books WHERE open_library_key = ? LIMIT 1");
        foreach ($booksData as $b) {
            $excerpt = "Chapter I. {$b[8]} Every page of \"{$b[2]}\" by {$b[3]} invites thoughtful reflection and immersive reading across {$b[6]} pages.";
            $insBook->execute([$b[0], $b[1], $b[2], $b[3], $b[4], $b[5], $b[6], $b[7], $b[8], $excerpt]);
            $qBook->execute([$b[0]]);
            $bookIds[] = (int)$qBook->fetchColumn();
        }

        // 4. Populate elmin728's Top 3 All-Time Favorites
        $insFav = $pdo->prepare("INSERT IGNORE INTO user_favorites (user_id, book_id, rank_position) VALUES (?, ?, ?)");
        $insFav->execute([$elminId, $bookIds[0], 1]); // 1984
        $insFav->execute([$elminId, $bookIds[3], 2]); // Crime and Punishment
        $insFav->execute([$elminId, $bookIds[2], 3]); // Dune

        // 5. Populate elmin728's Shelves (12 books across Finished, Reading, TBR)
        $insShelf = $pdo->prepare("INSERT IGNORE INTO user_shelves (user_id, book_id, status, current_page) VALUES (?, ?, ?, ?)");
        $elminShelves = [
            [$bookIds[0],  'finished', 328],  // 1984
            [$bookIds[3],  'finished', 671],  // Crime and Punishment
            [$bookIds[6],  'finished', 320],  // Atomic Habits
            [$bookIds[8],  'finished', 208],  // The Alchemist
            [$bookIds[14], 'finished', 256],  // Meditations
            [$bookIds[2],  'reading',  412],  // Dune
            [$bookIds[7],  'reading',  285],  // Sapiens
            [$bookIds[13], 'reading',  210],  // Thinking, Fast and Slow
            [$bookIds[1],  'tbr',      0],    // The Hobbit
            [$bookIds[10], 'tbr',      0],    // The Midnight Library
            [$bookIds[15], 'tbr',      0],    // A Brief History of Time
            [$bookIds[12], 'tbr',      0],    // The Count of Monte Cristo
        ];
        foreach ($elminShelves as $sh) {
            $insShelf->execute([$elminId, $sh[0], $sh[1], $sh[2]]);
        }

        // 6. Populate Reading Logs across all last 6 months for elmin728
        $qLogCheck = $pdo->prepare("SELECT COUNT(*) FROM reading_logs WHERE user_id = ?");
        $qLogCheck->execute([$elminId]);
        if ((int)$qLogCheck->fetchColumn() < 8) {
            $insLog = $pdo->prepare("INSERT INTO reading_logs (user_id, book_id, pages_read, log_date) VALUES (?, ?, ?, DATE_SUB(CURDATE(), INTERVAL ? DAY))");
            $logs = [
                [$bookIds[14], 256, 155],
                [$bookIds[8],  208, 128],
                [$bookIds[0],  328, 96],
                [$bookIds[3],  340, 72],
                [$bookIds[3],  331, 64],
                [$bookIds[6],  320, 38],
                [$bookIds[2],  220, 22],
                [$bookIds[2],  192, 12],
                [$bookIds[7],  285, 6],
                [$bookIds[13], 210, 2],
            ];
            foreach ($logs as $lg) {
                $insLog->execute([$elminId, $lg[0], $lg[1], $lg[2]]);
            }
        }

        // 7. Populate Saved Quotes & Vocabulary for elmin728
        $insQuote = $pdo->prepare("INSERT INTO book_quotes (user_id, book_id, page_number, quote_text) VALUES (?, ?, ?, ?)");
        $qQuoteCheck = $pdo->prepare("SELECT COUNT(*) FROM book_quotes WHERE user_id = ?");
        $qQuoteCheck->execute([$elminId]);
        if ((int)$qQuoteCheck->fetchColumn() < 6) {
            $elminQuotes = [
                [$bookIds[0],  42,  'Freedom is the freedom to say that two plus two make four.'],
                [$bookIds[0],  118, 'Who controls the past controls the future. Who controls the present controls the past.'],
                [$bookIds[6],  18,  'You do not rise to the level of your goals. You fall to the level of your systems.'],
                [$bookIds[2],  88,  'Fear is the mind-killer. Fear is the little-death that brings total obliteration.'],
                [$bookIds[3],  214, 'Pain and suffering are always inevitable for a large intelligence and a deep heart.'],
                [$bookIds[8],  63,  'When you want something, all the universe conspires in helping you to achieve it.'],
                [$bookIds[14], 31,  'You have power over your mind—not outside events. Realize this, and you will find strength.'],
                [$bookIds[7],  145, 'History is something that very few people have been doing while everyone else was ploughing fields.'],
            ];
            foreach ($elminQuotes as $qt) {
                $insQuote->execute([$elminId, $qt[0], $qt[1], $qt[2]]);
            }
        }

        $insVocab = $pdo->prepare("INSERT IGNORE INTO user_vocabulary (user_id, book_id, word, translation) VALUES (?, ?, ?, ?)");
        $elminVocab = [
            [$bookIds[0],  'doublethink',  'Holding two contradictory beliefs simultaneously'],
            [$bookIds[0],  'orthodoxy',    'Authorized or generally accepted theory or doctrine'],
            [$bookIds[2],  'prescience',   'Foresight or knowledge of events before they happen'],
            [$bookIds[2],  'gom jabbar',   'High-handed enemy; test of human awareness'],
            [$bookIds[3],  'nihilism',     'Rejection of traditional moral and religious principles'],
            [$bookIds[6],  'compounding',  'Exponential growth from small repeated improvements'],
            [$bookIds[7],  'cognitive',    'Relating to conscious intellectual activity and thinking'],
            [$bookIds[13], 'heuristic',    'A mental shortcut that allows quick problem-solving'],
            [$bookIds[14], 'ataraxia',     'A state of serene calmness and freedom from turmoil'],
            [$bookIds[8],  'omen',         'An event or sign regarded as a prophetic portent'],
        ];
        foreach ($elminVocab as $vc) {
            $insVocab->execute([$elminId, $vc[0], $vc[1], $vc[2]]);
        }

        // 8. Populate rich data for ALL 10 sample friends + 2 pending users
        $sampleQuotesPool = [
            'Not all those who wander are lost.',
            'A room without books is like a body without a soul.',
            'So many books, so little time.',
            'We read to know we are not alone.',
            'Books are a uniquely portable magic.',
            'There is no friend as loyal as a book.',
            'Reading gives us someplace to go when we have to stay where we are.',
            'Until I feared I would lose it, I never loved to read.',
            'Today a reader, tomorrow a leader.',
            'A book is a dream that you hold in your hand.',
        ];
        $sampleVocabPool = [
            ['epiphany',    'Sudden moment of profound realization'],
            ['serendipity', 'Finding valuable things by pleasant chance'],
            ['eloquence',   'Fluent, persuasive, and expressive speech'],
            ['solitude',    'Peaceful state of being alone'],
            ['resilience',  'Capacity to recover quickly from difficulties'],
            ['allegory',    'Story with a hidden moral or political meaning'],
            ['zeitgeist',   'Defining spirit or mood of a particular era'],
            ['catharsis',   'Emotional release and renewal through art'],
            ['paradox',     'Self-contradictory statement revealing deeper truth'],
            ['odyssey',     'A long, eventful, and transformative journey'],
        ];

        $totalBooks = count($bookIds);
        $allOtherUsers = array_values($friendIds);
        foreach ($allOtherUsers as $idx => $fid) {
            $b1 = $bookIds[$idx % $totalBooks];
            $b2 = $bookIds[($idx + 3) % $totalBooks];
            $b3 = $bookIds[($idx + 6) % $totalBooks];
            $b4 = $bookIds[($idx + 9) % $totalBooks];

            // Shelves
            $insShelf->execute([$fid, $b1, 'finished', 310]);
            $insShelf->execute([$fid, $b2, 'finished', 280]);
            $insShelf->execute([$fid, $b3, 'reading',  145]);
            $insShelf->execute([$fid, $b4, 'tbr',      0]);

            // Top 3 Favorites
            $insFav->execute([$fid, $b1, 1]);
            $insFav->execute([$fid, $b2, 2]);
            $insFav->execute([$fid, $b3, 3]);

            // Reading logs
            $qFriendLog = $pdo->prepare("SELECT COUNT(*) FROM reading_logs WHERE user_id = ?");
            $qFriendLog->execute([$fid]);
            if ((int)$qFriendLog->fetchColumn() === 0) {
                $insLog = $pdo->prepare("INSERT INTO reading_logs (user_id, book_id, pages_read, log_date) VALUES (?, ?, ?, DATE_SUB(CURDATE(), INTERVAL ? DAY))");
                $insLog->execute([$fid, $b1, 310, 40 + $idx]);
                $insLog->execute([$fid, $b2, 280, 18 + $idx]);
                $insLog->execute([$fid, $b3, 145, 4]);
            }

            // Quote & Vocab
            $qFriendQuote = $pdo->prepare("SELECT COUNT(*) FROM book_quotes WHERE user_id = ?");
            $qFriendQuote->execute([$fid]);
            if ((int)$qFriendQuote->fetchColumn() === 0) {
                $insQuote->execute([$fid, $b1, 24 + $idx, $sampleQuotesPool[$idx % count($sampleQuotesPool)]]);
            }
            $vp = $sampleVocabPool[$idx % count($sampleVocabPool)];
            $insVocab->execute([$fid, $b1, $vp[0], $vp[1]]);
        }

        // 9. Friendships: All 10 friends accepted + 2 incoming pending requests
        $insFriend = $pdo->prepare("INSERT IGNORE INTO friendships (sender_id, receiver_id, status) VALUES (?, ?, ?)");
        foreach ($friendsData as $fd) {
            $insFriend->execute([$friendIds[$fd[0]], $elminId, 'accepted']);
        }
        foreach ($pendingUsersData as $pd) {
            $insFriend->execute([$friendIds[$pd[0]], $elminId, 'pending']);
        }

        // 10. Rich Chat Messages & Direct Book Recommendations with Friends
        $qMsgCheck = $pdo->prepare("SELECT COUNT(*) FROM friend_messages WHERE sender_id = ? OR receiver_id = ?");
        $qMsgCheck->execute([$elminId, $elminId]);
        if ((int)$qMsgCheck->fetchColumn() < 6) {
            $insMsg = $pdo->prepare("INSERT INTO friend_messages (sender_id, receiver_id, recommended_book_id, message, is_read) VALUES (?, ?, ?, ?, ?)");
            $chats = [
                [$friendIds['ayla_reads'],     $elminId, null,        'Hey Elmin! Saw 1984 in your Top 3—such an unforgettable dystopian classic.', 1],
                [$elminId, $friendIds['ayla_reads'],     $bookIds[2], 'Thanks Ayla! You should definitely start Dune next if you love deep world-building.', 1],
                [$friendIds['murad_dev'],      $elminId, $bookIds[6], 'Just finished Atomic Habits—super practical for daily coding & study routines!', 0],
                [$friendIds['leyla_books'],    $elminId, $bookIds[10],'Have you tried The Midnight Library yet? It is on your TBR and I loved every chapter!', 0],
                [$friendIds['kamran_lit'],     $elminId, $bookIds[3], 'Crime and Punishment is pure psychological brilliance. Raskolnikov’s arc never gets old.', 1],
                [$elminId, $friendIds['kamran_lit'],     $bookIds[14],'Agreed! Pairing it with Marcus Aurelius Meditations gives an incredible perspective.', 1],
                [$friendIds['nigar_pages'],    $elminId, $bookIds[9], 'Pride and Prejudice is my comfort reread this month—witty from page one.', 0],
                [$friendIds['rashad_scifi'],   $elminId, $bookIds[15],'Reading A Brief History of Time right now. Hawking explains black holes so clearly!', 1],
                [$friendIds['sabina_poems'],   $elminId, $bookIds[19],'Check out The Prophet by Kahlil Gibran—short, poetic, and deeply calming.', 0],
                [$friendIds['tural_history'],  $elminId, $bookIds[7], 'How far are you into Sapiens? The Cognitive Revolution chapters are fascinating.', 1],
                [$friendIds['deniz_novels'],   $elminId, $bookIds[18],'If you want a fast-paced mystery next, Gone Girl has wild twists.', 1],
                [$friendIds['farid_classics'], $elminId, $bookIds[12],'The Count of Monte Cristo is long, but every single page of Dumas is worth it!', 0],
            ];
            foreach ($chats as $c) {
                $insMsg->execute($c);
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}