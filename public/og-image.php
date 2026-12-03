<?php
declare(strict_types=1);

/**
 * Delingsbillede (Open Graph):
 *
 *   /og-image.php?id=12345678&share=<nøgle>      en delt rute
 *   /og-image.php?group=12345678&share=<nøgle>   en delt gruppe (etape-tur)
 *   /og-image.php?del=<nøgle>                     et "Del spor og ruter"-link
 *
 * - Kun med rutens eller gruppens delingsnøgle får man et kortbillede. Alt
 *   andet (forkert eller slettet nøgle, slettet rute, ukendt id, generering
 *   fejlede) får det generiske MitSpor-billede, så endpointet ikke afslører
 *   noget om ruterne. Forkerte nøgler tælles (app/share_token.php).
 * - Billedet genereres første gang, det efterspørges, og gemmes derefter
 *   som fil (uden for webroot). Se app/og_image.php.
 * - Ingen cookies og ingen session. Databasen skrives kun ved en forkert nøgle
 *   (rate limiting).
 */

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/og_image.php';
require_once __DIR__ . '/../app/og_share_image.php';

function og_serve_fallback(): never
{
    $file = __DIR__ . '/grafik/mitspor_full.jpg';
    header('Content-Type: image/jpeg');
    header('X-Content-Type-Options: nosniff');
    // Kort cache: næste forsøg må gerne lykkes med et rigtigt billede.
    header('Cache-Control: public, max-age=300');
    header('Content-Length: ' . (string) filesize($file));
    readfile($file);
    exit;
}

function og_serve_file(string $path): never
{
    $etag = '"' . basename($path, '.jpg') . '"';
    header('ETag: ' . $etag);
    header('X-Content-Type-Options: nosniff');
    // URL'en indeholder ?v=<version>, så et langt cache-liv er sikkert.
    header('Cache-Control: public, max-age=86400');

    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
        http_response_code(304);
        exit;
    }

    header('Content-Type: image/jpeg');
    header('Content-Length: ' . (string) filesize($path));
    readfile($path);
    exit;
}

$pdo = get_db();
$shareToken = (string) ($_GET['share'] ?? '');

// --- "Del spor og ruter"-link (route_share_find() tæller forkerte nøgler) ---
if (isset($_GET['del'])) {
    $share = route_share_find($pdo, (string) $_GET['del']);
    if ($share === null) {
        og_serve_fallback();
    }
    @set_time_limit(40);
    @ignore_user_abort(true);
    $path = og_get_share_image($share, og_share_routes($pdo, $share));
    if ($path === null) {
        og_serve_fallback();
    }
    og_serve_file($path);
}

// --- Gruppe (etape-tur) ---
if (isset($_GET['group'])) {
    $data = og_load_shared_group($pdo, (string) $_GET['group'], $shareToken);
    if ($data === null) {
        og_serve_fallback();
    }
    @set_time_limit(40);
    @ignore_user_abort(true);
    $path = og_get_group_image($data['group'], $data['members']);
    if ($path === null) {
        og_serve_fallback();
    }
    og_serve_file($path);
}

// --- Enkelt rute ---
$publicId = (string) ($_GET['id'] ?? '');
if (!preg_match('/^[0-9]{8}$/', $publicId)) {
    og_serve_fallback();
}

$route = og_load_shared_route($pdo, $publicId, $shareToken);

if (!$route) {
    og_serve_fallback();
}

@set_time_limit(40);
@ignore_user_abort(true); // lad genereringen blive færdig, selv hvis crawleren giver op

$path = og_get_image($route);
if ($path === null) {
    og_serve_fallback();
}

og_serve_file($path);
