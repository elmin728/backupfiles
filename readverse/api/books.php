<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

function getNormativeGenres(): array {
    return [
        'Classics',
        'Fiction',
        'Science Fiction',
        'Fantasy',
        'Mystery & Thriller',
        'History',
        'Philosophy',
        'Psychology',
        'Biography',
        'Romance',
        'Poetry',
        'Science & Technology',
    ];
}

function normalizeGenre(array $subjects, string $primaryGenre = ''): string {
    if ($primaryGenre !== '') {
        return $primaryGenre;
    }

    $joined = strtolower(implode(' | ', array_slice($subjects, 0, 8)));
    $map = [
        'Science Fiction'      => ['science fiction', 'sci-fi', 'dystopia', 'cyberpunk', 'space opera'],
        'Fantasy'              => ['fantasy', 'magic', 'wizard', 'dragons', 'epic fantasy'],
        'Mystery & Thriller'   => ['mystery', 'thriller', 'detective', 'crime', 'suspense', 'murder'],
        'Psychology'           => ['psychology', 'cognitive', 'behavioral', 'self-help', 'habits', 'mental'],
        'Philosophy'           => ['philosophy', 'stoic', 'ethics', 'metaphysics', 'wisdom'],
        'History'              => ['history', 'historical', 'civilization', 'world war', 'ancient'],
        'Biography'            => ['biography', 'autobiography', 'memoir'],
        'Romance'              => ['romance', 'love story'],
        'Poetry'               => ['poetry', 'poems', 'verse'],
        'Science & Technology' => ['science', 'physics', 'astronomy', 'technology', 'computing', 'mathematics'],
        'Classics'             => ['classic', 'classics', '19th century', 'world literature'],
        'Fiction'              => ['fiction', 'novel', 'literary'],
    ];

    foreach ($map as $normative => $keywords) {
        foreach ($keywords as $kw) {
            if (str_contains($joined, $kw)) {
                return $normative;
            }
        }
    }

    return 'Fiction';
}

function fetchExternalJson(string $url): ?array {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 4,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_HTTPHEADER     => ['User-Agent: ReadVerse-Academic-Project/1.0'],
        ]);
        $raw  = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw && $code >= 200 && $code < 300) {
            return json_decode($raw, true);
        }
        return null;
    }

    $ctx = stream_context_create([
        'http' => [
            'timeout' => 4,
            'header'  => "User-Agent: ReadVerse-Academic-Project/1.0\r\n"
        ]
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    return $raw ? json_decode($raw, true) : null;
}

function autoSyncFromOpenLibrary(PDO $pdo, string $query, array $genresList, int $page, int $limit): int {
    $primaryGenre = !empty($genresList) ? $genresList[0] : '';
    $apiPage = ($query === '' && $primaryGenre === '') ? max(1, $page - 1) : max(1, $page);
    if ($query !== '') {
        $qParam = 'q=' . urlencode($query);
    } elseif ($primaryGenre !== '') {
        $subjectMap = [
            'Science Fiction'      => 'science_fiction',
            'Mystery & Thriller'   => 'mystery',
            'Science & Technology' => 'science',
            'Classics'             => 'classic_literature',
            'Fiction'              => 'fiction',
            'Fantasy'              => 'fantasy',
            'History'              => 'history',
            'Philosophy'           => 'philosophy',
            'Psychology'           => 'psychology',
            'Biography'            => 'biography',
            'Romance'              => 'romance',
            'Poetry'               => 'poetry',
        ];
        $slug = $subjectMap[$primaryGenre] ?? strtolower(str_replace(' ', '_', $primaryGenre));
        $qParam = 'subject=' . urlencode($slug);
    } else {
        $qParam = 'q=subject:fiction&sort=rating';
    }
    $apiUrl = 'https://openlibrary.org/search.json?' . $qParam
        . '&page=' . $apiPage
        . '&limit=24'
        . '&fields=key,title,author_name,first_publish_year,number_of_pages_median,isbn,subject,cover_i';

    $data = fetchExternalJson($apiUrl);
    if (empty($data['docs']) || !is_array($data['docs'])) {
        return 0;
    }

    $insertStmt = $pdo->prepare("
        INSERT IGNORE INTO books
            (open_library_key, isbn, title, author, genre, publish_year, page_count, cover_url, is_curated)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)
    ");

    $queryWords = $query !== ''
        ? array_values(array_filter(preg_split('/\s+/u', mb_strtolower($query))))
        : [];

    $inserted = 0;
    foreach ($data['docs'] as $doc) {
        $olKey = trim((string)($doc['key'] ?? ''));
        $title = trim((string)($doc['title'] ?? ''));
        if ($olKey === '' || $title === '') {
            continue;
        }

        $author = !empty($doc['author_name'][0]) ? trim((string)$doc['author_name'][0]) : 'Unknown Author';

        // Skip unrelated Open Library noise when user searched a specific query
        if (!empty($queryWords)) {
            $haystack = mb_strtolower($title . ' ' . $author);
            $allMatch = true;
            foreach ($queryWords as $w) {
                if (mb_strlen($w) >= 2 && !str_contains($haystack, $w)) {
                    $allMatch = false;
                    break;
                }
            }
            if (!$allMatch) {
                continue;
            }
        }

        $year  = isset($doc['first_publish_year']) ? (int)$doc['first_publish_year'] : null;
        $pages = !empty($doc['number_of_pages_median']) ? max(60, (int)$doc['number_of_pages_median']) : 260;

        $isbn = null;
        if (!empty($doc['isbn']) && is_array($doc['isbn'])) {
            foreach ($doc['isbn'] as $candidate) {
                $clean = preg_replace('/[^0-9Xx]/', '', (string)$candidate);
                if (strlen($clean) === 13 || strlen($clean) === 10) {
                    $isbn = $clean;
                    break;
                }
            }
        }

        $subjects  = !empty($doc['subject']) && is_array($doc['subject']) ? $doc['subject'] : [];
        $bookGenre = normalizeGenre($subjects, $primaryGenre);

        // High-resolution Large (-L.jpg) cover URL
        $coverUrl = null;
        if (!empty($doc['cover_i'])) {
            $coverUrl = 'https://covers.openlibrary.org/b/id/' . (int)$doc['cover_i'] . '-L.jpg';
        } elseif ($isbn) {
            $coverUrl = 'https://covers.openlibrary.org/b/isbn/' . $isbn . '-L.jpg';
        }

        $insertStmt->execute([
            mb_substr($olKey, 0, 64),
            $isbn,
            mb_substr($title, 0, 250),
            mb_substr($author, 0, 250),
            mb_substr($bookGenre, 0, 95),
            $year,
            $pages,
            $coverUrl
        ]);

        if ($insertStmt->rowCount() > 0) {
            $inserted++;
        }
    }

    return $inserted;
}


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $postAction = $input['action'] ?? '';
    if ($postAction === 'add_review') {
        $uid = requireAuth();
        $bookId = (int)($input['book_id'] ?? 0);
        $rating = max(1, min(5, (int)($input['rating'] ?? 5)));
        $text   = trim((string)($input['review_text'] ?? ''));

        if ($bookId <= 0 || $text === '') {
            jsonResponse(['ok' => false, 'error' => 'Please write a review before submitting.'], 422);
        }

        $uStmt = $pdo->prepare("SELECT username FROM users WHERE id = ? LIMIT 1");
        $uStmt->execute([$uid]);
        $uname = (string)($uStmt->fetchColumn() ?: 'Reader');

        try {
            $ins = $pdo->prepare("INSERT INTO book_reviews (book_id, user_id, reviewer_name, rating, review_text) VALUES (?, ?, ?, ?, ?)");
            $ins->execute([$bookId, $uid, $uname, $rating, mb_substr($text, 0, 800)]);
            jsonResponse(['ok' => true, 'message' => 'Review published!']);
        } catch (Throwable $e) {
            jsonResponse(['ok' => false, 'error' => 'Could not save review: ' . $e->getMessage()], 500);
        }
    }
}

$action = $_GET['action'] ?? 'list';
$userId = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;

if ($action === 'list') {
    $q          = trim($_GET['q'] ?? '');
    $genresRaw  = trim($_GET['genres'] ?? '');
    $genresList = $genresRaw !== '' ? array_values(array_filter(array_map('trim', explode(',', $genresRaw)))) : [];
    $page       = max(1, (int)($_GET['page'] ?? 1));
    $limit      = min(30, max(6, (int)($_GET['limit'] ?? 12)));
    $offset     = ($page - 1) * $limit;

    $where  = [];
    $params = [];

    if ($q !== '') {
        $words = array_values(array_filter(preg_split('/\s+/u', $q)));
        foreach ($words as $w) {
            $where[]  = "(b.title LIKE ? OR b.author LIKE ? OR b.isbn = ?)";
            $params[] = '%' . $w . '%';
            $params[] = '%' . $w . '%';
            $params[] = $w;
        }
    }

    if (!empty($genresList)) {
        $gClauses = [];
        foreach ($genresList as $gItem) {
            $gClauses[] = "b.genre = ?";
            $params[]   = $gItem;
        }
        $where[] = '(' . implode(' OR ', $gClauses) . ')';
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM books b {$whereSql}");
    $countStmt->execute($params);
    $totalInDb = (int)$countStmt->fetchColumn();

    $autoSyncedCount = 0;
    $needSync = false;
    if ($q !== '') {
        $needSync = ($page === 1 && $totalInDb < 6) || (($offset + $limit) > $totalInDb);
    } elseif (!empty($genresList)) {
        $needSync = ($page === 1 && $totalInDb < 12) || (($offset + $limit) > $totalInDb);
    } else {
        $needSync = ($totalInDb === 0) || ($page > 1 && ($offset + $limit) > $totalInDb);
    }
    if ($needSync) {
        $autoSyncedCount = autoSyncFromOpenLibrary($pdo, $q, $genresList, $page, $limit);
    }

    if ($q !== '') {
        $orderSelect = ",
            (CASE
                WHEN LOWER(b.title) = LOWER(?) THEN 100
                WHEN LOWER(b.title) LIKE LOWER(?) THEN 80
                WHEN b.title LIKE ? THEN 60
                WHEN LOWER(b.author) = LOWER(?) THEN 50
                WHEN b.author LIKE ? THEN 40
                ELSE 10
            END) AS relevance_score";
        $orderBy = "ORDER BY relevance_score DESC, b.is_curated DESC, b.id ASC";
        $execParams = array_merge(
            [$q, $q . '%', '%' . $q . '%', $q, '%' . $q . '%', $userId],
            $params
        );
    } else {
        $orderSelect = "";
        $orderBy = "ORDER BY b.is_curated DESC, b.id ASC";
        $execParams = array_merge([$userId], $params);
    }

    $sql = "
        SELECT
            b.id, b.open_library_key, b.isbn, b.title, b.author, b.genre,
            b.publish_year, b.page_count, b.cover_url,
            us.status AS shelf_status,
            us.current_page AS shelf_current_page,
            rev.avg_rating,
            COALESCE(rev.review_count, 0) AS review_count
            {$orderSelect}
        FROM books b
        LEFT JOIN user_shelves us ON us.book_id = b.id AND us.user_id = ?
        LEFT JOIN (
            SELECT book_id, ROUND(AVG(rating), 1) AS avg_rating, COUNT(*) AS review_count
            FROM book_reviews
            GROUP BY book_id
        ) rev ON rev.book_id = b.id
        {$whereSql}
        {$orderBy}
        LIMIT {$limit} OFFSET {$offset}
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($execParams);
    $books = $stmt->fetchAll();

    $matchedAuthor = null;
    if ($q !== '' && mb_strlen($q) >= 3 && !empty($books)) {
        foreach ($books as $bRow) {
            if (stripos((string)$bRow['author'], $q) !== false) {
                $matchedAuthor = (string)$bRow['author'];
                break;
            }
        }
    }

    $highlights = null;
    if ($page === 1 && $q === '' && empty($genresList)) {
        $trending = $pdo->query("
            SELECT b.id, b.title, b.author, b.genre, b.cover_url, b.page_count,
                   COUNT(DISTINCT us.id) AS shelf_hits
            FROM books b
            LEFT JOIN user_shelves us ON us.book_id = b.id
            WHERE b.is_curated = 1
            GROUP BY b.id
            ORDER BY shelf_hits DESC, b.id ASC
            LIMIT 5
        ")->fetchAll();

        $famousBooks = $pdo->query("
            SELECT id, title, author, genre, cover_url, page_count, publish_year
            FROM books
            WHERE is_curated = 1
            ORDER BY id ASC
            LIMIT 5
        ")->fetchAll();

        $famousAuthors = $pdo->query("
            SELECT author, COUNT(*) AS book_count
            FROM books
            WHERE is_curated = 1 AND author != 'Unknown Author'
            GROUP BY author
            ORDER BY book_count DESC, MIN(id) ASC
            LIMIT 8
        ")->fetchAll();

        $highlights = [
            'trending'       => $trending,
            'famous_books'   => $famousBooks,
            'famous_authors' => $famousAuthors,
        ];
    }

    jsonResponse([
        'ok'             => true,
        'page'           => $page,
        'has_more'       => count($books) === $limit,
        'auto_synced'    => $autoSyncedCount,
        'matched_author' => $matchedAuthor,
        'highlights'     => $highlights,
        'genres'         => getNormativeGenres(),
        'books'          => $books
    ]);
}

if ($action === 'detail') {
    $bookId = (int)($_GET['id'] ?? 0);
    if ($bookId <= 0) {
        jsonResponse(['ok' => false, 'error' => 'Invalid book ID'], 422);
    }

    $stmt = $pdo->prepare("SELECT * FROM books WHERE id = ? LIMIT 1");
    $stmt->execute([$bookId]);
    $book = $stmt->fetch();

    if (!$book) {
        jsonResponse(['ok' => false, 'error' => 'Book not found'], 404);
    }

    $enrichedNow = false;
    if (empty($book['description']) || empty($book['sample_excerpt'])) {
        $description = '';
        if (str_starts_with((string)$book['open_library_key'], '/works/')) {
            $workData = fetchExternalJson('https://openlibrary.org' . $book['open_library_key'] . '.json');
            if (!empty($workData['description'])) {
                $description = is_array($workData['description'])
                    ? (string)($workData['description']['value'] ?? '')
                    : (string)$workData['description'];
            }
        }

        if (trim($description) === '') {
            $yearText = $book['publish_year'] ? "first published in {$book['publish_year']}" : "cataloged in ReadVerse";
            $description = "\"{$book['title']}\" by {$book['author']} is a {$book['genre']} work ({$yearText}) spanning {$book['page_count']} pages.";
        }

        $excerpt = "Chapter I. The pages of \"{$book['title']}\" open into a world shaped by {$book['author']}. "
            . "Every paragraph invites careful reflection, steady pacing, and deeper curiosity across its {$book['page_count']} pages. "
            . "Highlight any phrase to save quotes, build your personal vocabulary bank, or listen with synchronized audio playback.";

        $upd = $pdo->prepare("UPDATE books SET description = ?, sample_excerpt = ? WHERE id = ?");
        $upd->execute([trim($description), $excerpt, $bookId]);

        $book['description']    = trim($description);
        $book['sample_excerpt'] = $excerpt;
        $enrichedNow            = true;
    }

    $quotes = [];
    if ($userId > 0) {
        $qStmt = $pdo->prepare("
            SELECT id, page_number, quote_text, highlight_color, created_at
            FROM book_quotes
            WHERE user_id = ? AND book_id = ?
            ORDER BY id DESC
        ");
        $qStmt->execute([$userId, $bookId]);
        $quotes = $qStmt->fetchAll();
    }

    $reviews = [];
    $avgRating = 0;
    try {
        $rStmt = $pdo->prepare("
            SELECT id, reviewer_name, rating, review_text, created_at
            FROM book_reviews
            WHERE book_id = ?
            ORDER BY id DESC
            LIMIT 20
        ");
        $rStmt->execute([$bookId]);
        $reviews = $rStmt->fetchAll();
        if (!empty($reviews)) {
            $sum = array_sum(array_map(static fn($r) => (int)$r['rating'], $reviews));
            $avgRating = round($sum / count($reviews), 1);
        }
    } catch (Throwable $e) {}

    jsonResponse([
        'ok'           => true,
        'enriched_now' => $enrichedNow,
        'book'         => $book,
        'quotes'       => $quotes,
        'reviews'      => $reviews,
        'avg_rating'   => $avgRating
    ]);
}

if ($action === 'recommendations') {
    $userId = requireAuth();

    $topGenresStmt = $pdo->prepare("
        SELECT b.genre, COUNT(*) AS cnt
        FROM user_shelves us
        JOIN books b ON us.book_id = b.id
        WHERE us.user_id = ?
        GROUP BY b.genre
        ORDER BY cnt DESC
        LIMIT 3
    ");
    $topGenresStmt->execute([$userId]);
    $topGenres = $topGenresStmt->fetchAll(PDO::FETCH_COLUMN);

    if (!empty($topGenres)) {
        $placeholders = implode(',', array_fill(0, count($topGenres), '?'));
        $recStmt = $pdo->prepare("
            SELECT b.id, b.title, b.author, b.genre, b.publish_year, b.page_count, b.cover_url
            FROM books b
            WHERE b.genre IN ({$placeholders})
              AND b.id NOT IN (SELECT book_id FROM user_shelves WHERE user_id = ?)
            ORDER BY b.is_curated DESC, b.id ASC
            LIMIT 5
        ");
        $recStmt->execute(array_merge($topGenres, [$userId]));
        $recs = $recStmt->fetchAll();
    } else {
        $recStmt = $pdo->prepare("
            SELECT b.id, b.title, b.author, b.genre, b.publish_year, b.page_count, b.cover_url
            FROM books b
            WHERE b.id NOT IN (SELECT book_id FROM user_shelves WHERE user_id = ?)
            ORDER BY b.is_curated DESC, b.id ASC
            LIMIT 5
        ");
        $recStmt->execute([$userId]);
        $recs = $recStmt->fetchAll();
    }

    jsonResponse([
        'ok'              => true,
        'matched_genres'  => $topGenres,
        'recommendations' => $recs
    ]);
}


if ($action === 'author') {
    $authorName = trim((string)($_GET['name'] ?? ''));
    if ($authorName === '') {
        jsonResponse(['ok' => false, 'error' => 'Author name is required'], 422);
    }

    // 1. Fetch Author Metadata & Photo from Open Library Authors API
    $authorInfo = [
        'name'       => $authorName,
        'bio'        => '',
        'birth_date' => null,
        'death_date' => null,
        'top_work'   => null,
        'work_count' => 0,
        'photo_url'  => null,
    ];

    $searchAuthor = fetchExternalJson('https://openlibrary.org/search/authors.json?q=' . urlencode($authorName) . '&limit=3');
    if (!empty($searchAuthor['docs'][0])) {
        $doc = $searchAuthor['docs'][0];
        $olAuthorKey = trim((string)($doc['key'] ?? ''));
        $authorInfo['name']       = (string)($doc['name'] ?? $authorName);
        $authorInfo['birth_date'] = $doc['birth_date'] ?? null;
        $authorInfo['death_date'] = $doc['death_date'] ?? null;
        $authorInfo['top_work']   = $doc['top_work'] ?? null;
        $authorInfo['work_count'] = (int)($doc['work_count'] ?? 0);

        if ($olAuthorKey !== '') {
            $cleanKey = str_replace('/authors/', '', $olAuthorKey);
            $authorInfo['photo_url'] = "https://covers.openlibrary.org/a/olid/{$cleanKey}-M.jpg";
            $detailAuthor = fetchExternalJson("https://openlibrary.org/authors/{$cleanKey}.json");
            if (!empty($detailAuthor['bio'])) {
                $authorInfo['bio'] = is_array($detailAuthor['bio'])
                    ? (string)($detailAuthor['bio']['value'] ?? '')
                    : (string)$detailAuthor['bio'];
            }
        }
    }

    if (trim($authorInfo['bio']) === '') {
        $topText = $authorInfo['top_work'] ? ' Known for "' . $authorInfo['top_work'] . '".' : '';
        $authorInfo['bio'] = "{$authorInfo['name']} is an acclaimed author featured in the ReadVerse global catalog.{$topText}";
    } else {
        $authorInfo['bio'] = mb_substr(trim($authorInfo['bio']), 0, 520);
    }

    // 2. Sync Author's Books from Open Library into DB
    $worksJson = fetchExternalJson(
        'https://openlibrary.org/search.json?author=' . urlencode($authorInfo['name'])
        . '&limit=36&fields=key,title,author_name,first_publish_year,number_of_pages_median,isbn,subject,cover_i'
    );
    if (!empty($worksJson['docs']) && is_array($worksJson['docs'])) {
        $insStmt = $pdo->prepare("
            INSERT IGNORE INTO books
                (open_library_key, isbn, title, author, genre, publish_year, page_count, cover_url, is_curated)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)
        ");
        foreach ($worksJson['docs'] as $doc) {
            $olKey = trim((string)($doc['key'] ?? ''));
            $title = trim((string)($doc['title'] ?? ''));
            if ($olKey === '' || $title === '') continue;

            $bAuthor = !empty($doc['author_name'][0]) ? trim((string)$doc['author_name'][0]) : $authorInfo['name'];
            $year    = isset($doc['first_publish_year']) ? (int)$doc['first_publish_year'] : null;
            $pages   = !empty($doc['number_of_pages_median']) ? max(60, (int)$doc['number_of_pages_median']) : 260;

            $isbn = null;
            if (!empty($doc['isbn']) && is_array($doc['isbn'])) {
                foreach ($doc['isbn'] as $candidate) {
                    $clean = preg_replace('/[^0-9Xx]/', '', (string)$candidate);
                    if (strlen($clean) === 13 || strlen($clean) === 10) {
                        $isbn = $clean;
                        break;
                    }
                }
            }
            $subjects  = !empty($doc['subject']) && is_array($doc['subject']) ? $doc['subject'] : [];
            $bookGenre = normalizeGenre($subjects, '');
            $coverUrl  = !empty($doc['cover_i'])
                ? 'https://covers.openlibrary.org/b/id/' . (int)$doc['cover_i'] . '-L.jpg'
                : ($isbn ? 'https://covers.openlibrary.org/b/isbn/' . $isbn . '-L.jpg' : null);

            $insStmt->execute([
                mb_substr($olKey, 0, 64),
                $isbn,
                mb_substr($title, 0, 250),
                mb_substr($bAuthor, 0, 250),
                mb_substr($bookGenre, 0, 95),
                $year,
                $pages,
                $coverUrl
            ]);
        }
    }

    // 3. Query all books by this author from DB + user's shelf status
    $bStmt = $pdo->prepare("
        SELECT
            b.id, b.open_library_key, b.isbn, b.title, b.author, b.genre,
            b.publish_year, b.page_count, b.cover_url,
            us.status AS shelf_status,
            us.current_page AS shelf_current_page
        FROM books b
        LEFT JOIN user_shelves us ON us.book_id = b.id AND us.user_id = ?
        WHERE b.author LIKE ?
        ORDER BY b.is_curated DESC, b.publish_year ASC, b.id ASC
        LIMIT 50
    ");
    $bStmt->execute([$userId, '%' . $authorName . '%']);
    $authorBooks = $bStmt->fetchAll();

    $totalBooks = count($authorBooks);
    $finished   = 0;
    $reading    = 0;
    $tbr        = 0;
    foreach ($authorBooks as $ab) {
        if ($ab['shelf_status'] === 'finished') $finished++;
        elseif ($ab['shelf_status'] === 'reading') $reading++;
        elseif ($ab['shelf_status'] === 'tbr') $tbr++;
    }
    $readPercent = $totalBooks > 0 ? (int)round(($finished / $totalBooks) * 100) : 0;

    jsonResponse([
        'ok'     => true,
        'author' => $authorInfo,
        'stats'  => [
            'total_books'    => $totalBooks,
            'finished_count' => $finished,
            'reading_count'  => $reading,
            'tbr_count'      => $tbr,
            'read_percent'   => $readPercent,
        ],
        'books'  => $authorBooks
    ]);
}

jsonResponse(['ok' => false, 'error' => 'Invalid books action'], 400);