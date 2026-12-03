<?php
declare(strict_types=1);

/**
 * Kategorier (tags) på ruter og spor, fx Træning, Konkurrence og Fritid.
 *
 * Model:
 *  - route_categories: brugerens egne kategorier (navnet er unikt pr.
 *    bruger, uden forskel på store og små bogstaver).
 *  - route_category_links: hvilke kategorier en rute har (gerne flere).
 *  - CATEGORY_SUGGESTIONS vises som forslag, men oprettes først i
 *    databasen, når brugeren giver en rute kategorien.
 *  - En kategori uden ruter slettes, når kategorierne gemmes, så
 *    stavefejl ikke bliver liggende. Bruges den i et delingslink
 *    (route_share_categories), beholdes den, så linkets filter ikke ændres.
 *
 * Funktionerne tager et bruger-id; kalderen har tjekket, at ruten
 * tilhører brugeren.
 */

const CATEGORY_NAME_MAX = 40;
const CATEGORY_MAX_PER_ROUTE = 10;
const CATEGORY_MAX_PER_USER = 100;
const CATEGORY_SUGGESTIONS = ['Træning', 'Konkurrence', 'Fritid'];

/**
 * Rydder et kategorinavn: fjerner kontroltegn og samler mellemrum.
 */
function category_clean_name(string $name): string
{
    $name = preg_replace('/[\p{C}]+/u', '', $name) ?? '';
    $name = preg_replace('/\s+/u', ' ', $name) ?? '';
    return trim($name);
}

/**
 * Brugerens kategorier efterfulgt af de forslag, brugeren ikke har endnu.
 *
 * @return string[]
 */
function category_list_for_user(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT name FROM route_categories WHERE user_id = :uid ORDER BY name');
    $stmt->execute(['uid' => $userId]);
    $names = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $lower = array_map('mb_strtolower', $names);
    foreach (CATEGORY_SUGGESTIONS as $suggestion) {
        if (!in_array(mb_strtolower($suggestion), $lower, true)) {
            $names[] = $suggestion;
        }
    }
    return array_values($names);
}

/**
 * Navnene på en rutes kategorier.
 *
 * @return string[]
 */
function category_names_for_route(PDO $pdo, int $routeId): array
{
    $stmt = $pdo->prepare(
        'SELECT c.name FROM route_category_links l
         JOIN route_categories c ON c.id = l.category_id
         WHERE l.route_id = :rid
         ORDER BY c.name'
    );
    $stmt->execute(['rid' => $routeId]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Renser en liste af kategorinavne og fjerner dubletter (uden forskel på
 * store og små bogstaver). Giver en fejlbesked, hvis listen ikke kan bruges.
 *
 * @param mixed $names  fx $_POST['categories']
 * @return array{names: string[], error: ?string}
 */
function category_normalize_names(mixed $names): array
{
    if (!is_array($names)) {
        $names = [];
    }
    $clean = [];
    foreach ($names as $name) {
        if (!is_string($name)) {
            continue;
        }
        $name = category_clean_name($name);
        if ($name === '') {
            continue;
        }
        if (mb_strlen($name) > CATEGORY_NAME_MAX) {
            return ['names' => [], 'error' => 'Et kategorinavn må højst være ' . CATEGORY_NAME_MAX . ' tegn.'];
        }
        // Den første stavemåde vinder.
        $clean[mb_strtolower($name)] ??= $name;
    }
    if (count($clean) > CATEGORY_MAX_PER_ROUTE) {
        return ['names' => [], 'error' => 'En rute kan højst have ' . CATEGORY_MAX_PER_ROUTE . ' kategorier.'];
    }
    return ['names' => array_values($clean), 'error' => null];
}

/**
 * Giver ruten præcis de kategorier, der står i $names (renset med
 * category_normalize_names). Nye navne oprettes som brugerens kategorier;
 * kategorier uden ruter slettes bagefter.
 *
 * @param string[] $names
 * @return array{success: bool, errors: string[]}
 */
function category_set_for_route(PDO $pdo, int $userId, int $routeId, array $names): array
{
    try {
        $pdo->beginTransaction();

        $find = $pdo->prepare('SELECT id FROM route_categories WHERE user_id = :uid AND name = :name LIMIT 1');
        $insert = $pdo->prepare('INSERT INTO route_categories (user_id, name) VALUES (:uid, :name)');
        $count = $pdo->prepare('SELECT COUNT(*) FROM route_categories WHERE user_id = :uid');

        $categoryIds = [];
        foreach ($names as $name) {
            $find->execute(['uid' => $userId, 'name' => $name]);
            $id = $find->fetchColumn();
            if ($id === false) {
                $count->execute(['uid' => $userId]);
                if ((int) $count->fetchColumn() >= CATEGORY_MAX_PER_USER) {
                    $pdo->rollBack();
                    return ['success' => false, 'errors' => ['Du kan højst have ' . CATEGORY_MAX_PER_USER . ' kategorier.']];
                }
                $insert->execute(['uid' => $userId, 'name' => $name]);
                $id = $pdo->lastInsertId();
            }
            $categoryIds[] = (int) $id;
        }

        $pdo->prepare('DELETE FROM route_category_links WHERE route_id = :rid')->execute(['rid' => $routeId]);
        $link = $pdo->prepare('INSERT INTO route_category_links (route_id, category_id) VALUES (:rid, :cid)');
        foreach ($categoryIds as $categoryId) {
            $link->execute(['rid' => $routeId, 'cid' => $categoryId]);
        }

        category_delete_unused($pdo, $userId);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('Gem af kategorier fejlede: ' . $e->getMessage());
        return ['success' => false, 'errors' => ['Kategorierne kunne ikke gemmes. Prøv igen.']];
    }

    return ['success' => true, 'errors' => []];
}

/**
 * Fjerner en rutes kategorier (når ruten slettes).
 */
function category_remove_route(PDO $pdo, int $routeId): void
{
    $pdo->prepare('DELETE FROM route_category_links WHERE route_id = :rid')->execute(['rid' => $routeId]);
}

/**
 * Sletter brugerens kategorier, som ingen ruter har, og som ikke bruges i
 * et delingslink.
 */
function category_delete_unused(PDO $pdo, int $userId): void
{
    $pdo->prepare(
        'DELETE c FROM route_categories c
         LEFT JOIN route_category_links l ON l.category_id = c.id
         WHERE c.user_id = :uid AND l.route_id IS NULL
           AND NOT EXISTS (SELECT 1 FROM route_share_categories s WHERE s.category_id = c.id)'
    )->execute(['uid' => $userId]);
}
