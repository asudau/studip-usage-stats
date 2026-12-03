/* UsageStats: overview of the usage depth per tool (stacked stage bars).
 * Every tool is requested on its own, so the page can show real progress and
 * fill in the rows as they arrive. */
(function () {
    'use strict';

    const STAGES = {
        none: { label: 'nicht aktiviert', color: 'var(--us-d-none)', dark: false },
        A: { label: 'aktiviert, aber leer', color: 'var(--us-d-a)', dark: false },
        B: { label: 'bereitgestellt', color: 'var(--us-d-b)', dark: false },
        nm: { label: 'Nutzung nicht messbar', color: 'var(--us-d-nm)', dark: false },
        C1: { label: 'erreicht', color: 'var(--us-d-c1)', dark: false },
        C2: { label: 'in der Breite', color: 'var(--us-d-c2)', dark: true },
        D: { label: 'intensiv', color: 'var(--us-d-d)', dark: true },
        O1: { label: 'bereitgestellt', color: 'var(--us-d-o1)', dark: false },
        O2: { label: 'weitgehend', color: 'var(--us-d-o2)', dark: false },
        O3: { label: 'ausführlich', color: 'var(--us-d-o3)', dark: true },
    };
    const USAGE_ORDER = ['none', 'A', 'B', 'nm', 'C1', 'C2', 'D'];
    const OFFER_ORDER = ['none', 'A', 'O1', 'O2', 'O3'];
    const PROVIDED = ['B', 'nm', 'C1', 'C2', 'D', 'O1', 'O2', 'O3'];
    const REACHED = ['C1', 'C2', 'D'];
    const PARALLEL = 3;

    const nf0 = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 0 });
    const nf1 = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 1 });
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[c]);
    const pct = (n, total) => (total ? n / total * 100 : 0);
    const fmtPct = (v) => (v > 0 && v < 1 ? nf1.format(v) : nf0.format(v)) + ' %';

    let form, config;
    let run = 0;
    let currentParams = new URLSearchParams();
    let results = {};

    function init() {
        form = document.querySelector('form[data-usage-stats]');
        if (!form || !document.getElementById('usage-depth-board')) {
            return;
        }
        config = JSON.parse(form.dataset.usageStats);

        form.querySelectorAll('select, input[type=checkbox]').forEach((el) => el.addEventListener('change', load));
        form.querySelectorAll('.usage-stats-toggle-class').forEach((button) => {
            button.addEventListener('click', () => {
                const state = button.dataset.state === '1';
                button.closest('.usage-stats-class').querySelectorAll('input[type=checkbox]').forEach((box) => {
                    box.checked = state;
                });
                load();
            });
        });

        document.getElementById('usage-depth-legend').innerHTML = legend(['none', 'A', 'B', 'C1', 'C2', 'D', 'nm']);
        document.getElementById('usage-depth-legend-offer').innerHTML = legend(['O1', 'O2', 'O3']);

        // placeholder rows in display order, one per tool
        const rowsOf = (kind) => config.tools.filter((t) => t.kind === kind)
            .map((t) => `<div class="usage-depth-row is-pending" data-tool="${esc(t.key)}">`
                + `<span class="usage-depth-name">${esc(t.name)}</span>`
                + `<div class="usage-depth-bar"><div class="usage-depth-placeholder"></div></div>`
                + `<span class="number"></span><span class="number usage-depth-reached"></span></div>`)
            .join('');
        document.getElementById('usage-depth-usage').innerHTML = rowsOf('usage');
        document.getElementById('usage-depth-offer').innerHTML = rowsOf('offer');

        load();
    }

    function legend(keys) {
        return keys.map((k) => `<span><i class="usage-stats-sw usage-depth-sw-${k}" style="background:${STAGES[k].color}"></i>${STAGES[k].label}</span>`).join('');
    }

    function params() {
        const p = new URLSearchParams();
        p.set('semester', form.querySelector('#usage-stats-semester').value);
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

    function fetchTool(p, key) {
        const q = new URLSearchParams(p);
        q.set('tool', key);
        const url = config.depthUrl + (config.depthUrl.includes('?') ? '&' : '?') + q.toString();
        return fetch(url, { credentials: 'same-origin' }).then((response) => {
            if (!response.ok) {
                throw new Error(response.status);
            }
            return response.json();
        });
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

        currentParams = p;
        const id = ++run;
        results = {};
        const queue = config.tools.map((t) => t.key);
        const count = queue.length;
        let done = 0;

        document.getElementById('usage-depth-status').hidden = true;
        document.getElementById('usage-depth-content').hidden = false;
        document.querySelectorAll('.usage-depth-row[data-tool]').forEach((row) => row.classList.add('is-pending'));
        progress(0, count);

        const next = () => {
            if (id !== run || !queue.length) {
                return Promise.resolve();
            }
            const key = queue.shift();
            return fetchTool(p, key)
                .then((data) => {
                    if (id !== run) {
                        return;
                    }
                    if (data.empty) {
                        showEmpty();
                        run++;
                        return;
                    }
                    results[key] = data;
                    if (done === 0) {
                        document.getElementById('usage-depth-lede').textContent =
                            'Jeder Balken zeigt alle ' + nf0.format(data.course_count) + ' Veranstaltungen im '
                            + data.semester.name + ', aufgeteilt nach der höchsten erreichten Stufe. '
                            + 'Je dunkler, desto tiefer die Nutzung.';
                    }
                    if (data.tool) {
                        renderRow(data.tool);
                    } else if (data.groups) {
                        renderGroups(data.groups);
                    }
                    done++;
                    progress(done, count);
                    if (done === count) {
                        finish();
                    }
                })
                .then(next);
        };

        const workers = [];
        for (let i = 0; i < PARALLEL; i++) {
            workers.push(next());
        }
        Promise.all(workers).catch((error) => {
            if (id !== run) {
                return;
            }
            console.error('UsageStats depth:', error);
            document.getElementById('usage-depth-progress').hidden = true;
            const status = document.getElementById('usage-depth-status');
            status.hidden = false;
            status.textContent = 'Die Daten konnten nicht vollständig geladen werden. Bitte laden Sie die Seite neu.';
        });
    }

    function progress(done, count) {
        const box = document.getElementById('usage-depth-progress');
        const bar = document.getElementById('usage-depth-progress-bar');
        box.hidden = done >= count;
        bar.max = count;
        bar.value = done;
        document.getElementById('usage-depth-progress-label').textContent =
            'Nutzungstiefe wird berechnet: ' + done + ' von ' + count + ' Werkzeugen';
    }

    function showEmpty() {
        document.getElementById('usage-depth-progress').hidden = true;
        document.getElementById('usage-depth-content').hidden = true;
        const status = document.getElementById('usage-depth-status');
        status.hidden = false;
        status.textContent = 'Für diese Auswahl gibt es keine Veranstaltungen. Wählen Sie andere Typen, '
            + 'eine andere Fakultät oder ein anderes Semester.';
    }

    /** All rows are in: sort the usage tools by how often they are provided, fill the table. */
    function finish() {
        const container = document.getElementById('usage-depth-usage');
        const rows = Array.from(container.children);
        rows.sort((a, b) => Number(b.dataset.sort || 0) - Number(a.dataset.sort || 0));
        rows.forEach((row) => container.appendChild(row));

        table(config.tools.map((t) => results[t.key] && results[t.key].tool).filter(Boolean));
    }

    function sum(tool, keys) {
        return keys.reduce((s, k) => s + (tool.dist[k] || 0), 0);
    }

    function renderRow(tool) {
        const row = document.querySelector(`.usage-depth-row[data-tool="${tool.key}"]`);
        if (!row) {
            return;
        }
        const order = tool.kind === 'offer' ? OFFER_ORDER : USAGE_ORDER;
        const total = tool.total;
        const segs = order.filter((k) => tool.dist[k] > 0).map((k) => {
            const n = tool.dist[k];
            const p = pct(n, total);
            const st = STAGES[k];
            return `<div class="usage-depth-seg" style="flex:0 0 ${p}%;background:${st.color};color:${st.dark ? '#fff' : 'var(--us-ink)'}"`
                + ` title="${esc(st.label)}: ${fmtPct(p)} (${nf0.format(n)} LV)">${p >= 7 ? fmtPct(p) : ''}</div>`;
        }).join('');
        const note = tool.excluded
            ? ` <span class="usage-depth-excluded">(${nf0.format(tool.excluded)} ohne Sitzungstermine ausgenommen)</span>`
            : '';
        const label = order.filter((k) => tool.dist[k]).map((k) => STAGES[k].label + ' ' + nf0.format(tool.dist[k])).join(', ');

        const profile = (config.profiles || {})[tool.key];
        const name = profile
            ? `<a class="usage-depth-link" href="${esc(profile + (profile.includes('?') ? '&' : '?') + currentParams.toString())}">${esc(tool.name)} ›</a>`
            : esc(tool.name);
        row.dataset.sort = String(sum(tool, PROVIDED) / (total || 1));
        row.classList.toggle('has-profile', !!profile);
        row.innerHTML = `<span class="usage-depth-name">${name}${note}</span>`
            + `<div class="usage-depth-bar" role="img" aria-label="${esc(tool.name)}: ${esc(label)}">${segs}</div>`
            + `<span class="number">${fmtPct(pct(sum(tool, PROVIDED), total))}</span>`
            + `<span class="number usage-depth-reached">${tool.kind === 'offer' ? '' : fmtPct(pct(sum(tool, REACHED), total))}</span>`;
        row.classList.remove('is-pending');
    }

    function renderGroups(g) {
        document.getElementById('usage-depth-groups').innerHTML = g.courses
            ? (config.profiles && config.profiles.participants
                ? `<a class="usage-depth-link" href="${esc(config.profiles.participants + (config.profiles.participants.includes('?') ? '&' : '?') + currentParams.toString())}"><strong>Teilnehmende ›</strong></a>`
                : `<strong>Teilnehmende</strong>`)
              + `<span>Gruppen in ${fmtPct(pct(g.with_groups, g.courses))} der Veranstaltungen</span>`
              + `<span>Selbsteintrag erlaubt: ${fmtPct(pct(g.with_selfassign, g.courses))}</span>`
              + `<span>mit begrenzter Gruppengröße: ${fmtPct(pct(g.with_size, g.courses))}</span>`
            : '';
    }

    function table(tools) {
        const cols = ['none', 'A', 'B', 'nm', 'C1', 'C2', 'D', 'O1', 'O2', 'O3'];
        const head = ['Werkzeug'].concat(cols.map((k) => STAGES[k].label + (k.startsWith('O') ? ' (Angebot)' : '')));
        const t = document.getElementById('usage-depth-table');
        t.querySelector('thead').innerHTML = '<tr>' + head.map((h, i) => `<th${i ? ' class="number"' : ''}>${esc(h)}</th>`).join('') + '</tr>';
        t.querySelector('tbody').innerHTML = tools.map((tool) => '<tr><td>' + esc(tool.name) + '</td>'
            + cols.map((k) => `<td class="number">${tool.dist[k] === undefined ? '–' : nf0.format(tool.dist[k])}</td>`).join('')
            + '</tr>').join('');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
