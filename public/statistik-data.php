<?php
declare(strict_types=1);

/**
 * Data til statistiksiden (statistik.php): alle brugerens ruter og spor
 * med tal, kategorier, aktivitet og placering (til kortet). Filtrering og
 * beregning sker i assets/statistik.js, så man kan skifte filtre uden nye
 * forespørgsler.
 *
 * Med ?del=<nøgle> ("Del spor og ruter", app/route_share.php) gives kun
 * de ture, der passer til linkets filter, og kun de kategorinavne, som
 * filteret selv nævner.
 */

session_start();

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/route_share.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

$pdo = get_db();
$shareToken = (string) ($_GET['del'] ?? '');
$shared = null;

if ($shareToken !== '') {
    $shared = route_share_find($pdo, $shareToken);
    if ($shared === null) {
        http_response_code(404);
        echo json_encode(['success' => false, 'errors' => ['Linket virker ikke længere.']], JSON_UNESCAPED_UNICODE);
        exit;
    }
    // Så turenes sider kan åbnes fra kortet og tabellen (app/access.php).
    route_share_remember($shared['id'], $shareToken);
    $userId = $shared['user_id'];
} elseif (!empty($_SESSION['user_id'])) {
    $userId = (int) $_SESSION['user_id'];
} else {
    http_response_code(401);
    echo json_encode(['success' => false, 'errors' => ['Du skal være logget ind.']], JSON_UNESCAPED_UNICODE);
    exit;
}
session_write_close();

$sql = "SELECT r.id, r.public_id, r.title, r.route_type, r.activity_type_id, r.created_at,
               r.distance_meters, r.elevation_gain_meters,
               r.started_at, r.duration_seconds, r.moving_seconds, r.moving_distance_meters,
               COALESCE(r.start_lat, ST_Y(r.centroid)) AS lat,
               COALESCE(r.start_lon, ST_X(r.centroid)) AS lon,
               r.min_lat, r.min_lon, r.max_lat, r.max_lon, a.category AS surface
        FROM routes r
        JOIN activity_types a ON a.id = r.activity_type_id
        WHERE ";
$params = [];
if ($shared !== null) {
    $sql .= route_share_where($shared, $params);
} else {
    $sql .= "r.user_id = :uid AND r.status = 'active'";
    $params['uid'] = $userId;
}
$stmt = $pdo->prepare($sql . ' ORDER BY COALESCE(r.started_at, r.created_at)');
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Kategorier pr. rute i én forespørgsel, med id'er til "Del spor og ruter".
// I en delt visning kun de kategorier, linkets filter nævner.
$categoryIds = [];
$categoriesByRoute = [];
$stmt = $pdo->prepare(
    'SELECT l.route_id, c.id, c.name FROM route_category_links l
     JOIN route_categories c ON c.id = l.category_id
     WHERE c.user_id = :uid
     ORDER BY c.name'
);
$stmt->execute(['uid' => $userId]);
foreach ($stmt->fetchAll() as $row) {
    if ($shared !== null && !isset($shared['categories'][(int) $row['id']])) {
        continue;
    }
    $categoriesByRoute[(int) $row['route_id']][] = $row['name'];
    $categoryIds[$row['name']] = (int) $row['id'];
}
if ($shared === null) {
    // Kategorier uden ture, som et link stadig bruger, skal også kunne vælges.
    $stmt = $pdo->prepare('SELECT id, name FROM route_categories WHERE user_id = :uid');
    $stmt->execute(['uid' => $userId]);
    foreach ($stmt->fetchAll() as $row) {
        $categoryIds[$row['name']] ??= (int) $row['id'];
    }
}
$allCategories = array_keys($categoryIds);
// Samme rækkefølge som kategorierne har andre steder (databasens
// Unicode-sortering), uden forskel på store og små bogstaver.
// (SORT_LOCALE_STRING er forældet fra PHP 8.6.)
(new Collator('root'))->sort($allCategories);

$activities = $pdo->query('SELECT id, name_da FROM activity_types ORDER BY sort_order')->fetchAll();

$trips = [];
foreach ($rows as $r) {
    $hasTime = $r['started_at'] !== null;
    // Turens dato: første tidsstempel i GPX'en (UTC), ellers uploaddatoen.
    $ts = $hasTime ? strtotime($r['started_at'] . ' UTC') : strtotime((string) $r['created_at']);
    $trip = [
        'id'          => $r['public_id'],
        'title'       => $r['title'],
        'type'        => $r['route_type'],
        'activity'    => (int) $r['activity_type_id'],
        'water'       => $r['surface'] === 'water',
        'ts'          => $ts * 1000,
        'gpx_date'    => $hasTime,
        'distance'    => (int) $r['distance_meters'],
        'elevation'   => (int) $r['elevation_gain_meters'],
        'duration'    => $hasTime ? (int) $r['duration_seconds'] : null,
        'moving'      => $hasTime ? (int) $r['moving_seconds'] : null,
        'moving_dist' => $hasTime ? (int) $r['moving_distance_meters'] : null,
        'categories'  => $categoriesByRoute[(int) $r['id']] ?? [],
        'lat'         => $r['lat'] !== null ? round((float) $r['lat'], 5) : null,
        'lon'         => $r['lon'] !== null ? round((float) $r['lon'], 5) : null,
        'bbox'        => null,
    ];
    if ($r['min_lat'] !== null) {
        // [syd, vest, nord, øst]
        $trip['bbox'] = [round((float) $r['min_lat'], 5), round((float) $r['min_lon'], 5),
                         round((float) $r['max_lat'], 5), round((float) $r['max_lon'], 5)];
    }
    $trips[] = $trip;
}

$sharedInfo = null;
if ($shared !== null) {
    $sharedInfo = [
        'title'      => $shared['title'],
        'owner'      => $shared['display_name'],
        'summary'    => route_share_summary($shared, route_share_activity_names($pdo)),
        'show_stats' => $shared['show_stats'],
    ];
}

echo json_encode([
    'success'      => true,
    'shared'       => $sharedInfo,
    'categories'   => $allCategories,
    'category_ids' => $shared === null ? (object) $categoryIds : new stdClass(),
    'activities'   => array_map(static fn(array $a): array => ['id' => (int) $a['id'], 'name' => $a['name_da']], $activities),
    'trips'        => $trips,
], JSON_UNESCAPED_UNICODE);
