/* ------------------------------------------------------------------
   Statistiksiden og "Del spor og ruter" (statistik.php). Henter alle
   brugerens ture fra statistik-data.php én gang og filtrerer, regner og
   tegner her: et kort, nøgletal, en graf (SVG) og en sorterbar tabel.
   Filtrene gemmes i adressen (history.replaceState). Den viste
   filtrering kan deles som et link (del-spor.php).
   Et delt link (statistik.php?del=<nøgle>) vises på samme måde, men
   serveren har allerede filtreret turene, og der er ingen filtre.
------------------------------------------------------------------- */
(function () {
    "use strict";

    var $ = function (id) { return document.getElementById(id); };
    var DAG = 86400000;
    var MAANEDER = ["jan", "feb", "mar", "apr", "maj", "jun", "jul", "aug", "sep", "okt", "nov", "dec"];

    var MAIN = document.querySelector("main.stat-side");
    var DEL = MAIN.getAttribute("data-del") || "";            // delt link
    var DEL_VISNING = MAIN.getAttribute("data-visning") === "del"; // "Del spor og ruter"
    var CSRF = MAIN.getAttribute("data-csrf") || "";

    var data = null;           // svaret fra statistik-data.php
    var activityNames = {};
    var state = {
        kat: [],               // valgte kategorier (tom = alle)
        akt: [],               // valgte aktiviteter som tekst-id'er (tom = alle)
        type: DEL_VISNING ? "alle" : "spor",
        fra: "",               // ÅÅÅÅ-MM-DD eller tom
        til: "",               // tom = også fremtidige ture
        stat: MAIN.getAttribute("data-vis-statistik") === "1",
        data: "distance",
        pr: "maaned",
        sort: "ts",
        sortDesc: true
    };

    // ---------- Formatering ----------
    var nf1 = new Intl.NumberFormat("da-DK", { minimumFractionDigits: 1, maximumFractionDigits: 1 });
    var nf0 = new Intl.NumberFormat("da-DK", { maximumFractionDigits: 0 });

    function km(m) { return nf1.format(m / 1000) + " km"; }
    function varighed(s) {
        s = Math.round(s);
        var h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60);
        return h > 0 ? h + " t " + m + " m" : m + " m";
    }
    function fart(ms) { return nf1.format(ms * 3.6) + " km/t"; }
    function tempo(ms) {
        if (!ms) return "–";
        var spk = 1000 / ms, min = Math.floor(spk / 60), sek = Math.round(spk % 60);
        if (sek === 60) { min++; sek = 0; }
        return min + ":" + (sek < 10 ? "0" : "") + sek + " min/km";
    }
    function dato(ts) {
        var d = new Date(ts);
        return d.getDate() + ". " + MAANEDER[d.getMonth()] + " " + d.getFullYear();
    }
    function isoDag(d) {
        return d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
    }

    // ---------- Tid og hastighed for én tur ----------
    // "samlet" er hele turen med pauser; ellers kun tiden i bevægelse.
    function turTid(t, samlet) {
        if (t.moving === null) return null;
        return samlet ? t.duration : t.moving;
    }
    function turTidAfstand(t, samlet) {
        // Afstanden, hastigheden regnes på: i bevægelse kun de stykker, der tæller.
        return samlet ? t.distance : t.moving_dist;
    }
    function turFart(t, samlet) {
        var tid = turTid(t, samlet);
        return tid ? turTidAfstand(t, samlet) / tid : null;
    }

    // ---------- Adressen ----------
    var DATO_RE = /^\d{4}-\d{2}-\d{2}$/;
    function laesAdresse() {
        var q = new URLSearchParams(location.search);
        if (q.has("kat")) state.kat = q.get("kat").split("|").filter(Boolean);
        if (q.has("akt")) state.akt = q.get("akt").split(",").filter(function (a) { return /^\d+$/.test(a); });
        if (q.has("type")) state.type = q.get("type");
        if (q.has("vis")) state.stat = q.get("vis") === "1";
        ["data", "pr"].forEach(function (k) { if (q.has(k)) state[k] = q.get(k); });
        var fra = q.get("fra") || "", til = q.get("til") || "";
        if (DATO_RE.test(fra)) state.fra = fra;
        if (DATO_RE.test(til)) state.til = til;
        // Uden datoer i adressen: Statistik viser de seneste 12 måneder,
        // "Del spor og ruter" hele perioden. alt=1 betyder hele perioden.
        if (!state.fra && !state.til && !q.has("alt") && !DEL_VISNING && !DEL) saetPeriode("12m");
    }
    function skrivAdresse() {
        var q = new URLSearchParams();
        if (DEL) q.set("del", DEL);
        if (DEL_VISNING) q.set("visning", "del");
        if (!DEL) {
            if (state.kat.length) q.set("kat", state.kat.join("|"));
            if (state.akt.length) q.set("akt", state.akt.join(","));
            if (state.type !== (DEL_VISNING ? "alle" : "spor")) q.set("type", state.type);
            if (state.fra) q.set("fra", state.fra);
            if (state.til) q.set("til", state.til);
            if (!state.fra && !state.til && !DEL_VISNING) q.set("alt", "1");
            if (state.stat !== !DEL_VISNING) q.set("vis", state.stat ? "1" : "0");
        }
        if (state.data !== "distance") q.set("data", state.data);
        if (state.pr !== "maaned") q.set("pr", state.pr);
        var s = q.toString();
        history.replaceState(null, "", location.pathname + (s ? "?" + s : ""));
    }

    // ---------- Periode ----------
    // Hurtigvalgene udfylder fra og til.
    function hurtigDatoer(navn) {
        var nu = new Date();
        switch (navn) {
            case "12m": return [isoDag(new Date(nu.getFullYear(), nu.getMonth() - 11, 1)), ""];
            case "aar": return [isoDag(new Date(nu.getFullYear(), 0, 1)), ""];
            case "sidste-aar": return [isoDag(new Date(nu.getFullYear() - 1, 0, 1)), isoDag(new Date(nu.getFullYear() - 1, 11, 31))];
            default: return ["", ""];
        }
    }
    function saetPeriode(navn) {
        var d = hurtigDatoer(navn);
        state.fra = d[0];
        state.til = d[1];
    }
    // Giver [fra, til) i ms; -Infinity/Infinity, hvor der ingen dato er.
    function periodeGraenser() {
        return [
            state.fra ? new Date(state.fra + "T00:00:00").getTime() : -Infinity,
            state.til ? new Date(state.til + "T00:00:00").getTime() + DAG : Infinity
        ];
    }

    function filtreredeTure() {
        if (DEL) return data.trips; // serveren har filtreret efter linket
        var g = periodeGraenser();
        return data.trips.filter(function (t) {
            if (state.type !== "alle" && t.type !== state.type) return false;
            if (state.akt.length && state.akt.indexOf(String(t.activity)) === -1) return false;
            if (t.ts < g[0] || t.ts >= g[1]) return false;
            if (state.kat.length && !state.kat.some(function (k) { return t.categories.indexOf(k) !== -1; })) return false;
            return true;
        });
    }

    // ---------- Filtrene ----------
    // Tjekbokse med "Alle" først: Alle er valgt, når intet andet er valgt.
    // Vælges en eller flere andre, fjernes markeringen i Alle.
    function byggTjekbokse(box, valg, liste, tom) {
        box.innerHTML = "";
        var bokse = [];
        function opdaterBokse() {
            bokse.forEach(function (b) {
                b.input.checked = b.v === "" ? liste.length === 0 : liste.indexOf(b.v) !== -1;
            });
        }
        [{ v: "", navn: "Alle" }].concat(valg).forEach(function (o) {
            var label = document.createElement("label");
            label.className = "stat-chip stat-tjek";
            var input = document.createElement("input");
            input.type = "checkbox";
            input.value = o.v;
            label.appendChild(input);
            label.appendChild(document.createTextNode(o.navn));
            input.addEventListener("change", function () {
                if (o.v === "") {
                    liste.length = 0;
                } else {
                    var i = liste.indexOf(o.v);
                    if (input.checked && i === -1) liste.push(o.v);
                    if (!input.checked && i !== -1) liste.splice(i, 1);
                }
                opdaterBokse();
                opdater(true);
            });
            bokse.push({ v: o.v, input: input });
            box.appendChild(label);
        });
        if (!valg.length && tom) {
            var tip = document.createElement("span");
            tip.className = "stat-tip";
            tip.textContent = tom;
            box.appendChild(tip);
        }
        opdaterBokse();
    }

    // Behold kun de valg i listen, der stadig findes (fx fra en gammel adresse).
    function rens(liste, findes) {
        var ok = liste.filter(findes);
        liste.length = 0;
        Array.prototype.push.apply(liste, ok);
    }

    function byggKategorier() {
        var box = $("stat-kategorier");
        if (!box) return;
        rens(state.kat, function (k) { return data.categories.indexOf(k) !== -1; });
        byggTjekbokse(box, data.categories.map(function (c) { return { v: c, navn: c }; }), state.kat,
            "Giv dine ture kategorier under Rediger metadata i kontrolpanelet.");
    }

    function byggAktiviteter() {
        var brugt = {};
        data.trips.forEach(function (t) { brugt[t.activity] = true; });
        var valg = [];
        data.activities.forEach(function (a) {
            activityNames[a.id] = a.name;
            if (brugt[a.id]) valg.push({ v: String(a.id), navn: a.name }); // kun aktiviteter med ture
        });
        var box = $("stat-aktiviteter");
        if (!box) return;
        rens(state.akt, function (a) { return brugt[a]; });
        byggTjekbokse(box, valg, state.akt, null);
    }

    function opdaterHurtigvalg() {
        document.querySelectorAll("#stat-hurtig [data-periode]").forEach(function (b) {
            var d = hurtigDatoer(b.dataset.periode);
            b.setAttribute("aria-pressed", d[0] === state.fra && d[1] === state.til ? "true" : "false");
        });
    }

    function bindFiltre() {
        if (!DEL) {
            var type = $("stat-type");
            if (!type.querySelector('option[value="' + state.type + '"]')) state.type = DEL_VISNING ? "alle" : "spor";
            type.value = state.type;
            type.addEventListener("change", function () { state.type = type.value; opdater(true); });
            ["fra", "til"].forEach(function (k) {
                var inp = $("stat-" + k);
                inp.value = state[k];
                inp.addEventListener("change", function () {
                    state[k] = DATO_RE.test(inp.value) ? inp.value : "";
                    opdater(true);
                });
            });
            document.querySelectorAll("#stat-hurtig [data-periode]").forEach(function (b) {
                b.addEventListener("click", function () {
                    saetPeriode(b.dataset.periode);
                    $("stat-fra").value = state.fra;
                    $("stat-til").value = state.til;
                    opdater(true);
                });
            });
            var vis = $("stat-vis-statistik");
            vis.checked = state.stat;
            vis.addEventListener("change", function () { saetStatistik(vis.checked); });
        }
        [["stat-data", "data"], ["stat-pr", "pr"]].forEach(function (p) {
            var el = $(p[0]);
            if (!el.querySelector('option[value="' + state[p[1]] + '"]')) state[p[1]] = el.value; // ukendt værdi i adressen
            el.value = state[p[1]];
            el.addEventListener("change", function () {
                state[p[1]] = el.value;
                opdater(false);
            });
        });
        document.querySelectorAll("#stat-tabel th[data-sort] button").forEach(function (btn) {
            btn.addEventListener("click", function () {
                var key = btn.parentNode.dataset.sort;
                if (state.sort === key) state.sortDesc = !state.sortDesc;
                else { state.sort = key; state.sortDesc = key !== "title" && key !== "categories"; }
                tegnTabel(filtreredeTure());
            });
        });
    }

    // "Vis statistik" på siden og "Vis også statistik" i deledialogen er det samme valg.
    function saetStatistik(on) {
        state.stat = on;
        if ($("stat-vis-statistik")) $("stat-vis-statistik").checked = on;
        if ($("stat-del-statistik")) $("stat-del-statistik").checked = on;
        opdater(false);
    }

    // ---------- Nøgletal ----------
    function tegnNoegletal(ture) {
        var afstand = 0, hm = 0, tid = 0, tidAfstand = 0, laengste = null, medTid = 0;
        ture.forEach(function (t) {
            afstand += t.distance;
            hm += t.elevation;
            var tt = turTid(t, false);
            if (tt) { tid += tt; tidAfstand += turTidAfstand(t, false); medTid++; }
            if (!laengste || t.distance > laengste.distance) laengste = t;
        });
        var gns = tid ? tidAfstand / tid : null;
        var tal = [
            ["Ture", nf0.format(ture.length), null],
            ["Afstand", km(afstand), ture.length ? "gns. " + km(afstand / ture.length) + " pr. tur" : null],
            ["Tid i bevægelse", medTid ? varighed(tid) : "–", medTid < ture.length ? (ture.length - medTid) + " uden tidsstempler" : null],
            ["Højdemeter", nf0.format(hm) + " m", null],
            ["Gns. hastighed", gns ? fart(gns) : "–", gns ? tempo(gns) + " · i bevægelse" : null],
            ["Længste tur", laengste ? km(laengste.distance) : "–", laengste ? laengste.title : null]
        ];
        var box = $("stat-tal");
        box.innerHTML = "";
        tal.forEach(function (x) {
            var d = document.createElement("div");
            d.className = "stat-flise";
            var n = document.createElement("span"); n.className = "stat-flise-navn"; n.textContent = x[0];
            var v = document.createElement("span"); v.className = "stat-flise-tal"; v.textContent = x[1];
            d.appendChild(n); d.appendChild(v);
            if (x[2]) {
                var s = document.createElement("span"); s.className = "stat-flise-under"; s.textContent = x[2];
                d.appendChild(s);
            }
            box.appendChild(d);
        });
    }

    // ---------- Grafens data ----------
    var MAAL = {
        distance:  { navn: "Afstand", sum: true, enhed: "km", vaerdi: function (t) { return t.distance / 1000; } },
        count:     { navn: "Antal ture", sum: true, enhed: "", vaerdi: function () { return 1; } },
        moving:    { navn: "Tid i bevægelse", sum: true, enhed: "t", vaerdi: function (t) { var x = turTid(t, false); return x === null ? null : x / 3600; } },
        elevation: { navn: "Højdemeter", sum: true, enhed: "m", vaerdi: function (t) { return t.elevation; } },
        // Gennemsnit: "samlet" regnes på hele turen med pauser.
        speed:       { navn: "Gns. hastighed", sum: false, samlet: true, enhed: "km/t" },
        movingspeed: { navn: "Gns. i bevægelse", sum: false, samlet: false, enhed: "km/t" },
        pace:        { navn: "Tempo i bevægelse", sum: false, samlet: false, enhed: "min/km" }
    };

    function visVaerdi(maal, v) {
        if (v === null || v === undefined) return "–";
        switch (maal) {
            case "distance": return nf1.format(v) + " km";
            case "count": return nf0.format(v) + (v === 1 ? " tur" : " ture");
            case "moving": return varighed(v * 3600);
            case "elevation": return nf0.format(v) + " m";
            case "speed":
            case "movingspeed": return nf1.format(v) + " km/t";
            case "pace": return tempo(1000 / (v * 60));
        }
        return String(v);
    }
    // Hastighed (m/s) -> den værdi, grafen plotter.
    function fartTilVaerdi(ms) {
        if (!ms) return null;
        return state.data === "pace" ? 1000 / ms / 60 : ms * 3.6;
    }

    // Starten af perioden, en tur hører til.
    function periodeStart(ts, pr) {
        var d = new Date(ts);
        if (pr === "aar") return new Date(d.getFullYear(), 0, 1);
        if (pr === "maaned") return new Date(d.getFullYear(), d.getMonth(), 1);
        // Uge: mandag (dansk/ISO-uge).
        var dag = (d.getDay() + 6) % 7;
        return new Date(d.getFullYear(), d.getMonth(), d.getDate() - dag);
    }
    function naestePeriode(d, pr) {
        if (pr === "aar") return new Date(d.getFullYear() + 1, 0, 1);
        if (pr === "maaned") return new Date(d.getFullYear(), d.getMonth() + 1, 1);
        return new Date(d.getFullYear(), d.getMonth(), d.getDate() + 7);
    }
    function ugeNummer(d) {
        var t = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()));
        var dag = t.getUTCDay() || 7;
        t.setUTCDate(t.getUTCDate() + 4 - dag);
        var aarStart = new Date(Date.UTC(t.getUTCFullYear(), 0, 1));
        return Math.ceil(((t - aarStart) / DAG + 1) / 7);
    }
    function periodeNavn(d, pr, lang) {
        if (pr === "aar") return String(d.getFullYear());
        if (pr === "maaned") return lang ? MAANEDER[d.getMonth()] + " " + d.getFullYear() : MAANEDER[d.getMonth()];
        return lang ? "Uge " + ugeNummer(d) + ", " + d.getDate() + ". " + MAANEDER[d.getMonth()] + " " + d.getFullYear() : String(ugeNummer(d));
    }

    // Søjler/punkter: [{label, kort, vaerdi, antal, ts}]
    function grafPunkter(ture) {
        var maal = MAAL[state.data];
        if (state.pr === "tur") {
            return ture.map(function (t) {
                var v = maal.sum ? maal.vaerdi(t) : fartTilVaerdi(turFart(t, maal.samlet));
                return { label: dato(t.ts) + " · " + t.title, vaerdi: v, antal: 1, ts: t.ts };
            }).filter(function (p) { return p.vaerdi !== null; });
        }
        if (!ture.length) return [];
        var g = DEL ? [-Infinity, Infinity] : periodeGraenser();
        var fra = periodeStart(isFinite(g[0]) ? g[0] : ture[0].ts, state.pr);
        // Uden til-dato går grafen til i dag (eller den sidste tur, hvis den er senere).
        var slut = isFinite(g[1]) ? g[1] : Math.max(Date.now(), ture[ture.length - 1].ts + 1);
        var spande = [];
        var index = {};
        for (var d = fra; d.getTime() < slut && spande.length < 600; d = naestePeriode(d, state.pr)) {
            index[d.getTime()] = spande.length;
            spande.push({ start: d, sum: 0, tid: 0, tidAfstand: 0, antal: 0 });
        }
        ture.forEach(function (t) {
            var i = index[periodeStart(t.ts, state.pr).getTime()];
            if (i === undefined) return;
            var s = spande[i];
            s.antal++;
            if (maal.sum) {
                var v = maal.vaerdi(t);
                if (v !== null) s.sum += v;
            } else {
                var tt = turTid(t, maal.samlet);
                if (tt) { s.tid += tt; s.tidAfstand += turTidAfstand(t, maal.samlet); }
            }
        });
        return spande.map(function (s, i) {
            var v = maal.sum ? s.sum : (s.tid ? fartTilVaerdi(s.tidAfstand / s.tid) : null);
            var forste = i === 0 || (state.pr === "maaned" && s.start.getMonth() === 0) ||
                (state.pr === "uge" && s.start.getMonth() !== spande[i - 1].start.getMonth());
            return {
                label: periodeNavn(s.start, state.pr, true),
                kort: periodeNavn(s.start, state.pr, false),
                aarSkift: forste && state.pr !== "aar" ? (state.pr === "uge" ? MAANEDER[s.start.getMonth()] + (s.start.getMonth() === 0 || i === 0 ? " " + s.start.getFullYear() : "") : String(s.start.getFullYear())) : null,
                vaerdi: v,
                antal: s.antal,
                ts: s.start.getTime()
            };
        });
    }

    // Pæne tal på y-aksen.
    function aksetrin(max) {
        if (max <= 0) return { top: 1, trin: [0, 1] };
        var raa = max / 4, p = Math.pow(10, Math.floor(Math.log10(raa))), f = raa / p;
        var skridt = (f <= 1 ? 1 : f <= 2 ? 2 : f <= 2.5 ? 2.5 : f <= 5 ? 5 : 10) * p;
        var top = Math.ceil(max / skridt) * skridt, trin = [];
        for (var v = 0; v <= top + skridt / 2; v += skridt) trin.push(v);
        return { top: top, trin: trin };
    }
    var minutAksen = false;
    // Akse i minutter med trin, der passer til ur-tid (5, 10, 15, 30 min ...).
    function minutAkse(maxTimer) {
        var maxMin = maxTimer * 60, skridt = 1;
        [1, 2, 5, 10, 15, 20, 30].some(function (k) { skridt = k; return maxMin / k <= 5; });
        var top = Math.max(skridt, Math.ceil(maxMin / skridt) * skridt), trin = [];
        for (var v = 0; v <= top; v += skridt) trin.push(v / 60);
        return { top: top / 60, trin: trin };
    }
    function akseTal(v) {
        // Tid: minutter, når aksen er kort, ellers timer.
        if (state.data === "moving") return minutAksen ? nf0.format(v * 60) + " m" : (Math.round(v) === v ? nf0.format(v) : nf1.format(v)) + " t";
        if (state.data === "pace") return tempo(1000 / (v * 60)).replace(" min/km", "");
        return v >= 1000 ? nf0.format(v) : (Math.round(v) === v ? nf0.format(v) : nf1.format(v));
    }

    // ---------- Grafen (SVG) ----------
    var SVG = "http://www.w3.org/2000/svg";
    function el(navn, attr, forael) {
        var e = document.createElementNS(SVG, navn);
        for (var k in attr) e.setAttribute(k, attr[k]);
        if (forael) forael.appendChild(e);
        return e;
    }

    function tegnGraf(ture) {
        var maal = MAAL[state.data];
        var punkter = grafPunkter(ture);
        var box = $("stat-graf");
        box.innerHTML = "";
        var titel = maal.navn + (maal.sum && state.data !== "count" && state.pr !== "tur" ? " i alt" : "") + " " + $("stat-pr").selectedOptions[0].textContent;
        if (state.data === "speed") titel += " (med pauser)";
        $("stat-graf-titel").textContent = titel;

        var medVaerdi = punkter.filter(function (p) { return p.vaerdi !== null; });
        if (!medVaerdi.length) {
            var p = document.createElement("p");
            p.className = "stat-tom";
            p.textContent = maal.sum ? "Ingen ture at vise." : "Ingen af turene har tidsstempler, så hastigheden kan ikke beregnes.";
            box.appendChild(p);
            $("stat-graf-tabel").innerHTML = "";
            return;
        }

        var B = Math.max(box.clientWidth, 280), H = 260;
        var m = { t: 12, r: 12, b: 42, l: state.data === "pace" ? 46 : 44 };
        var w = B - m.l - m.r, h = H - m.t - m.b;
        var max = Math.max.apply(null, medVaerdi.map(function (p) { return p.vaerdi; }));
        // Tid regnes i minutter på aksen, når den er kort (pæne trin på 15/30 min).
        var akse = state.data === "moving" && max <= 2 ? minutAkse(max) : aksetrin(max);
        minutAksen = state.data === "moving" && max <= 2;
        var y = function (v) { return m.t + h - (v / akse.top) * h; };
        var svg = el("svg", { viewBox: "0 0 " + B + " " + H, width: B, height: H, role: "img", "aria-label": titel, "class": "stat-svg" }, box);

        // Gitter og y-akse
        akse.trin.forEach(function (v) {
            el("line", { x1: m.l, x2: B - m.r, y1: y(v), y2: y(v), "class": v === 0 ? "stat-akse" : "stat-gitter" }, svg);
            var t = el("text", { x: m.l - 6, y: y(v) + 4, "text-anchor": "end", "class": "stat-aksetekst" }, svg);
            t.textContent = akseTal(v);
        });

        var tip = $("stat-tooltip");
        function visTip(p, cx, cy) {
            tip.textContent = "";
            var a = document.createElement("strong"); a.textContent = p.label;
            var b = document.createElement("span"); b.textContent = visVaerdi(state.data, p.vaerdi);
            tip.appendChild(a); tip.appendChild(b);
            if (state.pr !== "tur" && state.data !== "count") {
                var c = document.createElement("span"); c.className = "stat-tooltip-lille";
                c.textContent = p.antal + (p.antal === 1 ? " tur" : " ture");
                tip.appendChild(c);
            }
            tip.hidden = false;
            var r = box.getBoundingClientRect(), kort = box.parentNode.getBoundingClientRect();
            var left = r.left - kort.left + cx - tip.offsetWidth / 2;
            left = Math.max(4, Math.min(left, kort.width - tip.offsetWidth - 4));
            tip.style.left = left + "px";
            tip.style.top = (r.top - kort.top + cy - tip.offsetHeight - 10) + "px";
        }
        function skjulTip() { tip.hidden = true; }
        svg.addEventListener("mouseleave", skjulTip);

        if (state.pr === "tur") {
            // Punkter på en tidsakse.
            var g = DEL ? [-Infinity, Infinity] : periodeGraenser();
            // Uden fast start begynder aksen den 1. i den første tur måned.
            var t0 = isFinite(g[0]) ? g[0] : periodeStart(punkter[0].ts, "maaned").getTime();
            var sidste = punkter[punkter.length - 1].ts;
            var t1 = isFinite(g[1]) ? Math.max(Math.min(g[1], Date.now()), sidste) : sidste;
            if (t1 <= t0) { t0 -= DAG; t1 += DAG; }
            var x = function (ts) { return m.l + 6 + (ts - t0) / (t1 - t0) * (w - 12); };
            // Månedsstreger på x-aksen (eller år ved lange perioder).
            var aarVis = (t1 - t0) > 3 * 365 * DAG;
            // Kun hver n'te måned, så etiketterne ikke rammer hinanden (mindst 34 px).
            var mdrBred = (w - 12) / ((t1 - t0) / (30.44 * DAG));
            var hverMd = aarVis ? 1 : [1, 2, 3, 6, 12].filter(function (k) { return k * mdrBred >= 34; })[0] || 12;
            for (var d = periodeStart(t0, aarVis ? "aar" : "maaned"); d.getTime() <= t1; d = naestePeriode(d, aarVis ? "aar" : "maaned")) {
                if (d.getTime() < t0) continue;
                if (!aarVis && d.getMonth() % hverMd !== 0) continue;
                var tx = x(d.getTime());
                el("line", { x1: tx, x2: tx, y1: m.t + h, y2: m.t + h + 4, "class": "stat-akse" }, svg);
                var lt = el("text", { x: tx, y: m.t + h + 17, "text-anchor": "middle", "class": "stat-aksetekst" }, svg);
                lt.textContent = aarVis ? String(d.getFullYear()) : MAANEDER[d.getMonth()];
                if (!aarVis && (d.getMonth() === 0)) {
                    var yt = el("text", { x: tx, y: m.t + h + 32, "text-anchor": "middle", "class": "stat-aksetekst stat-aar" }, svg);
                    yt.textContent = String(d.getFullYear());
                }
            }
            medVaerdi.forEach(function (p) {
                var cx = x(p.ts), cy = y(p.vaerdi);
                el("circle", { cx: cx, cy: cy, r: 5, "class": "stat-punkt" }, svg);
                var hit = el("circle", { cx: cx, cy: cy, r: 11, "class": "stat-hit", tabindex: 0 }, svg);
                hit.addEventListener("mouseenter", function () { visTip(p, cx, cy); });
                hit.addEventListener("focus", function () { visTip(p, cx, cy); });
                hit.addEventListener("blur", skjulTip);
            });
        } else {
            var n = punkter.length, slot = w / n;
            var bred = Math.max(2, Math.min(40, slot - 2));
            // Hvor mange etiketter der er plads til på x-aksen.
            var hver = Math.max(1, Math.ceil(34 / slot));
            var linje = !maal.sum; // gennemsnit vises som linje med punkter
            var sti = "";
            punkter.forEach(function (p, i) {
                var cx = m.l + slot * i + slot / 2;
                if (p.vaerdi !== null) {
                    if (linje) {
                        sti += (sti && punkter[i - 1] && punkter[i - 1].vaerdi !== null ? "L" : "M") + cx + " " + y(p.vaerdi);
                    } else if (p.vaerdi > 0) {
                        var top = y(p.vaerdi), hoej = m.t + h - top, r = Math.min(4, bred / 2, hoej);
                        // Søjle med runde hjørner foroven.
                        el("path", {
                            d: "M" + (cx - bred / 2) + " " + (m.t + h) + "V" + (top + r) +
                               "Q" + (cx - bred / 2) + " " + top + " " + (cx - bred / 2 + r) + " " + top +
                               "H" + (cx + bred / 2 - r) +
                               "Q" + (cx + bred / 2) + " " + top + " " + (cx + bred / 2) + " " + (top + r) +
                               "V" + (m.t + h) + "Z",
                            "class": "stat-soejle"
                        }, svg);
                    }
                }
                if (i % hver === 0) {
                    var lt = el("text", { x: cx, y: m.t + h + 17, "text-anchor": "middle", "class": "stat-aksetekst" }, svg);
                    lt.textContent = p.kort;
                }
                if (p.aarSkift) {
                    var yt = el("text", { x: cx, y: m.t + h + 32, "text-anchor": "middle", "class": "stat-aksetekst stat-aar" }, svg);
                    yt.textContent = p.aarSkift;
                }
            });
            if (linje && sti) el("path", { d: sti, "class": "stat-linje" }, svg);
            punkter.forEach(function (p, i) {
                var cx = m.l + slot * i + slot / 2;
                if (linje && p.vaerdi !== null) el("circle", { cx: cx, cy: y(p.vaerdi), r: 4, "class": "stat-punkt" }, svg);
                // Usynligt felt i hele søjlens højde til hover og tastatur.
                var hit = el("rect", { x: m.l + slot * i, y: m.t, width: slot, height: h, "class": "stat-hit", tabindex: p.antal ? 0 : -1 }, svg);
                var cy = p.vaerdi !== null ? y(p.vaerdi) : m.t + h;
                hit.addEventListener("mouseenter", function () { visTip(p, cx, cy); });
                hit.addEventListener("focus", function () { visTip(p, cx, cy); });
                hit.addEventListener("blur", skjulTip);
            });
        }

        // Tabel med tallene bag grafen.
        var tbl = document.createElement("table");
        tbl.className = "stat-tabel stat-tabel-lille";
        var hr = tbl.createTHead().insertRow();
        [state.pr === "tur" ? "Tur" : "Periode", maal.navn].forEach(function (txt, i) {
            var th = document.createElement("th"); th.textContent = txt;
            if (i) th.className = "tal";
            hr.appendChild(th);
        });
        var tb = tbl.createTBody();
        punkter.forEach(function (p) {
            if (state.pr !== "tur" && !p.antal) return;
            var r = tb.insertRow();
            r.insertCell().textContent = p.label;
            var c = r.insertCell(); c.className = "tal"; c.textContent = visVaerdi(state.data, p.vaerdi);
        });
        $("stat-graf-tabel").innerHTML = "";
        $("stat-graf-tabel").appendChild(tbl);
    }

    // ---------- Tabellen over ture ----------
    function tegnTabel(ture) {
        var noegle = {
            ts: function (t) { return t.ts; },
            title: function (t) { return t.title.toLowerCase(); },
            categories: function (t) { return t.categories.join(", ").toLowerCase(); },
            distance: function (t) { return t.distance; },
            time: function (t) { var x = turTid(t, false); return x === null ? -1 : x; },
            speed: function (t) { var x = turFart(t, false); return x === null ? -1 : x; },
            elevation: function (t) { return t.elevation; }
        }[state.sort];
        var liste = ture.slice().sort(function (a, b) {
            var x = noegle(a), y = noegle(b);
            var r = x < y ? -1 : x > y ? 1 : 0;
            return state.sortDesc ? -r : r;
        });
        document.querySelectorAll("#stat-tabel th[data-sort]").forEach(function (th) {
            if (th.dataset.sort === state.sort) th.setAttribute("aria-sort", state.sortDesc ? "descending" : "ascending");
            else th.removeAttribute("aria-sort");
        });
        var tb = document.querySelector("#stat-tabel tbody");
        tb.innerHTML = "";
        liste.forEach(function (t) {
            var r = tb.insertRow();
            var c = r.insertCell();
            c.textContent = dato(t.ts);
            if (!t.gpx_date) {
                c.title = "Uploaddato (filen har ingen tidsstempler)";
                c.className = "stat-uploaddato";
            }
            var a = document.createElement("a");
            a.href = "/route-view.php?id=" + encodeURIComponent(t.id);
            a.textContent = t.title;
            var ct = r.insertCell();
            ct.appendChild(a);
            var akt = document.createElement("span");
            akt.className = "stat-aktivitet";
            akt.textContent = activityNames[t.activity] || "";
            ct.appendChild(akt);
            if (!DEL) r.insertCell().textContent = t.categories.join(", ");
            var tid = turTid(t, false), f = turFart(t, false);
            [km(t.distance), tid !== null ? varighed(tid) : "–", f !== null ? (state.data === "pace" ? tempo(f) : fart(f)) : "–", nf0.format(t.elevation) + " m"]
                .forEach(function (txt) {
                    var x = r.insertCell(); x.className = "tal"; x.textContent = txt;
                });
        });
        $("stat-ture-titel").textContent = ture.length === 1 ? "1 tur" : nf0.format(ture.length) + " ture";
    }

    // ---------- Kortet ----------
    // Farver som på kortet "Mine ruter": type (spor/rute) og underlag (vand/land).
    var KIND_COLORS = { "spor:water": "#2563eb", "spor:land": "#dc2626", "rute:water": "#7c3aed", "rute:land": "#ea580c" };
    var KIND_NAVNE = { "spor:water": "Spor på vand", "spor:land": "Spor på land", "rute:water": "Rute på vand", "rute:land": "Rute på land" };
    var MAX_LINJER = 300;
    var kort = null, prikLag = null, linjeLag = null, linjeRenderer = null;
    var linjeCache = {}, linjeHentes = {}, kortTure = [], kortNoegle = null, genforsoeg = null;

    function kind(t) { return t.type + ":" + (t.water ? "water" : "land"); }
    function linjeNiveau() { return kort.getZoom() <= 8 ? 0 : (kort.getZoom() <= 11 ? 1 : 2); }

    function popupIndhold(t) {
        var div = document.createElement("div");
        var link = document.createElement("a");
        link.href = "/route-view.php?id=" + encodeURIComponent(t.id);
        link.textContent = t.title;
        div.appendChild(link);
        div.appendChild(document.createElement("br"));
        div.appendChild(document.createTextNode(dato(t.ts) + " · " + km(t.distance)));
        return div;
    }

    function startKort() {
        if (kort || !window.L) return;
        $("stat-kort-kort").hidden = false;
        kort = L.map("stat-kort", { zoomControl: false, scrollWheelZoom: false }).setView([56.0, 10.0], 6);
        L.control.zoom({ position: "bottomright" }).addTo(kort);
        L.tileLayer("/tile.php?z={z}&x={x}&y={y}", {
            attribution: "&copy; OpenStreetMap-bidragydere",
            maxZoom: window.MITSPOR_TILE_MAX_ZOOM || 18
        }).addTo(kort);
        linjeRenderer = L.canvas({ padding: 0.4, tolerance: 6 });
        linjeLag = L.layerGroup().addTo(kort);
        prikLag = L.layerGroup().addTo(kort);
        // Rullehjulet zoomer først, når man har klikket på kortet, så siden kan rulles forbi det.
        kort.on("click", function () { kort.scrollWheelZoom.enable(); });
        kort.on("zoomend", tegnLinjer);
    }

    function tegnLinjer() {
        if (!kort) return;
        clearTimeout(genforsoeg);
        var niveau = linjeNiveau();
        linjeLag.clearLayers();
        var mangler = [];
        kortTure.slice(0, MAX_LINJER).forEach(function (t) {
            var pts = linjeCache[niveau + ":" + t.id];
            if (pts === undefined) { mangler.push(t.id); return; }
            if (!pts) return;
            var linje = L.polyline(pts, { renderer: linjeRenderer, color: KIND_COLORS[kind(t)], weight: 3, opacity: 0.85, lineJoin: "round" });
            linje.bindTooltip(t.title, { sticky: true });
            linje.bindPopup(function () { return popupIndhold(t); });
            linjeLag.addLayer(linje);
        });
        if (mangler.length) hentLinjer(mangler, niveau);
    }

    function hentLinjer(ids, niveau) {
        ids = ids.filter(function (id) { return !linjeHentes[niveau + ":" + id]; });
        var scope = DEL ? "&del=" + encodeURIComponent(DEL) : "&mine=1";
        for (var i = 0; i < ids.length; i += 60) {
            (function (batch) {
                batch.forEach(function (id) { linjeHentes[niveau + ":" + id] = true; });
                fetch("/overview-lines.php?level=" + niveau + scope + "&ids=" + batch.join(","), { credentials: "same-origin" })
                    .then(function (res) { if (!res.ok) throw new Error(); return res.json(); })
                    .then(function (svar) {
                        var vent = {};
                        (svar.pending || []).forEach(function (id) { vent[id] = true; });
                        batch.forEach(function (id) {
                            if (svar.lines && svar.lines[id]) linjeCache[niveau + ":" + id] = svar.lines[id];
                            else if (!vent[id]) linjeCache[niveau + ":" + id] = null; // ingen linje
                        });
                        batch.forEach(function (id) { delete linjeHentes[niveau + ":" + id]; });
                        if (svar.pending && svar.pending.length) {
                            // Endnu ikke beregnet: prøv igen om lidt.
                            clearTimeout(genforsoeg);
                            genforsoeg = setTimeout(tegnLinjer, 1600);
                        } else if (niveau === linjeNiveau()) {
                            tegnLinjer();
                        }
                    })
                    .catch(function () {
                        // Linjerne er kun pynt; prikkerne virker stadig.
                        batch.forEach(function (id) {
                            delete linjeHentes[niveau + ":" + id];
                            linjeCache[niveau + ":" + id] = null;
                        });
                    });
            })(ids.slice(i, i + 60));
        }
    }

    function tegnKort(ture) {
        startKort();
        if (!kort) return;
        var medSted = ture.filter(function (t) { return t.lat !== null && t.lon !== null; });
        var noegle = medSted.map(function (t) { return t.id; }).join(",");
        if (noegle === kortNoegle) return;
        kortNoegle = noegle;
        // De nyeste ture får linjer først, hvis der er for mange.
        kortTure = medSted.slice().sort(function (a, b) { return b.ts - a.ts; });
        prikLag.clearLayers();
        var graenser = null, brugt = {};
        kortTure.forEach(function (t) {
            var k = kind(t);
            brugt[k] = true;
            var prik = L.circleMarker([t.lat, t.lon], { radius: 5, color: "#fff", weight: 2, fillColor: KIND_COLORS[k], fillOpacity: 1 });
            prik.bindTooltip(t.title);
            prik.bindPopup(function () { return popupIndhold(t); });
            prikLag.addLayer(prik);
            var b = t.bbox ? L.latLngBounds([t.bbox[0], t.bbox[1]], [t.bbox[2], t.bbox[3]]) : L.latLngBounds([t.lat, t.lon], [t.lat, t.lon]);
            graenser = graenser ? graenser.extend(b) : b;
        });
        var tegn = $("stat-kort-tegn");
        if (!tegn) {
            tegn = document.createElement("div");
            tegn.id = "stat-kort-tegn";
            tegn.className = "stat-kort-tegn";
            $("stat-kort-kort").appendChild(tegn);
        }
        tegn.innerHTML = "";
        Object.keys(KIND_COLORS).forEach(function (k) {
            if (!brugt[k]) return;
            var s = document.createElement("span");
            var p = document.createElement("i");
            p.style.background = KIND_COLORS[k];
            s.appendChild(p);
            s.appendChild(document.createTextNode(KIND_NAVNE[k]));
            tegn.appendChild(s);
        });
        if (graenser) kort.fitBounds(graenser, { padding: [24, 24], maxZoom: 14 });
        tegnLinjer();
    }

    // ---------- Del denne visning ----------
    function filterTekst() {
        var dele = [];
        dele.push(state.kat.length ? state.kat.join(", ") : "Alle kategorier");
        dele.push(state.akt.length ? state.akt.map(function (a) { return activityNames[a] || "?"; }).join(", ") : "Alle aktiviteter");
        dele.push({ alle: "Spor og ruter", spor: "Spor", rute: "Ruter" }[state.type]);
        var fra = state.fra ? dato(new Date(state.fra + "T00:00:00").getTime()) : "";
        var til = state.til ? dato(new Date(state.til + "T00:00:00").getTime()) : "";
        dele.push(fra && til ? fra + " – " + til : fra ? "fra " + fra : til ? "til " + til : "Hele perioden");
        return dele.join(" · ");
    }

    function kopier(tekst, knap) {
        function ok() {
            var gammel = knap.textContent;
            knap.textContent = "Kopieret";
            setTimeout(function () { knap.textContent = gammel; }, 1500);
        }
        if (navigator.clipboard) navigator.clipboard.writeText(tekst).then(ok, function () {});
    }

    function bindDeling() {
        var dialog = $("stat-del-dialog");
        if (!dialog) return;
        var fejl = $("stat-del-fejl");
        function visFejl(tekst) { fejl.textContent = tekst; fejl.hidden = false; }

        $("stat-del-knap").addEventListener("click", function () {
            fejl.hidden = true;
            $("stat-del-form").hidden = false;
            $("stat-del-resultat").hidden = true;
            $("stat-del-filter").textContent = filterTekst();
            var n = filtreredeTure().length;
            $("stat-del-antal").textContent = (n === 1 ? "1 tur" : nf0.format(n) + " ture") + " passer lige nu." +
                (state.til ? "" : " Nye ture, der passer, kommer automatisk med.");
            $("stat-del-statistik").checked = state.stat;
            $("stat-del-titel").value = "";
            dialog.showModal();
        });
        $("stat-del-statistik").addEventListener("change", function () { saetStatistik($("stat-del-statistik").checked); });
        $("stat-del-luk").addEventListener("click", function () { dialog.close(); });
        dialog.addEventListener("click", function (ev) { if (ev.target === dialog) dialog.close(); });

        $("stat-del-lav").addEventListener("click", function () {
            var knap = $("stat-del-lav");
            fejl.hidden = true;
            var body = new URLSearchParams({
                csrf_token: CSRF, action: "create", type: state.type, fra: state.fra, til: state.til,
                title: $("stat-del-titel").value, show_stats: state.stat ? "1" : "0"
            });
            state.kat.forEach(function (k) { if (data.category_ids[k]) body.append("categories[]", String(data.category_ids[k])); });
            state.akt.forEach(function (a) { body.append("activities[]", a); });
            knap.disabled = true;
            fetch("/del-spor.php", { method: "POST", body: body, credentials: "same-origin" })
                .then(function (res) { return res.json(); })
                .then(function (svar) {
                    if (!svar.success) { visFejl((svar.errors || []).join(" ") || "Der skete en fejl. Prøv igen."); return; }
                    $("stat-del-url").value = svar.link.url;
                    $("stat-del-form").hidden = true;
                    $("stat-del-resultat").hidden = false;
                    $("stat-del-url").select();
                    visLinks(svar.links);
                })
                .catch(function () { visFejl("Der skete en fejl. Prøv igen."); })
                .then(function () { knap.disabled = false; });
        });
        $("stat-del-kopier").addEventListener("click", function () { kopier($("stat-del-url").value, $("stat-del-kopier")); });

        fetch("/del-spor.php", { credentials: "same-origin" })
            .then(function (res) { return res.json(); })
            .then(function (svar) { if (svar.success) visLinks(svar.links); })
            .catch(function () { /* listen er ikke kritisk */ });
    }

    function knapEl(tag, tekst, klasse) {
        var b = document.createElement(tag);
        if (tag === "button") b.type = "button";
        b.className = klasse;
        b.textContent = tekst;
        return b;
    }

    function visLinks(links) {
        var liste = $("stat-link-liste");
        if (!liste) return;
        $("stat-links").hidden = !links.length;
        liste.innerHTML = "";
        links.forEach(function (l) {
            var li = document.createElement("li");
            var top = document.createElement("div");
            top.className = "stat-link-top";
            var navn = document.createElement("strong");
            navn.textContent = l.title || l.summary;
            top.appendChild(navn);
            if (l.show_stats) top.appendChild(knapEl("span", "med statistik", "stat-link-maerke"));
            li.appendChild(top);
            var info = document.createElement("div");
            info.className = "stat-note";
            info.textContent = (l.title ? l.summary + " · " : "") + "lavet " + dato(new Date(l.created + "T00:00:00").getTime());
            li.appendChild(info);
            var knapper = document.createElement("div");
            knapper.className = "stat-link-knapper";
            var aabn = knapEl("a", "Åbn", "btn");
            aabn.href = l.url;
            aabn.target = "_blank";
            aabn.rel = "noopener";
            var kop = knapEl("button", "Kopiér link", "btn");
            kop.addEventListener("click", function () { kopier(l.url, kop); });
            var slet = knapEl("button", "Slet", "btn btn-danger");
            slet.addEventListener("click", function () {
                if (!confirm("Slet linket? Det holder op med at virke med det samme.")) return;
                fetch("/del-spor.php", { method: "POST", credentials: "same-origin",
                    body: new URLSearchParams({ csrf_token: CSRF, action: "revoke", id: String(l.id) }) })
                    .then(function (res) { return res.json(); })
                    .then(function (svar) {
                        if (svar.success) visLinks(svar.links);
                        else alert((svar.errors || []).join(" ") || "Linket kunne ikke slettes.");
                    })
                    .catch(function () { alert("Linket kunne ikke slettes. Prøv igen."); });
            });
            knapper.appendChild(aabn);
            knapper.appendChild(kop);
            knapper.appendChild(slet);
            li.appendChild(knapper);
            liste.appendChild(li);
        });
    }

    // ---------- Alt sammen ----------
    // filtreAendret = false: kun graf/statistik er ændret, så kortet bliver.
    function opdater(filtreAendret) {
        skrivAdresse();
        opdaterHurtigvalg();
        var ture = filtreredeTure();
        var besked = $("stat-besked");
        var harTure = ture.length > 0;
        $("stat-tal").hidden = $("stat-graf-kort").hidden = !harTure || !state.stat;
        $("stat-ture").hidden = !harTure;
        if (!data.trips.length) {
            besked.textContent = DEL
                ? "Der er ingen ture at vise endnu."
                : "Du har ingen ruter eller spor endnu. Upload et spor i kontrolpanelet, så kommer de her.";
        } else if (!harTure) {
            besked.textContent = "Ingen ture passer til filtrene. Prøv en længere periode, eller vælg Alle.";
        } else {
            besked.textContent = "";
        }
        besked.hidden = harTure;
        if (filtreAendret !== false) tegnKort(ture);
        if (!harTure) return;
        if (state.stat) {
            tegnNoegletal(ture);
            tegnGraf(ture);
        }
        tegnTabel(ture);
    }

    laesAdresse();
    fetch("/statistik-data.php" + (DEL ? "?del=" + encodeURIComponent(DEL) : ""), { credentials: "same-origin" })
        .then(function (res) { return res.json(); })
        .then(function (svar) {
            if (!svar.success) throw new Error();
            data = svar;
            byggKategorier();
            byggAktiviteter();
            bindFiltre();
            bindDeling();
            opdater(true);
            // Grafen tegnes igen, når bredden ændres (fx telefon drejes).
            var bredde = $("stat-graf").clientWidth;
            window.addEventListener("resize", function () {
                var b = $("stat-graf").clientWidth;
                if (b !== bredde && !$("stat-graf-kort").hidden) { bredde = b; tegnGraf(filtreredeTure()); }
            });
        })
        .catch(function () {
            $("stat-besked").textContent = "Turene kunne ikke hentes. Prøv at genindlæse siden.";
        });
})();
