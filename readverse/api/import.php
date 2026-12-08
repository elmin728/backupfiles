<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

$userId = requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'POST method required'], 405);
}

if (empty($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
    jsonResponse(['ok' => false, 'error' => 'Please upload a valid CSV export file.'], 422);
}

$platform = strtolower(trim($_POST['platform'] ?? 'goodreads'));
$allowedPlatforms = ['goodreads', 'storygraph', 'readverse'];
if (!in_array($platform, $allowedPlatforms, true)) {
    $platform = 'goodreads';
}
$tmpPath = $_FILES['csv_file']['tmp_name'];

$handle = fopen($tmpPath, 'r');
if (!$handle) {
    jsonResponse(['ok' => false, 'error' => 'Unable to read uploaded CSV file.'], 500);
}

// Read header row, strip UTF-8 BOM if present, and normalize column names
$rawHeaders = fgetcsv($handle);
if (!$rawHeaders) {
    fclose($handle);
    jsonResponse(['ok' => false, 'error' => 'CSV file is empty.'], 422);
}

$headers = array_map(static function ($h): string {
    $clean = preg_replace('/^\xEF\xBB\xBF/', '', (string)$h);
    return strtolower(trim($clean));
}, $rawHeaders);

function getCol(array $row, array $headers, array $candidates): string {
    foreach ($candidates as $name) {
        $idx = array_search($name, $headers, true);
        if ($idx !== false && isset($row[$idx])) {
            return trim((string)$row[$idx]);
        }
    }
    return '';
}

function mapShelfStatus(string $raw): string {
    $val = strtolower(trim($raw));
    if (in_array($val, ['read', 'finished', 'completed'], true)) {
        return 'finished';
    }
    if (in_array($val, ['currently-reading', 'currently reading', 'reading'], true)) {
        return 'reading';
    }
    return 'tbr';
}

$findBookStmt = $pdo->prepare("SELECT id, page_count FROM books WHERE open_library_key = ? OR (isbn IS NOT NULL AND isbn = ?) LIMIT 1");
$insertBookStmt = $pdo->prepare("
    INSERT INTO books (open_library_key, isbn, title, author, genre, publish_year, page_count, cover_url)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
");
$upsertShelfStmt = $pdo->prepare("
    INSERT INTO user_shelves (user_id, book_id, status, current_page)
    VALUES (?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE status = VALUES(status), current_page = VALUES(current_page)
");
$insertLogStmt = $pdo->prepare("
    INSERT INTO reading_logs (user_id, book_id, pages_read, log_date)
    VALUES (?, ?, ?, CURDATE())
");

$imported = 0;

$pdo->beginTransaction();
try {
    while (($row = fgetcsv($handle)) !== false) {
        $title  = getCol($row, $headers, ['title', 'book title']);
        $author = getCol($row, $headers, ['author', 'authors', 'author l-f']);

        if ($title === '') {
            continue;
        }
        if ($author === '') {
            $author = 'Unknown Author';
        }

        // Clean Goodreads ISBN format like ="0451524934"
        $rawIsbn = getCol($row, $headers, ['isbn13', 'isbn', 'isbn/uid']);
        $isbn    = preg_replace('/[^0-9Xx]/', '', $rawIsbn);
        $isbn    = $isbn !== '' ? $isbn : null;

        $pagesRaw  = (int)preg_replace('/[^0-9]/', '', getCol($row, $headers, ['total pages', 'number of pages', 'pages', 'page count']));
        $pageCount = $pagesRaw > 0 ? $pagesRaw : 250;

        $yearRaw     = (int)preg_replace('/[^0-9]/', '', getCol($row, $headers, ['publish year', 'year published', 'original publication year', 'publication year']));
        $publishYear = ($yearRaw >= 1000 && $yearRaw <= 2030) ? $yearRaw : null;

        $genreRaw = getCol($row, $headers, ['genre', 'bookshelves', 'genres', 'moods']);
        $genre    = $genreRaw !== '' ? ucfirst(trim(explode(',', $genreRaw)[0])) : ucfirst($platform) . ' Import';

        $shelfRaw = getCol($row, $headers, ['shelf status', 'exclusive shelf', 'read status', 'shelf', 'status']);
        $status   = mapShelfStatus($shelfRaw);

        $olKey    = 'imp_' . substr(md5(strtolower($title . '|' . $author)), 0, 20);
        $coverUrl = $isbn ? "https://covers.openlibrary.org/b/isbn/{$isbn}-L.jpg" : null;

        $findBookStmt->execute([$olKey, $isbn ?? '__none__']);
        $existingBook = $findBookStmt->fetch();

        if ($existingBook) {
            $bookId    = (int)$existingBook['id'];
            $pageCount = (int)$existingBook['page_count'];
        } else {
            $insertBookStmt->execute([
                $olKey, $isbn, mb_substr($title, 0, 250), mb_substr($author, 0, 250),
                mb_substr($genre, 0, 95), $publishYear, $pageCount, $coverUrl
            ]);
            $bookId = (int)$pdo->lastInsertId();
        }

        $curPageRaw = getCol($row, $headers, ['current page']);
        if ($status === 'finished') {
            $currentPage = $pageCount;
        } elseif ($curPageRaw !== '' && is_numeric($curPageRaw)) {
            $currentPage = min($pageCount, max(0, (int)$curPageRaw));
        } elseif ($status === 'reading') {
            $currentPage = (int)round($pageCount * 0.35);
        } else {
            $currentPage = 0;
        }

        $upsertShelfStmt->execute([$userId, $bookId, $status, $currentPage]);

        if ($status === 'finished') {
            $insertLogStmt->execute([$userId, $bookId, $pageCount]);
        }

        $imported++;
    }

    $pdo->commit();
    fclose($handle);

    $platformLabel = $platform === 'readverse' ? 'ReadVerse' : ($platform === 'storygraph' ? 'The StoryGraph' : 'Goodreads');
    jsonResponse([
        'ok'       => true,
        'imported' => $imported,
        'platform' => $platform,
        'message'  => "Successfully imported {$imported} books from {$platformLabel}."
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fclose($handle);
    jsonResponse(['ok' => false, 'error' => 'Failed while processing CSV rows.'], 500);
}