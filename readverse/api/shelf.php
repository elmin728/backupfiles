<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

$userId = requireAuth();
$method = $_SERVER['REQUEST_METHOD'];

// 1. Get User Shelves (TBR, Currently Reading, Finished) + Top 3 All-Time Favorites
if ($method === 'GET') {
    $shelfStmt = $pdo->prepare("
        SELECT
            us.id AS shelf_id, us.status, us.current_page, us.updated_at,
            b.id AS book_id, b.title, b.author, b.genre, b.publish_year, b.page_count, b.cover_url
        FROM user_shelves us
        JOIN books b ON us.book_id = b.id
        WHERE us.user_id = ?
        ORDER BY us.updated_at DESC
    ");
    $shelfStmt->execute([$userId]);
    $rows = $shelfStmt->fetchAll();

    $grouped = [
        'tbr'      => [],
        'reading'  => [],
        'finished' => []
    ];
    foreach ($rows as $r) {
        $grouped[$r['status']][] = $r;
    }

    $favStmt = $pdo->prepare("
        SELECT
            uf.rank_position,
            b.id AS book_id, b.title, b.author, b.genre, b.publish_year, b.cover_url
        FROM user_favorites uf
        JOIN books b ON uf.book_id = b.id
        WHERE uf.user_id = ?
        ORDER BY uf.rank_position ASC
    ");
    $favStmt->execute([$userId]);
    $favorites = $favStmt->fetchAll();

    jsonResponse([
        'ok'        => true,
        'shelves'   => $grouped,
        'favorites' => $favorites
    ]);
}

if ($method !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
}

$input  = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $input['action'] ?? '';

// 2. Add or Move Book Across Shelves (Drag & Drop or Button)
if ($action === 'upsert') {
    $bookId = (int)($input['book_id'] ?? 0);
    $status = trim($input['status'] ?? 'tbr');

    if ($bookId <= 0 || !in_array($status, ['tbr', 'reading', 'finished'], true)) {
        jsonResponse(['ok' => false, 'error' => 'Invalid book or shelf status'], 422);
    }

    $bookStmt = $pdo->prepare("SELECT page_count FROM books WHERE id = ? LIMIT 1");
    $bookStmt->execute([$bookId]);
    $book = $bookStmt->fetch();
    if (!$book) {
        jsonResponse(['ok' => false, 'error' => 'Book not found'], 404);
    }

    $pageCount = (int)$book['page_count'];

    $curStmt = $pdo->prepare("SELECT current_page FROM user_shelves WHERE user_id = ? AND book_id = ? LIMIT 1");
    $curStmt->execute([$userId, $bookId]);
    $existing = $curStmt->fetch();

    $prevPage = $existing ? (int)$existing['current_page'] : 0;
    $newPage  = ($status === 'finished') ? $pageCount : $prevPage;

    $upsert = $pdo->prepare("
        INSERT INTO user_shelves (user_id, book_id, status, current_page)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE status = VALUES(status), current_page = VALUES(current_page)
    ");
    $upsert->execute([$userId, $bookId, $status, $newPage]);

    // Log delta pages if marked finished
    if ($status === 'finished' && $newPage > $prevPage) {
        $log = $pdo->prepare("INSERT INTO reading_logs (user_id, book_id, pages_read, log_date) VALUES (?, ?, ?, CURDATE())");
        $log->execute([$userId, $bookId, $newPage - $prevPage]);
    }

    jsonResponse(['ok' => true, 'status' => $status, 'current_page' => $newPage]);
}

// 3. Log Reading Progress (+Pages)
if ($action === 'progress') {
    $bookId   = (int)($input['book_id'] ?? 0);
    $addPages = max(1, (int)($input['pages_read'] ?? 10));

    $stmt = $pdo->prepare("
        SELECT us.current_page, b.page_count
        FROM user_shelves us
        JOIN books b ON us.book_id = b.id
        WHERE us.user_id = ? AND us.book_id = ?
        LIMIT 1
    ");
    $stmt->execute([$userId, $bookId]);
    $row = $stmt->fetch();

    if (!$row) {
        jsonResponse(['ok' => false, 'error' => 'Add this book to your shelf first'], 404);
    }

    $prevPage  = (int)$row['current_page'];
    $pageCount = (int)$row['page_count'];
    $newPage   = min($pageCount, $prevPage + $addPages);
    $delta     = $newPage - $prevPage;
    $newStatus = ($newPage >= $pageCount) ? 'finished' : 'reading';

    $upd = $pdo->prepare("UPDATE user_shelves SET current_page = ?, status = ? WHERE user_id = ? AND book_id = ?");
    $upd->execute([$newPage, $newStatus, $userId, $bookId]);

    if ($delta > 0) {
        $log = $pdo->prepare("INSERT INTO reading_logs (user_id, book_id, pages_read, log_date) VALUES (?, ?, ?, CURDATE())");
        $log->execute([$userId, $bookId, $delta]);
    }

    jsonResponse([
        'ok'           => true,
        'current_page' => $newPage,
        'page_count'   => $pageCount,
        'status'       => $newStatus
    ]);
}

// 4. Remove Book from Shelf
if ($action === 'remove') {
    $bookId = (int)($input['book_id'] ?? 0);
    $del = $pdo->prepare("DELETE FROM user_shelves WHERE user_id = ? AND book_id = ?");
    $del->execute([$userId, $bookId]);
    jsonResponse(['ok' => true]);
}

// 5. Set Profile All-Time Top 3 Favorite Book (Rank 1, 2, or 3)
if ($action === 'set_favorite') {
    $bookId = (int)($input['book_id'] ?? 0);
    $rank   = (int)($input['rank_position'] ?? 0);

    if ($bookId <= 0 || !in_array($rank, [1, 2, 3], true)) {
        jsonResponse(['ok' => false, 'error' => 'Select a valid book and rank (1 to 3)'], 422);
    }

    $pdo->beginTransaction();
    try {
        // Remove book if already assigned to another rank, and clear target rank slot
        $delBook = $pdo->prepare("DELETE FROM user_favorites WHERE user_id = ? AND (book_id = ? OR rank_position = ?)");
        $delBook->execute([$userId, $bookId, $rank]);

        $ins = $pdo->prepare("INSERT INTO user_favorites (user_id, book_id, rank_position) VALUES (?, ?, ?)");
        $ins->execute([$userId, $bookId, $rank]);

        $pdo->commit();
        jsonResponse(['ok' => true, 'message' => "Pinned to All-Time Favorite #{$rank}"]);
    } catch (Throwable $e) {
        $pdo->rollBack();
        jsonResponse(['ok' => false, 'error' => 'Could not update favorite book'], 500);
    }
}

// 6. Remove Book from All-Time Top 3 Favorites
if ($action === 'remove_favorite') {
    $rank = (int)($input['rank_position'] ?? 0);
    if (!in_array($rank, [1, 2, 3], true)) {
        jsonResponse(['ok' => false, 'error' => 'Select a valid rank (1 to 3)'], 422);
    }

    $del = $pdo->prepare("DELETE FROM user_favorites WHERE user_id = ? AND rank_position = ?");
    $del->execute([$userId, $rank]);
    jsonResponse(['ok' => true, 'message' => "Removed book from Top #{$rank}"]);
}

jsonResponse(['ok' => false, 'error' => 'Invalid shelf action'], 400);