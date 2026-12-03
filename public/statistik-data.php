<?php
declare(strict_types=1);

/**
 * Data til statistiksiden (statistik.php): alle brugerens ruter og spor
 * med tal, kategorier og aktivitet. Filtrering og beregning sker i
 * assets/statistik.js, så man kan skifte filtre uden nye forespørgsler.
 *
 * Med ?del=<nøgle> (en delt kategori, app/category_share.php) gives kun
 * turene i den kategori, og ingen andre kategorinavne.
 */

session_start();

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/category_share.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

$pdo = get_db();
$shareToken = (string) ($_GET['del'] ?? '');
$shared = null;

if ($shareToken !== '') {
    $shared = category_share_find($pdo, $shareToken);
    if ($shared === null) {
        http_response_code(404);
        echo json_encode(['success' => false, 'errors' => ['Linket virker ikke længere.']]);
        exit;
    }
    // Så turenes sider kan åbnes fra tabellen (app/access.php).
    category_share_remember($shared['id'], $shareToken);
    $userId = $shared['user_id'];
} elseif (!empty($_SESSION['user_id'])) {
    $userId = (int) $_SESSION['user_id'];
} else {
    http_response_code(401);
    echo json_encode(['success' => false, 'errors' => ['Du skal være logget ind.']]);
    exit;
}

$sql = "SELECT r.id, r.public_id, r.title, r.route_type, r.activity_type_id, r.created_at,
               r.distance_meters, r.elevation_gain_meters,
               r.started_at, r.duration_seconds, r.moving_seconds, r.moving_distance_meters
        FROM routes r
        WHERE r.user_id = :uid AND r.status = 'active'";
$params = ['uid' => $userId];
if ($shared !== null) {
    $sql .= ' AND r.id IN (SELECT route_id FROM route_category_links WHERE category_id = :cid)';
    $params['cid'] = $shared['id'];
}
$stmt = $pdo->prepare($sql . ' ORDER BY COALESCE(r.started_at, r.created_at)');
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Kategorier pr. rute i én forespørgsel.
// Ejerens egne kategorier (med id og om de er delt) til "Del kategori".
$categoryInfo = [];
$categoriesByRoute = [];
if ($shared === null) {
    $stmt = $pdo->prepare(
        'SELECT l.route_id, c.id, c.name, c.share_token FROM route_category_links l
         JOIN route_categories c ON c.id = l.category_id
         WHERE c.user_id = :uid
         ORDER BY c.name'
    );
    $stmt->execute(['uid' => $userId]);
    foreach ($stmt->fetchAll() as $row) {
        $categoriesByRoute[(int) $row['route_id']][] = $row['name'];
        $categoryInfo[$row['name']] = ['id' => (int) $row['id'], 'shared' => $row['share_token'] !== null];
    }
}
$allCategories = $shared !== null ? [$shared['name']] : array_keys($categoryInfo);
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
        // I en delt visning vises kun den delte kategori.
        'categories'  => $shared !== null ? [$shared['name']] : ($categoriesByRoute[(int) $r['id']] ?? []),
    ];
}

echo json_encode([
    'success'    => true,
    'shared'     => $shared !== null ? ['name' => $shared['name'], 'owner' => $shared['display_name']] : null,
    'categories' => $allCategories,
    'category_info' => (object) $categoryInfo,
    'activities' => array_map(static fn(array $a): array => ['id' => (int) $a['id'], 'name' => $a['name_da']], $activities),
    'trips'      => $trips,
], JSON_UNESCAPED_UNICODE);
