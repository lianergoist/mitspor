<?php
declare(strict_types=1);

/**
 * Statistik over brugerens egne ture: filtrér på kategorier, aktivitet,
 * type og periode, og vælg hvilke tal og hvilken graf der vises.
 * Data hentes fra statistik-data.php; alt andet sker i assets/statistik.js.
 * Filtrene står i adressen, så en visning kan gemmes som bogmærke.
 */

session_start();

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/topbar_menu.php';

$userId = require_login();
$user = current_user($userId);
if ($user === null) {
    $_SESSION = [];
    session_destroy();
    header('Location: /login.php');
    exit;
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
    <title>Statistik – MitSpor</title>
    <script src="/assets/tema.js?v=3"></script>
    <link rel="stylesheet" href="/assets/style.css?v=43">
    <link rel="stylesheet" href="/assets/statistik.css?v=3">
</head>
<body>

<div class="topbar" id="statistik-topbar">
    <a href="/" class="brand" title="Til forsiden" aria-label="Til forsiden">
        <span class="back-arrow" aria-hidden="true">&larr;</span><span class="brand-name">MitSpor</span>
    </a>
    <div class="topbar-actions">
        <?= topbar_menu([
            ['form' => '/logout.php', 'label' => 'Log ud'],
            ['href' => '/dashboard.php', 'label' => 'Kontrolpanel'],
            ['href' => '/dashboard.php?profil=1', 'label' => 'Profil og konto'],
        ]) ?>
    </div>
</div>

<?= about_dialog() ?>

<main class="container stat-side">
    <h1>Statistik</h1>

    <section class="card stat-filtre" aria-label="Filtre">
        <div class="stat-filter">
            <span class="stat-filter-navn" id="stat-kat-navn">Kategorier</span>
            <div class="stat-chips" id="stat-kategorier" role="group" aria-labelledby="stat-kat-navn"></div>
        </div>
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
                        <th data-sort="categories"><button type="button">Kategorier</button></th>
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

<script src="/assets/topbar-menu.js?v=1"></script>
<script src="/assets/statistik.js?v=3"></script>
</body>
</html>
