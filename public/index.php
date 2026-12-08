<?php
declare(strict_types=1);

session_start();

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/csrf.php';
require_once __DIR__ . '/../app/auth_dialogs.php';
require_once __DIR__ . '/../app/app_login.php';
require_once __DIR__ . '/../app/app_tilbage.php';
require_once __DIR__ . '/../app/topbar_menu.php';

$loggedIn = !empty($_SESSION['user_id']);
$displayName = null;

if ($loggedIn) {
    require_once __DIR__ . '/../app/auth.php';
    $user = current_user((int) $_SESSION['user_id']);
    if ($user === null) {
        $_SESSION = [];
        session_destroy();
        $loggedIn = false;
    } else {
        $displayName = $user['display_name'];
    }
}

$ownRouteCount = 0;
if ($loggedIn) {
    $stmt = get_db()->prepare("SELECT COUNT(*) FROM routes WHERE user_id = :uid AND status = 'active'");
    $stmt->execute(['uid' => (int) $_SESSION['user_id']]);
    $ownRouteCount = (int) $stmt->fetchColumn();
}

// Introvideoen vises på forsiden, når den ligger i public/grafik/intro.mp4.
// Midlertidigt slået fra, mens det besluttes, hvor og hvordan videoen skal bruges.
// Sæt $introVideoEnabled til true for at vise den igen.
$introVideoEnabled = false;
$introVideoFile = __DIR__ . '/grafik/intro.mp4';
$showVideo = $introVideoEnabled && !$loggedIn && is_file($introVideoFile);

$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="da">
<head>
    <meta charset="UTF-8">
    <link rel="icon" type="image/svg+xml" href="/grafik/favicon.svg">
    <link rel="icon" type="image/png" sizes="32x32" href="/grafik/favicon-32.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MitSpor</title>

    <meta name="description" content="MitSpor er et gratis dansk website til at dele og redigere ruter og spor. Upload dine spor, tegn ruter direkte på kortet, og del dem med andre. Ingen tracking, ingen sporings- eller reklamecookies, ingen reklamer.">
    <link rel="canonical" href="<?= APP_BASE_URL ?>/">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="MitSpor">
    <meta property="og:title" content="MitSpor — Del og redigér ruter og spor">
    <meta property="og:description" content="Gratis dansk website til at dele og redigere ruter og spor. Upload dine spor, tegn ruter direkte på kortet, og del dem med andre.">
    <meta property="og:url" content="<?= APP_BASE_URL ?>/">
    <meta property="og:image" content="<?= APP_BASE_URL ?>/grafik/mitspor_full.jpg?v=5">
    <?php // Med størrelsen viser Facebook billedet allerede første gang, et nyt billede deles. ?>
    <meta property="og:image:type" content="image/jpeg">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="MitSpor – del dine spor og ruter. Hent appen i App Store og Google Play.">
    <meta name="twitter:card" content="summary_large_image">

    <script src="/assets/tema.js?v=3"></script>
    <link rel="stylesheet" href="/assets/style.css?v=44">
    <link rel="stylesheet" href="/assets/forside.css?v=21">
</head>
<body class="forside">

<header class="topbar" id="forside-topbar">
    <?php if (show_app_back_link()): ?>
    <a href="/app-luk.php" class="app-tilbage"><span aria-hidden="true">‹</span>Appen</a>
    <?php else: ?>
    <a href="/" class="brand brand-navn"><img class="brand-logo" src="/grafik/favicon.svg" alt="" width="28" height="28"><span class="brand-text">MitSpor</span></a>
    <?php endif; ?>

    <div class="topbar-actions">
        <?php if (!$loggedIn): ?>
            <button type="button" id="btn-open-register" class="btn" title="Opret konto" aria-label="Opret konto"><svg class="tb-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="9" cy="7" r="4"/><path d="M2 21v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2"/><path d="M19 8v6"/><path d="M16 11h6"/></svg><span class="tb-label">Opret konto</span></button>
            <button type="button" id="btn-open-login" class="btn" title="Log ind" aria-label="Log ind"><svg class="tb-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="9" cy="7" r="4"/><path d="M2 21v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2"/><path d="M22 11h-6"/><path d="M19 8l-3 3 3 3"/></svg><span class="tb-label">Log ind</span></button>
        <?php endif; ?>
        <?= topbar_menu($loggedIn ? [
            ['form' => '/logout.php', 'label' => 'Log ud'],
            ['href' => '/dashboard.php?profil=1', 'label' => 'Profil og konto'],
        ] : []) ?>
    </div>
</header>

<?= about_dialog() ?>

<?php if ($loggedIn): ?>
<main class="forside-main">
    <section class="hjem-hilsen">
        <h1>Hej, <?= $h((string) $displayName) ?></h1>
        <p><?= $ownRouteCount === 0
            ? 'Du har ingen ruter endnu. Tegn din første rute, eller upload et GPX-spor i kontrolpanelet.'
            : 'Du har ' . $ownRouteCount . ' ' . ($ownRouteCount === 1 ? 'rute eller spor' : 'ruter og spor') . '. Hvad vil du nu?' ?></p>
    </section>

    <nav class="hjem-valg" aria-label="Vælg">
        <a href="/kort.php?mine=1" class="hjem-kort">
            <svg class="hjem-ikon tb-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 4 3 6v14l6-2 6 2 6-2V4l-6 2z"/><path d="M9 4v14"/><path d="M15 6v14"/></svg>
            <span class="hjem-titel">Mine ruter på kort</span>
            <span class="hjem-tekst">Alle dine egne ruter og spor på ét kort.</span>
        </a>
        <a href="/dashboard.php" class="hjem-kort">
            <svg class="hjem-ikon tb-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="6" cy="19" r="3"/><path d="M9 19h8.5a3.5 3.5 0 0 0 0-7h-11a3.5 3.5 0 0 1 0-7H15"/><circle cx="18" cy="5" r="3"/></svg>
            <span class="hjem-titel">Kontrolpanel</span>
            <span class="hjem-tekst">Upload GPX, del, redigér og saml ruter i grupper.</span>
        </a>
        <a href="/editor/?new=1" class="hjem-kort">
            <svg class="hjem-ikon tb-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
            <span class="hjem-titel">Tegn ny rute</span>
            <span class="hjem-tekst">Klik ruten ind på kortet i editoren, og gem den.</span>
        </a>
        <a href="/statistik.php" class="hjem-kort">
            <svg class="hjem-ikon tb-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 3v18h18"/><path d="M8 17v-5"/><path d="M13 17V8"/><path d="M18 17v-8"/></svg>
            <span class="hjem-titel">Statistik</span>
            <span class="hjem-tekst">Kilometer, tid og hastighed på dine ture, fordelt på kategorier.</span>
        </a>
    </nav>
</main>

<?php else: ?>
<?php /* Introsiden: et mørkt bånd i MitSpors farver med en rute tegnet hen over (som i logoet og delingsbilledet). */ ?>
<div class="forside-baand">
    <svg class="forside-rute" viewBox="0 0 1200 520" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">
        <path class="forside-rute-linje" pathLength="1" d="M70 470 C260 500 380 430 470 380 C590 312 640 420 770 360 C900 300 860 170 980 150 C1060 136 1100 110 1130 70"/>
        <circle class="forside-rute-start" cx="70" cy="470" r="13"/>
        <g class="forside-rute-maal" transform="translate(1130 70)"><path d="M0 0 C-9 -15 -25 -28 -25 -44 A25 25 0 1 1 25 -44 C25 -28 9 -15 0 0Z"/><circle cx="0" cy="-44" r="9"/></g>
    </svg>
    <div class="forside-baand-indhold">
        <?php if (isset($_GET['deleted'])): ?>
        <p class="forside-besked" role="status">Din konto er blevet slettet.</p>
        <?php endif; ?>

        <section class="forside-hero">
            <?php if (!is_app_webview()): // i appen giver det ingen mening at henvise til appen ?>
            <div class="forside-apps">
                <span class="forside-apps-tekst">Hent appen</span>
                <a href="https://apps.apple.com/dk/app/mitspor/id6821337231"><img src="/grafik/app-store-da.svg" width="120" height="40" alt="Hent i App Store"></a>
                <a href="https://play.google.com/store/apps/details?id=dk.mitspor.app"><img src="/grafik/google-play-da.png" width="135" height="40" alt="Hent i Google Play"></a>
            </div>
            <?php endif; ?>
            <h1>Del dine ruter og spor, til vands og til lands</h1>
            <p class="forside-lead">Upload dine GPX-spor, tegn nye ruter på kortet, og del dem med andre. MitSpor er gratis og uden reklamer. Og du bestemmer 100%.</p>
            <div class="forside-knapper">
                <button type="button" class="btn btn-primary" data-aabn="register">Opret gratis konto</button>
                <button type="button" class="btn" data-aabn="login">Log ind</button>
            </div>
        </section>

        <?php if (!$showVideo && is_file(__DIR__ . '/grafik/sup-rute1-web.jpg')): ?>
        <figure class="forside-billede">
            <img src="/grafik/sup-rute1-web.jpg?v=<?= (int) filemtime(__DIR__ . '/grafik/sup-rute1-web.jpg') ?>" width="1920" height="1060" alt="En SUP-tur på Peene vist på kortet i MitSpor med afstand, tid og hastighed" decoding="async">
        </figure>
        <?php endif; ?>
    </div>
</div>

<main class="forside-main forside-main--intro">
    <?php if ($showVideo): ?>
    <section class="forside-video" aria-labelledby="forside-video-titel">
        <h2 id="forside-video-titel">Se, hvordan det virker <span class="forside-varighed">(1 min)</span></h2>
        <div class="forside-video-ramme">
            <video src="/grafik/intro.mp4?v=<?= (int) filemtime($introVideoFile) ?>" controls preload="none" playsinline<?php if (is_file(__DIR__ . '/grafik/intro-plakat.jpg')): ?> poster="/grafik/intro-plakat.jpg?v=<?= (int) filemtime(__DIR__ . '/grafik/intro-plakat.jpg') ?>"<?php endif; ?>>
                <?php if (is_file(__DIR__ . '/grafik/intro.vtt')): ?>
                <?php /* Teksten er brændt ind i videoen; sporet kan slås til i afspilleren, fx til skærmlæsere. */ ?>
                <track kind="subtitles" src="/grafik/intro.vtt?v=<?= (int) filemtime(__DIR__ . '/grafik/intro.vtt') ?>" srclang="da" label="Dansk">
                <?php endif; ?>
            </video>
        </div>
    </section>
    <?php endif; ?>

    <section class="forside-sektion" aria-labelledby="forside-kan-titel">
        <h2 id="forside-kan-titel">Det kan du med MitSpor</h2>
        <ul class="forside-funktioner">
            <li>
                <svg class="tb-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 15V3"/><path d="m7 8 5-5 5 5"/><path d="M5 15v4a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-4"/></svg>
                <div><h3>Upload dine spor</h3><p>Læg GPX-filer fra uret, telefonen eller GPS'en op, og se dem på kortet med afstand og højdeprofil.</p></div>
            </li>
            <li>
                <svg class="tb-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>
                <div><h3>Tegn og redigér ruter</h3><p>Planlæg en ny tur i editoren, flyt punkter, og tilføj kommentarer og billeder undervejs.</p></div>
            </li>
            <li>
                <svg class="tb-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4"/><path d="m15.4 6.5-6.8 4"/></svg>
                <div><h3>Del med andre</h3><p>Dine ture er private. Send et link til dem, der skal se en tur, en gruppe eller alle dine ture.</p></div>
            </li>
            <li>
                <svg class="tb-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="4" width="7" height="7" rx="1"/><rect x="14" y="4" width="7" height="7" rx="1"/><rect x="3" y="15" width="7" height="5" rx="1"/><rect x="14" y="15" width="7" height="5" rx="1"/></svg>
                <div><h3>Saml etaper i grupper</h3><p>En flerdagestur bliver til én tur med alle etaperne, og man kan bladre fra etape til etape.</p></div>
            </li>
            <?php if (is_app_webview()): // uden for appen har appen sin egen sektion nedenfor ?>
            <li>
                <svg class="tb-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/></svg>
                <div><h3>Optag og send live med appen</h3><p>Optag turen med MitSpor-appen på telefonen. Send den live, så familien kan følge med på kortet.</p></div>
            </li>
            <?php endif; ?>
        </ul>
    </section>

    <?php if (!is_app_webview()): ?>
    <section class="forside-sektion forside-app" aria-labelledby="forside-app-titel">
        <div class="forside-app-tekst">
            <h2 id="forside-app-titel">Optag turen med appen</h2>
            <p>Med MitSpor-appen optager du turen med telefonens GPS, også når skærmen er slukket, og også uden net. Turen gemmes undervejs og lægges op, når du er på nettet igen.</p>
            <p>Du kan sende turen live, så familien kan følge med på kortet, og dele den med et link, når du er hjemme.</p>
            <div class="forside-apps">
                <a href="https://apps.apple.com/dk/app/mitspor/id6821337231"><img src="/grafik/app-store-da.svg" width="120" height="40" alt="Hent i App Store"></a>
                <a href="https://play.google.com/store/apps/details?id=dk.mitspor.app"><img src="/grafik/google-play-da.png" width="135" height="40" alt="Hent i Google Play"></a>
            </div>
            <p class="forside-app-note">Gratis til iPhone, iPad og Android. Android-appen findes også som <a href="https://github.com/lianergoist/mitspor/releases/latest">APK-fil på GitHub</a>.</p>
        </div>
        <div class="forside-app-billeder">
            <img src="/grafik/app-2-optag.jpg" width="480" height="960" alt="Appen under en optagelse med tid, afstand og puls og knapperne Indsæt waypoint, Pause og Stop og gem" decoding="async">
            <img src="/grafik/app-4-del.jpg" width="480" height="960" alt="En tur i appen med dialogen Del link, hvor linket kan kopieres eller slettes" decoding="async">
        </div>
    </section>
    <?php endif; ?>

    <section class="forside-sektion forside-gratis" aria-labelledby="forside-gratis-titel">
        <h2 id="forside-gratis-titel">Gratis, og dine data er dine</h2>
        <ul class="forside-tjek">
            <li>Ingen reklamer, ingen sporings- eller reklamecookies.</li>
            <li>Dine data deles ikke med andre.</li>
            <li>Alle dine ruter er private. Kun dem, du sender et link til, kan se dem.</li>
            <li>Du kan hente alle dine data og slette din konto, når du vil.</li>
        </ul>
    </section>

    <section class="forside-sektion" aria-labelledby="forside-start-titel">
        <h2 id="forside-start-titel">Kom i gang</h2>
        <ol class="forside-trin">
            <li><strong>Opret en konto.</strong> Det kræver kun en e-mailadresse.</li>
            <li><strong>Upload et spor, eller tegn en rute.</strong></li>
            <li><strong>Del linket</strong> med dem, der skal se turen.</li>
        </ol>
        <div class="forside-knapper">
            <button type="button" class="btn btn-primary" data-aabn="register">Opret gratis konto</button>
            <button type="button" class="btn" data-aabn="login">Jeg har en konto</button>
        </div>
    </section>
</main>
<?php endif; ?>

<footer class="forside-fod">
    <a href="/vejledning/">Vejledning</a>
    <a href="/privatlivspolitik.php">Privatlivspolitik</a>
    <a href="mailto:info@mitspor.dk">info@mitspor.dk</a>
    <?php if (!$loggedIn && !is_app_webview()): ?>
    <p class="forside-varemaerker">Apple og App Store er varemærker tilhørende Apple Inc. Google Play og Google Play-logoet er varemærker tilhørende Google LLC.</p>
    <?php endif; ?>
</footer>

<?php if (!$loggedIn) { render_auth_dialogs(); } ?>

<script>
(function () {
    "use strict";
    // Knapperne i teksten åbner de samme dialoger som topbarens knapper.
    document.querySelectorAll('[data-aabn]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var target = document.getElementById('btn-open-' + btn.getAttribute('data-aabn'));
            if (target) target.click();
        });
    });
})();
</script>
<script src="/assets/topbar-menu.js?v=1"></script>
<?php if (!$loggedIn): ?>
<script src="/assets/genindlaes.js?v=1"></script>
<script src="/assets/auth-dialogs.js?v=4"></script>
<script>MitSporAuth.init({ handleUrl: true });</script>
<?php endif; ?>

</body>
</html>
