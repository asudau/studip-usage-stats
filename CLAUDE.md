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

## Constraints

- Privacy: aggregates only, no course or person ids in the snapshot tables. Breakdowns by type
  hide cells with fewer than `StatsRepository::MIN_CELL` (5) courses.
- Courses without semester assignment (unlimited courses, study groups) are not in the snapshots.
- Plugin class is `AdministrationPlugin` (loaded only for admins by `PluginEngine`); navigation
  is added only for root.
- Code style as in the other elan-ev plugins: German msgids, 4 spaces, single quotes, 120 cols.

## Development setup

- Repo `/home/asudau/projects/studip-usage-stats`, symlinked to
  `studip/public/plugins_packages/elan-ev/UsageStats`. Stud.IP core at `/home/asudau/projects/studip`.
- Register/migrate: `cli/studip plugin:register public/plugins_packages/elan-ev/UsageStats`,
  `cli/studip plugin:migrate UsageStats`, `cli/studip plugin:activate UsageStats`.
- The cronjob is registered by file path relative to the Stud.IP root (via the plugin's
  registered path, because `__DIR__` resolves the symlink).
- Package: `dev/build-zip.sh` builds the ZIP from HEAD.
