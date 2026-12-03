<?php
declare(strict_types=1);

/*
 * Deling af en kategori (route_categories.share_token): linket
 * statistik.php?del=<nøgle> viser statistikken og turene i kategorien,
 * og turene kan åbnes derfra.
 *
 * Når linket åbnes med en gyldig nøgle, gemmes nøglen i den besøgendes
 * session (category_share_remember()). Så kan rutesiderne og GPX-filerne
 * for kategoriens ture åbnes uden nøglen i hver URL.
 * category_share_grants_route() tjekker nøglen mod databasen ved hvert
 * opslag, så adgangen stopper, når linket slettes eller udskiftes, eller
 * når turen ikke længere har kategorien.
 */

require_once __DIR__ . '/share_token.php';

const CATEGORY_SHARE_SESSION_KEY = 'kategori_del';

/**
 * Find den delte kategori og dens ejer ud fra nøglen.
 *
 * @return array{id: int, name: string, user_id: int, display_name: string}|null
 */
function category_share_find(PDO $pdo, string $token): ?array
{
    if (!share_token_valid_format($token)) {
        return null;
    }
    $stmt = $pdo->prepare(
        "SELECT c.id, c.name, c.user_id, c.share_token, u.display_name
         FROM route_categories c
         JOIN users u ON u.id = c.user_id AND u.status = 'active'
         WHERE c.share_token = :token
         LIMIT 1"
    );
    $stmt->execute(['token' => $token]);
    $row = $stmt->fetch();

    // share_token_check() sammenligner nøjagtigt og tæller forkerte forsøg.
    if (!share_token_check($row ? (string) $row['share_token'] : null, $token)) {
        return null;
    }
    return [
        'id'           => (int) $row['id'],
        'name'         => (string) $row['name'],
        'user_id'      => (int) $row['user_id'],
        'display_name' => (string) $row['display_name'],
    ];
}

/** Gem en gyldig kategorinøgle i den besøgendes session. */
function category_share_remember(int $categoryId, string $token): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $grants = $_SESSION[CATEGORY_SHARE_SESSION_KEY] ?? [];
    if (!is_array($grants)) {
        $grants = [];
    }
    $grants[$categoryId] = $token;
    $_SESSION[CATEGORY_SHARE_SESSION_KEY] = $grants;
}

/**
 * Har den besøgende (via et kategorilink i sessionen) adgang til ruten,
 * fordi ruten har en delt kategori, hvis link den besøgende har åbnet?
 */
function category_share_grants_route(PDO $pdo, int $routeId): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return false;
    }
    $grants = $_SESSION[CATEGORY_SHARE_SESSION_KEY] ?? null;
    if (!is_array($grants) || !$grants) {
        return false;
    }
    $stmt = $pdo->prepare(
        'SELECT c.id, c.share_token FROM route_category_links l
         JOIN route_categories c ON c.id = l.category_id
         WHERE l.route_id = :rid AND c.share_token IS NOT NULL'
    );
    $stmt->execute(['rid' => $routeId]);
    foreach ($stmt->fetchAll() as $row) {
        $token = $grants[(int) $row['id']] ?? null;
        if (is_string($token) && hash_equals((string) $row['share_token'], $token)) {
            return true;
        }
    }
    return false;
}

/** URL'en til en delt kategori. */
function category_share_url(string $token): string
{
    return APP_BASE_URL . '/statistik.php?del=' . urlencode($token);
}
