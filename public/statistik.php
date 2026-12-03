<?php
declare(strict_types=1);

/**
 * Statistik og deling af brugerens ture ("Statistik" på forsiden og
 * "Del spor og ruter" i menuen): et kort, filtre (kategorier, aktiviteter,
 * type og periode), nøgletal, en graf og en tabel over turene. Data hentes
 * fra statistik-data.php; alt andet sker i assets/statistik.js. Filtrene
 * står i adressen, så en visning kan gemmes som bogmærke.
 *
 * ?visning=del (fra menuen "Del spor og ruter") starter med statistikken
 * skjult. Den viste filtrering kan deles som et link (del-spor.php).
 *
 * Med ?del=<nøgle> vises et delt link (app/route_share.php) uden login:
 * kun turene, der passer til linkets filter, og filtrene kan ikke ændres.
 */

session_start();

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/csrf.php';
require_once __DIR__ . '/../app/topbar_menu.php';
require_once __DIR__ . '/../app/route_share.php';
require_once __DIR__ . '/../app/og_share_image.php';
require_once __DIR__ . '/../app/simple_page.php';

$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$shareToken = (string) ($_GET['del'] ?? '');
$shared = null;
$loggedIn = false;

if ($shareToken !== '') {
    $pdo = get_db();
    $shared = route_share_find($pdo, $shareToken);
    if ($shared === null) {
        http_response_code(404);
        simple_message_page('Linket virker ikke', 'Linket er slettet af den, der delte det. Bed om et nyt.');
        exit;
    }
    route_share_remember($shared['id'], $shareToken);
    $sharedSummary = route_share_summary($shared, route_share_activity_names($pdo));
    // Delingsbillede (og:image) med linkets ture; ?v= skifter, når turene ændres.
    $ogTitle = $shared['title'] ?? ('Ture delt af ' . $shared['display_name']);
    $ogDescription = 'Delt af ' . $shared['display_name'] . ' · ' . $sharedSummary;
    $ogImageUrl = APP_BASE_URL . '/og-image.php?del=' . urlencode($shareToken)
        . '&v=' . og_share_version($shared, og_share_routes($pdo, $shared));
    $loggedIn = !empty($_SESSION['user_id']) && current_user((int) $_SESSION['user_id']) !== null;
} else {
    $userId = require_login();
    if (current_user($userId) === null) {
        $_SESSION = [];
        session_destroy();
        header('Location: /login.php');
        exit;
    }
    $loggedIn = true;
}
$delVisning = $shared === null && ($_GET['visning'] ?? '') === 'del';
$pageTitle = $shared !== null ? ($shared['title'] ?? 'Delte spor og ruter') : ($delVisning ? 'Del spor og ruter' : 'Statistik');
$visStatistik = $shared !== null ? $shared['show_stats'] : !$delVisning;

$mainAttr = ' data-vis-statistik="' . ($visStatistik ? '1' : '0') . '"';
if ($shared !== null) {
    $mainAttr .= ' data-del="' . $h($shareToken) . '"';
} else {
    $mainAttr .= ' data-csrf="' . $h(csrf_token()) . '"' . ($delVisning ? ' data-visning="del"' : '');
}
?>
<!DOCTYPE html>
<html lang="da">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="/grafik/favicon.svg">
    <link rel="icon" type="image/png" sizes="32x32" href="/grafik/favicon-32.png">
    <meta name="robots" content="noindex, nofollow">
<?php if ($shared !== null): ?>
    <meta name="referrer" content="same-origin">
<?php endif; ?>
    <title><?= $h($pageTitle) ?> – MitSpor</title>
<?php if ($shared !== null): ?>
    <meta name="description" content="<?= $h($ogDescription) ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="MitSpor">
    <meta property="og:title" content="<?= $h($ogTitle) ?>">
    <meta property="og:description" content="<?= $h($ogDescription) ?>">
    <meta property="og:url" content="<?= $h(APP_BASE_URL . '/statistik.php?del=' . urlencode($shareToken)) ?>">
    <meta property="og:image" content="<?= $h($ogImageUrl) ?>">
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="<?= $h('Kort over turene i ' . $ogTitle) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="<?= $h($ogImageUrl) ?>">
<?php endif; ?>
    <script src="/assets/tema.js?v=3"></script>
    <link rel="stylesheet" href="/vendor/leaflet/leaflet.css">
    <link rel="stylesheet" href="/assets/style.css?v=43">
    <link rel="stylesheet" href="/assets/statistik.css?v=8">
</head>
<body>

<div class="topbar" id="statistik-topbar">
    <a href="/" class="brand" title="Til forsiden" aria-label="Til forsiden">
        <span class="back-arrow" aria-hidden="true">&larr;</span><span class="brand-name">MitSpor</span>
    </a>
    <div class="topbar-actions">
        <?= topbar_menu($loggedIn ? [
            ['form' => '/logout.php', 'label' => 'Log ud'],
            ['href' => '/dashboard.php', 'label' => 'Kontrolpanel'],
        ] : []) ?>
    </div>
</div>

<?= about_dialog() ?>

<main class="container stat-side"<?= $mainAttr ?>>
    <?php if ($shared !== null): ?>
    <h1><?= $h($shared['title'] ?? 'Spor og ruter') ?></h1>
    <p class="stat-delt-af">Delt af <?= $h($shared['display_name']) ?> · <?= $h($sharedSummary) ?></p>
    <?php else: ?>
    <h1 id="stat-overskrift"><?= $delVisning ? 'Del spor og ruter' : 'Statistik' ?></h1>
    <?php if ($delVisning): ?>
    <p class="stat-intro">Vælg de ture, du vil dele, og tryk <strong>Del denne visning</strong>. Den, der får linket, kan se turene på kortet og åbne dem uden at logge ind.</p>
    <?php endif; ?>
    <?php endif; ?>

    <section class="card stat-kort-kort" id="stat-kort-kort" aria-label="Kort over turene" hidden>
        <div class="stat-kort" id="stat-kort"></div>
    </section>

    <?php if ($shared === null): ?>
    <section class="card stat-filtre" aria-label="Filtre">
        <fieldset class="stat-filter">
            <legend class="stat-filter-navn">Kategorier</legend>
            <div class="stat-chips" id="stat-kategorier"></div>
        </fieldset>
        <fieldset class="stat-filter">
            <legend class="stat-filter-navn">Aktiviteter</legend>
            <div class="stat-chips" id="stat-aktiviteter"></div>
        </fieldset>
        <div class="stat-filter-raekke">
            <label class="stat-filter">
                <span class="stat-filter-navn">Fra</span>
                <input type="date" id="stat-fra">
            </label>
            <label class="stat-filter">
                <span class="stat-filter-navn">Til</span>
                <input type="date" id="stat-til">
            </label>
            <label class="stat-filter">
                <span class="stat-filter-navn">Type</span>
                <select id="stat-type">
                    <option value="spor">Spor (optagede ture)</option>
                    <option value="rute">Ruter (planlagte)</option>
                    <option value="alle">Spor og ruter</option>
                </select>
            </label>
        </div>
        <div class="stat-handlinger">
            <label class="stat-vis-statistik">
                <input type="checkbox" id="stat-vis-statistik"<?= $visStatistik ? ' checked' : '' ?>>
                Vis statistik
            </label>
            <button type="button" class="btn btn-primary" id="stat-del-knap">Del denne visning</button>
        </div>
    </section>
    <?php endif; ?>

    <p class="stat-besked" id="stat-besked" role="status">Henter turene …</p>

    <section class="stat-tal" id="stat-tal" aria-label="Nøgletal" hidden></section>

    <section class="card stat-graf-kort" id="stat-graf-kort" hidden>
        <div class="stat-graf-top">
            <h2 id="stat-graf-titel">Graf</h2>
            <div class="stat-graf-valg">
                <label>
                    <span class="visually-hidden">Data</span>
                    <select id="stat-data">
                        <option value="distance">Afstand</option>
                        <option value="count">Antal ture</option>
                        <option value="moving">Tid i bevægelse</option>
                        <option value="elevation">Højdemeter</option>
                        <option value="speed">Gns. hastighed</option>
                        <option value="movingspeed">Gns. i bevægelse</option>
                        <option value="pace">Tempo (min/km)</option>
                    </select>
                </label>
                <label>
                    <span class="visually-hidden">Vis pr.</span>
                    <select id="stat-pr">
                        <option value="uge">pr. uge</option>
                        <option value="maaned">pr. måned</option>
                        <option value="aar">pr. år</option>
                        <option value="tur">pr. tur</option>
                    </select>
                </label>
            </div>
        </div>
        <div class="stat-graf" id="stat-graf"></div>
        <div class="stat-tooltip" id="stat-tooltip" hidden></div>
        <details class="stat-graf-tabel">
            <summary>Tal bag grafen</summary>
            <div id="stat-graf-tabel"></div>
        </details>
    </section>

    <section class="card stat-ture" id="stat-ture" hidden>
        <h2 id="stat-ture-titel">Ture</h2>
        <div class="stat-tabel-rul">
            <table class="stat-tabel" id="stat-tabel">
                <thead>
                    <tr>
                        <th data-sort="ts" aria-sort="descending"><button type="button">Dato</button></th>
                        <th data-sort="title"><button type="button">Titel</button></th>
                        <?php if ($shared === null): ?>
                        <th data-sort="categories"><button type="button">Kategorier</button></th>
                        <?php endif; ?>
                        <th data-sort="distance" class="tal"><button type="button">Afstand</button></th>
                        <th data-sort="time" class="tal"><button type="button">Tid</button></th>
                        <th data-sort="speed" class="tal"><button type="button">Hastighed</button></th>
                        <th data-sort="elevation" class="tal"><button type="button">Højdemeter</button></th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
        <p class="stat-note">Tid og hastighed er i bevægelse (pauser tæller ikke med).</p>
    </section>

    <?php if ($shared === null): ?>
    <section class="card stat-links" id="stat-links" hidden>
        <h2>Mine delte links</h2>
        <p class="stat-note">Et link viser de ture, der passer til filteret, også dem, du tilføjer senere. Slettes linket, virker det ikke mere.</p>
        <ul class="stat-link-liste" id="stat-link-liste"></ul>
    </section>
    <?php endif; ?>
</main>

<?php if ($shared === null): ?>
<dialog id="stat-del-dialog" class="modal-dialog">
    <button type="button" class="modal-close" id="stat-del-luk" aria-label="Luk">&times;</button>
    <h2>Del denne visning</h2>
    <div class="modal-errors" id="stat-del-fejl" hidden></div>
    <div id="stat-del-form">
        <p class="stat-del-filter" id="stat-del-filter"></p>
        <p class="stat-note" id="stat-del-antal"></p>
        <label class="stat-del-felt">
            <span>Overskrift (valgfri)</span>
            <input type="text" id="stat-del-titel" maxlength="<?= (int) ROUTE_SHARE_TITLE_MAX ?>" placeholder="Fx Træning til klubben">
        </label>
        <label class="stat-vis-statistik">
            <input type="checkbox" id="stat-del-statistik">
            Vis også statistik
        </label>
        <p class="stat-note">Den, der får linket, kan se turene på et kort, åbne dem og hente GPX-filerne uden at logge ind.</p>
        <div class="modal-actions">
            <button type="button" class="btn btn-primary" id="stat-del-lav">Lav link</button>
        </div>
    </div>
    <div id="stat-del-resultat" hidden>
        <p>Linket er klar:</p>
        <div class="stat-link-url">
            <input type="text" id="stat-del-url" readonly aria-label="Link">
            <button type="button" class="btn" id="stat-del-kopier">Kopiér</button>
        </div>
    </div>
</dialog>
<?php endif; ?>

<script src="/vendor/leaflet/leaflet.js"></script>
<script>window.MITSPOR_TILE_MAX_ZOOM = <?= (int) TILE_MAX_ZOOM ?>;</script>
<script src="/assets/topbar-menu.js?v=1"></script>
<script src="/assets/statistik.js?v=7"></script>
</body>
</html>
