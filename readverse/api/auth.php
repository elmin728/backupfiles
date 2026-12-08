<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

function getUserPayload(PDO $pdo, int $userId): ?array {
    $stmt = $pdo->prepare("
        SELECT 
            u.id, u.username, u.email, u.oauth_provider, u.avatar_key, u.theme_name, u.color_mode,
            p.id AS plan_id, p.name AS plan_name, p.slug AS plan_slug, p.price_monthly,
            p.has_full_audiobook, p.has_karaoke_sync, p.has_ambient_mixer,
            p.has_dynamic_music, p.has_vocabulary_bank, p.has_parallel_reader
        FROM users u
        JOIN plans p ON u.active_plan_id = p.id
        WHERE u.id = ?
        LIMIT 1
    ");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    return $user ?: null;
}

$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $_GET['action'] ?? ($input['action'] ?? '');

// 1. Check current active session
if ($method === 'GET' && $action === 'me') {
    if (empty($_SESSION['user_id'])) {
        jsonResponse(['ok' => true, 'authenticated' => false, 'user' => null]);
    }
    $user = getUserPayload($pdo, (int)$_SESSION['user_id']);
    if (!$user) {
        session_destroy();
        jsonResponse(['ok' => true, 'authenticated' => false, 'user' => null]);
    }
    jsonResponse(['ok' => true, 'authenticated' => true, 'user' => $user]);
}

if ($method !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);
}

// 2. Register -> Auto-Login
if ($action === 'register') {
    $username = trim($input['username'] ?? '');
    $email    = trim(strtolower($input['email'] ?? ''));
    $password = $input['password'] ?? '';

    if (strlen($username) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
        jsonResponse(['ok' => false, 'error' => 'Username (min 3 chars), valid email, and password (min 6 chars) are required.'], 422);
    }

    $check = $pdo->prepare("SELECT id FROM users WHERE email = ? OR username = ? LIMIT 1");
    $check->execute([$email, $username]);
    if ($check->fetch()) {
        jsonResponse(['ok' => false, 'error' => 'Username or email is already registered.'], 409);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare("
            INSERT INTO users (username, email, password_hash, oauth_provider, active_plan_id)
            VALUES (?, ?, ?, 'local', 1)
        ");
        $ins->execute([$username, $email, $hash]);
        $userId = (int)$pdo->lastInsertId();

        $sub = $pdo->prepare("INSERT INTO subscriptions (user_id, plan_id, status) VALUES (?, 1, 'active')");
        $sub->execute([$userId]);

        $pdo->commit();

        // Auto-Login immediately after registration
        $_SESSION['user_id'] = $userId;
        $user = getUserPayload($pdo, $userId);

        jsonResponse(['ok' => true, 'message' => 'Account created and signed in.', 'user' => $user], 201);
    } catch (Throwable $e) {
        $pdo->rollBack();
        jsonResponse(['ok' => false, 'error' => 'Registration failed.'], 500);
    }
}

// 3. Standard Login
if ($action === 'login') {
    $identity = trim($input['identity'] ?? '');
    $password = $input['password'] ?? '';

    if ($identity === '' || $password === '') {
        jsonResponse(['ok' => false, 'error' => 'Email/Username and password are required.'], 422);
    }

    $stmt = $pdo->prepare("SELECT id, password_hash FROM users WHERE email = ? OR username = ? LIMIT 1");
    $stmt->execute([strtolower($identity), $identity]);
    $row = $stmt->fetch();

    if (!$row || empty($row['password_hash']) || !password_verify($password, $row['password_hash'])) {
        jsonResponse(['ok' => false, 'error' => 'Invalid credentials.'], 401);
    }

    $_SESSION['user_id'] = (int)$row['id'];
    $user = getUserPayload($pdo, (int)$row['id']);

    jsonResponse(['ok' => true, 'message' => 'Welcome back to ReadVerse.', 'user' => $user]);
}

// 4. OAuth Connect (Google, GitHub, Goodreads, The StoryGraph)
if ($action === 'oauth') {
    $provider = strtolower(trim($input['provider'] ?? ''));
    $allowed  = ['google', 'github', 'goodreads', 'storygraph'];

    if (!in_array($provider, $allowed, true)) {
        jsonResponse(['ok' => false, 'error' => 'Unsupported OAuth provider.'], 422);
    }

    $email = trim(strtolower($input['email'] ?? ''));
    $handle = trim($input['username'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $suffix = substr(bin2hex(random_bytes(3)), 0, 5);
        $email = "{$provider}_reader_{$suffix}@readverse.app";
    }
    if ($handle === '') {
        $handle = ucfirst($provider) . '_Reader_' . random_int(100, 999);
    }

    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $existing = $stmt->fetch();

    if ($existing) {
        $userId = (int)$existing['id'];
    } else {
        // Ensure unique username
        $uCheck = $pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
        $uCheck->execute([$handle]);
        if ($uCheck->fetch()) {
            $handle .= '_' . random_int(10, 99);
        }

        $oauthId = $provider . '_' . bin2hex(random_bytes(6));
        $ins = $pdo->prepare("
            INSERT INTO users (username, email, oauth_provider, oauth_id, active_plan_id)
            VALUES (?, ?, ?, ?, 1)
        ");
        $ins->execute([$handle, $email, $provider, $oauthId]);
        $userId = (int)$pdo->lastInsertId();

        $sub = $pdo->prepare("INSERT INTO subscriptions (user_id, plan_id, status) VALUES (?, 1, 'active')");
        $sub->execute([$userId]);
    }

    $_SESSION['user_id'] = $userId;
    $user = getUserPayload($pdo, $userId);

    jsonResponse(['ok' => true, 'message' => 'Connected via ' . ucfirst($provider), 'user' => $user]);
}

// 5. Save Theme, Light/Night Mode & Avatar to DB
if ($action === 'preferences') {
    $userId = requireAuth();
    $theme = trim($input['theme_name'] ?? 'nordic-frost');
    $mode  = ($input['color_mode'] ?? 'light') === 'night' ? 'night' : 'light';

    $upd = $pdo->prepare("UPDATE users SET theme_name = ?, color_mode = ? WHERE id = ?");
    $upd->execute([$theme, $mode, $userId]);

    jsonResponse(['ok' => true, 'theme_name' => $theme, 'color_mode' => $mode]);
}

if ($action === 'avatar') {
    $userId = requireAuth();
    $allowedAvatars = ['book', 'tree', 'owl', 'feather', 'compass', 'moon', 'coffee', 'mountain', 'lantern', 'crown', 'star', 'leaf'];
    $avatarKey = strtolower(trim((string)($input['avatar_key'] ?? 'book')));
    if (!in_array($avatarKey, $allowedAvatars, true)) {
        jsonResponse(['ok' => false, 'error' => 'Invalid avatar selection'], 422);
    }

    $upd = $pdo->prepare("UPDATE users SET avatar_key = ? WHERE id = ?");
    $upd->execute([$avatarKey, $userId]);

    jsonResponse(['ok' => true, 'avatar_key' => $avatarKey, 'message' => 'Profile avatar updated.']);
}


if ($action === 'upload_avatar') {
    $userId = requireAuth();

    $pStmt = $pdo->prepare("SELECT p.slug FROM users u JOIN plans p ON u.active_plan_id = p.id WHERE u.id = ? LIMIT 1");
    $pStmt->execute([$userId]);
    $slug = (string)$pStmt->fetchColumn();
    if ($slug === 'free' || $slug === '') {
        jsonResponse([
            'ok'            => false,
            'error'         => 'PLAN_REQUIRED',
            'required_plan' => 'premium',
            'message'       => 'Uploading a custom local avatar requires Premium or Ultra.'
        ], 403);
    }

    if (empty($_FILES['avatar_file']) || $_FILES['avatar_file']['error'] !== UPLOAD_ERR_OK) {
        jsonResponse(['ok' => false, 'error' => 'Please select a valid image file.'], 422);
    }

    $file = $_FILES['avatar_file'];
    if ($file['size'] > 3 * 1024 * 1024) {
        jsonResponse(['ok' => false, 'error' => 'Image size must be under 3 MB.'], 422);
    }

    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
        jsonResponse(['ok' => false, 'error' => 'Allowed image formats: JPG, PNG, WEBP, GIF.'], 422);
    }

    $dir = __DIR__ . '/../uploads/avatars';
    if (!is_dir($dir) && !mkdir($dir, 0777, true)) {
        jsonResponse(['ok' => false, 'error' => 'Could not create upload directory.'], 500);
    }

    $filename = 'avatar_' . $userId . '_' . time() . '.' . $ext;
    $destPath = $dir . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        jsonResponse(['ok' => false, 'error' => 'Failed to save uploaded image.'], 500);
    }

    $avatarKey = 'custom:uploads/avatars/' . $filename;
    $upd = $pdo->prepare("UPDATE users SET avatar_key = ? WHERE id = ?");
    $upd->execute([$avatarKey, $userId]);

    jsonResponse(['ok' => true, 'avatar_key' => $avatarKey, 'message' => 'Custom avatar uploaded!']);
}

// 6. Logout
if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    jsonResponse(['ok' => true, 'message' => 'Signed out successfully.']);
}

jsonResponse(['ok' => false, 'error' => 'Invalid action'], 400);