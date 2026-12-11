<?php
declare(strict_types=1);

/**
 * Adgangskontrol ved høj belastning.
 *
 * Når serverens CPU i nogle sekunder har været over LOAD_GUARD_HIGH_PERCENT,
 * afvises NYE besøgende på udvalgte sider (fx livesiden) med en kort side og
 * HTTP 503. Siden prøver selv igen efter 10–30 sekunder. Adgangen åbnes igen,
 * når CPU'en er under LOAD_GUARD_LOW_PERCENT, dog tidligst efter
 * LOAD_GUARD_MIN_CLOSED_SECONDS (så den ikke blinker: de afviste kommer
 * ellers tilbage på én gang, så snart CPU'en falder).
 *
 * CPU'en måles fra /proc/stat. Målingen deles mellem alle PHP-processer via en
 * lille fil i /dev/shm (hukommelse) og opdateres højst hvert
 * LOAD_GUARD_SAMPLE_SECONDS. Går noget galt (filen kan ikke læses, ingen
 * /proc/stat), slipper alle ind: målingen må aldrig lukke siden ved en fejl.
 *
 * Indstillingerne kan sættes i app/config.php (se config.example.php);
 * ellers bruges standardværdierne herunder.
 */

function load_guard_setting(string $name, int|bool $default): int|bool
{
    return defined($name) ? constant($name) : $default;
}

/**
 * Samlet CPU-tid fra første linje i /proc/stat: [i alt, ledig].
 * Ledig tæller idle, iowait og nice: arbejde med lav prioritet (backup,
 * komprimering o.l.) viger for webtrafikken og skal ikke lukke for adgangen.
 */
function load_guard_read_cpu(): ?array
{
    $line = @file_get_contents('/proc/stat', false, null, 0, 256);
    if ($line === false || !preg_match('/^cpu\s+([\d ]+)/', $line, $m)) {
        return null;
    }
    $f = array_map('intval', preg_split('/\s+/', trim($m[1])));
    if (count($f) < 5) {
        return null;
    }
    // user nice system idle iowait irq softirq steal (guest tælles i user)
    $total = array_sum(array_slice($f, 0, 8));
    $idle = $f[1] + $f[3] + $f[4];
    return [$total, $idle];
}

/** Fil i /dev/shm, én pr. site (dev og produktion deler maskine, men ikke fil). */
function load_guard_state_path(): string
{
    return '/dev/shm/mitspor-load-guard-' . substr(md5(__DIR__), 0, 12) . '.json';
}

/**
 * Opdaterer målingen, hvis den er gammel nok, og returnerer tilstanden:
 * ['cpu' => float|null, 'closed' => bool]. Returnerer null ved fejl.
 */
function load_guard_state(): ?array
{
    $sampleSeconds = (int) load_guard_setting('LOAD_GUARD_SAMPLE_SECONDS', 2);
    $staleSeconds  = 15; // ældre måling end dette siger intet om "lige nu"
    $high          = (int) load_guard_setting('LOAD_GUARD_HIGH_PERCENT', 85);
    $low           = (int) load_guard_setting('LOAD_GUARD_LOW_PERCENT', 70);
    $highSeconds   = (int) load_guard_setting('LOAD_GUARD_HIGH_SECONDS', 5);
    $minClosed     = (int) load_guard_setting('LOAD_GUARD_MIN_CLOSED_SECONDS', 15);

    $fh = @fopen(load_guard_state_path(), 'c+');
    if ($fh === false) {
        return null;
    }
    try {
        if (!flock($fh, LOCK_EX)) {
            return null;
        }
        $raw = stream_get_contents($fh);
        $state = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        $now = microtime(true);

        if (is_array($state) && isset($state['t']) && $now - (float) $state['t'] < $sampleSeconds) {
            return ['cpu' => $state['cpu'] ?? null, 'closed' => (bool) ($state['closed'] ?? false)];
        }

        $cpu = load_guard_read_cpu();
        if ($cpu === null) {
            return null;
        }
        [$total, $idle] = $cpu;

        $new = ['t' => $now, 'total' => $total, 'idle' => $idle, 'cpu' => null, 'high_since' => null, 'closed' => false, 'closed_since' => null];

        if (is_array($state) && isset($state['t'], $state['total'], $state['idle'])
            && $now - (float) $state['t'] <= $staleSeconds) {
            $dTotal = $total - (int) $state['total'];
            $dIdle  = $idle - (int) $state['idle'];
            if ($dTotal > 0) {
                $usage = 100.0 * (1 - $dIdle / $dTotal);
                $new['cpu'] = round($usage, 1);
                $closed = (bool) ($state['closed'] ?? false);
                $closedSince = $closed ? (float) ($state['closed_since'] ?? $now) : null;

                if ($usage >= $high) {
                    // CPU'en var høj i hele perioden siden forrige måling.
                    $new['high_since'] = $state['high_since'] ?? (float) $state['t'];
                    if (!$closed && $now - (float) $new['high_since'] >= $highSeconds) {
                        $closed = true;
                        $closedSince = $now;
                    }
                }
                if ($closed && $usage <= $low && $now - (float) $closedSince >= $minClosed) {
                    $closed = false;
                    $closedSince = null;
                }
                $new['closed'] = $closed;
                $new['closed_since'] = $closedSince;
            }
        }
        // En gammel måling (ingen besøg i et stykke tid) giver blot et nyt
        // udgangspunkt, og adgangen er åben, indtil næste måling siger andet.

        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($new));
        fflush($fh);
        return ['cpu' => $new['cpu'], 'closed' => $new['closed']];
    } finally {
        flock($fh, LOCK_UN);
        fclose($fh);
    }
}

/** Skal en ny besøgende afvises lige nu? */
function load_guard_should_reject(): bool
{
    if (!load_guard_setting('LOAD_GUARD_ENABLED', true)) {
        return false;
    }
    try {
        $state = load_guard_state();
    } catch (Throwable) {
        return false;
    }
    return $state !== null && $state['closed'];
}

/**
 * Sender afvisningssiden (HTTP 503) og stopper. Siden prøver selv igen efter
 * et tilfældigt antal sekunder, så de afviste ikke kommer tilbage samtidig.
 */
function load_guard_reject_page(): never
{
    require_once __DIR__ . '/simple_page.php';

    $min = (int) load_guard_setting('LOAD_GUARD_RETRY_MIN_SECONDS', 10);
    $max = (int) load_guard_setting('LOAD_GUARD_RETRY_MAX_SECONDS', 30);
    $wait = random_int(max(1, $min), max($min, $max));

    http_response_code(503);
    header('Retry-After: ' . $wait);
    header('Cache-Control: no-store');

    simple_page_start('Mange ser med lige nu');
    ?>
        <h1>Mange ser med lige nu</h1>
        <p>Der er så mange besøgende på MitSpor lige nu, at vi holder nye besøgende tilbage et øjeblik, så siden kan følge med.</p>
        <p>Siden prøver selv igen om <strong id="load-guard-sek"><?= $wait ?></strong> sekunder.</p>
        <p><a class="btn" id="load-guard-igen" href="<?= htmlspecialchars((string) ($_SERVER['REQUEST_URI'] ?? '/'), ENT_QUOTES, 'UTF-8') ?>">Prøv igen nu</a></p>
        <script>
        (function () {
            var sek = <?= $wait ?>;
            var el = document.getElementById('load-guard-sek');
            var t = setInterval(function () {
                sek -= 1;
                if (sek > 0) { el.textContent = sek; return; }
                clearInterval(t);
                // location.reload() virker ikke i appens WebView; replace() gør.
                window.location.replace(window.location.href);
            }, 1000);
        })();
        </script>
    <?php
    simple_page_end();
    exit;
}
