# CLAUDE.md

Guidance for Claude Code when working on this plugin.

## What this is

**UsageStats** ("Nutzungsstatistik Werkzeuge") is a Stud.IP administration plugin. Under
*Admin → Admin-Plugins → Nutzungsstatistik* it shows root which tools (Wiki, Forum, Courseware,
Aufgaben, …) lecturers activate in their courses, filterable by semester, snapshot date, faculty,
visibility and course type.

## How it works

- **Live by default:** the dashboard computes the numbers of the selected semester directly from
  `tools_activated` (`lib/Aggregator.php`). Stored snapshots are selectable as "Stichtag". The
  previous-semester comparison uses that semester's latest snapshot, live if it has none.
- Trend (`trend` action, own range "Von/Bis", default the 6 semesters up to the current one):
  current and future semesters live, past semesters their latest snapshot; past semesters without
  a snapshot are computed from today's state of their courses and drawn as hollow points. Up to 8
  tools (8-colour palette in fixed order); direct line labels only up to 4.
- `cronjobs/usage_stats_snapshot.php` (`UsageStatsSnapshotJob`) stores the same aggregation
  (`Aggregator::toolsQuery()`/`depthQuery()`) into
  `usage_stats_tools` and `usage_stats_depth`, weekly on Monday 03:30. Only counts, grouped by
  snapshot date, semester, `sem_type_id`, faculty of the home institute, `visible` and tool class
  name. Same-day reruns replace that day's rows. Needed because `tools_activated` only holds the
  current state (deactivating deletes the row).
- Courses of **all** classes/types are stored; which types count as "official courses" is chosen
  in the dashboard. The classes and types come from the instance (`SemClass::getClasses()`), the
  default selection is the config `USAGE_STATS_DEFAULT_TYPES` (saved from the dashboard).
- `controllers/dashboard.php`: `index` (page), `data` (JSON for the current filter), `export`
  (CSV), `snapshot` and `save_defaults` (POST, CSRF-checked). Root only.
- `lib/StatsRepository.php` reads live or snapshot rows (same columns), `lib/ToolNames.php` maps
  class names to labels.
- `assets/usage-stats.js` draws all charts as inline SVG, no libraries and no build step.
- **Nutzungstiefe** (tab `/admin/plugins/usage_depth`, `dashboard/depth`, JSON `dashboard/depth_data`):
  `lib/DepthCalculator.php` computes per course and tool the highest stage (none, A, B, nm, C1,
  C2, D; pure offers O1–O3) live from the tool tables, following `docs/messkriterien.md`; stages
  C2/D need at least 5 students. `assets/usage-depth.js` draws the stage bars. Not yet: snapshots
  of the depth, per-tool Steckbriefe, group members in Aufgaben, visibility rules in Courseware.
- **Steckbriefe** (`dashboard/tool/<key>`, JSON `dashboard/tool_data/<key>`): one profile class per
  tool in `lib/Profiles/` (base `ToolProfile`, registry `ToolProfile::available()`) returns texts and
  numbers; `views/dashboard/tool.php` + `assets/usage-tool.js` render any profile. All 14 tools have a profile. Offer-only profiles may set `notice`, `stairs_title`, `stairs_sub`; profiles without stages (Teilnehmende) override `hasStages()` to hide the comparison.
  The comparison by type/faculty comes from `DepthCalculator::compare()`. Overview rows link to a
  Steckbrief only when a profile exists; the sidebar shows the others as "(folgt)".
- The filter form is a shared partial (`views/dashboard/_filter.php`) used by all pages; filters in
  the URL (semester, faculty, visible_only, types[]) preselect it, links with `data-keep-filter`
  carry them along.

## Constraints

- Privacy: aggregates only, no course or person ids in the snapshot tables. Breakdowns by type
  hide cells with fewer than `StatsRepository::MIN_CELL` (5) courses.
- Courses without semester assignment (unlimited courses, study groups) are not in the snapshots.
- Plugin class is `AdministrationPlugin` (loaded only for admins by `PluginEngine`); navigation
  is added only for root.
- Code style as in the other elan-ev plugins: German msgids, 4 spaces, single quotes, 120 cols.

## Development setup

- Repo `/home/asudau/projects/studip-usage-stats` (GitHub: asudau/studip-usage-stats, public), symlinked to
  `studip/public/plugins_packages/elan-ev/UsageStats`. Stud.IP core at `/home/asudau/projects/studip`.
- Register/migrate: `cli/studip plugin:register public/plugins_packages/elan-ev/UsageStats`,
  `cli/studip plugin:migrate UsageStats`, `cli/studip plugin:activate UsageStats`.
- The cronjob is registered by file path relative to the Stud.IP root (via the plugin's
  registered path, because `__DIR__` resolves the symlink).
- Package: `dev/build-zip.sh` builds the ZIP from HEAD.
