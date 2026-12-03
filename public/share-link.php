<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/csrf.php';
require_once __DIR__ . '/../app/share_token.php';
require_once __DIR__ . '/../app/og_image.php';

header('Content-Type: application/json; charset=UTF-8');

function json_fail_share(array $errors, int $httpCode = 400): never
{
    http_response_code($httpCode);
    echo json_encode(['success' => false, 'errors' => $errors]);
    exit;
}

if (empty($_SESSION['user_id'])) {
    json_fail_share(['Du skal være logget ind.'], 401);
}

if (!csrf_validate($_POST['csrf_token'] ?? null)) {
    json_fail_share(['Din session er udløbet. Genindlæs siden og prøv igen.'], 403);
}

// Opret, udskift eller slet det delbare link til en rute/et spor
// (route_id), en gruppe (group_id) eller en kategori (category_id, se
// app/category_share.php). Se app/access.php.
//
//   POST action=create      -> den eksisterende nøgle, ellers en ny
//   POST action=regenerate  -> altid en ny (det gamle link stopper)
//   POST action=revoke      -> slet linket

$userId = (int) $_SESSION['user_id'];
$routePublicId = (string) ($_POST['route_id'] ?? '');
$groupPublicId = (string) ($_POST['group_id'] ?? '');
$categoryId = (int) ($_POST['category_id'] ?? 0);
$action = (string) ($_POST['action'] ?? '');

if (!in_array($action, ['create', 'regenerate', 'revoke'], true)) {
    json_fail_share(['Ugyldig handling.']);
}

$pdo = get_db();
if ($categoryId > 0) {
    $table = 'route_categories';
    $stmt = $pdo->prepare(
        'SELECT id, share_token FROM route_categories
         WHERE id = :id AND user_id = :user_id
         LIMIT 1'
    );
    $stmt->execute(['id' => $categoryId, 'user_id' => $userId]);
    $notFound = 'Kategorien blev ikke fundet, eller tilhører dig ikke.';
} elseif ($groupPublicId !== '') {
    $table = 'route_groups';
    $stmt = $pdo->prepare(
        'SELECT id, public_id, share_token FROM route_groups
         WHERE public_id = :public_id AND user_id = :user_id
         LIMIT 1'
    );
    $stmt->execute(['public_id' => $groupPublicId, 'user_id' => $userId]);
    $notFound = 'Gruppen blev ikke fundet, eller tilhører dig ikke.';
} else {
    $table = 'routes';
    $stmt = $pdo->prepare(
        "SELECT id, public_id, share_token FROM routes
         WHERE public_id = :public_id AND user_id = :user_id AND status = 'active'
         LIMIT 1"
    );
    $stmt->execute(['public_id' => $routePublicId, 'user_id' => $userId]);
    $notFound = 'Ruten blev ikke fundet, eller tilhører dig ikke.';
}
$row = $stmt->fetch();

if (!$row) {
    json_fail_share([$notFound], 404);
}

// $table er en af tre faste værdier ovenfor, aldrig brugerinput.
// Delingsbilledet hører til nøglen: slet det, når nøglen slettes eller
// udskiftes. Det laves igen, når det nye link åbnes.
$dropImages = static function () use ($pdo, $table, $row): void {
    if ($table === 'route_categories') {
        return; // kategorier har intet delingsbillede
    }
    if ($table === 'route_groups') {
        og_refresh_group($pdo, (string) $row['public_id']);
    } else {
        og_refresh($pdo, (string) $row['public_id']);
    }
};

if ($action === 'revoke') {
    $pdo->prepare("UPDATE {$table} SET share_token = NULL WHERE id = :id")
        ->execute(['id' => $row['id']]);
    $dropImages();
    echo json_encode(['success' => true, 'share_token' => null]);
    exit;
}

// 'create': behold det eksisterende token, hvis der allerede er ét.
// 'regenerate': lav altid et nyt (og dermed ugyldiggør det gamle link).
if ($action === 'create' && $row['share_token'] !== null) {
    echo json_encode(['success' => true, 'share_token' => $row['share_token']]);
    exit;
}

// Kort tilfældig nøgle (app/share_token.php), ikke det gættelige public_id.
$newToken = share_token_store($pdo, "UPDATE {$table} SET share_token = :token WHERE id = :id", ['id' => $row['id']]);
$dropImages();

echo json_encode(['success' => true, 'share_token' => $newToken]);
