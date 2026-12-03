/* ------------------------------------------------------------------
   Statistiksiden (statistik.php). Henter alle brugerens ture fra
   statistik-data.php én gang og filtrerer, regner og tegner her:
   nøgletal, en graf (SVG) og en sorterbar tabel over turene.
   Filtrene gemmes i adressen (history.replaceState).
   En delt kategori (statistik.php?del=<nøgle>) vises på samme måde, men
   uden kategorivalg, og ejeren kan dele en kategori herfra.
------------------------------------------------------------------- */
(function () {
    "use strict";

    var $ = function (id) { return document.getElementById(id); };
    var DAG = 86400000;
    var MAANEDER = ["jan", "feb", "mar", "apr", "maj", "jun", "jul", "aug", "sep", "okt", "nov", "dec"];
    var UDEN_KATEGORI = "\u0000uden"; // intern værdi for "Uden kategori"

    var data = null;           // svaret fra statistik-data.php
    var DEL = document.querySelector("main.stat-side").getAttribute("data-del") || ""; // delt kategori
    var activityNames = {};
    var state = {
        kat: [],               // valgte kategorier (tom = alle)
        akt: "",
        type: "spor",
        periode: "12m",
        fra: "",
        til: "",
        fart: "bevaegelse",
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

    // ---------- Tid og hastighed for én tur efter valget "Hastighed" ----------
    function turTid(t) {
        if (t.moving === null) return null;
        return state.fart === "samlet" ? t.duration : t.moving;
    }
    function turTidAfstand(t) {
        // Afstanden, hastigheden regnes på: i bevægelse kun de stykker, der tæller.
        return state.fart === "samlet" ? t.distance : t.moving_dist;
    }
    function turFart(t) {
        var tid = turTid(t);
        return tid ? turTidAfstand(t) / tid : null;
    }

    // ---------- Adressen ----------
    function laesAdresse() {
        var q = new URLSearchParams(location.search);
        if (q.has("kat")) state.kat = q.get("kat").split("|").filter(Boolean).map(function (k) { return k === "-" ? UDEN_KATEGORI : k; });
        ["akt", "type", "periode", "fra", "til", "fart", "data", "pr"].forEach(function (k) {
            if (q.has(k)) state[k] = q.get(k);
        });
    }
    function skrivAdresse() {
        var q = new URLSearchParams();
        if (DEL) q.set("del", DEL);
        if (state.kat.length && !DEL) q.set("kat", state.kat.map(function (k) { return k === UDEN_KATEGORI ? "-" : k; }).join("|"));
        if (state.akt) q.set("akt", state.akt);
        if (state.type !== "spor") q.set("type", state.type);
        if (state.periode !== "12m") q.set("periode", state.periode);
        if (state.periode === "egen") {
            if (state.fra) q.set("fra", state.fra);
            if (state.til) q.set("til", state.til);
        }
        if (state.fart !== "bevaegelse") q.set("fart", state.fart);
        if (state.data !== "distance") q.set("data", state.data);
        if (state.pr !== "maaned") q.set("pr", state.pr);
        var s = q.toString();
        history.replaceState(null, "", location.pathname + (s ? "?" + s : ""));
    }

    // ---------- Periode ----------
    // Giver [fra, til) i ms, eller null for "hele perioden".
    function periodeGraenser() {
        var nu = new Date();
        switch (state.periode) {
            case "aar": return [new Date(nu.getFullYear(), 0, 1).getTime(), new Date(nu.getFullYear() + 1, 0, 1).getTime()];
            case "sidste-aar": return [new Date(nu.getFullYear() - 1, 0, 1).getTime(), new Date(nu.getFullYear(), 0, 1).getTime()];
            case "egen": {
                var fra = state.fra ? new Date(state.fra + "T00:00:00").getTime() : -Infinity;
                var til = state.til ? new Date(state.til + "T00:00:00").getTime() + DAG : Infinity;
                return [fra, til];
            }
            case "alt": return null;
            default: {
                // Seneste 12 måneder: fra den 1. i måneden for 11 måneder siden.
                return [new Date(nu.getFullYear(), nu.getMonth() - 11, 1).getTime(), new Date(nu.getFullYear(), nu.getMonth() + 1, 1).getTime()];
            }
        }
    }

    function filtreredeTure() {
        var g = periodeGraenser();
        return data.trips.filter(function (t) {
            if (state.type !== "alle" && t.type !== state.type) return false;
            if (state.akt && String(t.activity) !== state.akt) return false;
            if (g && (t.ts < g[0] || t.ts >= g[1])) return false;
            if (state.kat.length) {
                var ok = state.kat.some(function (k) {
                    return k === UDEN_KATEGORI ? t.categories.length === 0 : t.categories.indexOf(k) !== -1;
                });
                if (!ok) return false;
            }
            return true;
        });
    }

    // ---------- Filtrene ----------
    function byggKategorier() {
        var box = $("stat-kategorier");
        if (!box) { state.kat = []; return; } // delt visning: ingen kategorivalg
        box.innerHTML = "";
        var valg = [{ v: "", navn: "Alle" }].concat(
            data.categories.map(function (c) { return { v: c, navn: c }; }),
            [{ v: UDEN_KATEGORI, navn: "Uden kategori" }]
        );
        // Kategorier i adressen, som ikke findes mere, ignoreres.
        state.kat = state.kat.filter(function (k) { return k === UDEN_KATEGORI || data.categories.indexOf(k) !== -1; });
        valg.forEach(function (o) {
            var b = document.createElement("button");
            b.type = "button";
            b.className = "stat-chip";
            b.textContent = o.navn;
            b.dataset.kat = o.v;
            var info = data.category_info[o.v];
            if (info && info.shared) {
                var delt = document.createElement("span");
                delt.className = "stat-chip-delt";
                delt.textContent = " · delt";
                b.appendChild(delt);
                b.title = "Kategorien er delt med et link";
            }
            b.addEventListener("click", function () {
                if (o.v === "") {
                    state.kat = [];
                } else {
                    var i = state.kat.indexOf(o.v);
                    if (i === -1) state.kat.push(o.v); else state.kat.splice(i, 1);
                }
                opdaterChips();
                opdater();
            });
            box.appendChild(b);
        });
        if (!data.categories.length) {
            var tip = document.createElement("span");
            tip.className = "stat-tip";
            tip.textContent = "Giv dine ture kategorier under Rediger metadata i kontrolpanelet.";
            box.appendChild(tip);
        }
        opdaterChips();
    }
    function opdaterChips() {
        opdaterDelKnap();
        document.querySelectorAll("#stat-kategorier .stat-chip").forEach(function (b) {
            var v = b.dataset.kat;
            var on = v === "" ? state.kat.length === 0 : state.kat.indexOf(v) !== -1;
            b.setAttribute("aria-pressed", on ? "true" : "false");
        });
    }

    // "Del kategori": kun når netop én rigtig kategori er valgt.
    function valgtKategori() {
        if (state.kat.length !== 1 || state.kat[0] === UDEN_KATEGORI) return null;
        var info = data.category_info[state.kat[0]];
        return info ? { navn: state.kat[0], id: info.id, delt: info.shared } : null;
    }
    function opdaterDelKnap() {
        var btn = $("stat-del-kategori");
        if (!btn) return;
        var k = valgtKategori();
        btn.hidden = !k || !window.MitSporDelLink;
        if (k) btn.textContent = k.delt ? "Vis link til " + k.navn : "Del " + k.navn;
    }
    function bindDeling() {
        var btn = $("stat-del-kategori");
        if (!btn) return;
        btn.addEventListener("click", function () {
            var k = valgtKategori();
            if (k) window.MitSporDelLink.aabn(String(k.id), k.navn, "kategori");
        });
        // Del-link-dialogen melder, når et link er lavet eller slettet.
        document.addEventListener("mitspor:del-link", function (ev) {
            if (ev.detail.type !== "kategori") return;
            Object.keys(data.category_info).forEach(function (navn) {
                if (String(data.category_info[navn].id) === ev.detail.id) data.category_info[navn].shared = ev.detail.shared;
            });
            byggKategorier();
        });
    }

    function byggAktiviteter() {
        var sel = $("stat-aktivitet");
        var brugt = {};
        data.trips.forEach(function (t) { brugt[t.activity] = true; });
        data.activities.forEach(function (a) {
            activityNames[a.id] = a.name;
            if (!brugt[a.id]) return; // kun aktiviteter, brugeren har ture med
            var o = document.createElement("option");
            o.value = String(a.id);
            o.textContent = a.name;
            sel.appendChild(o);
        });
        if (!sel.querySelector('option[value="' + state.akt + '"]')) state.akt = "";
    }

    function bindFiltre() {
        [["stat-aktivitet", "akt"], ["stat-type", "type"], ["stat-periode", "periode"], ["stat-fra", "fra"],
         ["stat-til", "til"], ["stat-fart", "fart"], ["stat-data", "data"], ["stat-pr", "pr"]].forEach(function (p) {
            var el = $(p[0]);
            if (el.tagName === "SELECT" && !el.querySelector('option[value="' + state[p[1]] + '"]')) {
                state[p[1]] = el.value; // ukendt værdi i adressen
            }
            el.value = state[p[1]];
            el.addEventListener("change", function () {
                state[p[1]] = el.value;
                opdater();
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

    // ---------- Nøgletal ----------
    function tegnNoegletal(ture) {
        var afstand = 0, hm = 0, tid = 0, tidAfstand = 0, laengste = null, medTid = 0;
        ture.forEach(function (t) {
            afstand += t.distance;
            hm += t.elevation;
            var tt = turTid(t);
            if (tt) { tid += tt; tidAfstand += turTidAfstand(t); medTid++; }
            if (!laengste || t.distance > laengste.distance) laengste = t;
        });
        var gns = tid ? tidAfstand / tid : null;
        var fartNavn = state.fart === "samlet" ? "samlet" : "i bevægelse";
        var tal = [
            ["Ture", nf0.format(ture.length), null],
            ["Afstand", km(afstand), ture.length ? "gns. " + km(afstand / ture.length) + " pr. tur" : null],
            ["Tid " + fartNavn, medTid ? varighed(tid) : "–", medTid < ture.length ? (ture.length - medTid) + " uden tidsstempler" : null],
            ["Højdemeter", nf0.format(hm) + " m", null],
            ["Gns. hastighed", gns ? fart(gns) : "–", gns ? tempo(gns) : null],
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
        moving:    { navn: "Tid", sum: true, enhed: "t", vaerdi: function (t) { var x = turTid(t); return x === null ? null : x / 3600; } },
        elevation: { navn: "Højdemeter", sum: true, enhed: "m", vaerdi: function (t) { return t.elevation; } },
        speed:     { navn: "Gennemsnitshastighed", sum: false, enhed: "km/t" },
        pace:      { navn: "Tempo", sum: false, enhed: "min/km" }
    };

    function visVaerdi(maal, v) {
        if (v === null || v === undefined) return "–";
        switch (maal) {
            case "distance": return nf1.format(v) + " km";
            case "count": return nf0.format(v) + (v === 1 ? " tur" : " ture");
            case "moving": return varighed(v * 3600);
            case "elevation": return nf0.format(v) + " m";
            case "speed": return nf1.format(v) + " km/t";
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
                var v = maal.sum ? maal.vaerdi(t) : fartTilVaerdi(turFart(t));
                return { label: dato(t.ts) + " · " + t.title, vaerdi: v, antal: 1, ts: t.ts };
            }).filter(function (p) { return p.vaerdi !== null; });
        }
        if (!ture.length) return [];
        var g = periodeGraenser();
        var fra = periodeStart(g && isFinite(g[0]) ? g[0] : ture[0].ts, state.pr);
        var slut = g && isFinite(g[1]) ? g[1] : ture[ture.length - 1].ts + 1;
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
                var tt = turTid(t);
                if (tt) { s.tid += tt; s.tidAfstand += turTidAfstand(t); }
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
        if (state.data === "moving") return minutAksen ? nf0.format(v * 60) + " m" : (Math.round(v) === v ? nf0.format(v) : nf1.format(v)) + " t";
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
        if (state.data === "moving" || !maal.sum) titel += state.fart === "samlet" ? " (samlet tid)" : " (i bevægelse)";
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
            var g = periodeGraenser();
            // Uden fast start begynder aksen den 1. i den første tur måned.
            var t0 = g && isFinite(g[0]) ? g[0] : periodeStart(punkter[0].ts, "maaned").getTime();
            var t1 = g && isFinite(g[1]) ? Math.min(g[1], Date.now()) : punkter[punkter.length - 1].ts;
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
            time: function (t) { var x = turTid(t); return x === null ? -1 : x; },
            speed: function (t) { var x = turFart(t); return x === null ? -1 : x; },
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
            var tid = turTid(t), f = turFart(t);
            [km(t.distance), tid !== null ? varighed(tid) : "–", f !== null ? (state.data === "pace" ? tempo(f) : fart(f)) : "–", nf0.format(t.elevation) + " m"]
                .forEach(function (txt) {
                    var x = r.insertCell(); x.className = "tal"; x.textContent = txt;
                });
        });
        $("stat-ture-titel").textContent = ture.length === 1 ? "1 tur" : nf0.format(ture.length) + " ture";
    }

    // ---------- Alt sammen ----------
    function opdater() {
        $("stat-fra-felt").hidden = $("stat-til-felt").hidden = state.periode !== "egen";
        skrivAdresse();
        var ture = filtreredeTure();
        var besked = $("stat-besked");
        var harTure = ture.length > 0;
        $("stat-tal").hidden = $("stat-graf-kort").hidden = $("stat-ture").hidden = !harTure;
        if (!data.trips.length) {
            besked.textContent = DEL
                ? "Der er ingen ture i kategorien endnu."
                : "Du har ingen ruter eller spor endnu. Upload et spor i kontrolpanelet, så kommer statistikken her.";
        } else if (!harTure) {
            besked.textContent = "Ingen ture passer til filtrene. Prøv en længere periode eller andre kategorier.";
        } else {
            besked.textContent = "";
        }
        besked.hidden = harTure;
        if (!harTure) return;
        tegnNoegletal(ture);
        tegnGraf(ture);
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
            opdater();
            // Grafen tegnes igen, når bredden ændres (fx telefon drejes).
            var bredde = $("stat-graf").clientWidth;
            window.addEventListener("resize", function () {
                var b = $("stat-graf").clientWidth;
                if (b !== bredde && !$("stat-graf-kort").hidden) { bredde = b; tegnGraf(filtreredeTure()); }
            });
        })
        .catch(function () {
            $("stat-besked").textContent = "Statistikken kunne ikke hentes. Prøv at genindlæse siden.";
        });
})();
