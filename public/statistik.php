<?php
declare(strict_types=1);

/**
 * Statistik over brugerens egne ture: filtrér på kategorier, aktivitet,
 * type og periode, og vælg hvilke tal og hvilken graf der vises.
 * Data hentes fra statistik-data.php; alt andet sker i assets/statistik.js.
 * Filtrene står i adressen, så en visning kan gemmes som bogmærke.
 *
 * Med ?del=<nøgle> vises en delt kategori (app/category_share.php) uden
 * login: kun turene i kategorien, og kategorien kan ikke skiftes.
 */

session_start();

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/topbar_menu.php';
require_once __DIR__ . '/../app/category_share.php';
require_once __DIR__ . '/../app/share_link_dialog.php';
require_once __DIR__ . '/../app/simple_page.php';

$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$shareToken = (string) ($_GET['del'] ?? '');
$shared = null;
$loggedIn = false;

if ($shareToken !== '') {
    $shared = category_share_find(get_db(), $shareToken);
    if ($shared === null) {
        http_response_code(404);
        simple_message_page('Linket virker ikke', 'Linket er slettet eller skiftet ud. Bed den, der delte det, om et nyt.');
        exit;
    }
    category_share_remember($shared['id'], $shareToken);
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
$pageTitle = $shared !== null ? $shared['name'] . ' – Statistik' : 'Statistik';
?>
<!DOCTYPE html>
<html lang="da">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="/grafik/favicon.svg">
    <link rel="icon" type="image/png" sizes="32x32" href="/grafik/favicon-32.png">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $h($pageTitle) ?> – MitSpor</title>
    <script src="/assets/tema.js?v=3"></script>
    <link rel="stylesheet" href="/assets/style.css?v=43">
    <link rel="stylesheet" href="/assets/statistik.css?v=4">
</head>
<body>

<div class="topbar" id="statistik-topbar">
    <a href="/" class="brand" title="Til forsiden" aria-label="Til forsiden">
        <span class="back-arrow" aria-hidden="true">&larr;</span><span class="brand-name">MitSpor</span>
    </a>
    <div class="topbar-actions">
        <?= topbar_menu($loggedIn ? [
            ['form' => '/logout.php', 'label' => 'Log ud'],
            ['href' => '/statistik.php', 'label' => 'Min statistik'],
            ['href' => '/dashboard.php', 'label' => 'Kontrolpanel'],
        ] : []) ?>
    </div>
</div>

<?= about_dialog() ?>

<main class="container stat-side"<?= $shared !== null ? ' data-del="' . $h($shareToken) . '"' : '' ?>>
    <?php if ($shared !== null): ?>
    <h1><?= $h($shared['name']) ?></h1>
    <p class="stat-delt-af">Statistik delt af <?= $h($shared['display_name']) ?></p>
    <?php else: ?>
    <h1>Statistik</h1>
    <?php endif; ?>

    <section class="card stat-filtre" aria-label="Filtre">
        <?php if ($shared === null): ?>
        <div class="stat-filter">
            <div class="stat-kat-top">
                <span class="stat-filter-navn" id="stat-kat-navn">Kategorier</span>
                <?php // Vises af assets/statistik.js, når netop én kategori er valgt. ?>
                <button type="button" class="btn stat-del-btn" id="stat-del-kategori" hidden>Del kategori</button>
            </div>
            <div class="stat-chips" id="stat-kategorier" role="group" aria-labelledby="stat-kat-navn"></div>
        </div>
        <?php endif; ?>
        <div class="stat-filter-raekke">
            <label class="stat-filter">
                <span class="stat-filter-navn">Aktivitet</span>
                <select id="stat-aktivitet"><option value="">Alle aktiviteter</option></select>
            </label>
            <label class="stat-filter">
                <span class="stat-filter-navn">Type</span>
                <select id="stat-type">
                    <option value="spor">Spor (optagede ture)</option>
                    <option value="rute">Ruter (planlagte)</option>
                    <option value="alle">Spor og ruter</option>
                </select>
            </label>
            <label class="stat-filter">
                <span class="stat-filter-navn">Periode</span>
                <select id="stat-periode">
                    <option value="12m">Seneste 12 måneder</option>
                    <option value="aar">I år</option>
                    <option value="sidste-aar">Sidste år</option>
                    <option value="alt">Hele perioden</option>
                    <option value="egen">Vælg datoer</option>
                </select>
            </label>
            <label class="stat-filter" id="stat-fra-felt" hidden>
                <span class="stat-filter-navn">Fra</span>
                <input type="date" id="stat-fra">
            </label>
            <label class="stat-filter" id="stat-til-felt" hidden>
                <span class="stat-filter-navn">Til</span>
                <input type="date" id="stat-til">
            </label>
            <label class="stat-filter">
                <span class="stat-filter-navn">Hastighed</span>
                <select id="stat-fart">
                    <option value="bevaegelse">I bevægelse</option>
                    <option value="samlet">Samlet tid (med pauser)</option>
                </select>
            </label>
        </div>
    </section>

    <p class="stat-besked" id="stat-besked" role="status">Henter dine ture …</p>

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
                        <option value="moving">Tid</option>
                        <option value="elevation">Højdemeter</option>
                        <option value="speed">Gennemsnitshastighed</option>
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
    </section>
</main>

<?php if ($shared === null): ?>
<?= share_link_dialog() ?>
<script src="/assets/del-link.js?v=3"></script>
<?php endif; ?>
<script src="/assets/topbar-menu.js?v=1"></script>
<script src="/assets/statistik.js?v=4"></script>
</body>
</html>
