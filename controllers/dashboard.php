<?php

use ElanEv\UsageStats\DepthCalculator;
use ElanEv\UsageStats\Profiles\ToolProfile;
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

        if (in_array($action, ['depth', 'depth_data', 'tool', 'tool_data'])) {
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
        $this->profile_urls = [];
        foreach (array_keys(ToolProfile::available()) as $key) {
            $this->profile_urls[$key] = $this->url_for('dashboard/tool/' . $key);
        }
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
            $this->facultyFilter(),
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

    /**
     * JSON: number of courses per tool in which lecturers provided content (stage B or higher),
     * keyed by plugin class name. Live only; used to split the activation bars.
     */
    public function provided_data_action()
    {
        $semester = Semester::find(Request::option('semester')) ?? Semester::findCurrent();
        $provided = [];
        if ($semester) {
            $calculator = new DepthCalculator(
                $semester,
                Request::intArray('types'),
                $this->facultyFilter(),
                Request::int('visible_only', 0) === 1
            );
            foreach (DepthCalculator::getAvailableTools() as $tool) {
                if ($tool['kind'] === 'groups') {
                    continue;
                }
                $count = 0;
                foreach ($calculator->getStages($tool['key']) as $stage) {
                    if ($stage !== 'none' && $stage !== 'A') {
                        $count++;
                    }
                }
                $provided[DepthCalculator::TOOLS[$tool['key']][0]] = $count;
            }
        }
        $this->render_json(['provided' => $provided]);
    }

    /**
     * Steckbrief of one tool.
     */
    public function tool_action($key = null)
    {
        $tools = array_column(DepthCalculator::getAvailableTools(), null, 'key');
        if (!isset($tools[$key]) || !isset(ToolProfile::available()[$key])) {
            throw new Trails\Exception(404, _('Für dieses Werkzeug gibt es noch keinen Steckbrief.'));
        }
        $this->tool = $tools[$key];
        PageLayout::setTitle(sprintf(_('Nutzungstiefe: %s'), $this->tool['name']));

        $this->addAssets('usage-tool.js');
        $this->loadFilterOptions();

        $widget = new LinksWidget();
        $widget->setTitle(_('Werkzeuge'));
        $widget->addLink(_('‹ Übersicht'), $this->url_for('dashboard/depth'), null, ['data-keep-filter' => '']);
        foreach ($tools as $tool_key => $tool) {
            $has_profile = isset(ToolProfile::available()[$tool_key]);
            $link = $widget->addLink(
                $has_profile ? $tool['name'] : sprintf(_('%s (folgt)'), $tool['name']),
                $has_profile ? $this->url_for('dashboard/tool/' . $tool_key) : '#',
                null,
                $has_profile ? ['data-keep-filter' => ''] : ['aria-disabled' => 'true']
            );
            if ($tool_key === $key) {
                $link->setActive(true);
            }
            if (!$has_profile) {
                $link->setDisabled(true);
            }
        }
        Sidebar::get()->addWidget($widget);
    }

    /**
     * JSON with the Steckbrief of one tool for the current filter selection.
     */
    public function tool_data_action($key = null)
    {
        $semester = Semester::find(Request::option('semester')) ?? Semester::findCurrent();
        if (!$semester) {
            $this->render_json(['empty' => true]);
            return;
        }
        $calculator = new DepthCalculator(
            $semester,
            Request::intArray('types'),
            $this->facultyFilter(),
            Request::int('visible_only', 0) === 1
        );
        $profile = ToolProfile::for((string) $key, $calculator);
        if (!$profile || $calculator->getCourseCount() === 0) {
            $this->render_json(['empty' => true]);
            return;
        }

        $stages = $profile->hasStages() ? $calculator->getStages($profile->getKey()) : [];
        $type_names = [];
        foreach ($this->repository->getClassesWithTypes() as $class) {
            foreach ($class['types'] as $type) {
                $type_names[$type['id']] = $type['name'];
            }
        }
        $faculty_names = array_column($this->repository->getFaculties(), 'name', 'id');

        $this->render_json([
            'empty'      => false,
            'semester'   => ['id' => $semester->id, 'name' => (string) $semester->name],
            'courses'    => $calculator->getCourseCount(),
            'profile'    => $profile->getData(),
            'comparison' => $profile->hasStages() ? [
                'types'     => $calculator->compare($stages, 'type_id', $type_names),
                'faculties' => $calculator->compare($stages, 'faculty_id', $faculty_names),
            ] : null,
        ]);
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
        // a filter passed in the URL (from the overview or another Steckbrief) wins over the defaults
        $this->selected_types = Request::intArray('types') ?: $this->repository->getDefaultTypeIds(
            (array) Config::get()->USAGE_STATS_DEFAULT_TYPES
        );
        $this->selected_semester = (string) Request::option('semester', '');
        $this->selected_faculties = $this->facultyFilter();
        $this->selected_visible = Request::int('visible_only', 0);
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
            $this->facultyFilter(),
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
        $return = (string) Request::get('return');
        $this->redirect(preg_match('#^dashboard(/[a-z_]+){1,2}$#', $return) ? $return : 'dashboard');
    }

    /**
     * Selected faculties: null when the filter is not set (all faculties), otherwise
     * the faculty ids, '' standing for courses without faculty. "none" in the request
     * means "without faculty"; an empty selection yields no courses.
     *
     * @return string[]|null
     */
    private function facultyFilter(): ?array
    {
        if (!Request::submitted('faculties')) {
            return null;
        }
        $ids = [];
        foreach (Request::getArray('faculties') as $id) {
            if ($id === 'none') {
                $ids[] = '';
            } elseif (is_string($id) && preg_match('/^[a-f0-9]{32}$/', $id)) {
                $ids[] = $id;
            }
        }
        return array_values(array_unique($ids));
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
            $this->facultyFilter(),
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
