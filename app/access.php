<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/share_token.php';
require_once __DIR__ . '/user_share.php';
require_once __DIR__ . '/category_share.php';

/*
 * Hvem må se en rute, et spor eller en gruppe? Alt er privat, så kun:
 *
 * - ejeren,
 * - den, der har rutens eller gruppens delingsnøgle (&share=),
 * - den, der har åbnet ejerens "Del alle mine ruter"-link (app/user_share.php),
 * - og for en etape: den, der har åbnet gruppens delingslink.
 * - den, der har åbnet delingslinket til en kategori, ruten har
 *   (app/category_share.php).
 *
 * Gruppens nøgle gemmes i sessionen, når gruppesiden åbnes med den
 * (group_share_remember()), så etaperne kan åbnes fra gruppesiden uden
 * nøglen i hver URL. group_share_grants() tjekker nøglen mod databasen ved
 * hvert opslag, så adgangen stopper, når linket slettes eller udskiftes.
 * API'et har ingen session; der sendes nøglen med i stedet.
 */

const GROUP_SHARE_SESSION_KEY = 'gruppe_del';

/** Gem en gyldig gruppenøgle i den besøgendes session. */
function group_share_remember(int $groupId, string $token): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $grants = $_SESSION[GROUP_SHARE_SESSION_KEY] ?? [];
    if (!is_array($grants)) {
        $grants = [];
    }
    $grants[$groupId] = $token;
    $_SESSION[GROUP_SHARE_SESSION_KEY] = $grants;
}

/** Gruppens nøgle fra sessionen ('' hvis ingen), fx til appens download. */
function group_share_session_token(int $groupId): string
{
    $token = $_SESSION[GROUP_SHARE_SESSION_KEY][$groupId] ?? '';

    return is_string($token) ? $token : '';
}

/** Har den besøgende (via et gruppelink i sessionen) adgang til gruppen? */
function group_share_grants(PDO $pdo, int $groupId): bool
{
    static $cache = [];

    if (session_status() !== PHP_SESSION_ACTIVE) {
        return false;
    }
    $token = $_SESSION[GROUP_SHARE_SESSION_KEY][$groupId] ?? null;
    if (!is_string($token) || $token === '') {
        return false;
    }
    if (isset($cache[$groupId])) {
        return $cache[$groupId];
    }

    $stmt = $pdo->prepare('SELECT share_token FROM route_groups WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $groupId]);
    $current = $stmt->fetchColumn();

    $ok = is_string($current) && hash_equals($current, $token);
    if (!$ok) {
        unset($_SESSION[GROUP_SHARE_SESSION_KEY][$groupId]);
    }

    return $cache[$groupId] = $ok;
}

/**
 * Må den besøgende se gruppen (og dermed alle dens etaper)?
 * En gyldig $shareToken gemmes i sessionen.
 *
 * @param array $group række med mindst id, user_id og share_token
 */
function group_viewer_can_see(PDO $pdo, array $group, ?int $viewerId, string $shareToken): bool
{
    if ($viewerId !== null && $viewerId === (int) $group['user_id']) {
        return true;
    }
    if ($shareToken !== '' && share_token_check($group['share_token'] ?? null, $shareToken)) {
        group_share_remember((int) $group['id'], $shareToken);
        return true;
    }
    return user_share_grants($pdo, (int) $group['user_id'])
        || group_share_grants($pdo, (int) $group['id']);
}

/**
 * Må den besøgende se ruten?
 *
 * @param array $route  række med mindst user_id, share_token og group_id
 * @return array{ok: bool, by_token: bool} by_token er true, når adgangen
 *         kommer fra rutens egen nøgle (så den skal med i links videre)
 */
function route_viewer_access(PDO $pdo, array $route, ?int $viewerId, string $shareToken): array
{
    if ($viewerId !== null && $viewerId === (int) $route['user_id']) {
        return ['ok' => true, 'by_token' => false];
    }
    if ($shareToken !== '' && share_token_check($route['share_token'] ?? null, $shareToken)) {
        return ['ok' => true, 'by_token' => true];
    }
    $ok = user_share_grants($pdo, (int) $route['user_id'])
        || ($route['group_id'] !== null && group_share_grants($pdo, (int) $route['group_id']))
        || (isset($route['id']) && category_share_grants_route($pdo, (int) $route['id']));

    return ['ok' => $ok, 'by_token' => false];
}
