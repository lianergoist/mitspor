<?php
declare(strict_types=1);

/**
 * Engangsscript: beregner turens tider (started_at, duration_seconds,
 * moving_seconds, moving_distance_meters) for de eksisterende ruter ud
 * fra deres GPX-filer. Nye og redigerede ruter får dem automatisk.
 * Kræver sql/2026-12-03-statistik-turtider.sql.
 *
 * Med databaseadgangen fra app/config.php:
 *
 *   php beregn-turtider.php
 *
 * Har PHP på kommandolinjen ikke adgangen (den ligger i webserverens
 * miljø), så lad mysql levere rutelisten og køre de UPDATE'er, scriptet
 * skriver:
 *
 *   mysql -N -e "SELECT id, gpx_file_path FROM routes WHERE status = 'active'" tracks_dev \
 *     | php beregn-turtider.php --sql | mysql tracks_dev
 *
 * Kan køres igen uden skade.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require_once __DIR__ . '/app/db.php';
require_once __DIR__ . '/app/gpx.php';

const TURTID_KOLONNER = ['started_at', 'duration_seconds', 'moving_seconds', 'moving_distance_meters'];

$sqlMode = in_array('--sql', $argv, true);

/** @return ?array<string, mixed>  tiderne, eller null hvis filen ikke kan læses */
function turtider_for_fil(string $relativePath): ?array
{
    $content = @file_get_contents(gpx_full_path($relativePath));
    if ($content === false) {
        return null;
    }
    $parsed = gpx_validate_and_parse($content);
    if (!$parsed['valid']) {
        return null;
    }
    return array_intersect_key($parsed['stats'], array_flip(TURTID_KOLONNER));
}

if ($sqlMode) {
    // Linjer "id<TAB>gpx_file_path" fra mysql -N.
    $routes = [];
    while (($line = fgets(STDIN)) !== false) {
        $parts = explode("\t", rtrim($line, "\r\n"));
        if (count($parts) === 2 && ctype_digit($parts[0])) {
            $routes[] = ['id' => (int) $parts[0], 'gpx_file_path' => $parts[1]];
        }
    }
} else {
    $pdo = get_db();
    $routes = $pdo->query("SELECT id, gpx_file_path FROM routes WHERE status = 'active'")->fetchAll();
    $update = $pdo->prepare(
        'UPDATE routes SET started_at = :started_at, duration_seconds = :duration_seconds,
                moving_seconds = :moving_seconds, moving_distance_meters = :moving_distance_meters
         WHERE id = :id'
    );
}

$done = 0;
$withTime = 0;
$failed = 0;
foreach ($routes as $route) {
    $t = turtider_for_fil((string) $route['gpx_file_path']);
    if ($t === null) {
        $failed++;
        fwrite(STDERR, 'Kunne ikke læse rute ' . $route['id'] . "\n");
        continue;
    }
    if ($sqlMode) {
        // Kun tal og en dato, vi selv har lavet med gmdate(), så intet skal escapes.
        $v = static fn($x): string => $x === null ? 'NULL' : (is_int($x) ? (string) $x : "'" . preg_replace('/[^0-9: -]/', '', (string) $x) . "'");
        echo 'UPDATE routes SET started_at = ', $v($t['started_at']),
            ', duration_seconds = ', $v($t['duration_seconds']),
            ', moving_seconds = ', $v($t['moving_seconds']),
            ', moving_distance_meters = ', $v($t['moving_distance_meters']),
            ' WHERE id = ', (int) $route['id'], ";\n";
    } else {
        $update->execute($t + ['id' => $route['id']]);
    }
    $done++;
    if ($t['started_at'] !== null) {
        $withTime++;
    }
}

fwrite(STDERR, "Beregnet: $done ruter ($withTime med tidsstempler), fejl: $failed\n");
