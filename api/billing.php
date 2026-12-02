<?php
declare(strict_types=1);

require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
apiHeaders();
apiMethod('GET');

try {
    $pdo = apiDb();
    $user = apiRequireUser($pdo);
    $isAdminView = ($_GET['scope'] ?? '') === 'all';
    if ($isAdminView && ($user['role'] ?? '') !== 'admin') {
        apiJson(403, ['error' => 'Administrator access required']);
    }

    [$page, $limit] = apiPagination($_GET, 15, 50);
    $offset = ($page - 1) * $limit;
    $where = $isAdminView ? '1=1' : 'b.user_id = ?';
    $params = $isAdminView ? [] : [(int) $user['id']];

    $status = $_GET['status'] ?? '';
    if (in_array($status, ['success', 'pending', 'failed'], true)) {
        $where .= ' AND b.payment_status = ?';
        $params[] = $status;
    }
    $search = trim((string) ($_GET['q'] ?? ''));
    if ($search !== '') {
        $where .= ' AND (b.reference LIKE ? OR u.email LIKE ? OR p.name LIKE ?)';
        $like = '%' . mb_substr($search, 0, 100) . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $base = "FROM billing_records b
             JOIN users u ON u.id = b.user_id
             JOIN subscription_plans p ON p.id = b.plan_id
             WHERE $where";
    $countStmt = $pdo->prepare("SELECT COUNT(*) $base");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT b.*, u.name AS user_name, u.email AS user_email, p.name AS plan_name $base
         ORDER BY b.created_at DESC, b.id DESC LIMIT $limit OFFSET $offset"
    );
    $stmt->execute($params);
    $records = [];
    foreach ($stmt->fetchAll() as $row) {
        $records[] = [
            'id' => (int) $row['id'],
            'reference' => $row['reference'],
            'planName' => $row['plan_name'],
            'amount' => (float) $row['amount'],
            'currency' => $row['currency'],
            'paymentStatus' => $row['payment_status'],
            'transactionType' => $row['transaction_type'],
            'paymentMethod' => $row['payment_method'],
            'paidAt' => $row['paid_at'],
            'createdAt' => $row['created_at'],
            'details' => $row['details'],
            'userName' => $isAdminView ? $row['user_name'] : null,
            'userEmail' => $isAdminView ? $row['user_email'] : null,
            'subscriptionId' => (int) $row['subscription_id'],
        ];
    }

    apiJson(200, [
        'billing' => $records,
        'total' => $total,
        'page' => $page,
        'pages' => (int) ceil($total / $limit),
    ]);
} catch (Throwable $e) {
    apiHandleError($e, 'billing');
}
