/**
 * Delt adfærd for upload- og metadata-dialogerne: advarslen om
 * tidsstempler i en Rute. Dem, ruten deles med, kan downloade GPX-filen,
 * og tidsstemplerne ligger stadig i den, selv om rutens side ikke viser dem.
 *
 * Bruges i kontrolpanelet (dashboard.js) og i GPX-editoren (editor/app.js)
 * med hver deres element-id'er, som sendes ind via `ids`.
 *
 * ids:
 *   routeTypeRute     - id på radioknappen for route_type="rute" (valgfri)
 *   timeInRuteNotice  - id på advarslen om tidsstempler i en Rute (valgfri)
 */
window.RouteMetaDialog = (function () {
    "use strict";

    function init(ids) {
        var routeTypeRute = ids.routeTypeRute ? document.getElementById(ids.routeTypeRute) : null;
        var timeInRuteNotice = ids.timeInRuteNotice ? document.getElementById(ids.timeInRuteNotice) : null;

        // Sættes udefra via setHasTimeData(): om selve GPX-filen indeholder
        // tidsstempler.
        var hasTimeData = false;

        function refresh() {
            if (!timeInRuteNotice) return;
            var isRute = !routeTypeRute || routeTypeRute.checked;
            timeInRuteNotice.hidden = !(isRute && hasTimeData);
        }

        if (routeTypeRute) {
            document.querySelectorAll('input[name="' + routeTypeRute.name + '"]').forEach(function (r) {
                r.addEventListener("change", refresh);
            });
        }

        return {
            setHasTimeData: function (value) {
                hasTimeData = !!value;
                refresh();
            },
            // Kaldes, hvis rutetypen ændres programmatisk.
            refresh: refresh
        };
    }

    return { init: init };
})();
