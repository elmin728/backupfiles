<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

$userId = requireAuth();

// 1. Summary KPIs
$shelfCountsStmt = $pdo->prepare("
    SELECT status, COUNT(*) AS cnt, COALESCE(SUM(current_page), 0) AS pages
    FROM user_shelves
    WHERE user_id = ?
    GROUP BY status
");
$shelfCountsStmt->execute([$userId]);
$shelfRows = $shelfCountsStmt->fetchAll();

$kpis = [
    'tbr'             => 0,
    'reading'         => 0,
    'finished'        => 0,
    'pages_completed' => 0,
    'quotes_saved'    => 0,
    'vocab_saved'     => 0
];

foreach ($shelfRows as $r) {
    $st = $r['status'];
    if (isset($kpis[$st])) {
        $kpis[$st] = (int)$r['cnt'];
    }
    $kpis['pages_completed'] += (int)$r['pages'];
}

$qCount = $pdo->prepare("SELECT COUNT(*) FROM book_quotes WHERE user_id = ?");
$qCount->execute([$userId]);
$kpis['quotes_saved'] = (int)$qCount->fetchColumn();

$vCount = $pdo->prepare("SELECT COUNT(*) FROM user_vocabulary WHERE user_id = ?");
$vCount->execute([$userId]);
$kpis['vocab_saved'] = (int)$vCount->fetchColumn();

// 2. Genre Breakdown (Replaces Heatmap)
$genreStmt = $pdo->prepare("
    SELECT b.genre, COUNT(*) AS book_count, COALESCE(SUM(us.current_page), 0) AS total_pages
    FROM user_shelves us
    JOIN books b ON us.book_id = b.id
    WHERE us.user_id = ?
    GROUP BY b.genre
    ORDER BY book_count DESC, total_pages DESC
    LIMIT 6
");
$genreStmt->execute([$userId]);
$genres = $genreStmt->fetchAll();

// 3. Monthly Reading Pace (Last 6 Months)
$paceStmt = $pdo->prepare("
    SELECT
        DATE_FORMAT(log_date, '%Y-%m') AS ym,
        DATE_FORMAT(log_date, '%b %Y') AS month_label,
        COALESCE(SUM(pages_read), 0) AS pages_read,
        COUNT(DISTINCT book_id) AS books_touched
    FROM reading_logs
    WHERE user_id = ?
      AND log_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY ym, month_label
    ORDER BY ym ASC
");
$paceStmt->execute([$userId]);
$monthlyPace = $paceStmt->fetchAll();

// 4. Recent Quotes for Canvas Card Generator
$quotesStmt = $pdo->prepare("
    SELECT bq.id, bq.page_number, bq.quote_text, bq.highlight_color,
           b.title AS book_title, b.author AS book_author
    FROM book_quotes bq
    JOIN books b ON bq.book_id = b.id
    WHERE bq.user_id = ?
    ORDER BY bq.id DESC
    LIMIT 8
");
$quotesStmt->execute([$userId]);
$quotes = $quotesStmt->fetchAll();

jsonResponse([
    'ok'           => true,
    'kpis'         => $kpis,
    'genres'       => $genres,
    'monthly_pace' => $monthlyPace,
    'quotes'       => $quotes
]);