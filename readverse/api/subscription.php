<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

$userId = requireAuth();
$method = $_SERVER['REQUEST_METHOD'];

// 1. Get all plans and user's current plan
if ($method === 'GET') {
    $plans = $pdo->query("SELECT * FROM plans ORDER BY id ASC")->fetchAll();

    $uStmt = $pdo->prepare("SELECT active_plan_id FROM users WHERE id = ? LIMIT 1");
    $uStmt->execute([$userId]);
    $activePlanId = (int)$uStmt->fetchColumn();

    jsonResponse([
        'ok'             => true,
        'active_plan_id' => $activePlanId,
        'plans'          => $plans
    ]);
}

// 2. Switch / Upgrade Subscription Plan
if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $slug  = strtolower(trim($input['plan_slug'] ?? ''));

    $pStmt = $pdo->prepare("SELECT * FROM plans WHERE slug = ? LIMIT 1");
    $pStmt->execute([$slug]);
    $plan = $pStmt->fetch();

    if (!$plan) {
        jsonResponse(['ok' => false, 'error' => 'Selected subscription plan does not exist.'], 422);
    }

    $planId = (int)$plan['id'];

    $pdo->beginTransaction();
    try {
        // Close previous active subscription
        $closeOld = $pdo->prepare("
            UPDATE subscriptions
            SET status = 'canceled', ends_at = NOW()
            WHERE user_id = ? AND status = 'active'
        ");
        $closeOld->execute([$userId]);

        // Create new subscription entry
        $endsSql = ($planId === 1) ? "NULL" : "DATE_ADD(NOW(), INTERVAL 30 DAY)";
        $insSub  = $pdo->prepare("
            INSERT INTO subscriptions (user_id, plan_id, status, starts_at, ends_at)
            VALUES (?, ?, 'active', NOW(), {$endsSql})
        ");
        $insSub->execute([$userId, $planId]);

        // Update user's active plan pointer
        $updUser = $pdo->prepare("UPDATE users SET active_plan_id = ? WHERE id = ?");
        $updUser->execute([$planId, $userId]);

        $pdo->commit();

        jsonResponse([
            'ok'      => true,
            'message' => "Switched to {$plan['name']} plan.",
            'plan'    => $plan
        ]);
    } catch (Throwable $e) {
        $pdo->rollBack();
        jsonResponse(['ok' => false, 'error' => 'Subscription update failed.'], 500);
    }
}

jsonResponse(['ok' => false, 'error' => 'Method not allowed'], 405);