<?php
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/functions.php';

$location_filter = get_value('location_id');
$bin_filter = get_value('bin_id');
$waste_filter = get_value('waste_type');
$status_filter = get_value('status');
$priority_filter = get_value('priority');
$temp_min = get_value('temp_min');
$temp_max = get_value('temp_max');
$humidity_min = get_value('humidity_min');
$humidity_max = get_value('humidity_max');
$fill_min = get_value('fill_min');
$fill_max = get_value('fill_max');
$date_from = get_value('date_from');
$date_to = get_value('date_to');
$location_id = $location_filter !== '' ? (int) $location_filter : 0;

$where = array();
if ($location_id) {
    $where[] = 'l.id = ' . $location_id;
}
if ($bin_filter !== '') {
    $where[] = 'b.id = ' . (int) $bin_filter;
}
if ($conn && $waste_filter !== '') {
    $where[] = "b.waste_type = '" . mysqli_real_escape_string($conn, $waste_filter) . "'";
}
if ($conn && $status_filter !== '') {
    $where[] = "b.status = '" . mysqli_real_escape_string($conn, $status_filter) . "'";
}
if ($conn && $priority_filter !== '') {
    $where[] = "p.predicted_priority = '" . mysqli_real_escape_string($conn, $priority_filter) . "'";
}
if ($temp_min !== '') {
    $where[] = 'p.temperature >= ' . (float) $temp_min;
}
if ($temp_max !== '') {
    $where[] = 'p.temperature <= ' . (float) $temp_max;
}
if ($humidity_min !== '') {
    $where[] = 'p.humidity >= ' . (float) $humidity_min;
}
if ($humidity_max !== '') {
    $where[] = 'p.humidity <= ' . (float) $humidity_max;
}
if ($fill_min !== '') {
    $where[] = 'p.fill_percentage >= ' . (float) $fill_min;
}
if ($fill_max !== '') {
    $where[] = 'p.fill_percentage <= ' . (float) $fill_max;
}
if ($conn && $date_from !== '') {
    $where[] = "p.created_at >= '" . mysqli_real_escape_string($conn, $date_from) . " 00:00:00'";
}
if ($conn && $date_to !== '') {
    $where[] = "p.created_at <= '" . mysqli_real_escape_string($conn, $date_to) . " 23:59:59'";
}
$where_sql = count($where) ? 'WHERE ' . implode(' AND ', $where) : '';
$dashboard_prediction_where_sql = $location_id ? 'WHERE l.id = ' . $location_id : '';
$dashboard_bin_where_sql = $location_id ? 'WHERE location_id = ' . $location_id : '';
$location_summary_where_sql = $location_id ? 'WHERE l.id = ' . $location_id : '';
$bin_filter_where_sql = $location_id ? 'WHERE l.id = ' . $location_id : '';

$locations = db_all($conn, 'SELECT * FROM locations ORDER BY location_name ASC');
$bins_for_filter = db_all($conn, "
    SELECT b.id, b.bin_code, b.waste_type, l.location_name
    FROM bins b
    JOIN locations l ON l.id = b.location_id
    $bin_filter_where_sql
    ORDER BY l.location_name ASC, b.bin_code ASC
");
$selected_location = $location_id ? db_one($conn, "SELECT * FROM locations WHERE id = $location_id") : null;

$total_locations = $location_id ? ($selected_location ? 1 : 0) : db_count($conn, 'SELECT COUNT(*) FROM locations');
$total_bins = db_count($conn, "SELECT COUNT(*) FROM bins $dashboard_bin_where_sql");
$organic_bins = db_count($conn, "
    SELECT COUNT(*)
    FROM bins b
    JOIN locations l ON l.id = b.location_id
    " . ($location_id ? "WHERE l.id = $location_id AND b.waste_type = 'Organic'" : "WHERE b.waste_type = 'Organic'")
);
$total_predictions = db_count($conn, "
    SELECT COUNT(*)
    FROM predictions p
    JOIN bins b ON b.id = p.bin_id
    JOIN locations l ON l.id = b.location_id
    $dashboard_prediction_where_sql
");
$high_predictions = db_count($conn, "
    SELECT COUNT(*)
    FROM predictions p
    JOIN bins b ON b.id = p.bin_id
    JOIN locations l ON l.id = b.location_id
    " . ($location_id ? "WHERE l.id = $location_id AND p.predicted_priority = 'High'" : "WHERE p.predicted_priority = 'High'")
);

$avg_row = db_one($conn, "
    SELECT AVG(p.temperature) AS avg_temp, AVG(p.humidity) AS avg_humidity, AVG(p.fill_percentage) AS avg_fill
    FROM predictions p
    JOIN bins b ON b.id = p.bin_id
    JOIN locations l ON l.id = b.location_id
    $dashboard_prediction_where_sql
");
$avg_temp = $avg_row ? round((float) $avg_row['avg_temp'], 1) : 0;
$avg_humidity = $avg_row ? round((float) $avg_row['avg_humidity'], 1) : 0;
$avg_fill = $avg_row ? round((float) $avg_row['avg_fill'], 1) : 0;

$prediction_rows = db_all($conn, "
    SELECT p.*, b.bin_code, b.waste_type, b.status AS bin_status, l.location_name, l.city_region
    FROM predictions p
    JOIN bins b ON b.id = p.bin_id
    JOIN locations l ON l.id = b.location_id
    $where_sql
    ORDER BY p.created_at DESC
    LIMIT 100
");

$priority_counts = array('Low' => 0, 'Medium' => 0, 'High' => 0);
foreach (db_all($conn, "
    SELECT p.predicted_priority, COUNT(*) AS total
    FROM predictions p
    JOIN bins b ON b.id = p.bin_id
    JOIN locations l ON l.id = b.location_id
    $dashboard_prediction_where_sql
    GROUP BY p.predicted_priority
") as $row) {
    $priority_counts[$row['predicted_priority']] = (int) $row['total'];
}

$weather_labels = array();
$weather_values = array();
foreach (db_all($conn, "
    SELECT p.weather_condition_group, COUNT(*) AS total
    FROM predictions p
    JOIN bins b ON b.id = p.bin_id
    JOIN locations l ON l.id = b.location_id
    $dashboard_prediction_where_sql
    GROUP BY p.weather_condition_group
    ORDER BY total DESC
") as $row) {
    $weather_labels[] = $row['weather_condition_group'] ?: 'Unknown';
    $weather_values[] = (int) $row['total'];
}

$fill_labels = array();
$fill_values = array();
foreach (db_all($conn, "
    SELECT b.bin_code, MAX(p.fill_percentage) AS max_fill
    FROM predictions p
    JOIN bins b ON b.id = p.bin_id
    JOIN locations l ON l.id = b.location_id
    $dashboard_prediction_where_sql
    GROUP BY b.id, b.bin_code
    ORDER BY max_fill DESC
    LIMIT 10
") as $row) {
    $fill_labels[] = $row['bin_code'];
    $fill_values[] = round((float) $row['max_fill'], 1);
}

$location_summary = db_all($conn, "
    SELECT
        l.location_name,
        l.city_region,
        COUNT(DISTINCT b.id) AS total_bins,
        AVG(p.temperature) AS avg_temp,
        AVG(p.humidity) AS avg_humidity,
        MAX(p.fill_percentage) AS max_fill,
        MAX(CASE
            WHEN p.predicted_priority = 'High' THEN 3
            WHEN p.predicted_priority = 'Medium' THEN 2
            WHEN p.predicted_priority = 'Low' THEN 1
            ELSE 0
        END) AS priority_rank
    FROM locations l
    LEFT JOIN bins b ON b.location_id = l.id
    LEFT JOIN predictions p ON p.bin_id = b.id
    $location_summary_where_sql
    GROUP BY l.id, l.location_name, l.city_region
    ORDER BY priority_rank DESC, max_fill DESC
    LIMIT 8
");

$chart_payload = array(
    'priority' => array(
        'labels' => array_keys($priority_counts),
        'values' => array_values($priority_counts),
    ),
    'weather' => array(
        'labels' => $weather_labels,
        'values' => $weather_values,
    ),
    'fill' => array(
        'labels' => $fill_labels,
        'values' => $fill_values,
    ),
);
$prediction_link = $location_id ? 'predict.php?location_id=' . $location_id : 'predict.php';

require __DIR__ . '/header.php';
?>

<section class="card-box p-4 mb-4">
    <div class="d-flex flex-wrap gap-3 justify-content-between align-items-start mb-3">
        <div>
            <h2 class="h4 fw-bold mb-1">Filter Dashboard By Location</h2>
            <p class="text-muted mb-0">
                <?php if ($selected_location): ?>
                    Current dashboard view: <?php echo h($selected_location['location_name']); ?>.
                <?php elseif ($location_id): ?>
                    Selected location was not found.
                <?php else: ?>
                    Current dashboard view: all locations.
                <?php endif; ?>
            </p>
        </div>
        <a class="btn btn-success" href="location_add.php"><i class="bi bi-plus-lg me-2"></i>Add Location</a>
    </div>

    <form method="get" class="row g-2 align-items-end">
        <div class="col-lg-7 col-md-12">
            <label class="form-label fw-semibold">Choose location</label>
            <select class="form-select form-select-lg" name="location_id">
                <option value="">All locations</option>
                <?php foreach ($locations as $location): ?>
                    <option value="<?php echo (int) $location['id']; ?>" <?php echo $location_id == $location['id'] ? 'selected' : ''; ?>>
                        <?php echo h($location['location_name'] . ' - ' . $location['city_region']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-2 col-md-4 d-grid">
            <button class="btn btn-primary btn-lg"><i class="bi bi-funnel me-2"></i>Apply</button>
        </div>
        <div class="col-lg-3 col-md-8 d-grid">
            <a class="btn btn-outline-secondary btn-lg" href="dashboard.php">Show All Locations</a>
        </div>
    </form>
</section>

<section class="row g-3 mb-4">
    <?php
    $cards = array(
        array('Locations', $total_locations, 'bi-geo-alt'),
        array('Registered Bins', $total_bins, 'bi-trash3'),
        array('Organic Bins', $organic_bins, 'bi-flower1'),
        array('Predictions', $total_predictions, 'bi-activity'),
        array('High Priority', $high_predictions, 'bi-exclamation-triangle'),
        array('Avg Temp', $avg_temp . ' C', 'bi-thermometer-high'),
        array('Avg Humidity', $avg_humidity . '%', 'bi-moisture'),
        array('Avg Fill', $avg_fill . '%', 'bi-speedometer2'),
    );
    foreach ($cards as $card):
    ?>
        <div class="col-sm-6 col-xl-3">
            <div class="card-box p-3 h-100">
                <div class="d-flex align-items-center gap-3">
                    <span class="metric-icon"><i class="bi <?php echo h($card[2]); ?>"></i></span>
                    <div>
                        <p class="metric-value"><?php echo h($card[1]); ?></p>
                        <p class="metric-label"><?php echo h($card[0]); ?></p>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</section>

<section class="row g-4 mb-4">
    <div class="col-xl-4">
        <div class="card-box p-4 h-100">
            <h2 class="h5 fw-bold">Priority Distribution</h2>
            <div class="chart-box"><canvas id="priorityChart"></canvas></div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card-box p-4 h-100">
            <h2 class="h5 fw-bold">Weather Group Distribution</h2>
            <div class="chart-box"><canvas id="weatherChart"></canvas></div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="card-box p-4 h-100">
            <h2 class="h5 fw-bold">Top Bin Fill Levels</h2>
            <div class="chart-box"><canvas id="fillChart"></canvas></div>
        </div>
    </div>
</section>

<section class="card-box p-4">
    <div class="d-flex flex-wrap gap-3 justify-content-between align-items-end mb-3">
        <div>
            <h2 class="h5 fw-bold mb-1">Prediction History</h2>
            <p class="text-muted mb-0">Filter predictions by location, bin, waste type, climate range, fill level, status, and date.</p>
        </div>
        <a class="btn btn-primary" href="<?php echo h($prediction_link); ?>"><i class="bi bi-cpu me-2"></i>New Prediction</a>
    </div>

    <form method="get" class="row g-2 mb-3">
        <div class="col-lg-3 col-md-6">
            <select class="form-select" name="location_id">
                <option value="">All locations</option>
                <?php foreach ($locations as $location): ?>
                    <option value="<?php echo (int) $location['id']; ?>" <?php echo $location_id == $location['id'] ? 'selected' : ''; ?>>
                        <?php echo h($location['location_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-3 col-md-6">
            <select class="form-select" name="bin_id">
                <option value="">All registered bins</option>
                <?php foreach ($bins_for_filter as $bin): ?>
                    <option value="<?php echo (int) $bin['id']; ?>" <?php echo $bin_filter == $bin['id'] ? 'selected' : ''; ?>>
                        <?php echo h($bin['bin_code'] . ' - ' . $bin['location_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-2 col-md-6">
            <select class="form-select" name="waste_type">
                <option value="">All waste types</option>
                <?php foreach (array('Organic', 'Mixed', 'Paper', 'Plastic', 'Metal', 'Recyclable/Inorganic') as $type): ?>
                    <option <?php echo $waste_filter === $type ? 'selected' : ''; ?>><?php echo h($type); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-2 col-md-6">
            <select class="form-select" name="priority">
                <option value="">All priorities</option>
                <?php foreach (array('Low', 'Medium', 'High') as $priority): ?>
                    <option <?php echo $priority_filter === $priority ? 'selected' : ''; ?>><?php echo h($priority); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-2 col-md-6">
            <select class="form-select" name="status">
                <option value="">All bin statuses</option>
                <?php foreach (array('Active', 'Inactive', 'Maintenance') as $status): ?>
                    <option <?php echo $status_filter === $status ? 'selected' : ''; ?>><?php echo h($status); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-2 col-md-4">
            <input class="form-control" type="number" step="0.1" name="temp_min" value="<?php echo h($temp_min); ?>" placeholder="Min temp">
        </div>
        <div class="col-lg-2 col-md-4">
            <input class="form-control" type="number" step="0.1" name="temp_max" value="<?php echo h($temp_max); ?>" placeholder="Max temp">
        </div>
        <div class="col-lg-2 col-md-4">
            <input class="form-control" type="number" step="0.1" name="humidity_min" value="<?php echo h($humidity_min); ?>" placeholder="Min humidity">
        </div>
        <div class="col-lg-2 col-md-4">
            <input class="form-control" type="number" step="0.1" name="humidity_max" value="<?php echo h($humidity_max); ?>" placeholder="Max humidity">
        </div>
        <div class="col-lg-2 col-md-4">
            <input class="form-control" type="number" step="0.1" name="fill_min" value="<?php echo h($fill_min); ?>" placeholder="Min fill %">
        </div>
        <div class="col-lg-2 col-md-4">
            <input class="form-control" type="number" step="0.1" name="fill_max" value="<?php echo h($fill_max); ?>" placeholder="Max fill %">
        </div>
        <div class="col-lg-2 col-md-4">
            <input class="form-control" type="date" name="date_from" value="<?php echo h($date_from); ?>">
        </div>
        <div class="col-lg-2 col-md-4">
            <input class="form-control" type="date" name="date_to" value="<?php echo h($date_to); ?>">
        </div>
        <div class="col-lg-2 col-md-4 d-grid">
            <button class="btn btn-outline-secondary">Filter</button>
        </div>
        <div class="col-lg-2 col-md-4 d-grid">
            <a class="btn btn-outline-dark" href="dashboard.php">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Date</th>
                <th>Location</th>
                <th>Bin</th>
                <th>Waste</th>
                <th>Fill %</th>
                <th>Temp</th>
                <th>Humidity</th>
                <th>Weather</th>
                <th>Priority</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!count($prediction_rows)): ?>
                <tr><td colspan="11" class="text-center text-muted py-4">No predictions found.</td></tr>
            <?php endif; ?>
            <?php foreach ($prediction_rows as $row): ?>
                <tr>
                    <td><?php echo h($row['created_at']); ?></td>
                    <td><?php echo h($row['location_name']); ?></td>
                    <td class="fw-semibold"><?php echo h($row['bin_code']); ?></td>
                    <td><?php echo h($row['waste_type']); ?></td>
                    <td><?php echo h($row['fill_percentage']); ?>%</td>
                    <td><?php echo h($row['temperature']); ?> C</td>
                    <td><?php echo h($row['humidity']); ?>%</td>
                    <td><?php echo h($row['weather_condition_group']); ?></td>
                    <td><span class="badge text-bg-<?php echo h(badge_class($row['predicted_priority'])); ?>"><?php echo h($row['predicted_priority']); ?></span></td>
                    <td><?php echo h($row['bin_status']); ?></td>
                    <td><?php echo h($row['recommended_action']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="row g-3 mt-4">
    <div class="col-12">
        <h2 class="h5 fw-bold mb-0">Location Summary</h2>
    </div>
    <?php foreach ($location_summary as $location): ?>
        <?php
        $priority_label = 'No prediction';
        if ((int) $location['priority_rank'] === 3) {
            $priority_label = 'High';
        } elseif ((int) $location['priority_rank'] === 2) {
            $priority_label = 'Medium';
        } elseif ((int) $location['priority_rank'] === 1) {
            $priority_label = 'Low';
        }
        ?>
        <div class="col-md-6 col-xl-3">
            <div class="card-box p-3 h-100">
                <div class="d-flex justify-content-between gap-2 align-items-start mb-2">
                    <div>
                        <h3 class="h6 fw-bold mb-1"><?php echo h($location['location_name']); ?></h3>
                        <small class="text-muted"><?php echo h($location['city_region']); ?></small>
                    </div>
                    <span class="badge text-bg-<?php echo h(badge_class($priority_label)); ?>"><?php echo h($priority_label); ?></span>
                </div>
                <div class="small text-muted">Bins: <?php echo h($location['total_bins']); ?></div>
                <div class="small text-muted">Avg temp: <?php echo h(round((float) $location['avg_temp'], 1)); ?> C</div>
                <div class="small text-muted">Avg humidity: <?php echo h(round((float) $location['avg_humidity'], 1)); ?>%</div>
                <div class="small text-muted">Highest fill: <?php echo h(round((float) $location['max_fill'], 1)); ?>%</div>
            </div>
        </div>
    <?php endforeach; ?>
</section>

<script>
window.addEventListener('DOMContentLoaded', function () {
    initCharts(<?php echo json_encode($chart_payload); ?>);
});
</script>

<?php require __DIR__ . '/footer.php'; ?>
