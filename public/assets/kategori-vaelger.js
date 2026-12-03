/* ------------------------------------------------------------------
   Kategorivælgeren (fx Træning, Konkurrence, Fritid) i Rediger metadata
   (kontrolpanelet og editoren) og i Upload GPX-dialogen.

   Markup:
     <div class="category-list">  tjekbokse med name="categories[]"
     <input type="text">          ny kategori
     <button type="button">       Tilføj

   MitSporKategorier.init({ list, input, addBtn }) giver:
     fill(alle, valgte)  tegner tjekboksene forfra
     flush()             tilføjer en skrevet, men ikke tilføjet kategori
     names()             de valgte navne
     reset()             fjerner alle flueben og tømmer feltet
------------------------------------------------------------------- */
(function () {
    "use strict";

    var CATEGORY_MAX = 40;

    function init(opts) {
        var list = opts.list;
        var input = opts.input;

        // Tilføjer en tjekboks til kategorien, hvis den ikke findes (uden
        // forskel på store og små bogstaver). Giver tjekboksen tilbage.
        function add(name, checked) {
            name = String(name).replace(/\s+/g, " ").trim().slice(0, CATEGORY_MAX);
            if (!name) return null;
            var boxes = list.querySelectorAll('input[type="checkbox"]');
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
            list.appendChild(label);
            return box;
        }

        function addTyped() {
            if (add(input.value, true)) input.value = "";
            input.focus();
        }

        opts.addBtn.addEventListener("click", addTyped);
        // Enter i feltet tilføjer kategorien i stedet for at gemme formularen.
        input.addEventListener("keydown", function (ev) {
            if (ev.key === "Enter") {
                ev.preventDefault();
                addTyped();
            }
        });

        return {
            fill: function (all, checked) {
                list.innerHTML = "";
                (all || []).forEach(function (name) { add(name, false); });
                (checked || []).forEach(function (name) { add(name, true); });
            },
            flush: function () {
                if (input.value.trim()) add(input.value, true);
                input.value = "";
            },
            names: function () {
                return Array.prototype.filter.call(
                    list.querySelectorAll('input[type="checkbox"]'),
                    function (b) { return b.checked; }
                ).map(function (b) { return b.value; });
            },
            reset: function () {
                list.querySelectorAll('input[type="checkbox"]').forEach(function (b) { b.checked = false; });
                input.value = "";
            }
        };
    }

    window.MitSporKategorier = { init: init };
})();
