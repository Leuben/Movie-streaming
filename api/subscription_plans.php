<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();

try {
    $pdo = apiDb();
    $method = $_SERVER['REQUEST_METHOD'] ?? '';

    if ($method === 'GET') {
        $adminScope = ($_GET['scope'] ?? '') === 'all' && !empty($_SESSION['user_id']);
        if ($adminScope) {
            $user = apiRequireUser($pdo);
            if (($user['role'] ?? '') !== 'admin') apiJson(403, ['error' => 'Administrator access required']);
            $rows = $pdo->query('SELECT * FROM subscription_plans ORDER BY price ASC, id ASC')->fetchAll();
        } else {
            $rows = $pdo->query(
                "SELECT * FROM subscription_plans WHERE status = 'active' ORDER BY price ASC, id ASC"
            )->fetchAll();
        }
        foreach ($rows as &$row) {
            $row['features'] = json_decode((string) ($row['features'] ?? '[]'), true) ?: [];
            $row['price'] = (float) $row['price'];
            $row['durationDays'] = (int) $row['duration_days'];
            $row['billingCycle'] = $row['billing_cycle'];
        }
        apiJson(200, ['plans' => $rows]);
    }

    $admin = apiRequireAdmin($pdo);
    apiVerifyCsrf();
    $in = apiInput();

    if ($method === 'POST') {
        $name = apiString($in['name'] ?? null, 'plan name', 100);
        $description = apiString($in['description'] ?? '', 'description', 1000, false);
        $price = apiFloat($in['price'] ?? null, 'price', 0, 100000);
        $duration = apiInt($in['durationDays'] ?? null, 'duration', 1, 3650);
        $cycle = apiEnum($in['billingCycle'] ?? 'monthly', ['monthly', 'yearly'], 'billing cycle');
        $features = apiStringList($in['features'] ?? [], 'features', 20, 120);
        $status = apiEnum($in['status'] ?? 'active', ['active', 'inactive', 'archived'], 'status');

        $dup = $pdo->prepare('SELECT id FROM subscription_plans WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $dup->execute([$name]);
        if ($dup->fetch()) apiJson(409, ['error' => 'A plan with that name already exists']);

        $stmt = $pdo->prepare(
            'INSERT INTO subscription_plans (name, description, price, duration_days, billing_cycle, features, status)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$name, $description, $price, $duration, $cycle, json_encode($features), $status]);
        $id = (int) $pdo->lastInsertId();
        apiAudit($pdo, (int) $admin['id'], 'plan.create', 'plan', (string) $id, ['name' => $name, 'price' => $price]);
        apiJson(201, ['success' => true, 'plan' => ['id' => $id, 'name' => $name]]);
    }

    if ($method === 'PUT') {
        $id = apiPositiveId($in['id'] ?? null, 'plan id');
        $name = apiString($in['name'] ?? null, 'plan name', 100);
        $description = apiString($in['description'] ?? '', 'description', 1000, false);
        $price = apiFloat($in['price'] ?? null, 'price', 0, 100000);
        $duration = apiInt($in['durationDays'] ?? null, 'duration', 1, 3650);
        $cycle = apiEnum($in['billingCycle'] ?? 'monthly', ['monthly', 'yearly'], 'billing cycle');
        $features = apiStringList($in['features'] ?? [], 'features', 20, 120);
        $status = apiEnum($in['status'] ?? 'active', ['active', 'inactive', 'archived'], 'status');

        $check = $pdo->prepare('SELECT id FROM subscription_plans WHERE id = ? LIMIT 1');
        $check->execute([$id]);
        if (!$check->fetch()) apiJson(404, ['error' => 'Plan not found']);
        $dup = $pdo->prepare('SELECT id FROM subscription_plans WHERE LOWER(name) = LOWER(?) AND id <> ? LIMIT 1');
        $dup->execute([$name, $id]);
        if ($dup->fetch()) apiJson(409, ['error' => 'A plan with that name already exists']);

        $pdo->prepare(
            'UPDATE subscription_plans SET name = ?, description = ?, price = ?, duration_days = ?,
                    billing_cycle = ?, features = ?, status = ? WHERE id = ?'
        )->execute([$name, $description, $price, $duration, $cycle, json_encode($features), $status, $id]);
        apiAudit($pdo, (int) $admin['id'], 'plan.update', 'plan', (string) $id, ['name' => $name, 'price' => $price]);
        apiJson(200, ['success' => true, 'message' => 'Plan updated']);
    }

    if ($method === 'DELETE') {
        $id = apiPositiveId($in['id'] ?? ($_GET['id'] ?? null), 'plan id');
        // Archiving preserves historical subscriptions and billing records.
        $pdo->prepare("UPDATE subscription_plans SET status = 'archived' WHERE id = ?")->execute([$id]);
        apiAudit($pdo, (int) $admin['id'], 'plan.archive', 'plan', (string) $id);
        apiJson(200, ['success' => true, 'message' => 'Plan archived']);
    }

    apiJson(405, ['error' => 'Method not allowed']);
} catch (Throwable $e) {
    apiHandleError($e, 'subscription plans');
}
