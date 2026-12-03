<?php
declare(strict_types=1);

/**
 * Data til statistiksiden (statistik.php): alle brugerens ruter og spor
 * med tal, kategorier og aktivitet. Filtrering og beregning sker i
 * assets/statistik.js, så man kan skifte filtre uden nye forespørgsler.
 */

session_start();

require_once __DIR__ . '/../app/db.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'errors' => ['Du skal være logget ind.']]);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$pdo = get_db();

$stmt = $pdo->prepare(
    "SELECT r.id, r.public_id, r.title, r.route_type, r.activity_type_id, r.created_at,
            r.distance_meters, r.elevation_gain_meters,
            r.started_at, r.duration_seconds, r.moving_seconds, r.moving_distance_meters
     FROM routes r
     WHERE r.user_id = :uid AND r.status = 'active'
     ORDER BY COALESCE(r.started_at, r.created_at)"
);
$stmt->execute(['uid' => $userId]);
$rows = $stmt->fetchAll();

// Kategorier pr. rute i én forespørgsel.
$stmt = $pdo->prepare(
    'SELECT l.route_id, c.name FROM route_category_links l
     JOIN route_categories c ON c.id = l.category_id
     WHERE c.user_id = :uid
     ORDER BY c.name'
);
$stmt->execute(['uid' => $userId]);
$categoriesByRoute = [];
$allCategories = [];
foreach ($stmt->fetchAll() as $row) {
    $categoriesByRoute[(int) $row['route_id']][] = $row['name'];
    $allCategories[$row['name']] = true;
}
$allCategories = array_keys($allCategories);
sort($allCategories, SORT_LOCALE_STRING);

$activities = $pdo->query('SELECT id, name_da FROM activity_types ORDER BY sort_order')->fetchAll();

$trips = [];
foreach ($rows as $r) {
    $hasTime = $r['started_at'] !== null;
    // Turens dato: første tidsstempel i GPX'en (UTC), ellers uploaddatoen.
    $ts = $hasTime ? strtotime($r['started_at'] . ' UTC') : strtotime((string) $r['created_at']);
    $trips[] = [
        'id'          => $r['public_id'],
        'title'       => $r['title'],
        'type'        => $r['route_type'],
        'activity'    => (int) $r['activity_type_id'],
        'ts'          => $ts * 1000,
        'gpx_date'    => $hasTime,
        'distance'    => (int) $r['distance_meters'],
        'elevation'   => (int) $r['elevation_gain_meters'],
        'duration'    => $hasTime ? (int) $r['duration_seconds'] : null,
        'moving'      => $hasTime ? (int) $r['moving_seconds'] : null,
        'moving_dist' => $hasTime ? (int) $r['moving_distance_meters'] : null,
        'categories'  => $categoriesByRoute[(int) $r['id']] ?? [],
    ];
}

echo json_encode([
    'success'    => true,
    'categories' => $allCategories,
    'activities' => array_map(static fn(array $a): array => ['id' => (int) $a['id'], 'name' => $a['name_da']], $activities),
    'trips'      => $trips,
], JSON_UNESCAPED_UNICODE);
