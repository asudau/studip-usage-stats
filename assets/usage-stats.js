/* UsageStats dashboard: reads the filter form, loads the aggregated numbers as JSON and
 * draws the charts as inline SVG. No external libraries. */
(function () {
    'use strict';

    const NS = 'http://www.w3.org/2000/svg';
    // fixed order, a colour stays with its tool while selected
    const SERIES = [
        'var(--us-s1)', 'var(--us-s2)', 'var(--us-s3)', 'var(--us-s4)',
        'var(--us-s5)', 'var(--us-s6)', 'var(--us-s7)', 'var(--us-s8)',
    ];
    const MAX_TREND_TOOLS = SERIES.length;
    const TREND_DEFAULT_SPAN = 6;
    const DEFAULT_TREND = ['CoursewareModule', 'VipsModule', 'CoreForum', 'CoreWiki'];

    const nf0 = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 0 });
    const nf1 = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 1, minimumFractionDigits: 1 });
    const pct = (v) => nf0.format(v * 100) + ' %';
    const pct1 = (v) => nf1.format(v * 100) + ' %';
    const num = (v) => nf0.format(v);
    const pp = (v) => (v > 0 ? '+' : v < 0 ? '−' : '±') + nf1.format(Math.abs(v * 100)) + ' pp';
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[c]);

    let config, form, data, trendData, tip;
    let provided = null; // plugin class => courses with content (live only), null while unknown
    let providedState = 'idle'; // idle | loading | done | snapshot | error
    let request = 0;
    let trendRequest = 0;
    const trend = { tools: [], slots: {} };

    function init() {
        form = document.querySelector('form[data-usage-stats]');
        if (!form || !document.getElementById('usage-stats-board')) {
            return;
        }
        config = JSON.parse(form.dataset.usageStats);

        tip = document.createElement('div');
        tip.id = 'usage-stats-tip';
        tip.hidden = true;
        document.body.appendChild(tip);

        fillSnapshots();
        fillTrendRange();
        ['#usage-stats-trend-from', '#usage-stats-trend-to'].forEach((selector) => {
            document.querySelector(selector).addEventListener('change', loadTrend);
        });
        form.querySelector('#usage-stats-semester').addEventListener('change', () => {
            fillSnapshots();
            load();
        });
        form.querySelectorAll('select:not(#usage-stats-semester), input[type=checkbox]').forEach((el) => {
            el.addEventListener('change', load);
        });
        form.querySelectorAll('.usage-stats-toggle-class').forEach((button) => {
            button.addEventListener('click', () => {
                const state = button.dataset.state === '1';
                button.closest('.usage-stats-class').querySelectorAll('input[type=checkbox]').forEach((box) => {
                    box.checked = state;
                });
                load();
            });
        });

        let timeout;
        window.addEventListener('resize', () => {
            clearTimeout(timeout);
            timeout = setTimeout(render, 150);
        });

        load();
    }

    function fillSnapshots() {
        const semester = form.querySelector('#usage-stats-semester');
        const select = form.querySelector('#usage-stats-snapshot');
        const dates = JSON.parse(semester.selectedOptions[0].dataset.snapshots || '[]');
        select.innerHTML = '';
        select.add(new Option('Aktueller Stand (live)', 'live'));
        dates.forEach((date) => {
            select.add(new Option('Snapshot vom ' + new Date(date + 'T00:00:00').toLocaleDateString('de-DE'), date));
        });
    }

    function fillTrendRange() {
        const from = document.getElementById('usage-stats-trend-from');
        const to = document.getElementById('usage-stats-trend-to');
        config.semesters.forEach((semester) => {
            from.add(new Option(semester.name, semester.id));
            to.add(new Option(semester.name, semester.id));
        });
        const end = config.currentSemesterIndex;
        to.selectedIndex = end;
        from.selectedIndex = Math.max(0, end - TREND_DEFAULT_SPAN + 1);
    }

    function params() {
        const p = new URLSearchParams();
        p.set('semester', form.querySelector('#usage-stats-semester').value);
        p.set('snapshot', form.querySelector('#usage-stats-snapshot').value);
        // faculties only when not all are chosen; an empty value stands for "none chosen"
        const faculties = form.querySelectorAll('input[name="faculties[]"]');
        const chosen = form.querySelectorAll('input[name="faculties[]"]:checked');
        if (chosen.length < faculties.length) {
            if (chosen.length) {
                chosen.forEach((box) => p.append('faculties[]', box.value));
            } else {
                p.append('faculties[]', '');
            }
        }
        p.set('visible_only', form.querySelector('#usage-stats-visible').value);
        form.querySelectorAll('input[name="types[]"]:checked').forEach((box) => p.append('types[]', box.value));
        return p;
    }

    function withParams(url, p) {
        return url + (url.includes('?') ? '&' : '?') + p.toString();
    }

    function load() {
        const p = params();
        const types = p.getAll('types[]');
        const total = form.querySelectorAll('input[name="types[]"]').length;
        document.getElementById('usage-stats-type-summary').textContent =
            types.length === total ? 'alle ' + total + ' ausgewählt' : types.length + ' von ' + total + ' ausgewählt';
        const facultyBoxes = form.querySelectorAll('input[name="faculties[]"]');
        const facultyCount = form.querySelectorAll('input[name="faculties[]"]:checked').length;
        document.getElementById('usage-stats-faculty-summary').textContent = facultyCount === facultyBoxes.length
            ? 'alle ' + facultyBoxes.length + ' ausgewählt' : facultyCount + ' von ' + facultyBoxes.length + ' ausgewählt';

        document.querySelectorAll('.usage-stats-export').forEach((a) => {
            a.href = withParams(config.exportUrl, p);
        });

        const status = document.getElementById('usage-stats-status');
        status.hidden = false;
        status.classList.add('is-loading');
        status.textContent = 'Daten werden geladen …';
        document.getElementById('usage-stats-board').classList.add('is-busy');

        loadTrend();

        const id = ++request;
        fetch(withParams(config.dataUrl, p), { credentials: 'same-origin' })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(response.status);
                }
                return response.json();
            })
            .then((json) => {
                if (id !== request) {
                    return;
                }
                data = json;
                provided = null;
                providedState = data.live ? 'loading' : 'snapshot';
                render();
                if (data.live && !data.empty) {
                    loadProvided(p, id);
                }
            })
            .catch((error) => {
                console.error('UsageStats:', error);
                status.classList.remove('is-loading');
                document.getElementById('usage-stats-board').classList.remove('is-busy');
                status.hidden = false;
                status.textContent = 'Die Daten konnten nicht geladen oder angezeigt werden. Bitte laden Sie die Seite neu.';
            });
    }

    /** Courses with content per tool, to split the activation bars into provided and empty. */
    function loadProvided(p, id) {
        fetch(withParams(config.providedUrl, p), { credentials: 'same-origin' })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(response.status);
                }
                return response.json();
            })
            .then((json) => {
                if (id !== request) {
                    return;
                }
                provided = json.provided || {};
                providedState = 'done';
                drawBars();
                drawTable();
            })
            .catch((error) => {
                console.error('UsageStats provided:', error);
                if (id === request) {
                    providedState = 'error';
                    drawBars();
                }
            });
    }

    function loadTrend() {
        const p = params();
        p.delete('semester');
        p.delete('snapshot');
        p.set('from', document.getElementById('usage-stats-trend-from').value);
        p.set('to', document.getElementById('usage-stats-trend-to').value);

        const id = ++trendRequest;
        trendData = null;
        if (data && !data.empty) {
            drawTrend();
        }
        fetch(withParams(config.trendUrl, p), { credentials: 'same-origin' })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(response.status);
                }
                return response.json();
            })
            .then((json) => {
                if (id !== trendRequest) {
                    return;
                }
                trendData = json;
                if (data && !data.empty) {
                    drawTrend();
                }
            })
            .catch((error) => {
                console.error('UsageStats trend:', error);
                document.getElementById('usage-stats-trend').innerHTML =
                    '<p class="usage-stats-empty">Die Entwicklung konnte nicht geladen werden.</p>';
            });
    }

    /* ---------- rendering ---------- */

    function render() {
        if (!data) {
            return;
        }
        const status = document.getElementById('usage-stats-status');
        const board = document.getElementById('usage-stats-board');
        status.classList.remove('is-loading');
        board.classList.remove('is-busy');
        if (data.empty) {
            status.hidden = false;
            status.textContent = 'Für diese Auswahl gibt es keine Veranstaltungen. Wählen Sie andere Typen, '
                + 'eine andere Fakultät oder ein anderes Semester.';
            board.classList.add('usage-stats-is-empty');
            board.querySelectorAll('.usage-stats-kpis, .usage-stats-grid, .usage-stats-table').forEach((el) => {
                el.hidden = true;
            });
            return;
        }
        status.hidden = true;
        board.querySelectorAll('.usage-stats-kpis, .usage-stats-grid, .usage-stats-table').forEach((el) => {
            el.hidden = false;
        });

        data.tools.forEach((t) => {
            t.rate = t.total ? t.activated / t.total : 0;
        });
        data.tools.sort((a, b) => b.rate - a.rate);

        setupTrendTools();
        drawKpis();
        drawBars();
        drawTrendPicker();
        drawTrend();
        drawHeat();
        drawDefaults();
        drawDepth();
        drawTable();
    }

    function drawKpis() {
        const depth = data.depth;
        const courses = data.course_count;
        const avg = courses ? depth.reduce((s, d) => s + d.tool_count * d.courses, 0) / courses : 0;
        const none = depth.filter((d) => d.tool_count === 0).reduce((s, d) => s + d.courses, 0);
        const movers = data.tools
            .filter((t) => t.previous_rate !== null)
            .map((t) => ({ t, d: t.rate - t.previous_rate }))
            .sort((a, b) => b.d - a.d);
        const top = movers[0];

        const items = [
            ['Veranstaltungen', num(courses), data.semester.name],
            ['Ø aktivierte Werkzeuge je LV', nf1.format(avg), 'ohne Pflicht-Reiter'],
            ['ohne aktivierte Werkzeuge', pct(courses ? none / courses : 0), num(none) + ' Veranstaltungen'],
            top && top.d > 0
                ? ['stärkster Zuwachs', esc(top.t.name), pp(top.d) + ' ggü. ' + esc(data.previous.name), 'up']
                : ['stärkster Zuwachs', '–', data.previous ? 'kein Zuwachs' : 'kein Vorsemester mit Daten'],
            data.live
                ? ['Stand', 'live', 'berechnet ' + new Date(data.generated_at).toLocaleString('de-DE', {
                    day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit',
                })]
                : ['Stichtag', new Date(data.snapshot_date + 'T00:00:00').toLocaleDateString('de-DE'), 'gespeicherter Snapshot'],
        ];
        document.getElementById('usage-stats-kpis').innerHTML = items.map(([label, value, delta, cls]) =>
            `<div class="usage-stats-kpi"><span class="label">${label}</span><span class="value">${value}</span>`
            + `<span class="delta ${cls ? 'usage-stats-' + cls : ''}">${delta}</span></div>`
        ).join('');
    }

    function drawBars() {
        const box = clear('usage-stats-bars');
        const W = box.clientWidth || 500;
        const rows = data.tools;
        const rh = 24, L = Math.min(130, W * 0.3), R = 110, H = rows.length * rh + 20;
        const svg = el('svg', { width: W, height: H, role: 'img', 'aria-label': 'Aktivierungsquote je Werkzeug' }, box);
        const x = (v) => L + v * (W - L - R);

        [0, 0.25, 0.5, 0.75, 1].forEach((t) => {
            el('line', { x1: x(t), x2: x(t), y1: 0, y2: H - 18, stroke: 'var(--us-grid)' }, svg);
            text(svg, x(t), H - 4, (t * 100) + ' %', { 'text-anchor': 'middle', 'font-size': 10, fill: 'var(--us-ink-3)' });
        });

        rows.forEach((r, i) => {
            const y = i * rh;
            text(svg, L - 8, y + rh / 2 + 4, r.name, { 'text-anchor': 'end' });
            const w = Math.max(2, x(r.rate) - L);
            const known = provided && provided[r.tool] !== undefined;
            const filled = known ? Math.min(provided[r.tool], r.activated) : null;
            if (known) {
                // whole activated bar in light blue = activated but empty, provided part on top in blue
                el('rect', { x: L, y: y + 5, width: w, height: rh - 10, rx: 3, fill: 'var(--us-empty)' }, svg);
                const wp = r.total ? (filled / r.total) * (W - L - R) : 0;
                if (wp > 0) {
                    el('rect', { x: L, y: y + 5, width: Math.max(2, wp), height: rh - 10, rx: 3, fill: 'var(--us-s1)' }, svg);
                }
            } else {
                el('rect', { x: L, y: y + 5, width: w, height: rh - 10, rx: 3, fill: 'var(--us-s1)' }, svg);
            }
            text(svg, L + w + 6, y + rh / 2 + 4, pct(r.rate), { fill: 'var(--us-ink)', 'font-weight': 600 });
            let delta = null;
            if (r.previous_rate !== null) {
                delta = r.rate - r.previous_rate;
                text(svg, L + w + 46, y + rh / 2 + 4, pp(delta), {
                    'font-size': 11,
                    fill: delta > 0.003 ? 'var(--us-good)' : delta < -0.003 ? 'var(--us-bad)' : 'var(--us-ink-3)',
                });
            }
            hover(el('rect', { x: 0, y, width: W, height: rh, fill: 'transparent' }, svg), () =>
                `<b>${esc(r.name)}</b><br>aktiviert: ${pct1(r.rate)} · ${num(r.activated)} von ${num(r.total)} Veranstaltungen`
                + (known
                    ? `<br>davon mit Inhalten: ${num(filled)} (${pct1(r.total ? filled / r.total : 0)})`
                      + `<br>aktiviert, aber leer: ${num(r.activated - filled)}`
                    : '')
                + (delta !== null ? `<br>${pp(delta)} ggü. ${esc(data.previous.name)}` : '')
            );
        });

        const legend = document.getElementById('usage-stats-bars-legend');
        if (providedState === 'done') {
            legend.innerHTML = '<span><i class="usage-stats-sw usage-stats-c1"></i>aktiviert, mit Inhalten (bereitgestellt)</span>'
                + '<span><i class="usage-stats-sw usage-stats-sw-empty"></i>aktiviert, aber leer</span>'
                + '<span>Werkzeuge ohne Kriterium (z. B. Plugins) nur einfarbig</span>';
        } else if (providedState === 'loading') {
            legend.innerHTML = '<span class="usage-stats-pending">Anteil mit Inhalten wird berechnet …</span>';
        } else if (providedState === 'snapshot') {
            legend.innerHTML = '<span>Leere Werkzeuge sind nur im aktuellen Stand (live) erkennbar, nicht in gespeicherten Snapshots.</span>';
        } else if (providedState === 'error') {
            legend.innerHTML = '<span>Der Anteil mit Inhalten konnte nicht berechnet werden.</span>';
        } else {
            legend.innerHTML = '';
        }
    }

    function setupTrendTools() {
        const available = data.tools.map((t) => t.tool);
        trend.tools = trend.tools.filter((t) => available.includes(t));
        Object.keys(trend.slots).forEach((t) => {
            if (!trend.tools.includes(t)) {
                delete trend.slots[t];
            }
        });
        if (!trend.tools.length) {
            const preferred = DEFAULT_TREND.filter((t) => available.includes(t));
            const rest = available.filter((t) => !preferred.includes(t));
            trend.tools = preferred.concat(rest).slice(0, 4);
            trend.slots = {};
            trend.tools.forEach((t, i) => {
                trend.slots[t] = i;
            });
        }
    }

    function drawTrendPicker() {
        const box = clear('usage-stats-trend-picker');
        data.tools.slice().sort((a, b) => a.name.localeCompare(b.name, 'de')).forEach((t) => {
            const on = trend.tools.includes(t.tool);
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'usage-stats-chip';
            button.setAttribute('aria-pressed', on);
            button.innerHTML = (on ? `<i class="usage-stats-dot" style="background:${SERIES[trend.slots[t.tool]]}"></i>` : '')
                + esc(t.name);
            button.addEventListener('click', () => {
                if (on) {
                    if (trend.tools.length > 1) {
                        trend.tools = trend.tools.filter((x) => x !== t.tool);
                        delete trend.slots[t.tool];
                    }
                } else if (trend.tools.length < MAX_TREND_TOOLS) {
                    const used = Object.values(trend.slots);
                    let slot = 0;
                    while (used.includes(slot)) {
                        slot++;
                    }
                    trend.slots[t.tool] = slot;
                    trend.tools.push(t.tool);
                }
                drawTrendPicker();
                drawTrend();
            });
            box.appendChild(button);
        });
    }

    function drawTrend() {
        const box = clear('usage-stats-trend');
        const legend = document.getElementById('usage-stats-trend-legend');
        const note = document.getElementById('usage-stats-trend-note');
        if (!trendData) {
            box.innerHTML = '<p class="usage-stats-empty">Entwicklung wird geladen …</p>';
            legend.innerHTML = '';
            note.hidden = true;
            return;
        }

        const semesters = trendData.semesters;
        const W = box.clientWidth || 500, H = 260, L = 44, T = 12, B = 28;
        const R = trend.tools.length <= 4 ? 100 : 40;
        const names = Object.fromEntries(data.tools.map((t) => [t.tool, t.name]));
        const index = {};
        const totals = {};
        trendData.rows.forEach((r) => {
            index[r.semester_id + '|' + r.tool] = r;
            totals[r.semester_id] = Math.max(totals[r.semester_id] || 0, r.total);
        });
        const series = trend.tools.map((tool) => ({
            tool,
            name: names[tool] || tool,
            color: SERIES[trend.slots[tool]],
            values: semesters.map((s) => {
                const r = index[s.id + '|' + tool];
                return r && r.total ? r.activated / r.total : null;
            }),
        }));
        // past semester without snapshot: computed from today's state of its courses
        const approx = semesters.map((s) => s.source === 'live' && s.past);
        note.hidden = !approx.some(Boolean);

        if (semesters.length < 2) {
            box.innerHTML = '<p class="usage-stats-empty">Wählen Sie mindestens zwei Semester für die Entwicklung.</p>';
            legend.innerHTML = '';
            return;
        }

        const max = Math.max(0.1, ...series.flatMap((s) => s.values.filter((v) => v !== null)));
        const top = Math.min(1, Math.ceil(max * 10) / 10);
        const svg = el('svg', { width: W, height: H, role: 'img', 'aria-label': 'Entwicklung der Aktivierungsquote' }, box);
        const step = (W - L - R) / (semesters.length - 1);
        const x = (i) => L + i * step;
        const y = (v) => T + (1 - v / top) * (H - T - B);
        const current = semesters.findIndex((s) => s.id === data.semester.id);

        for (let i = 0; i <= 4; i++) {
            const t = top * i / 4;
            el('line', { x1: L, x2: W - R, y1: y(t), y2: y(t), stroke: 'var(--us-grid)' }, svg);
            text(svg, L - 6, y(t) + 4, Math.round(t * 100) + ' %', { 'text-anchor': 'end', 'font-size': 10, fill: 'var(--us-ink-3)' });
        }
        const every = Math.ceil(semesters.length / Math.max(1, Math.floor((W - L - R) / 80)));
        semesters.forEach((s, i) => {
            if (i % every === 0 || i === current || i === semesters.length - 1) {
                text(svg, x(i), H - 8, s.name, {
                    'text-anchor': 'middle', 'font-size': 10,
                    fill: i === current ? 'var(--us-ink)' : 'var(--us-ink-3)', 'font-weight': i === current ? 600 : 400,
                });
            }
        });
        if (current >= 0) {
            el('line', { x1: x(current), x2: x(current), y1: T, y2: H - B, stroke: 'var(--us-ink-3)', 'stroke-dasharray': '2 3' }, svg);
        }

        series.forEach((s) => {
            let d = '';
            s.values.forEach((v, i) => {
                if (v !== null) {
                    d += (d && s.values[i - 1] !== null ? 'L' : 'M') + x(i) + ',' + y(v);
                }
            });
            el('path', { d, fill: 'none', stroke: s.color, 'stroke-width': 2, 'stroke-linejoin': 'round' }, svg);
            s.values.forEach((v, i) => {
                if (v !== null) {
                    el('circle', {
                        cx: x(i), cy: y(v), r: i === current ? 4.5 : 3.5,
                        fill: approx[i] ? 'var(--white, #fff)' : s.color,
                        stroke: approx[i] ? s.color : 'var(--white, #fff)',
                        'stroke-width': 2,
                    }, svg);
                }
            });
        });

        // direct labels at the last value, pushed apart so they don't overlap
        const ends = series
            .map((s) => {
                const last = s.values.map((v, i) => [v, i]).filter(([v]) => v !== null).pop();
                return last ? { s, y: y(last[0]), x: x(last[1]) } : null;
            })
            .filter(Boolean)
            .sort((a, b) => a.y - b.y);
        for (let i = 1; i < ends.length; i++) {
            if (ends[i].y - ends[i - 1].y < 13) {
                ends[i].y = ends[i - 1].y + 13;
            }
        }
        // with more series the stacked names no longer match their lines; legend and tooltip remain
        if (series.length <= 4) {
            ends.forEach((e) => text(svg, e.x + 10, e.y + 4, e.s.name, { 'font-size': 11 }));
        }

        const source = (s) => s.source === 'snapshot'
            ? 'Snapshot vom ' + new Date(s.snapshot + 'T00:00:00').toLocaleDateString('de-DE')
            : (s.past ? 'heutiger Stand, kein Snapshot' : 'live');

        const cross = el('line', { y1: T, y2: H - B, stroke: 'var(--us-ink-3)', opacity: 0 }, svg);
        const hit = el('rect', { x: L - step / 2, y: 0, width: W - L - R + step, height: H, fill: 'transparent' }, svg);
        hit.addEventListener('mousemove', (e) => {
            const r = svg.getBoundingClientRect();
            const i = Math.max(0, Math.min(semesters.length - 1, Math.round((e.clientX - r.left - L) / step)));
            cross.setAttribute('x1', x(i));
            cross.setAttribute('x2', x(i));
            cross.setAttribute('opacity', 0.6);
            showTip(e, `<b>${esc(semesters[i].name)}</b> · ${num(totals[semesters[i].id] || 0)} Veranstaltungen`
                + `<br><span style="color:var(--us-ink-3)">${source(semesters[i])}</span><br>` + series
                .slice()
                .sort((a, b) => (b.values[i] ?? -1) - (a.values[i] ?? -1))
                .map((s) => `<i class="usage-stats-sw" style="background:${s.color}"></i> ${esc(s.name)}: `
                    + (s.values[i] === null ? 'keine Daten' : pct1(s.values[i])))
                .join('<br>'));
        });
        hit.addEventListener('mouseleave', () => {
            cross.setAttribute('opacity', 0);
            hideTip();
        });

        legend.innerHTML = series
            .map((s) => `<span><i class="usage-stats-sw" style="background:${s.color}"></i>${esc(s.name)}</span>`)
            .join('');
    }

    function drawHeat() {
        const box = clear('usage-stats-heat');
        const totals = {};
        const cells = {};
        data.matrix.forEach((c) => {
            totals[c.type_id] = Math.max(totals[c.type_id] || 0, c.total);
            cells[c.type_id + '|' + c.tool] = c;
        });
        const types = Object.keys(totals)
            .map(Number)
            .sort((a, b) => totals[b] - totals[a]);

        document.getElementById('usage-stats-heat-sub').textContent =
            'Aktivierungsquote in %, dunkler = häufiger. Typen mit weniger als ' + data.min_cell
            + ' Veranstaltungen werden nicht aufgeschlüsselt.';

        const tools = data.tools;
        const L = 130, T = 40, ch = 26;
        const cw = Math.max(80, Math.min(150, ((box.clientWidth || 700) - L) / Math.max(1, types.length)));
        const W = L + cw * types.length, H = T + ch * tools.length + 4;
        const svg = el('svg', { width: W, height: H, role: 'img', 'aria-label': 'Aktivierungsquote je Werkzeug und Veranstaltungstyp' }, box);

        types.forEach((typeId, j) => {
            const cx = L + j * cw + cw / 2;
            text(svg, cx, 14, config.typeNames[typeId] || ('Typ ' + typeId), { 'text-anchor': 'middle', 'font-size': 11, 'font-weight': 600 });
            text(svg, cx, 30, 'n = ' + num(totals[typeId]), { 'text-anchor': 'middle', 'font-size': 10, fill: 'var(--us-ink-3)' });
        });

        tools.forEach((t, i) => {
            const y = T + i * ch;
            text(svg, L - 8, y + ch / 2 + 4, t.name, { 'text-anchor': 'end' });
            types.forEach((typeId, j) => {
                const c = cells[typeId + '|' + t.tool];
                const x = L + j * cw;
                const value = c && c.activated !== null && c.total ? c.activated / c.total : null;
                const share = value === null ? 0 : Math.round(8 + value * 92);
                el('rect', {
                    x: x + 1, y: y + 1, width: cw - 2, height: ch - 2, rx: 3,
                    fill: value === null ? 'var(--us-grid)' : `color-mix(in oklab, var(--us-s1) ${share}%, var(--white, #fff))`,
                }, svg);
                text(svg, x + cw / 2, y + ch / 2 + 4, value === null ? '–' : pct(value), {
                    'text-anchor': 'middle', 'font-size': 11,
                    fill: share > 58 ? '#fff' : 'var(--us-ink)',
                });
                hover(el('rect', { x, y, width: cw, height: ch, fill: 'transparent' }, svg), () =>
                    `<b>${esc(t.name)}</b> in <b>${esc(config.typeNames[typeId] || typeId)}</b><br>`
                    + (value === null
                        ? `zu wenige Veranstaltungen (${num(c ? c.total : 0)})`
                        : `${pct1(value)} · ${num(c.activated)} von ${num(c.total)} Veranstaltungen`)
                );
            });
        });
    }

    function drawDefaults() {
        const box = clear('usage-stats-defaults');
        const W = box.clientWidth || 500;
        const rows = data.tools.map((t) => ({
            t,
            kept: t.default_on_activated,
            added: t.activated - t.default_on_activated,
            removed: t.default_on - t.default_on_activated,
        })).filter((r) => r.kept + r.added + r.removed > 0);

        if (!rows.length) {
            box.innerHTML = '<p class="usage-stats-empty">Keine Werte für diese Auswahl.</p>';
            return;
        }

        const rh = 24, L = Math.min(130, W * 0.3), R = 50, H = rows.length * rh + 4;
        const max = Math.max(...rows.map((r) => r.kept + r.added + r.removed));
        const svg = el('svg', { width: W, height: H, role: 'img', 'aria-label': 'Abweichung von der Voreinstellung' }, box);
        const sx = (v) => v / max * (W - L - R);

        rows.forEach((r, i) => {
            const y = i * rh;
            text(svg, L - 8, y + rh / 2 + 4, r.t.name, { 'text-anchor': 'end' });
            let x = L;
            [[r.kept, 'var(--us-s1)'], [r.added, 'var(--us-s2)'], [r.removed, 'var(--us-neutral)']].forEach(([v, color]) => {
                if (v > 0) {
                    const w = Math.max(1, sx(v));
                    el('rect', { x, y: y + 5, width: Math.max(1, w - 2), height: rh - 10, rx: 2, fill: color }, svg);
                    x += w;
                }
            });
            hover(el('rect', { x: 0, y, width: W, height: rh, fill: 'transparent' }, svg), () =>
                `<b>${esc(r.t.name)}</b><br>voreingestellt und aktiv: ${num(r.kept)}<br>`
                + `zugeschaltet: ${num(r.added)}<br>voreingestellt, aber abgeschaltet: ${num(r.removed)}`
            );
        });
    }

    function drawDepth() {
        const box = clear('usage-stats-depth');
        const W = box.clientWidth || 500, H = 250, L = 48, R = 8, T = 10, B = 40;
        const counts = {};
        data.depth.forEach((d) => {
            counts[d.tool_count] = d.courses;
        });
        const maxCount = Math.max(0, ...data.depth.map((d) => d.tool_count));
        const bins = [];
        for (let k = 0; k <= maxCount; k++) {
            bins.push({ label: String(k), value: counts[k] || 0, zero: k === 0 });
        }

        const max = Math.max(1, ...bins.map((b) => b.value));
        const svg = el('svg', { width: W, height: H, role: 'img', 'aria-label': 'Verteilung der Anzahl aktivierter Werkzeuge' }, box);
        const bw = (W - L - R) / bins.length;
        const y = (v) => T + (1 - v / max) * (H - T - B);
        const magnitude = Math.pow(10, Math.floor(Math.log10(max)));
        const tick = max / magnitude > 5 ? magnitude * 2 : max / magnitude > 2 ? magnitude : Math.max(1, magnitude / 2);

        for (let t = 0; t <= max; t += tick) {
            el('line', { x1: L, x2: W - R, y1: y(t), y2: y(t), stroke: 'var(--us-grid)' }, svg);
            text(svg, L - 6, y(t) + 4, num(t), { 'text-anchor': 'end', 'font-size': 10, fill: 'var(--us-ink-3)' });
        }
        bins.forEach((b, i) => {
            const x = L + i * bw + 1;
            const w = Math.max(2, bw - 4);
            const top = y(b.value);
            if (b.value > 0) {
                const r = Math.min(4, w / 2, H - B - top);
                el('path', {
                    d: `M${x},${H - B} V${top + r} q0,-${r} ${r},-${r} h${w - 2 * r} q${r},0 ${r},${r} V${H - B} Z`,
                    fill: b.zero ? 'var(--us-neutral)' : 'var(--us-s1)',
                }, svg);
            }
            text(svg, x + w / 2, H - B + 15, b.label, { 'text-anchor': 'middle', 'font-size': 11 });
            hover(el('rect', { x: L + i * bw, y: T, width: bw, height: H - T - B, fill: 'transparent' }, svg), () =>
                `<b>${b.label} Werkzeuge</b><br>${num(b.value)} Veranstaltungen (${pct1(b.value / data.course_count)})`
            );
        });
        text(svg, L + (W - L - R) / 2, H - 6, 'Anzahl aktivierter Werkzeuge je Veranstaltung', {
            'text-anchor': 'middle', 'font-size': 11, fill: 'var(--us-ink-3)',
        });
    }

    function drawTable() {
        const body = document.querySelector('#usage-stats-table tbody');
        body.innerHTML = data.tools.map((t) => {
            const delta = t.previous_rate === null ? '–' : pp(t.rate - t.previous_rate);
            const filled = provided && provided[t.tool] !== undefined ? num(Math.min(provided[t.tool], t.activated)) : '–';
            return `<tr><td>${esc(t.name)}</td>`
                + `<td class="number">${num(t.activated)} / ${num(t.total)}</td>`
                + `<td class="number">${pct1(t.rate)}</td>`
                + `<td class="number">${filled}</td>`
                + `<td class="number">${delta}</td>`
                + `<td class="number">${num(t.default_on)}</td>`
                + `<td class="number">${num(t.default_on - t.default_on_activated)}</td>`
                + `<td class="number">${num(t.activated - t.default_on_activated)}</td>`
                + `<td class="number">${num(t.hidden)}</td>`
                + `<td class="number">${num(t.renamed)}</td></tr>`;
        }).join('');
    }

    /* ---------- helpers ---------- */

    function clear(id) {
        const box = document.getElementById(id);
        box.innerHTML = '';
        return box;
    }

    function el(name, attrs, parent) {
        const node = document.createElementNS(NS, name);
        Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v));
        if (parent) {
            parent.appendChild(node);
        }
        return node;
    }

    function text(parent, x, y, content, attrs) {
        const node = el('text', Object.assign({ x, y, fill: 'var(--us-ink-2)', 'font-size': 12 }, attrs || {}), parent);
        node.textContent = content;
        return node;
    }

    function hover(node, html) {
        node.addEventListener('mousemove', (e) => showTip(e, html()));
        node.addEventListener('mouseleave', hideTip);
    }

    function showTip(e, html) {
        tip.innerHTML = html;
        tip.hidden = false;
        const r = tip.getBoundingClientRect();
        let x = e.clientX + 14, y = e.clientY + 14;
        if (x + r.width > window.innerWidth - 8) {
            x = e.clientX - r.width - 14;
        }
        if (y + r.height > window.innerHeight - 8) {
            y = e.clientY - r.height - 14;
        }
        tip.style.left = x + 'px';
        tip.style.top = y + 'px';
    }

    function hideTip() {
        tip.hidden = true;
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
