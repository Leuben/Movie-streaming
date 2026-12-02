<?php
declare(strict_types=1);

/**
 * All analytics are derived from MySQL records.
 * Revenue totals use successful billing records only.
 */
require_once '/var/www/RwandaFlix/backend/src/api_bootstrap.php';
require_once '/var/www/RwandaFlix/backend/src/subscription_integrity.php';
apiHeaders();
apiMethod('GET');

try {
    $pdo = apiDb();
    apiRequireAdmin($pdo);

    $activeSubscriptionCondition = rfActiveSubscriptionSql('s');
    $expiredSubscriptionCondition = rfExpiredSubscriptionSql('s');
    $summary = $pdo->query(
        "SELECT
           (SELECT COUNT(*) FROM users) AS total_users,
           (SELECT COUNT(*) FROM users WHERE status = 'active') AS active_users,
           (SELECT COUNT(DISTINCT s.user_id) FROM subscriptions s
             WHERE {$activeSubscriptionCondition}) AS active_subscribers,
           (SELECT COUNT(*) FROM movies WHERE publication_status = 'published' AND availability = 'available') AS available_movies,
           (SELECT COUNT(*) FROM subscriptions s WHERE {$activeSubscriptionCondition}) AS active_subscriptions,
           (SELECT COUNT(*) FROM subscriptions s WHERE {$expiredSubscriptionCondition}) AS expired_subscriptions,
           (SELECT COALESCE(SUM(amount),0) FROM billing_records WHERE payment_status = 'success') AS total_revenue,
           (SELECT COUNT(*) FROM viewing_history) AS total_views"
    )->fetch();

    $statusCounts = ['active' => 0, 'expired' => 0, 'cancelled' => 0, 'pending' => 0, 'suspended' => 0];
    foreach ($pdo->query(
        "SELECT CASE WHEN {$expiredSubscriptionCondition} THEN 'expired' ELSE s.status END AS status, COUNT(*) AS total
         FROM subscriptions s
         GROUP BY CASE WHEN {$expiredSubscriptionCondition} THEN 'expired' ELSE s.status END"
    ) as $row) {
        if (isset($statusCounts[$row['status']])) $statusCounts[$row['status']] = (int) $row['total'];
    }

    $genres = $pdo->query(
        "SELECT genre AS name, COUNT(*) AS count FROM movies
         WHERE publication_status = 'published' AND availability = 'available'
         GROUP BY genre ORDER BY count DESC"
    )->fetchAll();

    $content = $pdo->query(
        "SELECT m.id, m.title, m.genre, m.rating, m.popularity,
                COUNT(v.id) AS views,
                COALESCE(AVG(v.simulated_duration_seconds),0) AS average_duration
         FROM movies m LEFT JOIN viewing_history v ON v.movie_id = m.id
         GROUP BY m.id ORDER BY views DESC, m.popularity DESC LIMIT 10"
    )->fetchAll();

    $popularMovies = $pdo->query(
        "SELECT m.id, m.title, m.genre, m.poster_file,
                (SELECT COUNT(*) FROM viewing_history v WHERE v.movie_id = m.id) AS views,
                (SELECT COUNT(*) FROM watchlist_items wi WHERE wi.movie_id = m.id) AS watchlist_adds
         FROM movies m ORDER BY views DESC, watchlist_adds DESC LIMIT 10"
    )->fetchAll();
    foreach ($popularMovies as &$row) {
        $row['poster'] = '/RwandaFlix/api/media.php?id=' . (int) $row['id'] . '&type=poster';
        unset($row['poster_file']);
    }

    $months = [];
    $cursor = new DateTimeImmutable('first day of -11 months', new DateTimeZone('UTC'));
    for ($i = 0; $i < 12; $i++) {
        $months[] = $cursor->modify("+{$i} months")->format('Y-m');
    }

    $registrations = $pdo->query(
        "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS total
         FROM users WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) GROUP BY month"
    )->fetchAll(PDO::FETCH_KEY_PAIR);
    $viewsByMonth = $pdo->query(
        "SELECT DATE_FORMAT(viewed_at, '%Y-%m') AS month, COUNT(*) AS total
         FROM viewing_history WHERE viewed_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH) GROUP BY month"
    )->fetchAll(PDO::FETCH_KEY_PAIR);
    $revenueByMonth = $pdo->query(
        "SELECT DATE_FORMAT(paid_at, '%Y-%m') AS month, COALESCE(SUM(amount),0) AS total
         FROM billing_records
         WHERE payment_status = 'success' AND paid_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
         GROUP BY month"
    )->fetchAll(PDO::FETCH_KEY_PAIR);

    $userActivity = [];
    $revenueSeries = [];
    foreach ($months as $month) {
        $userActivity[] = [
            'month' => $month,
            'registrations' => (int) ($registrations[$month] ?? 0),
            'views' => (int) ($viewsByMonth[$month] ?? 0),
        ];
        $revenueSeries[] = ['month' => $month, 'revenue' => round((float) ($revenueByMonth[$month] ?? 0), 2)];
    }

    $types = ['initial', 'renewal', 'upgrade', 'downgrade', 'cancel'];
    $trends = ['months' => $months];
    foreach ($types as $type) $trends[$type] = array_fill(0, count($months), 0);
    $trendRows = $pdo->query(
        "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, change_type, COUNT(*) AS total
         FROM subscription_changes WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
         GROUP BY month, change_type"
    )->fetchAll();
    foreach ($trendRows as $row) {
        $index = array_search($row['month'], $months, true);
        if ($index !== false && isset($trends[$row['change_type']])) {
            $trends[$row['change_type']][$index] = (int) $row['total'];
        }
    }
    $cycles = $pdo->query('SELECT billing_cycle, COUNT(*) AS total FROM subscription_plans GROUP BY billing_cycle')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    $trends['planTypes'] = [
        'monthly' => (int) ($cycles['monthly'] ?? 0),
        'yearly' => (int) ($cycles['yearly'] ?? 0),
    ];

    apiJson(200, [
        'summary' => [
            'totalUsers' => (int) $summary['total_users'],
            'activeUsers' => (int) $summary['active_users'],
            'activeSubscribers' => (int) $summary['active_subscribers'],
            'availableMovies' => (int) $summary['available_movies'],
            'activeSubscriptions' => (int) $summary['active_subscriptions'],
            'expiredSubscriptions' => (int) $summary['expired_subscriptions'],
            'popularGenre' => $genres[0]['name'] ?? '—',
            'totalRevenue' => round((float) $summary['total_revenue'], 2),
            'totalViews' => (int) $summary['total_views'],
        ],
        'subscriptionStats' => $statusCounts,
        'contentPerformance' => $content,
        'userActivity' => $userActivity,
        'genreDistribution' => $genres,
        'revenue' => $revenueSeries,
        'popularMovies' => $popularMovies,
        'subscriptionTrends' => $trends,
        'generatedAt' => date('c'),
    ]);
} catch (Throwable $e) {
    apiHandleError($e, 'analytics');
}
