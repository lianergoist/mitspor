/* ------------------------------------------------------------------
   "Rediger metadata" i kontrolpanelet: titel, beskrivelse, gruppe,
   kategorier og rute/spor for én rute, som editorens dialog af samme navn. Henter
   ruten fra route-metadata.php og gemmer via update-route-metadata.php.
   Aktiviteten sendes uændret med (den vælges under "Vælg markør").
------------------------------------------------------------------- */
(function () {
    "use strict";

    var dialog = document.getElementById("meta-dialog");
    if (!dialog) return;

    var form = document.getElementById("meta-form");
    var errorsBox = document.getElementById("meta-dialog-errors");
    var groupSelect = document.getElementById("dmeta-group");
    var submitBtn = form.querySelector('button[type="submit"]');
    var categoryList = document.getElementById("dmeta-categories");
    var categoryInput = document.getElementById("dmeta-category-new");
    var CATEGORY_MAX = 40;

    // Tilføjer en tjekboks til kategorien, hvis den ikke findes (uden
    // forskel på store og små bogstaver). Giver tjekboksen tilbage.
    function addCategory(name, checked) {
        name = name.replace(/\s+/g, " ").trim().slice(0, CATEGORY_MAX);
        if (!name) return null;
        var boxes = categoryList.querySelectorAll('input[type="checkbox"]');
        for (var i = 0; i < boxes.length; i++) {
            if (boxes[i].value.toLowerCase() === name.toLowerCase()) {
                if (checked) boxes[i].checked = true;
                return boxes[i];
            }
        }
        var label = document.createElement("label");
        label.className = "checkbox-field category-chip";
        var box = document.createElement("input");
        box.type = "checkbox";
        box.name = "categories[]";
        box.value = name;
        box.checked = !!checked;
        label.appendChild(box);
        label.appendChild(document.createTextNode(" " + name));
        categoryList.appendChild(label);
        return box;
    }

    function addTypedCategory() {
        if (addCategory(categoryInput.value, true)) categoryInput.value = "";
        categoryInput.focus();
    }

    document.getElementById("dmeta-category-add").addEventListener("click", addTypedCategory);
    // Enter i feltet tilføjer kategorien i stedet for at gemme formularen.
    categoryInput.addEventListener("keydown", function (ev) {
        if (ev.key === "Enter") {
            ev.preventDefault();
            addTypedCategory();
        }
    });

    // Advarslen om tidsstempler i en Rute (assets/route-meta-dialog.js).
    var timeNotice = RouteMetaDialog.init({
        routeTypeRute: "dmeta-type-rute",
        timeInRuteNotice: "dmeta-time-in-rute-notice"
    });

    function showErrors(errors) {
        errorsBox.innerHTML = "";
        (errors || ["Der skete en fejl. Prøv igen."]).forEach(function (msg) {
            var p = document.createElement("p");
            p.textContent = msg;
            errorsBox.appendChild(p);
        });
        errorsBox.hidden = false;
    }

    document.querySelectorAll("[data-edit-meta]").forEach(function (btn) {
        btn.addEventListener("click", function () {
            var id = btn.getAttribute("data-edit-meta");
            fetch("route-metadata.php?id=" + encodeURIComponent(id), { credentials: "same-origin" })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (!data.success) {
                        alert((data.errors && data.errors.join(" ")) || "Kunne ikke hente ruten.");
                        return;
                    }
                    form.reset();
                    errorsBox.hidden = true;
                    submitBtn.disabled = false;
                    document.getElementById("dmeta-route-id").value = data.public_id;
                    document.getElementById("dmeta-activity").value = String(data.activity_type_id);
                    document.getElementById("dmeta-title").value = data.title;
                    document.getElementById("dmeta-description").value = data.description || "";
                    if (groupSelect) groupSelect.value = data.group_id || "";
                    document.getElementById(data.route_type === "spor" ? "dmeta-type-spor" : "dmeta-type-rute").checked = true;
                    timeNotice.setHasTimeData(!!data.has_time_data);
                    categoryList.innerHTML = "";
                    (data.all_categories || []).forEach(function (name) { addCategory(name, false); });
                    (data.categories || []).forEach(function (name) { addCategory(name, true); });
                    dialog.showModal();
                })
                .catch(function () { alert("Kunne ikke hente ruten."); });
        });
    });

    form.addEventListener("submit", function (ev) {
        ev.preventDefault();
        // En skrevet, men ikke tilføjet kategori kommer med.
        if (categoryInput.value.trim()) addTypedCategory();
        errorsBox.hidden = true;
        submitBtn.disabled = true;
        fetch("update-route-metadata.php", { method: "POST", body: new FormData(form), credentials: "same-origin" })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data.success) {
                    window.MitSporGenindlaes();
                    return;
                }
                submitBtn.disabled = false;
                showErrors(data.errors);
            })
            .catch(function () {
                submitBtn.disabled = false;
                showErrors(null);
            });
    });

    document.getElementById("meta-dialog-close").addEventListener("click", function () { dialog.close(); });
    dialog.addEventListener("click", function (ev) {
        if (ev.target === dialog) dialog.close();
    });
})();
