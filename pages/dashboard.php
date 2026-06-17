<?php
$page_title = 'Dashboard';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();
require_once __DIR__ . '/../includes/pipeline_helpers.php';
require_once __DIR__ . '/../includes/property_helpers.php';
require_once __DIR__ . '/../includes/group_purchase_helpers.php';
require_once __DIR__ . '/../includes/settings_helpers.php';

$leadStats = [
    'total' => 0,
    'new' => 0,
    'qualified' => 0,
    'negotiation' => 0,
    'closed_won' => 0,
    'closed_lost' => 0,
];
$pipelineChartLabels = [];
$pipelineChartData = [];
$propertyStats = [
    'total' => 0,
    'available' => 0,
    'reserved' => 0,
    'sold' => 0,
];
$propertyTypeChartLabels = [];
$propertyTypeChartData = [];
$propertyStatusChartLabels = [];
$propertyStatusChartData = [];

if ($pdo instanceof PDO) {
    try {
        ensure_pipeline_schema($pdo);
        ensure_group_purchase_schema($pdo);
        sync_all_group_purchase_property_statuses($pdo);

        $statement = $pdo->query(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'New' THEN 1 ELSE 0 END) AS new_leads,
                SUM(CASE WHEN status = 'Qualified' THEN 1 ELSE 0 END) AS qualified_leads,
                SUM(CASE WHEN status = 'Negotiation' THEN 1 ELSE 0 END) AS active_negotiations,
                SUM(CASE WHEN status = 'Closed Won' THEN 1 ELSE 0 END) AS closed_won,
                SUM(CASE WHEN status = 'Closed Lost' THEN 1 ELSE 0 END) AS closed_lost
             FROM leads"
        );
        $stats = $statement->fetch();

        if ($stats) {
            $leadStats = [
                'total' => (int) $stats['total'],
                'new' => (int) $stats['new_leads'],
                'qualified' => (int) $stats['qualified_leads'],
                'negotiation' => (int) $stats['active_negotiations'],
                'closed_won' => (int) $stats['closed_won'],
                'closed_lost' => (int) $stats['closed_lost'],
            ];
        }

        foreach (get_pipeline_stage_counts($pdo) as $stageCount) {
            $pipelineChartLabels[] = $stageCount['name'];
            $pipelineChartData[] = (int) $stageCount['lead_count'];
        }

        $propertyStatsStatement = $pdo->query(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'Available' THEN 1 ELSE 0 END) AS available_properties,
                SUM(CASE WHEN status = 'Reserved' THEN 1 ELSE 0 END) AS reserved_properties,
                SUM(CASE WHEN status = 'Sold' THEN 1 ELSE 0 END) AS sold_properties
             FROM properties"
        );
        $stats = $propertyStatsStatement->fetch();

        if ($stats) {
            $propertyStats = [
                'total' => (int) $stats['total'],
                'available' => (int) $stats['available_properties'],
                'reserved' => (int) $stats['reserved_properties'],
                'sold' => (int) $stats['sold_properties'],
            ];
        }

        $typeStatement = $pdo->query('SELECT property_type, COUNT(*) AS property_count FROM properties GROUP BY property_type ORDER BY property_count DESC');
        foreach ($typeStatement->fetchAll() as $typeCount) {
            $propertyTypeChartLabels[] = $typeCount['property_type'];
            $propertyTypeChartData[] = (int) $typeCount['property_count'];
        }

        $statusStatement = $pdo->query('SELECT status, COUNT(*) AS property_count FROM properties GROUP BY status ORDER BY property_count DESC');
        foreach ($statusStatement->fetchAll() as $statusCount) {
            $propertyStatusChartLabels[] = $statusCount['status'];
            $propertyStatusChartData[] = (int) $statusCount['property_count'];
        }
    } catch (Throwable $exception) {
        $leadStats = [
            'total' => 0,
            'new' => 0,
            'qualified' => 0,
            'negotiation' => 0,
            'closed_won' => 0,
            'closed_lost' => 0,
        ];
        $pipelineChartLabels = [];
        $pipelineChartData = [];
        $propertyStats = [
            'total' => 0,
            'available' => 0,
            'reserved' => 0,
            'sold' => 0,
        ];
        $propertyTypeChartLabels = [];
        $propertyTypeChartData = [];
        $propertyStatusChartLabels = [];
        $propertyStatusChartData = [];
    }
}

$companyName = get_company_name($pdo ?? null);
$adminName = (string) ($_SESSION['name'] ?? 'Admin');
$adminInitials = strtoupper(substr($adminName, 0, 1));

require_once __DIR__ . '/../includes/header.php';
?>

<div class="app-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

    <main class="main-content">
        <header class="topbar dashboard-topbar">
            <button class="menu-toggle dashboard-mobile-menu" type="button" data-sidebar-toggle aria-label="Open navigation">
                <i class="bi bi-list"></i>
            </button>
            <div class="topbar-copy">
                <span class="page-kicker">Admin Dashboard</span>
                <h1><?php echo e($companyName); ?></h1>
                <p>Monitor inventory, sales pipeline, and group purchase activity from one clean operating view.</p>
            </div>
            <div class="topbar-actions dashboard-topbar-actions">
                <div class="dashboard-search global-search-wrapper" role="search" aria-label="Search dashboard" data-global-search data-search-url="<?php echo e(app_url('ajax/global_search.php')); ?>">
                    <i class="bi bi-search"></i>
                    <input type="search" placeholder="Search properties, leads..." autocomplete="off" aria-expanded="false" aria-controls="globalSearchDropdown">
                </div>
                <button class="dashboard-icon-button" type="button" aria-label="Notifications" data-notification-toggle>
                    <i class="bi bi-bell"></i>
                    <span data-notification-badge></span>
                </button>
                <a class="dashboard-user-chip" href="<?php echo e(app_url('pages/settings.php?tab=profile')); ?>">
                    <span><i class="bi bi-person-circle"></i></span>
                    <strong><?php echo e($adminName); ?></strong>
                </a>
            </div>
        </header>

        <section class="kpi-grid">
            <div class="kpi-card">
                <div class="kpi-icon bg-blue"><i class="bi bi-buildings-fill"></i></div>
                <span>Total Properties</span>
                <strong><?php echo number_format($propertyStats['total']); ?></strong>
                <p><b class="kpi-trend up">Live</b> Complete property inventory</p>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon bg-green"><i class="bi bi-house-check-fill"></i></div>
                <span>Available Properties</span>
                <strong><?php echo number_format($propertyStats['available']); ?></strong>
                <p><b class="kpi-trend up">Open</b> Ready for allocation or sale</p>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon bg-amber"><i class="bi bi-bookmark-check-fill"></i></div>
                <span>Reserved Properties</span>
                <strong><?php echo number_format($propertyStats['reserved']); ?></strong>
                <p><b class="kpi-trend warn">Held</b> Temporarily held inventory</p>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon bg-red"><i class="bi bi-patch-check-fill"></i></div>
                <span>Sold Properties</span>
                <strong><?php echo number_format($propertyStats['sold']); ?></strong>
                <p><b class="kpi-trend up">Closed</b> Closed property inventory</p>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon bg-blue"><i class="bi bi-person-lines-fill"></i></div>
                <span>Total New Leads</span>
                <strong><?php echo number_format($leadStats['new']); ?></strong>
                <p><b class="kpi-trend up">New</b> Fresh enquiries to contact</p>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon bg-red"><i class="bi bi-fire"></i></div>
                <span>Qualified Leads</span>
                <strong><?php echo number_format($leadStats['qualified']); ?></strong>
                <p><b class="kpi-trend up">Warm</b> Ready for next sales action</p>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon bg-green"><i class="bi bi-buildings-fill"></i></div>
                <span>Active Negotiations</span>
                <strong><?php echo number_format($leadStats['negotiation']); ?></strong>
                <p><b class="kpi-trend warn">Active</b> Leads currently in negotiation</p>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon bg-amber"><i class="bi bi-cash-stack"></i></div>
                <span>Closed Won</span>
                <strong><?php echo number_format($leadStats['closed_won']); ?></strong>
                <p><b class="kpi-trend up">Won</b> Deals successfully closed</p>
            </div>

            <div class="kpi-card">
                <div class="kpi-icon bg-red"><i class="bi bi-x-circle-fill"></i></div>
                <span>Closed Lost</span>
                <strong><?php echo number_format($leadStats['closed_lost']); ?></strong>
                <p><b class="kpi-trend down">Lost</b> Opportunities marked lost</p>
            </div>
        </section>

        <section class="property-analytics-grid">
            <div class="dashboard-panel">
                <div>
                    <span class="page-kicker">Property Analytics</span>
                    <h2>Properties by Type</h2>
                    <p>Live inventory distribution by real estate category.</p>
                </div>
                <div class="pipeline-chart-wrap" id="propertyTypeChart"></div>
            </div>

            <div class="dashboard-panel">
                <div>
                    <span class="page-kicker">Property Analytics</span>
                    <h2>Properties by Status</h2>
                    <p>Current inventory status across available, reserved, sold, and construction states.</p>
                </div>
                <div class="pipeline-chart-wrap" id="propertyStatusChart"></div>
            </div>
        </section>

        <section class="dashboard-panel">
            <div>
                <span class="page-kicker">Pipeline Analytics</span>
                <h2>Lead Count by Stage</h2>
                <p>Live stage distribution from the sales pipeline.</p>
            </div>
            <div class="pipeline-chart-wrap" id="pipelineStageChart"></div>
        </section>

        <section class="dashboard-panel">
            <div>
                <span class="page-kicker">System</span>
                <h2>Dashboard foundation is connected</h2>
                <p>Bootstrap, Bootstrap Icons, Inter, jQuery, custom CSS, custom JS, includes, and page routing are all wired through the simple PHP structure.</p>
            </div>
        </section>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var chartElement = document.querySelector('#pipelineStageChart');
        var propertyTypeElement = document.querySelector('#propertyTypeChart');
        var propertyStatusElement = document.querySelector('#propertyStatusChart');

        if (typeof ApexCharts === 'undefined') {
            return;
        }

        if (chartElement) {
            var chart = new ApexCharts(chartElement, {
            chart: {
                type: 'bar',
                height: 320,
                toolbar: { show: false },
            },
            series: [{
                name: 'Leads',
                data: <?php echo json_encode($pipelineChartData); ?>,
            }],
            xaxis: {
                categories: <?php echo json_encode($pipelineChartLabels); ?>,
                labels: {
                    rotate: -35,
                    style: { fontFamily: 'Inter, sans-serif' },
                },
            },
            yaxis: {
                min: 0,
                forceNiceScale: true,
            },
            colors: ['#2563eb'],
            plotOptions: {
                bar: {
                    borderRadius: 6,
                    columnWidth: '48%',
                },
            },
            dataLabels: {
                enabled: false,
            },
            grid: {
                borderColor: '#e6eaf0',
            },
            responsive: [{
                breakpoint: 768,
                options: {
                    chart: { height: 360 },
                    plotOptions: { bar: { horizontal: true } },
                    xaxis: { labels: { rotate: 0 } },
                },
            }],
        });

            chart.render();
        }

        if (propertyTypeElement) {
            new ApexCharts(propertyTypeElement, {
                chart: {
                    type: 'donut',
                    height: 320,
                    toolbar: { show: false },
                },
                labels: <?php echo json_encode($propertyTypeChartLabels); ?>,
                series: <?php echo json_encode($propertyTypeChartData); ?>,
                colors: ['#2563eb', '#079455', '#d97706', '#dc2626', '#475467', '#7c3aed', '#0891b2'],
                legend: {
                    position: 'bottom',
                    fontFamily: 'Inter, sans-serif',
                },
                dataLabels: {
                    enabled: true,
                },
                noData: {
                    text: 'No property data yet',
                },
                responsive: [{
                    breakpoint: 768,
                    options: {
                        chart: { height: 300 },
                    },
                }],
            }).render();
        }

        if (propertyStatusElement) {
            new ApexCharts(propertyStatusElement, {
                chart: {
                    type: 'bar',
                    height: 320,
                    toolbar: { show: false },
                },
                series: [{
                    name: 'Properties',
                    data: <?php echo json_encode($propertyStatusChartData); ?>,
                }],
                xaxis: {
                    categories: <?php echo json_encode($propertyStatusChartLabels); ?>,
                    labels: {
                        style: { fontFamily: 'Inter, sans-serif' },
                    },
                },
                yaxis: {
                    min: 0,
                    forceNiceScale: true,
                },
                colors: ['#079455'],
                plotOptions: {
                    bar: {
                        borderRadius: 6,
                        columnWidth: '48%',
                    },
                },
                dataLabels: {
                    enabled: false,
                },
                grid: {
                    borderColor: '#e6eaf0',
                },
                noData: {
                    text: 'No property data yet',
                },
                responsive: [{
                    breakpoint: 768,
                    options: {
                        chart: { height: 320 },
                        plotOptions: { bar: { horizontal: true } },
                    },
                }],
            }).render();
        }
    });
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
