<?php
declare(strict_types=1);

/*
 * "Del spor og ruter": delingslinks med et filter (tabellen route_shares).
 * Linket statistik.php?del=<nøgle> viser de ture fra ejeren, der passer
 * til filteret: kategorier og aktiviteter (ingen valgt = alle), type
 * (spor, rute eller alle) og en periode (fra og/eller til). Filteret
 * tjekkes ved hvert opslag, så nye ture, der passer, kommer med, og en
 * tur, der ikke længere passer, forsvinder fra linket.
 *
 * Et link uden filter svarer til det gamle "Del alle mine ruter" og giver
 * også adgang til ejerens gruppesider. De gamle links (kort.php?alle=)
 * er flyttet over med samme nøgle (sql/2026-12-03-del-spor-og-ruter.sql).
 *
 * Når linket åbnes med en gyldig nøgle, gemmes nøglen i den besøgendes
 * session (route_share_remember()). Så kan turenes sider og GPX-filer
 * åbnes uden nøglen i hver URL. Nøglen tjekkes mod databasen ved hvert
 * opslag, så adgangen stopper med det samme, når linket slettes.
 *
 * Kun sitet (med session) bruger dette; API'et starter ingen session.
 */

require_once __DIR__ . '/share_token.php';

const ROUTE_SHARE_SESSION_KEY = 'spor_del';
const ROUTE_SHARE_MAX_PER_USER = 50;
const ROUTE_SHARE_TITLE_MAX = 100;
const ROUTE_SHARE_TZ = 'Europe/Copenhagen';

/**
 * Læs et link med filter ud fra en række fra route_shares (id, user_id,
 * share_token, title, route_type, date_from, date_to, show_stats, created_at).
 *
 * @return array{id: int, user_id: int, token: string, title: ?string, route_type: string,
 *               date_from: ?string, date_to: ?string, show_stats: bool, created_at: string,
 *               categories: array<int, string>, activities: int[]}
 */
function route_share_from_row(PDO $pdo, array $row): array
{
    $stmt = $pdo->prepare(
        'SELECT c.id, c.name FROM route_share_categories s
         JOIN route_categories c ON c.id = s.category_id
         WHERE s.share_id = :sid
         ORDER BY c.name'
    );
    $stmt->execute(['sid' => $row['id']]);
    $categories = [];
    foreach ($stmt->fetchAll() as $c) {
        $categories[(int) $c['id']] = (string) $c['name'];
    }

    $stmt = $pdo->prepare('SELECT activity_type_id FROM route_share_activities WHERE share_id = :sid ORDER BY activity_type_id');
    $stmt->execute(['sid' => $row['id']]);
    $activities = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    return [
        'id'         => (int) $row['id'],
        'user_id'    => (int) $row['user_id'],
        'token'      => (string) $row['share_token'],
        'title'      => $row['title'] !== null && $row['title'] !== '' ? (string) $row['title'] : null,
        'route_type' => (string) $row['route_type'],
        'date_from'  => $row['date_from'] !== null ? (string) $row['date_from'] : null,
        'date_to'    => $row['date_to'] !== null ? (string) $row['date_to'] : null,
        'show_stats' => (bool) $row['show_stats'],
        'created_at' => (string) $row['created_at'],
        'categories' => $categories,
        'activities' => $activities,
    ];
}

/**
 * Find linket ud fra nøglen (ejeren skal være aktiv). Tæller forkerte forsøg.
 *
 * @return array|null som route_share_from_row() + display_name
 */
function route_share_find(PDO $pdo, string $token): ?array
{
    if (!share_token_valid_format($token)) {
        return null;
    }
    $stmt = $pdo->prepare(
        "SELECT s.*, u.display_name FROM route_shares s
         JOIN users u ON u.id = s.user_id AND u.status = 'active'
         WHERE s.share_token = :token
         LIMIT 1"
    );
    $stmt->execute(['token' => $token]);
    $row = $stmt->fetch();

    // share_token_check() sammenligner nøjagtigt (databasen skelner ikke
    // mellem store og små bogstaver) og tæller forkerte forsøg.
    if (!share_token_check($row ? (string) $row['share_token'] : null, $token)) {
        return null;
    }
    return route_share_from_row($pdo, $row) + ['display_name' => (string) $row['display_name']];
}

/** Alle brugerens links, nyeste først. */
function route_share_list(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT * FROM route_shares WHERE user_id = :uid ORDER BY created_at DESC, id DESC');
    $stmt->execute(['uid' => $userId]);
    return array_map(static fn(array $row): array => route_share_from_row($pdo, $row), $stmt->fetchAll());
}

/** Har linket intet filter (= alle ejerens ture og grupper)? */
function route_share_is_unfiltered(array $share): bool
{
    return $share['route_type'] === 'alle' && !$share['categories'] && !$share['activities']
        && $share['date_from'] === null && $share['date_to'] === null;
}

/**
 * Starten af en dag (dansk tid) som [UTC, lokal servertid], til
 * sammenligning med routes.started_at (UTC) og routes.created_at.
 *
 * @return array{0: string, 1: string}
 */
function route_share_day_start(string $date, int $addDays = 0): array
{
    $d = new DateTimeImmutable($date . ' 00:00:00', new DateTimeZone(ROUTE_SHARE_TZ));
    if ($addDays) {
        $d = $d->modify('+' . $addDays . ' day');
    }
    return [
        $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        $d->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s'),
    ];
}

/**
 * WHERE-betingelse (alias r for routes) for de ture, linket viser.
 * Parametrene tilføjes $params.
 */
function route_share_where(array $share, array &$params): string
{
    $w = ['r.user_id = :rs_uid', "r.status = 'active'"];
    $params['rs_uid'] = $share['user_id'];

    if ($share['route_type'] !== 'alle') {
        $w[] = 'r.route_type = :rs_type';
        $params['rs_type'] = $share['route_type'];
    }
    if ($share['activities']) {
        $ph = [];
        foreach (array_values($share['activities']) as $i => $id) {
            $ph[] = ':rs_a' . $i;
            $params['rs_a' . $i] = $id;
        }
        $w[] = 'r.activity_type_id IN (' . implode(',', $ph) . ')';
    }
    if ($share['categories']) {
        $ph = [];
        foreach (array_keys($share['categories']) as $i => $id) {
            $ph[] = ':rs_c' . $i;
            $params['rs_c' . $i] = $id;
        }
        $w[] = 'EXISTS (SELECT 1 FROM route_category_links rsl
                        WHERE rsl.route_id = r.id AND rsl.category_id IN (' . implode(',', $ph) . '))';
    }
    // Turens dato: første tidsstempel i GPX'en (UTC), ellers uploaddatoen.
    if ($share['date_from'] !== null) {
        [$utc, $local] = route_share_day_start($share['date_from']);
        $w[] = '(CASE WHEN r.started_at IS NOT NULL THEN r.started_at >= :rs_fra_utc ELSE r.created_at >= :rs_fra_lok END)';
        $params['rs_fra_utc'] = $utc;
        $params['rs_fra_lok'] = $local;
    }
    if ($share['date_to'] !== null) {
        [$utc, $local] = route_share_day_start($share['date_to'], 1);
        $w[] = '(CASE WHEN r.started_at IS NOT NULL THEN r.started_at < :rs_til_utc ELSE r.created_at < :rs_til_lok END)';
        $params['rs_til_utc'] = $utc;
        $params['rs_til_lok'] = $local;
    }
    return implode(' AND ', $w);
}

/** Gem en gyldig nøgle i den besøgendes session. */
function route_share_remember(int $shareId, string $token): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    $grants = $_SESSION[ROUTE_SHARE_SESSION_KEY] ?? [];
    if (!is_array($grants)) {
        $grants = [];
    }
    $grants[$shareId] = $token;
    $_SESSION[ROUTE_SHARE_SESSION_KEY] = $grants;
}

/**
 * De links i sessionen, der stadig gælder, for en bestemt ejer.
 * Slettede links glemmes.
 *
 * @return array[] som route_share_from_row()
 */
function route_share_session_shares(PDO $pdo, int $ownerId): array
{
    static $cache = [];

    if (session_status() !== PHP_SESSION_ACTIVE) {
        return [];
    }
    $grants = $_SESSION[ROUTE_SHARE_SESSION_KEY] ?? null;
    if (!is_array($grants) || !$grants) {
        return [];
    }
    $result = [];
    foreach ($grants as $shareId => $token) {
        $shareId = (int) $shareId;
        if (!array_key_exists($shareId, $cache)) {
            $stmt = $pdo->prepare(
                "SELECT s.* FROM route_shares s
                 JOIN users u ON u.id = s.user_id AND u.status = 'active'
                 WHERE s.id = :id LIMIT 1"
            );
            $stmt->execute(['id' => $shareId]);
            $row = $stmt->fetch();
            $cache[$shareId] = $row && is_string($token) && hash_equals((string) $row['share_token'], $token)
                ? route_share_from_row($pdo, $row)
                : null;
            if ($cache[$shareId] === null) {
                // Linket er slettet: glem den gamle nøgle.
                unset($_SESSION[ROUTE_SHARE_SESSION_KEY][$shareId]);
            }
        }
        if ($cache[$shareId] !== null && $cache[$shareId]['user_id'] === $ownerId) {
            $result[] = $cache[$shareId];
        }
    }
    return $result;
}

/**
 * Har den besøgende et link uden filter fra ejeren? Det giver adgang til
 * alt fra ejeren, også gruppesiderne (som det gamle "Del alle mine ruter").
 */
function route_share_grants_all(PDO $pdo, int $ownerId): bool
{
    foreach (route_share_session_shares($pdo, $ownerId) as $share) {
        if (route_share_is_unfiltered($share)) {
            return true;
        }
    }
    return false;
}

/**
 * Har den besøgende et link i sessionen, som viser ruten?
 *
 * @param array $route række med mindst id og user_id
 */
function route_share_grants_route(PDO $pdo, array $route): bool
{
    if (!isset($route['id'], $route['user_id'])) {
        return false;
    }
    foreach (route_share_session_shares($pdo, (int) $route['user_id']) as $share) {
        if (route_share_is_unfiltered($share)) {
            return true;
        }
        $params = ['rs_rid' => (int) $route['id']];
        $stmt = $pdo->prepare('SELECT 1 FROM routes r WHERE r.id = :rs_rid AND ' . route_share_where($share, $params));
        $stmt->execute($params);
        if ($stmt->fetchColumn()) {
            return true;
        }
    }
    return false;
}

/** URL'en til et link. */
function route_share_url(string $token): string
{
    return APP_BASE_URL . '/statistik.php?del=' . urlencode($token);
}

/** Dato som "1. mar. 2026". */
function route_share_date_label(string $date): string
{
    static $months = ['jan.', 'feb.', 'mar.', 'apr.', 'maj', 'jun.', 'jul.', 'aug.', 'sep.', 'okt.', 'nov.', 'dec.'];
    [$y, $m, $d] = array_map('intval', explode('-', $date));
    return $d . '. ' . $months[$m - 1] . ' ' . $y;
}

/**
 * Kort beskrivelse af filteret, fx "Træning · SUP · Spor · fra 1. mar. 2026".
 *
 * @param array<int, string> $activityNames id => navn
 */
function route_share_summary(array $share, array $activityNames): string
{
    $parts = [];
    $parts[] = $share['categories'] ? implode(', ', $share['categories']) : 'Alle kategorier';
    if ($share['activities']) {
        $parts[] = implode(', ', array_map(static fn(int $id): string => $activityNames[$id] ?? '?', $share['activities']));
    } else {
        $parts[] = 'Alle aktiviteter';
    }
    $parts[] = ['alle' => 'Spor og ruter', 'spor' => 'Spor', 'rute' => 'Ruter'][$share['route_type']] ?? 'Spor og ruter';
    $fra = $share['date_from'] !== null ? route_share_date_label($share['date_from']) : null;
    $til = $share['date_to'] !== null ? route_share_date_label($share['date_to']) : null;
    if ($fra !== null && $til !== null) {
        $parts[] = $fra . ' – ' . $til;
    } elseif ($fra !== null) {
        $parts[] = 'fra ' . $fra;
    } elseif ($til !== null) {
        $parts[] = 'til ' . $til;
    } else {
        $parts[] = 'Hele perioden';
    }
    return implode(' · ', $parts);
}

/** Aktiviteternes navne (id => navn). */
function route_share_activity_names(PDO $pdo): array
{
    $names = [];
    foreach ($pdo->query('SELECT id, name_da FROM activity_types ORDER BY sort_order')->fetchAll() as $a) {
        $names[(int) $a['id']] = (string) $a['name_da'];
    }
    return $names;
}
