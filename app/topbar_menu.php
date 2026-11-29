<?php
declare(strict_types=1);

require_once __DIR__ . '/csrf.php';

/*
 * Menuen (☰) til højre i topbaren på forsiden, kortet, rutens side og i
 * kontrolpanelet, og den fælles "Om MitSpor"-dialog. Editoren har sin egen
 * menu (editor/index.php), men bruger samme dialog.
 *
 * Menuen åbnes og lukkes af assets/topbar-menu.js, der også åbner "Om MitSpor".
 * Et menupunkt med et id (fx btn-open-route-help) er en knap, som siden selv
 * lytter på; med href er det et link, og med form en knap, der POST'er til
 * adressen med CSRF-token (fx Log ud). Menuen lukkes ved klik på et punkt.
 */

/**
 * @param array<int, array{id?: string, href?: string, form?: string, hjaelp?: bool, label: string}> $items
 *        Sidens egne punkter øverst. Et punkt med 'hjaelp' => true (sidens Hjælp) flyttes
 *        ned under stregen, hvor "Vejledning" og "Om MitSpor" altid står til sidst.
 *        Temaet vælges under Profil og konto i kontrolpanelet (assets/tema.js).
 * @param string $labelClass Klassen, der skjuler knapteksten på mobil
 *        (tb-label, eller btn-label på rutens side).
 */
function topbar_menu(array $items, string $labelClass = 'tb-label'): string
{
    $h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

    $top = array_values(array_filter($items, static fn(array $i): bool => empty($i['hjaelp'])));
    $bund = array_values(array_filter($items, static fn(array $i): bool => !empty($i['hjaelp'])));
    $bund[] = ['href' => '/vejledning/', 'label' => 'Vejledning'];
    $bund[] = ['id' => 'btn-open-about', 'label' => 'Om MitSpor'];
    $items = $top;
    if ($top) {
        $items[] = ['streg' => true];
    }
    array_push($items, ...$bund);

    $html = '<div class="topbar-menu" data-topbar-menu>'
        . '<button type="button" class="btn" title="Menu" aria-label="Menu" aria-haspopup="true" aria-expanded="false" aria-controls="topbar-menu-list">'
        . '<svg class="tb-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/></svg>'
        . '<span class="' . $h($labelClass) . '">Menu</span></button>'
        . '<div class="topbar-menu-list" id="topbar-menu-list" role="menu" hidden>';
    foreach ($items as $item) {
        if (!empty($item['streg'])) {
            $html .= '<div class="topbar-menu-sep" role="separator"></div>';
        } elseif (isset($item['form'])) {
            $html .= '<form method="post" action="' . $h($item['form']) . '">'
                . '<input type="hidden" name="csrf_token" value="' . $h(csrf_token()) . '">'
                . '<button type="submit" role="menuitem">' . $h($item['label']) . '</button></form>';
        } elseif (isset($item['href'])) {
            $html .= '<a role="menuitem" href="' . $h($item['href']) . '">' . $h($item['label']) . '</a>';
        } else {
            $html .= '<button type="button" role="menuitem" id="' . $h($item['id'] ?? '') . '">' . $h($item['label']) . '</button>';
        }
    }

    return $html . '</div></div>';
}

/** "Om MitSpor"-dialogen. Åbnes af menupunktet med id btn-open-about. */
function about_dialog(): string
{
    return <<<'HTML'
<dialog id="about-dialog">
    <div class="dialog-header">
        <h2>Om MitSpor</h2>
        <button type="button" id="about-dialog-close" class="close-btn" aria-label="Luk">&times;</button>
    </div>
    <div class="dialog-content">
        <p>Formålet med MitSpor er at dele spor og ruter. Man kan uploade sine spor (eller tegne en rute) og få den vist på et kort man kan linke til og dele med andre. Man kan også redigere spor og ruter: i den indbyggede GPX-editor kan man flytte punkter, indsætte kommentarer og billeder, udtynde punkter og hente højdedata, og i kontrolpanelet kan man fx vælge, hvad rutens side viser.</p>
        <p>Alle spor og ruter er private. Kun du kan se dem, medmindre du laver et del-link til en rute, en gruppe eller alle dine ruter og sender det til andre.</p>
        <p>MitSpor er gratis at bruge. Alt det kræver er en emailadresse, og så er du i gang. Du kan downloade dine data og slette din profil som det passer dig. Ingen tracking, ingen sporings- eller reklamecookies, ingen deling af dine data med andre. Ægte gratis.</p>
        <p>Har du spørgsmål eller kommentarer, er du velkommen til at skrive til <a href="mailto:info@mitspor.dk">info@mitspor.dk</a>.</p>
        <p>Læs <a href="/privatlivspolitik.php">privatlivspolitikken</a>.</p>
    </div>
</dialog>
HTML;
}
