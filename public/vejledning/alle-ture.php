<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/vejledning.php';

vejledning_start('alle-ture', 'Del spor og ruter', 'Send ét link til de ture, du vælger: alle sammen eller fx kun turene på vandet. Trin for trin.');
echo vj_overskrift('alle-ture');
?>
    <p class="vj-situation">
        Farmor vil gerne følge med i dine ture på vandet. Hun har ingen konto,
        og du gider ikke sende et nyt link, hver gang du har været ude.
    </p>

    <p>
        Med <strong>Del spor og ruter</strong> laver du ét link til et kort med de ture, du vælger:
        alle dine ture, eller fx kun dine kajak- og SUP-ture, kun dine træninger eller kun turene fra sommerferien.
        Nye ture, der passer, kommer automatisk med. Farmor skal bare gemme linket og åbne det,
        når hun vil se, hvad du har lavet.
    </p>

    <div class="vj-bruge">
        <p>Det skal du bruge</p>
        <ul>
            <li>Mobilen eller en computer, og du er logget ind.</li>
        </ul>
    </div>

    <div class="vj-trinliste">

    <?= vj_trin('Vælg Del spor og ruter i appens menu', '
        <p>Åbn appen, tryk på menuen (☰) øverst til højre på startsiden, og vælg <strong>Del spor og ruter</strong>.</p>
        <p>På en computer finder du det samme i menuen (☰) i dit kontrolpanel på mitspor.dk.</p>
    ', vj_billede('app-menu.webp', 'Appens menu på startsiden med Del spor og ruter fremhævet')) ?>

    <?= vj_trin('Vælg turene', '
        <p>Øverst ser du et kort med dine ture. Under kortet vælger du, hvilke ture linket skal vise:</p>
        <ul>
            <li><strong>Kategorier</strong> og <strong>Aktiviteter</strong>: Sæt flueben ved dem, du vil dele. Står der flueben ved
            <strong>Alle</strong>, kommer alle med.</li>
            <li><strong>Fra</strong> og <strong>Til</strong>: Vælg en periode. Lader du Til være tom, kommer dine kommende ture også med.</li>
            <li><strong>Type</strong>: Spor (dine optagede ture), ruter (dem, du har tegnet) eller begge dele.</li>
        </ul>
        <p>Kortet og listen viser med det samme de ture, der passer. Her er <strong>Kajak</strong> og <strong>SUP</strong> valgt.</p>
    ', vj_billede('web-delspor-filtre.webp', 'Siden Del spor og ruter med Kajak og SUP valgt under Aktiviteter')) ?>

    <?= vj_trin('Lav linket', '
        <p>Tryk på <strong class="knap">Del denne visning</strong>. Skriv gerne en overskrift, som farmor ser øverst på siden.</p>
        <p>Sæt flueben i <strong>Vis også statistik</strong>, hvis farmor også skal se kilometer, tid og en graf over turene.
        Tryk så på <strong class="knap">Lav link</strong>.</p>
    ', vj_billede('web-delspor-dialog.webp', 'Dialogen Del denne visning med overskrift, Vis også statistik og knappen Lav link')) ?>

    <?= vj_trin('Kopiér linket, og send det', '
        <p>Tryk på <strong class="knap">Kopiér</strong>, og sæt linket ind i en besked til farmor. Du kommer tilbage til
        appen med <strong>← MitSpor</strong> og derefter <strong>‹ Appen</strong>.</p>
    ', vj_billede('web-delspor-link.webp', 'Det færdige link med knappen Kopiér')) ?>

    <?= vj_trin('Det ser farmor', '
        <p>Når farmor åbner linket, ser hun din overskrift, et kort og en liste med turene. Hun kan zoome ind og
        trykke på en tur for at åbne den.</p>
    ', vj_billede('web-delspor-gaest.webp', 'Siden med turene på vandet, som farmor ser den', 'Siden, som farmor ser den.')) ?>

    <?= vj_trin('Åbn en tur', '
        <p>Farmor kan åbne turene fra kortet eller listen, præcis som du selv kan, og hente dem som GPX-fil.</p>
    ', vj_billede('web-delalle-rute.webp', 'En privat kajaktur, åbnet fra linket uden at være logget ind')) ?>

    </div>

    <?= vj_godt('Flere links og sletning', '
        <ul>
            <li>Du kan lave flere links, fx ét med turene på vandet til farmor og ét med dine træninger til træneren.</li>
            <li>Nederst på siden, under <strong>Mine delte links</strong>, ser du alle dine links. Her kan du åbne og kopiere dem igen.</li>
            <li><strong>Slet</strong> fjerner et link. Det holder op med at virke med det samme, også for dem, der har det åbent.</li>
        </ul>
    ') ?>

    <?= vj_godt('Send det kun til nogen, du stoler på', '
        <p>Alle, der har linket, kan se turene i det, også dem du optager fremover, og dermed også hvor du plejer
        at starte dine ture. Send det derfor kun til familie og gode venner.</p>
    ') ?>

    <?= vj_godt('Linket virker gennem siden', '
        <p>Det er linket til siden, der giver adgang. Kopierer farmor adressen på en enkelt tur og sender
        den videre, virker den ikke for andre. Vil du dele én bestemt tur, så brug hellere
        <a href="/vejledning/del-turen.php">Del link på turen</a>.</p>
    ') ?>

    <?= vj_godt('Se dine egne ture og tal', '
        <p>Vælg <strong>Statistik</strong> på forsiden af mitspor.dk, når du er logget ind. Det er den samme side, men med
        kilometer, tid og grafer over dine ture.</p>
    ') ?>
<?php
vejledning_slut('alle-ture');
