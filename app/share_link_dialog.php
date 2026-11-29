<?php
declare(strict_types=1);

require_once __DIR__ . '/csrf.php';

/**
 * Del-link-dialogen: opretter, viser, kopierer og sletter det delbare link
 * til en rute, et spor eller en gruppe (public/share-link.php). Bruges af
 * kontrolpanelet, rutens side og gruppens side. Adfærden ligger i
 * public/assets/del-link.js.
 */
function share_link_dialog(): string
{
    $csrf = htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8');

    return <<<HTML
<dialog id="share-link-dialog" class="modal-dialog" data-csrf="{$csrf}">
    <button type="button" id="share-link-close" class="modal-close" aria-label="Luk">&times;</button>
    <h2>Del link</h2>

    <div id="share-link-errors" class="modal-errors" hidden></div>

    <p><strong id="share-link-route-title"></strong><span id="share-link-forklaring"></span></p>

    <div id="share-link-active">
        <label>
            Link
            <input type="text" id="share-link-url" readonly>
        </label>
        <div class="inline-edit-actions" style="margin-top: 8px;">
            <button type="button" id="share-link-copy-btn" class="btn">Kopiér</button>
            <button type="button" id="share-link-revoke-btn" class="btn btn-danger">Slet link</button>
        </div>
    </div>
</dialog>
HTML;
}
