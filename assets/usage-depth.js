/* UsageStats: overview of the usage depth per tool (stacked stage bars). */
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

    const nf0 = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 0 });
    const nf1 = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 1 });
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[c]);
    const pct = (n, total) => (total ? n / total * 100 : 0);
    const fmtPct = (v) => (v > 0 && v < 1 ? nf1.format(v) : nf0.format(v)) + ' %';

    let form, config, request = 0;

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
        load();
    }

    function legend(keys) {
        return keys.map((k) => `<span><i class="usage-stats-sw usage-depth-sw-${k}" style="background:${STAGES[k].color}"></i>${STAGES[k].label}</span>`).join('');
    }

    function params() {
        const p = new URLSearchParams();
        p.set('semester', form.querySelector('#usage-stats-semester').value);
        p.set('faculty', form.querySelector('#usage-stats-faculty').value);
        p.set('visible_only', form.querySelector('#usage-stats-visible').value);
        form.querySelectorAll('input[name="types[]"]:checked').forEach((box) => p.append('types[]', box.value));
        return p;
    }

    function load() {
        const p = params();
        const types = p.getAll('types[]');
        const total = form.querySelectorAll('input[name="types[]"]').length;
        document.getElementById('usage-stats-type-summary').textContent =
            types.length === total ? 'alle ' + total + ' ausgewählt' : types.length + ' von ' + total + ' ausgewählt';

        const status = document.getElementById('usage-depth-status');
        status.hidden = false;
        status.textContent = 'Daten werden berechnet …';

        const id = ++request;
        const url = config.depthUrl + (config.depthUrl.includes('?') ? '&' : '?') + p.toString();
        fetch(url, { credentials: 'same-origin' })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(response.status);
                }
                return response.json();
            })
            .then((data) => {
                if (id === request) {
                    render(data);
                }
            })
            .catch((error) => {
                console.error('UsageStats depth:', error);
                status.hidden = false;
                status.textContent = 'Die Daten konnten nicht geladen oder angezeigt werden. Bitte laden Sie die Seite neu.';
            });
    }

    function render(data) {
        const status = document.getElementById('usage-depth-status');
        const content = document.getElementById('usage-depth-content');
        if (data.empty) {
            content.hidden = true;
            status.hidden = false;
            status.textContent = 'Für diese Auswahl gibt es keine Veranstaltungen. Wählen Sie andere Typen, '
                + 'eine andere Fakultät oder ein anderes Semester.';
            return;
        }
        status.hidden = true;
        content.hidden = false;

        document.getElementById('usage-depth-lede').textContent =
            'Jeder Balken zeigt alle ' + nf0.format(data.course_count) + ' Veranstaltungen im ' + data.semester.name
            + ', aufgeteilt nach der höchsten erreichten Stufe. Je dunkler, desto tiefer die Nutzung.';

        const usage = data.tools.filter((t) => t.kind === 'usage');
        const offer = data.tools.filter((t) => t.kind === 'offer');
        const sortKey = (t) => -sum(t, PROVIDED);
        usage.sort((a, b) => sortKey(a) - sortKey(b));

        document.getElementById('usage-depth-usage').innerHTML = usage.map((t) => row(t, USAGE_ORDER, true)).join('');
        document.getElementById('usage-depth-offer').innerHTML = offer.map((t) => row(t, OFFER_ORDER, false)).join('');

        const g = data.groups;
        document.getElementById('usage-depth-groups').innerHTML = g.courses
            ? `<strong>Teilnehmende</strong>`
              + `<span>Gruppen in ${fmtPct(pct(g.with_groups, g.courses))} der Veranstaltungen</span>`
              + `<span>Selbsteintrag erlaubt: ${fmtPct(pct(g.with_selfassign, g.courses))}</span>`
              + `<span>mit begrenzter Gruppengröße: ${fmtPct(pct(g.with_size, g.courses))}</span>`
            : '';

        table(data.tools);
    }

    function sum(tool, keys) {
        return keys.reduce((s, k) => s + (tool.dist[k] || 0), 0);
    }

    function row(tool, order, withReached) {
        const total = tool.total;
        const segs = order.filter((k) => tool.dist[k] !== undefined && tool.dist[k] > 0).map((k) => {
            const n = tool.dist[k];
            const p = pct(n, total);
            const st = STAGES[k];
            return `<div class="usage-depth-seg usage-depth-seg-${k}" style="flex:0 0 ${p}%;background:${st.color};color:${st.dark ? '#fff' : 'var(--us-ink)'}"`
                + ` title="${esc(st.label)}: ${fmtPct(p)} (${nf0.format(n)} LV)">${p >= 7 ? fmtPct(p) : ''}</div>`;
        }).join('');
        const provided = fmtPct(pct(sum(tool, PROVIDED), total));
        const reached = withReached ? fmtPct(pct(sum(tool, REACHED), total)) : '';
        const note = tool.excluded ? ` <span class="usage-depth-excluded">(${nf0.format(tool.excluded)} ohne Sitzungstermine ausgenommen)</span>` : '';
        return `<div class="usage-depth-row">`
            + `<span class="usage-depth-name">${esc(tool.name)}${note}</span>`
            + `<div class="usage-depth-bar" role="img" aria-label="${esc(tool.name)}: ${esc(order.map((k) => tool.dist[k] ? STAGES[k].label + ' ' + nf0.format(tool.dist[k]) : '').filter(Boolean).join(', '))}">${segs}</div>`
            + `<span class="number">${provided}</span><span class="number usage-depth-reached">${reached}</span></div>`;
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
