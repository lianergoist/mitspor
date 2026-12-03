<?php
declare(strict_types=1);

/**
 * Delingsbillede (og:image) til et "Del spor og ruter"-link
 * (statistik.php?del=<nøgle>).
 *
 * Billedet viser alle linkets ture på ét kort, farvet som kortet på siden
 * (spor/rute på vand/land), og en bjælke med overskrift, antal ture og
 * samlet distance. Det laves kun, når det hentes med linkets nøgle
 * (og-image.php?del=…), og gemmes i og-cachen som del-<id>-<version>.jpg.
 * Versionen ændres, når turene i linket ændres (en ny tur, en redigeret
 * GPX-fil, et ændret filter) eller overskriften ændres.
 *
 * Linjerne er de forenklede linjer fra kortet (overview_lines.php).
 */

require_once __DIR__ . '/og_image.php';
require_once __DIR__ . '/route_share.php';

/** Højst så mange ture tegnes (de nyeste); antal og distance tæller alle. */
const OG_SHARE_MAX_LINES = 300;
/** Sekunder til at beregne linjer, der ikke er gemt endnu. */
const OG_SHARE_LINE_BUDGET = 12.0;

/** Farver som KIND_COLORS i assets/statistik.js. */
const OG_SHARE_COLORS = [
    'spor:water' => [37, 99, 235],
    'spor:land'  => [220, 38, 38],
    'rute:water' => [124, 58, 237],
    'rute:land'  => [234, 88, 12],
];

/**
 * Linkets ture, nyeste først: public_id, gpx_file_path, route_type,
 * distance_meters, surface.
 */
function og_share_routes(PDO $pdo, array $share): array
{
    $params = [];
    $where = route_share_where($share, $params);
    $stmt = $pdo->prepare(
        "SELECT r.public_id, r.gpx_file_path, r.route_type, r.distance_meters, a.category AS surface
         FROM routes r
         JOIN activity_types a ON a.id = r.activity_type_id
         WHERE $where
         ORDER BY COALESCE(r.started_at, r.created_at) DESC, r.id DESC"
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Versionen af billedet: ændres, når noget på billedet ændres. */
function og_share_version(array $share, array $routes): string
{
    $parts = [OG_RENDER_VERSION, 'del', $share['id'], $share['token'], $share['title'] ?? '', $share['display_name'] ?? ''];
    $total = 0;
    foreach ($routes as $i => $route) {
        $total += (int) $route['distance_meters'];
        // Kun de tegnede ture påvirker selve kortet.
        $parts[] = $route['public_id'] . ':' . $route['route_type'] . ':' . $route['surface']
            . ($i < OG_SHARE_MAX_LINES ? ':' . line_route_key($route) : '');
    }
    $parts[] = $total;
    return substr(sha1(implode('|', $parts)), 0, 10);
}

function og_share_cache_path(array $share, string $version): string
{
    return og_cache_dir() . '/del-' . (int) $share['id'] . '-' . $version . '.jpg';
}

/** Undertekst: "12 ture · 345,6 km". */
function og_share_subtitle(array $routes): string
{
    $n = count($routes);
    $meters = array_sum(array_map(static fn(array $r): int => (int) $r['distance_meters'], $routes));
    $parts = [$n . ($n === 1 ? ' tur' : ' ture')];
    if ($meters > 0) {
        $parts[] = og_format_km($meters);
    }
    return implode('  ·  ', $parts);
}

/**
 * Stien til linkets billede (fra cache eller nyt), eller null, hvis det
 * ikke kan laves (ingen ture, linjer mangler stadig, tiles kunne ikke
 * hentes). Så viser og-image.php det generiske billede.
 */
function og_get_share_image(array $share, array $routes, ?callable $fetch = null, float $lockWaitSeconds = 8.0): ?string
{
    if (!$routes) {
        return null;
    }
    $version = og_share_version($share, $routes);
    $path = og_share_cache_path($share, $version);
    if (is_file($path)) {
        return $path;
    }

    $dir = og_cache_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return null;
    }
    $lock = @fopen($dir . '/.generate.lock', 'c');
    if ($lock === false) {
        return null;
    }
    $deadline = microtime(true) + $lockWaitSeconds;
    $locked = false;
    while (!($locked = flock($lock, LOCK_EX | LOCK_NB))) {
        if (microtime(true) >= $deadline) {
            break;
        }
        usleep(150000);
    }
    if (!$locked) {
        fclose($lock);
        return null;
    }

    try {
        if (is_file($path)) {
            return $path;
        }

        // Linjerne: gemte linjer bruges direkte; manglende beregnes inden for
        // tidsbudgettet. Mangler der stadig nogen, gemmes intet billede (de
        // beregnede linjer er gemt, så næste forsøg kommer videre).
        $lineDeadline = microtime(true) + OG_SHARE_LINE_BUDGET;
        $lines = [];
        foreach (array_slice($routes, 0, OG_SHARE_MAX_LINES) as $route) {
            $line = line_get($route, false);
            if ($line === null) {
                if (microtime(true) >= $lineDeadline) {
                    return null;
                }
                $line = line_get($route, true);
            }
            if ($line === null || count($line) < 2) {
                continue; // fx en slettet GPX-fil
            }
            $kind = ($route['route_type'] === 'spor' ? 'spor' : 'rute') . ':' . ($route['surface'] === 'water' ? 'water' : 'land');
            $lines[] = ['points' => line_for_level($line, 1), 'rgb' => OG_SHARE_COLORS[$kind]];
        }
        if (!$lines) {
            return null;
        }
        // De nyeste ture tegnes øverst.
        $lines = array_reverse($lines);

        $title = trim((string) ($share['title'] ?? ''));
        if ($title === '') {
            $title = 'Ture delt af ' . ($share['display_name'] ?? '');
        }
        $meta = [
            'title'        => $title,
            'badge_number' => count($routes),
            'subtitle'     => og_share_subtitle($routes),
        ];
        $bytes = og_render_lines($meta, $lines, $fetch, false, true);
        if ($bytes === null) {
            return null;
        }

        $tmp = $path . '.' . getmypid() . '.tmp';
        if (file_put_contents($tmp, $bytes) === false) {
            return null;
        }
        rename($tmp, $path);
        og_delete_share_images((int) $share['id'], $path);

        return $path;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Slet et links billeder (alle versioner undtagen $keep). */
function og_delete_share_images(int $shareId, string $keep = ''): void
{
    foreach (glob(og_cache_dir() . '/del-' . $shareId . '-*.jpg') ?: [] as $file) {
        if ($file !== $keep) {
            @unlink($file);
        }
    }
}
