<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

$userId = requireAuth();
$method = $_SERVER['REQUEST_METHOD'];

function getUserPlanFlags(PDO $pdo, int $userId): array {
    $stmt = $pdo->prepare("
        SELECT p.*
        FROM users u
        JOIN plans p ON u.active_plan_id = p.id
        WHERE u.id = ?
        LIMIT 1
    ");
    $stmt->execute([$userId]);
    return $stmt->fetch() ?: [];
}

function lookupWordDefinition(string $word, string $targetLang = 'es'): string {
    $clean = trim($word);
    if ($clean === '') {
        return '';
    }

    // Try live translation API first (English -> target language)
    $url = 'https://api.mymemory.translated.net/get?q=' . urlencode($clean) . '&langpair=en|' . urlencode($targetLang);
    $ctx = stream_context_create(['http' => ['timeout' => 4]]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw) {
        $json = json_decode($raw, true);
        $translated = trim((string)($json['responseData']['translatedText'] ?? ''));
        if ($translated !== '' && strcasecmp($translated, $clean) !== 0) {
            return $translated;
        }
    }

    // Fallback dictionary lookup for single words
    if (!str_contains($clean, ' ')) {
        $dictUrl = 'https://api.dictionaryapi.dev/api/v2/entries/en/' . urlencode(strtolower($clean));
        $dictRaw = @file_get_contents($dictUrl, false, $ctx);
        if ($dictRaw) {
            $dictJson = json_decode($dictRaw, true);
            $def = $dictJson[0]['meanings'][0]['definitions'][0]['definition'] ?? '';
            if ($def !== '') {
                return mb_substr((string)$def, 0, 180);
            }
        }
    }

    return "Contextual literary term: \"{$clean}\"";
}

// 1. GET Vocabulary Bank or Saved Quotes
if ($method === 'GET') {
    $action = $_GET['action'] ?? 'vocabulary';

    if ($action === 'vocabulary') {
        $stmt = $pdo->prepare("
            SELECT uv.id, uv.word, uv.translation, uv.created_at, b.title AS book_title
            FROM user_vocabulary uv
            LEFT JOIN books b ON uv.book_id = b.id
            WHERE uv.user_id = ?
            ORDER BY uv.id DESC
        ");
        $stmt->execute([$userId]);
        jsonResponse(['ok' => true, 'words' => $stmt->fetchAll()]);
    }

    if ($action === 'quotes') {
        $stmt = $pdo->prepare("
            SELECT bq.id, bq.page_number, bq.quote_text, bq.highlight_color, bq.created_at,
                   b.id AS book_id, b.title AS book_title, b.author AS book_author
            FROM book_quotes bq
            JOIN books b ON bq.book_id = b.id
            WHERE bq.user_id = ?
            ORDER BY bq.id DESC
        ");
        $stmt->execute([$userId]);
        jsonResponse(['ok' => true, 'quotes' => $stmt->fetchAll()]);
    }

    jsonResponse(['ok' => false, 'error' => 'Invalid reader GET action'], 400);
}

// 2. POST Actions: Save Quote, Lookup/Save Vocabulary, Delete
if ($method === 'POST') {
    $input  = json_decode(file_get_contents('php://input'), true) ?? [];
    $action = $input['action'] ?? '';

    // Save Highlight / Quote
    if ($action === 'save_quote') {
        $bookId = (int)($input['book_id'] ?? 0);
        $page   = max(1, (int)($input['page_number'] ?? 1));
        $text   = trim((string)($input['quote_text'] ?? ''));
        $color  = trim((string)($input['highlight_color'] ?? '#fde047'));

        if ($bookId <= 0 || $text === '') {
            jsonResponse(['ok' => false, 'error' => 'Book ID and highlight text are required.'], 422);
        }

        $ins = $pdo->prepare("
            INSERT INTO book_quotes (user_id, book_id, page_number, quote_text, highlight_color)
            VALUES (?, ?, ?, ?, ?)
        ");
        $ins->execute([$userId, $bookId, $page, $text, $color]);

        jsonResponse([
            'ok'       => true,
            'quote_id' => (int)$pdo->lastInsertId(),
            'message'  => 'Highlight saved to your quote collection.'
        ]);
    }

    // Delete Quote
    if ($action === 'delete_quote') {
        $quoteId = (int)($input['quote_id'] ?? 0);
        $del = $pdo->prepare("DELETE FROM book_quotes WHERE id = ? AND user_id = ?");
        $del->execute([$quoteId, $userId]);
        jsonResponse(['ok' => true]);
    }

    // Instant Lookup (Free: simple explanation; Premium/Ultra: Translation + Save to Personal Vocabulary Bank)
    if ($action === 'lookup_word') {
        $word       = trim((string)($input['word'] ?? ''));
        $bookId     = !empty($input['book_id']) ? (int)$input['book_id'] : null;
        $saveToBank = !empty($input['save']);
        $targetLang = trim((string)($input['lang'] ?? 'es'));

        if ($word === '') {
            jsonResponse(['ok' => false, 'error' => 'Select a word first.'], 422);
        }

        // Preserve spaces & punctuation for multi-word passages (Parallel Reader)
        $cleanWord = str_contains($word, ' ')
            ? trim((string)preg_replace('/[^\p{L}\p{N}\s.,!?;:\'"-]/u', '', $word))
            : trim((string)preg_replace('/[^\p{L}\p{N}\'-]/u', '', $word));

        if ($cleanWord === '') {
            jsonResponse(['ok' => false, 'error' => 'Select a valid word first.'], 422);
        }

        $meaning = lookupWordDefinition($cleanWord, $targetLang);

        if ($saveToBank) {
            $plan = getUserPlanFlags($pdo, $userId);
            if (empty($plan['has_vocabulary_bank'])) {
                jsonResponse([
                    'ok'            => false,
                    'error'         => 'PLAN_REQUIRED',
                    'required_plan' => 'premium',
                    'meaning'       => $meaning,
                    'message'       => 'Saving words to Personal Vocabulary Bank requires Premium or Ultra.'
                ], 403);
            }

            $upsert = $pdo->prepare("
                INSERT INTO user_vocabulary (user_id, book_id, word, translation)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE translation = VALUES(translation), book_id = VALUES(book_id)
            ");
            $upsert->execute([$userId, $bookId, mb_substr($cleanWord, 0, 100), mb_substr($meaning, 0, 250)]);
        }

        jsonResponse([
            'ok'      => true,
            'word'    => $cleanWord,
            'meaning' => $meaning,
            'saved'   => $saveToBank
        ]);
    }

    // Delete Saved Word
    if ($action === 'delete_word') {
        $wordId = (int)($input['word_id'] ?? 0);
        $del = $pdo->prepare("DELETE FROM user_vocabulary WHERE id = ? AND user_id = ?");
        $del->execute([$wordId, $userId]);
        jsonResponse(['ok' => true]);
    }
}

jsonResponse(['ok' => false, 'error' => 'Invalid reader request'], 400);