<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/vejledning.php';

vejledning_start('del-turen', 'Del turen med vennerne', 'Send et link til din tur på MitSpor, så dem, du vælger, kan se den. Trin for trin.');
echo vj_overskrift('del-turen');
?>
    <p class="vj-situation">
        Løbeturen gik godt, og du vil gerne vise den til dine veninder i jeres gruppe på Messenger.
        De skal kunne se turen uden at oprette en konto.
    </p>

    <p>Alle ture på MitSpor er private. Vil du vise en tur til andre, sender du dem et link. Turen er
    stadig privat, men dem, der får linket, kan se den og hente den som GPX-fil.</p>

    <h2>Send et link til turen</h2>

    <div class="vj-trinliste">

    <?= vj_trin('Åbn turen', '
        <p>Åbn turens side. Du kan gøre det på to måder:</p>
        <ul>
            <li>I optageren: åbn menuen (☰), vælg <strong>Gemte ture</strong>, og tryk på <strong class="knap">Vis</strong>
            ved turen.</li>
            <li>På mitspor.dk: åbn dit <strong>kontrolpanel</strong>, tryk på turen i listen og derefter på
            <strong>Vis rute på kort</strong>.</li>
        </ul>
    ') ?>

    <?= vj_trin('Vælg Del link i menuen', '
        <p>Tryk på menuen (☰) øverst til højre på turens side, og vælg <strong>Del link</strong>.</p>
    ', vj_billede('web-rute-menu.webp', 'Turens menu er åben, og Del link er fremhævet')) ?>

    <?= vj_trin('Kopiér linket', '
        <p>MitSpor laver et link til turen. Tryk på <strong class="knap">Kopiér</strong>.</p>
    ', vj_billede('web-del-link.webp', 'Dialogen Del link med linket og knappen Kopiér')) ?>

    <?= vj_trin('Sæt linket ind i en besked', '
        <p>Åbn Messenger, SMS eller den app, du plejer at skrive i. Hold fingeren på tekstfeltet, vælg
        <strong>Indsæt</strong>, og send beskeden.</p>
        <p>Når dine veninder trykker på linket, ser de turen på kortet, præcis som du gør. De behøver ikke
        en konto eller appen.</p>
    ') ?>

    </div>

    <?= vj_godt('Linket virker kun til denne ene tur', '
        <p>Alle, der har linket, kan se turen, også hvis de sender det videre. Del det derfor kun med
        nogen, du stoler på.</p>
        <p>Fortryder du, så åbn <strong>Del link</strong> igen, og tryk på <strong class="knap">Slet link</strong>.
        Så virker linket ikke længere, og turen er helt privat igen.</p>
    ') ?>

    <?= vj_godt('Flere ture på én gang', '
        <p>Skal vennerne se en hel ferie med flere etaper, så del gruppen i stedet. Se
        <a href="/vejledning/ferie.php">Grupper og etaper</a>. Vil du dele alle dine ture eller fx alle dine træninger, så se
        <a href="/vejledning/alle-ture.php">Del spor og ruter</a>.</p>
    ') ?>

    <?= vj_godt('Tænk over, hvor turen starter', '
        <p>Starter du løbeturen ved din hoveddør, kan dem, der får linket, se, hvor du bor. Start eventuelt
        optagelsen lidt væk fra hjemmet.</p>
    ') ?>
<?php
vejledning_slut('del-turen');
