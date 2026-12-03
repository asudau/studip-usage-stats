/* UsageStats: Steckbrief of one tool (criteria, comparison and figures). */
(function () {
    'use strict';

    const COLORS = {
        none: 'var(--us-d-none)', A: 'var(--us-d-a)', B: 'var(--us-d-b)', nm: 'var(--us-d-nm)',
        Bplus: 'var(--us-d-b)', C1: 'var(--us-d-c1)', C2: 'var(--us-d-c2)', D: 'var(--us-d-d)',
        O1: 'var(--us-d-o1)', O2: 'var(--us-d-o2)', O3: 'var(--us-d-o3)',
    };
    const LABELS = {
        none: 'nicht aktiviert', A: 'aktiviert, aber leer', B: 'bereitgestellt', nm: 'Nutzung nicht messbar',
        C1: 'erreicht', C2: 'in der Breite', D: 'intensiv', O1: 'bereitgestellt', O2: 'weitgehend', O3: 'ausführlich',
    };
    const DARK = { C2: true, D: true, O3: true };
    const MIX_COLORS = {
        text: 'var(--us-d-b)', media: 'var(--us-d-c1)', material: '#e6c79c',
        active: 'var(--us-d-d)', light: 'var(--us-d-c2)', other: 'var(--us-d-a)',
    };

    const nf0 = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 0 });
    const nf1 = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 1 });
    const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[c]);
    const fmtPct = (v) => (v > 0 && v < 1 ? nf1.format(v) : nf0.format(v)) + ' %';

    let form, config, data, compareBy = 'types', request = 0;

    function init() {
        form = document.querySelector('form[data-usage-stats]');
        if (!form || !document.getElementById('usage-tool-board')) {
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
        document.querySelectorAll('.usage-tool-switch button').forEach((button) => {
            button.addEventListener('click', () => {
                compareBy = button.dataset.compare;
                renderComparison();
            });
        });
        load();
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

    /** Links to the overview and other Steckbriefe carry the current filter. */
    function keepFilter(p) {
        document.querySelectorAll('a[data-keep-filter]').forEach((a) => {
            const base = a.getAttribute('href').split('?')[0];
            const own = new URLSearchParams(a.getAttribute('href').split('?')[1] || '');
            const lists = ['types[]', 'faculties[]'];
            p.forEach((value, key) => {
                if (!lists.includes(key)) {
                    own.set(key, value);
                }
            });
            lists.forEach((key) => {
                own.delete(key);
                p.getAll(key).forEach((v) => own.append(key, v));
            });
            a.setAttribute('href', base + '?' + own.toString());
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
        keepFilter(p);

        const loading = document.getElementById('usage-tool-loading');
        const content = document.getElementById('usage-tool-content');
        const status = document.getElementById('usage-tool-status');
        loading.hidden = false;
        status.hidden = true;
        content.classList.add('is-busy');

        const id = ++request;
        const url = config.dataUrl + (config.dataUrl.includes('?') ? '&' : '?') + p.toString();
        fetch(url, { credentials: 'same-origin' })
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
                loading.hidden = true;
                content.classList.remove('is-busy');
                if (json.empty) {
                    content.hidden = true;
                    status.hidden = false;
                    status.textContent = 'Für diese Auswahl gibt es keine Veranstaltungen. Wählen Sie andere Typen, '
                        + 'eine andere Fakultät oder ein anderes Semester.';
                    return;
                }
                data = json;
                content.hidden = false;
                render();
            })
            .catch((error) => {
                console.error('UsageStats tool:', error);
                loading.hidden = true;
                status.hidden = false;
                status.textContent = 'Die Daten konnten nicht geladen oder angezeigt werden. Bitte laden Sie die Seite neu.';
            });
    }

    function render() {
        const pr = data.profile;
        document.getElementById('usage-tool-intro').textContent = pr.intro;
        const notice = document.getElementById('usage-tool-notice');
        notice.hidden = !pr.notice;
        notice.textContent = pr.notice || '';
        document.getElementById('usage-tool-stairs-title').textContent = pr.stairs_title || 'Stufentreppe';

        document.getElementById('usage-tool-kpis').innerHTML = pr.kpis.map((k) =>
            `<div class="usage-stats-kpi"><span class="label">${esc(k.label)}</span>`
            + `<span class="value">${esc(k.value)}</span><span class="delta">${esc(k.sub)}</span></div>`
        ).join('');

        document.getElementById('usage-tool-stairs-sub').textContent = pr.stairs_sub
            || ('Anzahl Veranstaltungen, die mindestens diese Stufe erreichen (von ' + nf0.format(pr.total)
                + ' im ' + data.semester.name + '). Unter jeder Stufe steht, wann sie erreicht ist.');
        document.getElementById('usage-tool-stairs').innerHTML = pr.stairs.map((s) => {
            const p = pr.total ? s.count / pr.total * 100 : 0;
            return `<div class="usage-tool-stair">`
                + `<span class="usage-tool-side">${esc(s.side)}</span>`
                + `<div class="usage-tool-rule"><strong>${esc(s.label)}</strong><span>${esc(s.rule)}</span>`
                + (s.note ? `<span class="usage-tool-note">${esc(s.note)}</span>` : '') + `</div>`
                + `<div class="usage-tool-track"><div style="width:${Math.max(p, 0.5)}%;background:${COLORS[s.stage] || COLORS.B}"></div></div>`
                + `<span class="number">${nf0.format(s.count)} LV<br><small>${fmtPct(p)}</small></span></div>`;
        }).join('');

        document.getElementById('usage-tool-details').innerHTML = (pr.details || []).map((d) =>
            `<details class="usage-tool-details"><summary>${esc(d.title)}</summary><dl>`
            + d.rows.map((r) => `<dt>${esc(r.name)}</dt><dd>${esc(r.text)}</dd>`).join('')
            + `</dl></details>`
        ).join('');

        renderComparison();

        document.getElementById('usage-tool-panels').innerHTML = pr.panels.map((panel) => {
            const max = Math.max(1, ...panel.bars.map((b) => b.count));
            const body = panel.basis
                ? panel.bars.map((b) => `<div class="usage-tool-hbar"><span>${esc(b.label)}</span>`
                    + `<div class="usage-tool-track small"><div style="width:${b.count / max * 100}%;background:var(--us-d-c2)"></div></div>`
                    + `<span class="number">${nf0.format(b.count)}</span></div>`).join('')
                : `<p class="usage-stats-empty">Keine Veranstaltungen, für die sich das berechnen lässt.</p>`;
            return `<section class="contentbox usage-stats-card"><header><h1>${esc(panel.title)}</h1></header>`
                + `<p class="usage-stats-sub">${esc(panel.sub)} · Basis: ${nf0.format(panel.basis)} LV</p>${body}`
                + `<details class="usage-tool-details"><summary>Wie wird das gemessen?</summary><p>${esc(panel.how)}</p></details>`
                + `</section>`;
        }).join('');

        const mixBox = document.getElementById('usage-tool-mix-box');
        mixBox.hidden = !pr.mix;
        if (pr.mix) {
            document.getElementById('usage-tool-mix-title').textContent = pr.mix.title;
            document.getElementById('usage-tool-mix-sub').textContent = pr.mix.sub;
            const parts = pr.mix.parts.filter((m) => m.share > 0);
            const colorOf = (m) => m.color || MIX_COLORS[m.key];
            document.getElementById('usage-tool-mix').innerHTML = parts.map((m) => {
                const p = m.share * 100;
                const dark = m.dark !== undefined ? m.dark : (m.key === 'active' || m.key === 'light');
                return `<div class="usage-depth-seg" style="flex:0 0 ${p}%;background:${colorOf(m)};color:${dark ? '#fff' : 'var(--us-ink)'}"`
                    + ` title="${esc(m.label)}: ${fmtPct(p)}">${p >= 6 ? fmtPct(p) : ''}</div>`;
            }).join('');
            document.getElementById('usage-tool-mix-legend').innerHTML = pr.mix.parts.map((m) =>
                `<span><i class="usage-stats-sw" style="background:${m.color || MIX_COLORS[m.key]}"></i>${esc(m.label)} ${fmtPct(m.share * 100)}</span>`
            ).join('');
        }

        document.getElementById('usage-tool-facts').innerHTML = pr.facts.map((f) =>
            `<section class="contentbox usage-stats-card"><header><h1>${esc(f.title)}</h1></header><dl class="usage-tool-fact">`
            + f.items.map((i) => `<div><dt>${esc(i.label)}</dt><dd class="number">${esc(i.value)}</dd><dd class="usage-tool-def">${esc(i.def)}</dd></div>`).join('')
            + `</dl></section>`
        ).join('');

        document.getElementById('usage-tool-limits').innerHTML = pr.limits.map((l) =>
            `<li><strong>${esc(l.head)}</strong> ${esc(l.text)}</li>`
        ).join('');
    }

    function renderComparison() {
        if (!data) {
            return;
        }
        document.getElementById('usage-tool-compare-box').hidden = !data.comparison;
        if (!data.comparison) {
            return;
        }
        document.querySelectorAll('.usage-tool-switch button').forEach((b) => {
            b.setAttribute('aria-pressed', b.dataset.compare === compareBy ? 'true' : 'false');
        });
        document.getElementById('usage-tool-compare-sub').textContent = 'Höchste erreichte Stufe je '
            + (compareBy === 'types' ? 'Veranstaltungstyp' : 'Fakultät') + '. Zeilen mit weniger als 5 Veranstaltungen sind ausgeblendet.';

        const rows = data.comparison[compareBy];
        const keys = new Set();
        document.getElementById('usage-tool-compare').innerHTML = rows.map((r) => {
            if (!r.dist) {
                return `<div class="usage-depth-row"><span class="usage-depth-name">${esc(r.name)}</span>`
                    + `<span class="usage-tool-hidden">zu wenige Veranstaltungen, ausgeblendet</span>`
                    + `<span class="number">${nf0.format(r.n)} LV</span><span></span></div>`;
            }
            const order = ['none', 'A', 'B', 'nm', 'C1', 'C2', 'D', 'O1', 'O2', 'O3'];
            const segs = order.filter((k) => r.dist[k] > 0).map((k) => {
                keys.add(k);
                const p = r.dist[k] / r.n * 100;
                return `<div class="usage-depth-seg" style="flex:0 0 ${p}%;background:${COLORS[k]};color:${DARK[k] ? '#fff' : 'var(--us-ink)'}"`
                    + ` title="${esc(LABELS[k])}: ${fmtPct(p)} (${nf0.format(r.dist[k])} LV)">${p >= 8 ? fmtPct(p) : ''}</div>`;
            }).join('');
            return `<div class="usage-depth-row"><span class="usage-depth-name">${esc(r.name)}</span>`
                + `<div class="usage-depth-bar">${segs}</div><span class="number">${nf0.format(r.n)} LV</span><span></span></div>`;
        }).join('');
        document.getElementById('usage-tool-compare-legend').innerHTML = Array.from(keys).map((k) =>
            `<span><i class="usage-stats-sw" style="background:${COLORS[k]}"></i>${LABELS[k]}</span>`
        ).join('');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
