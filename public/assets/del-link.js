// Del-link-dialogen (app/share_link_dialog.php) i kontrolpanelet, på
// rutens side, på gruppens side og på statistiksiden (kategorier). Knapper med data-share-link="<id>",
// data-route-title og evt. data-share-type="gruppe" åbner den; rutens side
// kalder MitSporDelLink.aabn() fra menuen.
(function () {
    "use strict";
    var dialog = document.getElementById('share-link-dialog');
    if (!dialog) return;

    var csrfToken = dialog.getAttribute('data-csrf');
    var closeBtn = document.getElementById('share-link-close');
    var errorsEl = document.getElementById('share-link-errors');
    var titleEl = document.getElementById('share-link-route-title');
    var urlInput = document.getElementById('share-link-url');

    var forklaringEl = document.getElementById('share-link-forklaring');

    var currentRoutePublicId = null;
    var currentType = 'rute';

    function buildUrl(publicId, token) {
        if (currentType === 'kategori') {
            return window.location.origin + '/statistik.php?del=' + encodeURIComponent(token);
        }
        var side = currentType === 'gruppe' ? '/group-view.php' : '/route-view.php';
        return window.location.origin + side + '?id=' + encodeURIComponent(publicId) + '&share=' + encodeURIComponent(token);
    }

    // type: 'rute' (også spor), 'gruppe' eller 'kategori' (publicId er
    // så kategoriens id).
    var FORKLARING = {
        rute: ' er privat. Med linket kan andre se denne ene tur uden login.',
        gruppe: ' er privat. Med linket kan andre se gruppen og alle dens etaper uden login.',
        kategori: ' er privat. Med linket kan andre se statistikken og alle ture i kategorien uden login, også ture, du giver kategorien senere.'
    };
    function aabn(publicId, title, type) {
        errorsEl.hidden = true;
        currentRoutePublicId = publicId;
        currentType = FORKLARING[type] ? type : 'rute';
        titleEl.textContent = title;
        forklaringEl.textContent = FORKLARING[currentType];
        urlInput.value = '';

        // 'create' er idempotent — opretter kun et nyt link, hvis der
        // ikke allerede findes ét, og returnerer ellers det eksisterende.
        callShareApi('create');
        dialog.showModal();
    }

    document.querySelectorAll('[data-share-link]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            aabn(btn.getAttribute('data-share-link'), btn.getAttribute('data-route-title'), btn.getAttribute('data-share-type'));
        });
    });

    closeBtn.addEventListener('click', function () { dialog.close(); });
    dialog.addEventListener('click', function (ev) {
        if (ev.target === dialog) dialog.close();
    });

    function callShareApi(action) {
        errorsEl.hidden = true;
        return fetch('/share-link.php', {
            method: 'POST',
            body: new URLSearchParams(currentType === 'gruppe'
                ? { csrf_token: csrfToken, group_id: currentRoutePublicId, action: action }
                : currentType === 'kategori'
                ? { csrf_token: csrfToken, category_id: currentRoutePublicId, action: action }
                : { csrf_token: csrfToken, route_id: currentRoutePublicId, action: action })
        })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (!data.success) {
                    errorsEl.textContent = (data.errors && data.errors.join(' ')) || 'Der skete en fejl. Prøv igen.';
                    errorsEl.hidden = false;
                    return;
                }

                if (data.share_token) {
                    urlInput.value = buildUrl(currentRoutePublicId, data.share_token);
                } else {
                    // Slettet — dialogen giver ikke mere mening at have åben.
                    dialog.close();
                }

                // Opdater knappens data-attribut, så listen ikke skal
                // genindlæses for at afspejle den nye tilstand.
                var btn = document.querySelector('[data-share-link="' + currentRoutePublicId + '"]'
                    + (currentType === 'gruppe' ? '[data-share-type="gruppe"]' : ':not([data-share-type="gruppe"])'));
                if (btn) btn.setAttribute('data-has-token', data.share_token ? '1' : '0');
                // Fx statistiksiden, der viser om kategorien er delt.
                document.dispatchEvent(new CustomEvent('mitspor:del-link', {
                    detail: { type: currentType, id: currentRoutePublicId, shared: !!data.share_token }
                }));
            })
            .catch(function () {
                errorsEl.textContent = 'Der skete en fejl. Prøv igen.';
                errorsEl.hidden = false;
            });
    }

    document.getElementById('share-link-revoke-btn').addEventListener('click', function () {
        if (confirm('Slet del-linket? Det stopper med at virke med det samme.')) {
            callShareApi('revoke');
        }
    });
    document.getElementById('share-link-copy-btn').addEventListener('click', function () {
        urlInput.select();
        navigator.clipboard.writeText(urlInput.value).catch(function () {
            document.execCommand('copy');
        });
    });

    window.MitSporDelLink = { aabn: aabn };
})();
