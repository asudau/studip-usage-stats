<?php

use ElanEv\UsageStats\DepthCalculator;
use ElanEv\UsageStats\StatsRepository;

/**
 * Dashboard about the tools activated in courses. Root only, since it shows
 * numbers across all institutes.
 */
class DashboardController extends PluginController
{
    public function before_filter(&$action, &$args)
    {
        parent::before_filter($action, $args);

        $GLOBALS['perm']->check('root');

        $this->repository = new StatsRepository();

        if (in_array($action, ['depth', 'depth_data'])) {
            PageLayout::setTitle(_('Nutzungstiefe der Veranstaltungswerkzeuge'));
            Navigation::activateItem('/admin/plugins/usage_depth');
        } else {
            PageLayout::setTitle(_('Nutzungsstatistik der Veranstaltungswerkzeuge'));
            Navigation::activateItem('/admin/plugins/usage_stats');
        }
    }

    public function index_action()
    {
        $this->addAssets('usage-stats.js');
        $this->loadFilterOptions();
        $this->setupSidebar();
    }

    /**
     * Overview of the usage depth per tool, computed live.
     */
    public function depth_action()
    {
        $this->addAssets('usage-depth.js');
        $this->loadFilterOptions();
        $this->tools = DepthCalculator::getAvailableTools();
    }

    /**
     * JSON with the stage distribution per tool for the current filter selection.
     */
    public function depth_data_action()
    {
        $semester = Semester::find(Request::option('semester')) ?? Semester::findCurrent();
        if (!$semester) {
            $this->render_json(['empty' => true]);
            return;
        }

        $calculator = new DepthCalculator(
            $semester,
            Request::intArray('types'),
            (string) Request::option('faculty', ''),
            Request::int('visible_only', 0) === 1
        );

        $data = [
            'empty'        => $calculator->getCourseCount() === 0,
            'semester'     => ['id' => $semester->id, 'name' => (string) $semester->name],
            'course_count' => $calculator->getCourseCount(),
            'min_students' => DepthCalculator::MIN_STUDENTS,
        ];

        // One tool per request lets the page show real progress; without "tool" everything at once.
        $tool = Request::option('tool');
        if ($tool === 'participants') {
            $data['groups'] = $calculator->getGroups();
        } elseif ($tool) {
            $data['tool'] = $calculator->getToolOverview($tool);
        } else {
            $data['tools'] = $calculator->getOverview();
            $data['groups'] = $calculator->getGroups();
        }

        $this->render_json($data);
    }

    private function addAssets(string $script): void
    {
        $version = $this->plugin->getPluginVersion();
        PageLayout::addStylesheet($this->plugin->getPluginURL() . '/assets/usage-stats.css?v=' . $version);
        PageLayout::addScript($this->plugin->getPluginURL() . '/assets/' . $script . '?v=' . $version);
    }

    private function loadFilterOptions(): void
    {
        $this->classes = $this->repository->getClassesWithTypes();
        $this->faculties = $this->repository->getFaculties();
        $this->semesters = $this->repository->getSemesters();
        $this->selected_types = $this->repository->getDefaultTypeIds(
            (array) Config::get()->USAGE_STATS_DEFAULT_TYPES
        );
    }

    /**
     * JSON with all numbers for the current filter selection.
     */
    public function data_action()
    {
        $this->render_json($this->loadData());
    }

    /**
     * JSON with the activation per tool for a range of semesters.
     */
    public function trend_action()
    {
        $this->render_json($this->repository->getTrendData(
            (string) Request::option('from'),
            (string) Request::option('to'),
            Request::intArray('types'),
            (string) Request::option('faculty', ''),
            Request::int('visible_only', 0) === 1
        ));
    }

    public function export_action()
    {
        $data = $this->loadData();

        $rows = [[
            _('Semester'), _('Stichtag'), _('Werkzeug'), _('Veranstaltungen'), _('aktiviert'),
            _('voreingestellt'), _('voreingestellt und aktiviert'), _('nur für Lehrende sichtbar'),
            _('umbenannt'),
        ]];
        $rows = array_merge($rows, $this->repository->getExportRows($data));

        $this->render_csv($rows, 'nutzungsstatistik-' . ($data['snapshot_date'] ?? 'leer') . '.csv');
    }

    /**
     * Creates a snapshot for the current and next semester right away.
     */
    public function snapshot_action()
    {
        CSRFProtection::verifyUnsafeRequest();

        require_once $this->plugin->getPluginPath() . '/cronjobs/usage_stats_snapshot.php';

        $job = new UsageStatsSnapshotJob();
        $names = [];
        foreach (UsageStatsSnapshotJob::getSemesters('current_next') as $semester) {
            $job->snapshotSemester(date('Y-m-d'), $semester->id);
            $names[] = $semester->name;
        }

        PageLayout::postSuccess(sprintf(
            _('Der Snapshot für %s wurde erstellt.'),
            implode(', ', $names)
        ));
        $this->redirect('dashboard');
    }

    /**
     * Saves the selected course types as default selection of the dashboard.
     */
    public function save_defaults_action()
    {
        CSRFProtection::verifyUnsafeRequest();

        $type_ids = array_values(array_unique(array_map('intval', Request::intArray('types'))));
        Config::get()->store('USAGE_STATS_DEFAULT_TYPES', $type_ids);

        PageLayout::postSuccess(_('Die Auswahl der Veranstaltungstypen wurde als Standard gespeichert.'));
        $this->redirect(Request::get('return') === 'depth' ? 'dashboard/depth' : 'dashboard');
    }

    private function loadData(): array
    {
        $semester_id = Request::option('semester');
        $snapshot = (string) Request::get('snapshot', StatsRepository::LIVE);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $snapshot)) {
            $snapshot = StatsRepository::LIVE;
        }

        return $this->repository->getDashboardData(
            (string) $semester_id,
            $snapshot,
            Request::intArray('types'),
            (string) Request::option('faculty', ''),
            Request::int('visible_only', 0) === 1
        );
    }

    private function setupSidebar(): void
    {
        $actions = new ActionsWidget();
        $actions->addLink(
            _('Snapshot jetzt erstellen'),
            $this->url_for('dashboard/snapshot'),
            Icon::create('refresh')
        )->asButton();
        Sidebar::get()->addWidget($actions);

        $export = new ExportWidget();
        $export->addLink(
            _('Werkzeugtabelle als CSV'),
            $this->url_for('dashboard/export'),
            Icon::create('file-excel'),
            ['class' => 'usage-stats-export']
        );
        Sidebar::get()->addWidget($export);
    }
}
