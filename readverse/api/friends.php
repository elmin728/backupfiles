<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

$userId = requireAuth();
$method = $_SERVER['REQUEST_METHOD'];

function computeTasteMatch(PDO $pdo, int $userA, int $userB): int {
    $stmt = $pdo->prepare("SELECT DISTINCT book_id FROM user_shelves WHERE user_id = ?");
    $stmt->execute([$userA]);
    $booksA = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $stmt->execute([$userB]);
    $booksB = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($booksA) || empty($booksB)) {
        return 50;
    }

    $shared = count(array_intersect($booksA, $booksB));
    $union  = count(array_unique(array_merge($booksA, $booksB)));
    $score  = (int)round(($shared / max(1, $union)) * 100);
    return max(35, min(99, $score + 35));
}

// 1. GET Friends Overview or Chat Messages
if ($method === 'GET') {
    $action = $_GET['action'] ?? 'overview';

    if ($action === 'overview') {
        // Accepted Friends
        $fStmt = $pdo->prepare("
            SELECT
                f.id AS friendship_id,
                u.id AS friend_id,
                u.username,
                u.avatar_key,
                p.name AS plan_name,
                (SELECT COUNT(*) FROM friend_messages fm
                 WHERE fm.sender_id = u.id AND fm.receiver_id = ? AND fm.is_read = 0) AS unread_count
            FROM friendships f
            JOIN users u ON u.id = (CASE WHEN f.sender_id = ? THEN f.receiver_id ELSE f.sender_id END)
            JOIN plans p ON u.active_plan_id = p.id
            WHERE (f.sender_id = ? OR f.receiver_id = ?) AND f.status = 'accepted'
            ORDER BY u.username ASC
        ");
        $fStmt->execute([$userId, $userId, $userId, $userId]);
        $friends = $fStmt->fetchAll();

        foreach ($friends as &$fr) {
            $fr['taste_match'] = computeTasteMatch($pdo, $userId, (int)$fr['friend_id']);
        }
        unset($fr);

        // Incoming Pending Friend Requests
        $reqStmt = $pdo->prepare("
            SELECT f.id AS request_id, f.created_at, u.id AS sender_id, u.username, u.avatar_key, p.name AS plan_name
            FROM friendships f
            JOIN users u ON f.sender_id = u.id
            JOIN plans p ON u.active_plan_id = p.id
            WHERE f.receiver_id = ? AND f.status = 'pending'
            ORDER BY f.created_at DESC
        ");
        $reqStmt->execute([$userId]);
        $requests = $reqStmt->fetchAll();

        // Discoverable Readers (Search or Suggestions)
        $q = trim($_GET['q'] ?? '');
        $discSql = "
            SELECT u.id, u.username, u.avatar_key, p.name AS plan_name
            FROM users u
            JOIN plans p ON u.active_plan_id = p.id
            WHERE u.id != ?
              AND u.id NOT IN (
                  SELECT CASE WHEN sender_id = ? THEN receiver_id ELSE sender_id END
                  FROM friendships
                  WHERE (sender_id = ? OR receiver_id = ?) AND status IN ('accepted', 'pending')
              )
        ";
        $discParams = [$userId, $userId, $userId, $userId];
        if ($q !== '') {
            $discSql .= " AND u.username LIKE ?";
            $discParams[] = '%' . $q . '%';
        }
        $discSql .= " ORDER BY u.id DESC LIMIT 10";

        $dStmt = $pdo->prepare($discSql);
        $dStmt->execute($discParams);
        $discover = $dStmt->fetchAll();

        jsonResponse([
            'ok'       => true,
            'friends'  => $friends,
            'requests' => $requests,
            'discover' => $discover
        ]);
    }


    if ($action === 'profile') {
        $friendId = (int)($_GET['friend_id'] ?? 0);
        if ($friendId <= 0) {
            jsonResponse(['ok' => false, 'error' => 'Friend ID required'], 422);
        }

        $uStmt = $pdo->prepare("
            SELECT u.id, u.username, u.avatar_key, u.created_at, p.name AS plan_name
            FROM users u
            JOIN plans p ON u.active_plan_id = p.id
            WHERE u.id = ?
            LIMIT 1
        ");
        $uStmt->execute([$friendId]);
        $profile = $uStmt->fetch();
        if (!$profile) {
            jsonResponse(['ok' => false, 'error' => 'Reader not found'], 404);
        }

        $profile['taste_match'] = computeTasteMatch($pdo, $userId, $friendId);

        $favStmt = $pdo->prepare("
            SELECT uf.rank_position, b.id AS book_id, b.title, b.author, b.cover_url
            FROM user_favorites uf
            JOIN books b ON uf.book_id = b.id
            WHERE uf.user_id = ?
            ORDER BY uf.rank_position ASC
        ");
        $favStmt->execute([$friendId]);
        $favorites = $favStmt->fetchAll();

        $shStmt = $pdo->prepare("
            SELECT us.status, us.current_page, b.id AS book_id, b.title, b.author, b.genre, b.page_count, b.cover_url
            FROM user_shelves us
            JOIN books b ON us.book_id = b.id
            WHERE us.user_id = ?
            ORDER BY us.updated_at DESC
            LIMIT 18
        ");
        $shStmt->execute([$friendId]);
        $shelfBooks = $shStmt->fetchAll();

        $counts = ['tbr' => 0, 'reading' => 0, 'finished' => 0];
        $pagesRead = 0;
        foreach ($shelfBooks as $sb) {
            if (isset($counts[$sb['status']])) {
                $counts[$sb['status']]++;
            }
            $pagesRead += (int)$sb['current_page'];
        }

        $qCnt = $pdo->prepare("SELECT COUNT(*) FROM book_quotes WHERE user_id = ?");
        $qCnt->execute([$friendId]);
        $quotesCount = (int)$qCnt->fetchColumn();

        $vCnt = $pdo->prepare("SELECT COUNT(*) FROM user_vocabulary WHERE user_id = ?");
        $vCnt->execute([$friendId]);
        $vocabCount = (int)$vCnt->fetchColumn();

        jsonResponse([
            'ok'        => true,
            'profile'   => $profile,
            'favorites' => $favorites,
            'counts'    => $counts,
            'books'     => $shelfBooks,
            'stats'     => [
                'pages_read'   => $pagesRead,
                'quotes_count' => $quotesCount,
                'vocab_count'  => $vocabCount
            ]
        ]);
    }

    if ($action === 'messages') {
        $friendId = (int)($_GET['friend_id'] ?? 0);
        if ($friendId <= 0) {
            jsonResponse(['ok' => false, 'error' => 'Friend ID required'], 422);
        }

        // Mark incoming messages as read
        $mark = $pdo->prepare("UPDATE friend_messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0");
        $mark->execute([$friendId, $userId]);

        $mStmt = $pdo->prepare("
            SELECT
                fm.id, fm.sender_id, fm.receiver_id, fm.message, fm.created_at,
                b.id AS rec_book_id, b.title AS rec_book_title, b.author AS rec_book_author,
                b.genre AS rec_book_genre, b.cover_url AS rec_book_cover
            FROM friend_messages fm
            LEFT JOIN books b ON fm.recommended_book_id = b.id
            WHERE (fm.sender_id = ? AND fm.receiver_id = ?)
               OR (fm.sender_id = ? AND fm.receiver_id = ?)
            ORDER BY fm.id ASC
            LIMIT 100
        ");
        $mStmt->execute([$userId, $friendId, $friendId, $userId]);

        jsonResponse([
            'ok'       => true,
            'messages' => $mStmt->fetchAll()
        ]);
    }
}

// 2. POST Friend Actions: Send Request, Accept/Dismiss, Send Chat or Book Recommendation
if ($method === 'POST') {
    $input  = json_decode(file_get_contents('php://input'), true) ?? [];
    $action = $input['action'] ?? '';

    // Send Friend Request
    if ($action === 'send_request') {
        $targetId = (int)($input['target_user_id'] ?? 0);
        if ($targetId <= 0 || $targetId === $userId) {
            jsonResponse(['ok' => false, 'error' => 'Invalid target user'], 422);
        }

        $check = $pdo->prepare("
            SELECT id, sender_id, status
            FROM friendships
            WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)
            LIMIT 1
        ");
        $check->execute([$userId, $targetId, $targetId, $userId]);
        $existing = $check->fetch();

        if ($existing) {
            if ($existing['status'] === 'accepted') {
                jsonResponse(['ok' => false, 'error' => 'Already connected as friends.'], 409);
            }
            if ((int)$existing['sender_id'] === $targetId && $existing['status'] === 'pending') {
                // Mutual request -> auto-accept
                $acc = $pdo->prepare("UPDATE friendships SET status = 'accepted' WHERE id = ?");
                $acc->execute([(int)$existing['id']]);
                jsonResponse(['ok' => true, 'message' => 'Mutual request accepted! You are now friends.']);
            }
            $reopen = $pdo->prepare("UPDATE friendships SET sender_id = ?, receiver_id = ?, status = 'pending' WHERE id = ?");
            $reopen->execute([$userId, $targetId, (int)$existing['id']]);
            jsonResponse(['ok' => true, 'message' => 'Friend request sent.']);
        }

        $ins = $pdo->prepare("INSERT INTO friendships (sender_id, receiver_id, status) VALUES (?, ?, 'pending')");
        $ins->execute([$userId, $targetId]);
        jsonResponse(['ok' => true, 'message' => 'Friend request sent.']);
    }

    // Accept or Dismiss Friend Request
    if ($action === 'respond_request') {
        $requestId = (int)($input['request_id'] ?? 0);
        $decision  = trim((string)($input['decision'] ?? ''));

        if ($requestId <= 0 || !in_array($decision, ['accepted', 'dismissed'], true)) {
            jsonResponse(['ok' => false, 'error' => 'Invalid request decision'], 422);
        }

        $upd = $pdo->prepare("
            UPDATE friendships
            SET status = ?
            WHERE id = ? AND receiver_id = ? AND status = 'pending'
        ");
        $upd->execute([$decision, $requestId, $userId]);

        $msg = ($decision === 'accepted') ? 'Friend request accepted.' : 'Friend request dismissed.';
        jsonResponse(['ok' => true, 'message' => $msg]);
    }

    // Send Chat Message or Direct Book Recommendation
    if ($action === 'send_message') {
        $friendId  = (int)($input['friend_id'] ?? 0);
        $recBookId = !empty($input['recommended_book_id']) ? (int)$input['recommended_book_id'] : null;
        $message   = trim((string)($input['message'] ?? ''));

        if ($friendId <= 0 || ($message === '' && !$recBookId)) {
            jsonResponse(['ok' => false, 'error' => 'Message text or recommended book is required.'], 422);
        }

        if ($message === '' && $recBookId) {
            $message = 'Check out this book I think you will enjoy!';
        }

        $ins = $pdo->prepare("
            INSERT INTO friend_messages (sender_id, receiver_id, recommended_book_id, message)
            VALUES (?, ?, ?, ?)
        ");
        $ins->execute([$userId, $friendId, $recBookId, $message]);

        jsonResponse([
            'ok'      => true,
            'message' => $recBookId ? 'Book recommendation sent to friend.' : 'Message sent.'
        ]);
    }
}

jsonResponse(['ok' => false, 'error' => 'Invalid friends request'], 400);