<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/csrf.php';
require_once __DIR__ . '/../app/route_share.php';
require_once __DIR__ . '/../app/og_share_image.php';

/*
 * "Del spor og ruter" (app/route_share.php): ejerens links med filter.
 *
 *   GET                       -> brugerens links
 *   POST action=create        -> nyt link med filteret:
 *        categories[]  kategori-id'er (ingen = alle)
 *        activities[]  aktivitets-id'er (ingen = alle)
 *        type          alle | spor | rute
 *        fra, til      ÅÅÅÅ-MM-DD eller tom
 *        title         valgfri overskrift
 *        show_stats    1 = vis også statistik
 *   POST action=revoke id=…   -> slet linket (det virker ikke mere)
 *
 * Svar: { success, links: [...] } (og link ved create).
 */

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

function del_spor_fail(array $errors, int $httpCode = 400): never
{
    http_response_code($httpCode);
    echo json_encode(['success' => false, 'errors' => $errors], JSON_UNESCAPED_UNICODE);
    exit;
}

function del_spor_links(PDO $pdo, int $userId): array
{
    $names = route_share_activity_names($pdo);
    return array_map(static fn(array $s): array => [
        'id'         => $s['id'],
        'url'        => route_share_url($s['token']),
        'title'      => $s['title'],
        'summary'    => route_share_summary($s, $names),
        'show_stats' => $s['show_stats'],
        'created'    => substr($s['created_at'], 0, 10),
    ], route_share_list($pdo, $userId));
}

function del_spor_date(string $value): ?string
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if ($d === false || $d->format('Y-m-d') !== $value) {
        del_spor_fail(['Ugyldig dato.']);
    }
    return $value;
}

/** @return int[] unikke positive heltal fra en liste i $_POST */
function del_spor_ids(string $field): array
{
    $raw = $_POST[$field] ?? [];
    if (!is_array($raw)) {
        del_spor_fail(['Ugyldigt filter.']);
    }
    $ids = [];
    foreach ($raw as $v) {
        if (!is_string($v) || !preg_match('/^[1-9][0-9]{0,18}$/', $v)) {
            del_spor_fail(['Ugyldigt filter.']);
        }
        $ids[(int) $v] = true;
    }
    if (count($ids) > 200) {
        del_spor_fail(['Ugyldigt filter.']);
    }
    return array_keys($ids);
}

if (empty($_SESSION['user_id'])) {
    del_spor_fail(['Du skal være logget ind.'], 401);
}
$userId = (int) $_SESSION['user_id'];
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode(['success' => true, 'links' => del_spor_links($pdo, $userId)], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    del_spor_fail(['Ugyldig forespørgsel.'], 405);
}
if (!csrf_validate($_POST['csrf_token'] ?? null)) {
    del_spor_fail(['Din session er udløbet. Genindlæs siden og prøv igen.'], 403);
}

$action = (string) ($_POST['action'] ?? '');

if ($action === 'revoke') {
    $id = (int) ($_POST['id'] ?? 0);
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('DELETE FROM route_shares WHERE id = :id AND user_id = :uid');
    $stmt->execute(['id' => $id, 'uid' => $userId]);
    if ($stmt->rowCount() === 0) {
        $pdo->rollBack();
        del_spor_fail(['Linket blev ikke fundet.'], 404);
    }
    $pdo->prepare('DELETE FROM route_share_categories WHERE share_id = :id')->execute(['id' => $id]);
    $pdo->prepare('DELETE FROM route_share_activities WHERE share_id = :id')->execute(['id' => $id]);
    $pdo->commit();
    og_delete_share_images($id);
    echo json_encode(['success' => true, 'links' => del_spor_links($pdo, $userId)], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action !== 'create') {
    del_spor_fail(['Ugyldig handling.']);
}

$type = (string) ($_POST['type'] ?? 'alle');
if (!in_array($type, ['alle', 'spor', 'rute'], true)) {
    del_spor_fail(['Ugyldig type.']);
}
$fra = del_spor_date((string) ($_POST['fra'] ?? ''));
$til = del_spor_date((string) ($_POST['til'] ?? ''));
if ($fra !== null && $til !== null && $fra > $til) {
    del_spor_fail(['Fra-datoen skal være før til-datoen.']);
}
$title = trim(preg_replace('/\s+/u', ' ', (string) ($_POST['title'] ?? '')) ?? '');
if (mb_strlen($title) > ROUTE_SHARE_TITLE_MAX) {
    del_spor_fail(['Overskriften må højst være ' . ROUTE_SHARE_TITLE_MAX . ' tegn.']);
}
$showStats = ($_POST['show_stats'] ?? '') === '1';

// Kategorierne skal være brugerens egne.
$categoryIds = del_spor_ids('categories');
if ($categoryIds) {
    $ph = implode(',', array_fill(0, count($categoryIds), '?'));
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM route_categories WHERE user_id = ? AND id IN ($ph)");
    $stmt->execute(array_merge([$userId], $categoryIds));
    if ((int) $stmt->fetchColumn() !== count($categoryIds)) {
        del_spor_fail(['En af kategorierne findes ikke. Genindlæs siden og prøv igen.']);
    }
}
$activityIds = del_spor_ids('activities');
if ($activityIds) {
    $ph = implode(',', array_fill(0, count($activityIds), '?'));
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM activity_types WHERE id IN ($ph)");
    $stmt->execute($activityIds);
    if ((int) $stmt->fetchColumn() !== count($activityIds)) {
        del_spor_fail(['Ugyldig aktivitet.']);
    }
}

$stmt = $pdo->prepare('SELECT COUNT(*) FROM route_shares WHERE user_id = :uid');
$stmt->execute(['uid' => $userId]);
if ((int) $stmt->fetchColumn() >= ROUTE_SHARE_MAX_PER_USER) {
    del_spor_fail(['Du kan højst have ' . ROUTE_SHARE_MAX_PER_USER . ' links. Slet nogle af de gamle først.']);
}

try {
    $pdo->beginTransaction();
    $token = share_token_store(
        $pdo,
        'INSERT INTO route_shares (user_id, share_token, title, route_type, date_from, date_to, show_stats)
         VALUES (:uid, :token, :title, :type, :fra, :til, :stats)',
        [
            'uid'   => $userId,
            'title' => $title !== '' ? $title : null,
            'type'  => $type,
            'fra'   => $fra,
            'til'   => $til,
            'stats' => $showStats ? 1 : 0,
        ]
    );
    $shareId = (int) $pdo->lastInsertId();
    $stmt = $pdo->prepare('INSERT INTO route_share_categories (share_id, category_id) VALUES (:sid, :cid)');
    foreach ($categoryIds as $cid) {
        $stmt->execute(['sid' => $shareId, 'cid' => $cid]);
    }
    $stmt = $pdo->prepare('INSERT INTO route_share_activities (share_id, activity_type_id) VALUES (:sid, :aid)');
    foreach ($activityIds as $aid) {
        $stmt->execute(['sid' => $shareId, 'aid' => $aid]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Del spor og ruter: kunne ikke lave link: ' . $e->getMessage());
    del_spor_fail(['Linket kunne ikke laves. Prøv igen.'], 500);
}

echo json_encode([
    'success' => true,
    'link'    => ['id' => $shareId, 'url' => route_share_url($token)],
    'links'   => del_spor_links($pdo, $userId),
], JSON_UNESCAPED_UNICODE);
