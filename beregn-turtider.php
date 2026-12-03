<?php
declare(strict_types=1);

/**
 * Engangsscript: beregner turens tider (started_at, duration_seconds,
 * moving_seconds, moving_distance_meters) for de eksisterende ruter ud
 * fra deres GPX-filer. Nye og redigerede ruter får dem automatisk.
 * Kræver sql/2026-12-03-statistik-turtider.sql.
 *
 *   php beregn-turtider.php
 *
 * Kan køres igen uden skade.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require_once __DIR__ . '/app/db.php';
require_once __DIR__ . '/app/gpx.php';

$pdo = get_db();
$routes = $pdo->query("SELECT id, gpx_file_path FROM routes WHERE status = 'active'")->fetchAll();
$update = $pdo->prepare(
    'UPDATE routes SET started_at = :started_at, duration_seconds = :duration_seconds,
            moving_seconds = :moving_seconds, moving_distance_meters = :moving_distance_meters
     WHERE id = :id'
);

$done = 0;
$withTime = 0;
$failed = 0;
foreach ($routes as $route) {
    $content = @file_get_contents(gpx_full_path((string) $route['gpx_file_path']));
    $parsed = $content !== false ? gpx_validate_and_parse($content) : ['valid' => false];
    if (!$parsed['valid']) {
        $failed++;
        fwrite(STDERR, 'Kunne ikke læse rute ' . $route['id'] . "\n");
        continue;
    }
    $s = $parsed['stats'];
    $update->execute([
        'started_at'             => $s['started_at'],
        'duration_seconds'       => $s['duration_seconds'],
        'moving_seconds'         => $s['moving_seconds'],
        'moving_distance_meters' => $s['moving_distance_meters'],
        'id'                     => $route['id'],
    ]);
    $done++;
    if ($s['started_at'] !== null) {
        $withTime++;
    }
}

echo "Beregnet: $done ruter ($withTime med tidsstempler), fejl: $failed\n";
