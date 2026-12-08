<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

$userId = requireAuth();
$format = strtolower(trim($_GET['format'] ?? 'csv'));

// Fetch User Info
$uStmt = $pdo->prepare("
    SELECT u.username, u.email, p.name AS plan_name
    FROM users u
    JOIN plans p ON u.active_plan_id = p.id
    WHERE u.id = ?
");
$uStmt->execute([$userId]);
$user = $uStmt->fetch();

// Fetch User Shelf Books
$sStmt = $pdo->prepare("
    SELECT b.title, b.author, b.genre, b.publish_year, b.page_count, us.status, us.current_page, us.updated_at
    FROM user_shelves us
    JOIN books b ON us.book_id = b.id
    WHERE us.user_id = ?
    ORDER BY FIELD(us.status, 'reading', 'finished', 'tbr'), us.updated_at DESC
");
$sStmt->execute([$userId]);
$books = $sStmt->fetchAll();

// Fetch Top 3 Favorites
$fStmt = $pdo->prepare("
    SELECT uf.rank_position, b.title, b.author
    FROM user_favorites uf
    JOIN books b ON uf.book_id = b.id
    WHERE uf.user_id = ?
    ORDER BY uf.rank_position ASC
");
$fStmt->execute([$userId]);
$favorites = $fStmt->fetchAll();

// Fetch Saved Quotes
$qStmt = $pdo->prepare("
    SELECT b.title, bq.page_number, bq.quote_text
    FROM book_quotes bq
    JOIN books b ON bq.book_id = b.id
    WHERE bq.user_id = ?
    ORDER BY bq.id DESC
");
$qStmt->execute([$userId]);
$quotes = $qStmt->fetchAll();

// 1. CSV Export
if ($format === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="readverse_report_' . date('Y-m-d') . '.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ['Title', 'Author', 'Genre', 'Publish Year', 'Shelf Status', 'Current Page', 'Total Pages', 'Last Updated']);

    foreach ($books as $b) {
        fputcsv($out, [
            $b['title'],
            $b['author'],
            $b['genre'],
            $b['publish_year'] ?? '',
            strtoupper($b['status']),
            $b['current_page'],
            $b['page_count'],
            $b['updated_at']
        ]);
    }
    fclose($out);
    exit;
}

// 2. PDF Report (Print-ready formatted HTML document that triggers browser Save as PDF)
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>ReadVerse Reading Report — <?= htmlspecialchars($user['username']) ?></title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; color: #0f172a; margin: 36px; line-height: 1.5; }
        .toolbar { display: flex; justify-content: space-between; align-items: center; background: #f1f5f9; padding: 12px 18px; border-radius: 10px; margin-bottom: 24px; }
        .btn-print { background: #0284c7; color: #fff; border: none; padding: 10px 18px; border-radius: 8px; font-weight: 600; cursor: pointer; }
        h1 { margin: 0 0 4px; font-size: 26px; color: #0369a1; }
        .meta { color: #475569; font-size: 13px; margin-bottom: 24px; }
        h2 { font-size: 17px; border-bottom: 2px solid #e2e8f0; padding-bottom: 6px; margin-top: 26px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 13px; }
        th, td { border: 1px solid #cbd5e1; padding: 8px 10px; text-align: left; }
        th { background: #f8fafc; font-weight: 600; }
        .fav-grid { display: flex; gap: 14px; margin-top: 10px; }
        .fav-card { flex: 1; border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 14px; background: #f8fafc; }
        .quote-item { border-left: 3px solid #0284c7; padding: 6px 12px; margin: 10px 0; background: #f8fafc; font-style: italic; }
        @media print {
            .toolbar { display: none; }
            body { margin: 14mm; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <span><strong>ReadVerse PDF Report Preview</strong> — Choose "Save as PDF" in the print dialog.</span>
    <button class="btn-print" onclick="window.print()">Download / Save as PDF</button>
</div>

<h1>ReadVerse — Personal Reading Report</h1>
<div class="meta">
    Reader: <strong><?= htmlspecialchars($user['username']) ?></strong> (<?= htmlspecialchars($user['email']) ?>) &bull;
    Plan: <strong><?= htmlspecialchars($user['plan_name']) ?></strong> &bull;
    Generated on: <?= date('F j, Y') ?>
</div>

<?php if (!empty($favorites)): ?>
    <h2>All-Time Top 3 Favorite Books</h2>
    <div class="fav-grid">
        <?php foreach ($favorites as $fav): ?>
            <div class="fav-card">
                <strong>#<?= (int)$fav['rank_position'] ?> — <?= htmlspecialchars($fav['title']) ?></strong><br>
                <span style="color:#475569;font-size:12px;">by <?= htmlspecialchars($fav['author']) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<h2>Reading Shelves & Progress (<?= count($books) ?> Books)</h2>
<table>
    <thead>
    <tr>
        <th>Title</th>
        <th>Author</th>
        <th>Genre</th>
        <th>Status</th>
        <th>Progress</th>
    </tr>
    </thead>
    <tbody>
    <?php if (empty($books)): ?>
        <tr><td colspan="5">No books recorded in shelves yet.</td></tr>
    <?php else: ?>
        <?php foreach ($books as $b): ?>
            <tr>
                <td><strong><?= htmlspecialchars($b['title']) ?></strong></td>
                <td><?= htmlspecialchars($b['author']) ?></td>
                <td><?= htmlspecialchars($b['genre']) ?></td>
                <td><?= strtoupper(htmlspecialchars($b['status'])) ?></td>
                <td><?= (int)$b['current_page'] ?> / <?= (int)$b['page_count'] ?> pages</td>
            </tr>
        <?php endforeach; ?>
    <?php endif; ?>
    </tbody>
</table>

<?php if (!empty($quotes)): ?>
    <h2>Saved Highlights & Quotes (<?= count($quotes) ?>)</h2>
    <?php foreach ($quotes as $q): ?>
        <div class="quote-item">
            “<?= htmlspecialchars($q['quote_text']) ?>”<br>
            <small style="font-style:normal;color:#475569;">— <?= htmlspecialchars($q['title']) ?>, Page <?= (int)$q['page_number'] ?></small>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<script>
    window.addEventListener('load', () => setTimeout(() => window.print(), 350));
</script>
</body>
</html>