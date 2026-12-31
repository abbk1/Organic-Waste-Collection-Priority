<?php
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/functions.php';

$message = get_value('message');
$location_filter = get_value('location_id');
$priority_filter = get_value('priority');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn) {
    $action = post_value('action');

    if ($action === 'delete_prediction') {
        $prediction_id = (int) post_value('prediction_id');

        if ($prediction_id > 0 && mysqli_query($conn, "DELETE FROM predictions WHERE id = $prediction_id")) {
            redirect_to('predicted.php?message=' . urlencode('Prediction deleted successfully.'));
        }

        $message = 'Delete failed: ' . mysqli_error($conn);
    } elseif ($action === 'empty_bin') {
        $bin_id = (int) post_value('bin_id');

        if ($bin_id > 0 && mysqli_query($conn, "DELETE FROM predictions WHERE bin_id = $bin_id")) {
            redirect_to('predicted.php?message=' . urlencode('Bin emptied and prediction records cleared.'));
        }

        $message = 'Empty bin failed: ' . mysqli_error($conn);
    } elseif ($action === 'delete_all_history') {
        if (mysqli_query($conn, 'DELETE FROM predictions')) {
            redirect_to('predicted.php?message=' . urlencode('All prediction history deleted.'));
        }

        $message = 'Delete history failed: ' . mysqli_error($conn);
    }
}

$where = array();
if ($location_filter !== '') {
    $where[] = 'l.id = ' . (int) $location_filter;
}
if ($conn && $priority_filter !== '') {
    $where[] = "p.predicted_priority = '" . mysqli_real_escape_string($conn, $priority_filter) . "'";
}
$where_sql = count($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$locations = db_all($conn, 'SELECT * FROM locations ORDER BY location_name ASC');

$predicted_bins = db_all($conn, "
    SELECT
        b.id AS bin_id,
        b.bin_code,
        b.bin_number,
        b.bin_capacity,
        b.waste_type,
        b.status AS bin_status,
        l.location_name,
        l.city_region,
        p.id AS latest_prediction_id,
        p.created_at AS latest_prediction_at,
        p.fill_level,
        p.fill_percentage,
        p.temperature,
        p.humidity,
        p.weather_condition_group,
        p.predicted_priority,
        p.confidence,
        p.recommended_action,
        s.total_predictions,
        s.max_fill_percentage
    FROM bins b
    JOIN locations l ON l.id = b.location_id
    JOIN (
        SELECT bin_id, MAX(id) AS latest_prediction_id
        FROM predictions
        GROUP BY bin_id
    ) latest ON latest.bin_id = b.id
    JOIN predictions p ON p.id = latest.latest_prediction_id
    JOIN (
        SELECT bin_id, COUNT(*) AS total_predictions, MAX(fill_percentage) AS max_fill_percentage
        FROM predictions
        GROUP BY bin_id
    ) s ON s.bin_id = b.id
    $where_sql
    ORDER BY p.created_at DESC
");

$prediction_history = db_all($conn, "
    SELECT p.*, b.bin_code, b.waste_type, b.status AS bin_status, l.location_name
    FROM predictions p
    JOIN bins b ON b.id = p.bin_id
    JOIN locations l ON l.id = b.location_id
    $where_sql
    ORDER BY p.created_at DESC
    LIMIT 200
");

require __DIR__ . '/header.php';
?>

<section class="card-box p-4">
    <div class="d-flex flex-wrap gap-3 justify-content-between align-items-end mb-3">
        <div>
            <h2 class="h5 fw-bold mb-1">Predicted Bins</h2>
            <p class="text-muted mb-0">Latest predicted state for every bin with saved predictions.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-primary" href="predict.php"><i class="bi bi-cpu me-2"></i>New Prediction</a>
            <form method="post" onsubmit="return confirm('Delete all prediction history?');">
                <input type="hidden" name="action" value="delete_all_history">
                <button class="btn btn-outline-danger" <?php echo count($prediction_history) ? '' : 'disabled'; ?>>
                    <i class="bi bi-trash3 me-2"></i>Delete All History
                </button>
            </form>
        </div>
    </div>

    <?php if ($message): ?><div class="alert alert-info"><?php echo h($message); ?></div><?php endif; ?>

    <form method="get" class="row g-2 mb-3">
        <div class="col-lg-4 col-md-6">
            <select class="form-select" name="location_id">
                <option value="">All locations</option>
                <?php foreach ($locations as $location): ?>
                    <option value="<?php echo (int) $location['id']; ?>" <?php echo $location_filter == $location['id'] ? 'selected' : ''; ?>>
                        <?php echo h($location['location_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-3 col-md-6">
            <select class="form-select" name="priority">
                <option value="">All priorities</option>
                <?php foreach (array('Low', 'Medium', 'High') as $priority): ?>
                    <option <?php echo $priority_filter === $priority ? 'selected' : ''; ?>><?php echo h($priority); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-lg-2 col-md-6 d-grid">
            <button class="btn btn-outline-secondary">Filter</button>
        </div>
        <div class="col-lg-2 col-md-6 d-grid">
            <a class="btn btn-outline-dark" href="predicted.php">Reset</a>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Actions</th>
                <th>Latest</th>
                <th>Location</th>
                <th>Bin</th>
                <th>Status</th>
                <th>Waste</th>
                <th>Fill Level</th>
                <th>Fill %</th>
                <th>Max Fill %</th>
                <th>Temp</th>
                <th>Humidity</th>
                <th>Weather</th>
                <th>Priority</th>
                <th>Recommendation</th>
                <th>Records</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!count($predicted_bins)): ?>
                <tr><td colspan="15" class="text-center text-muted py-4">No predicted bins found.</td></tr>
            <?php endif; ?>
            <?php foreach ($predicted_bins as $row): ?>
                <tr>
                    <td class="text-nowrap">
                        <form method="post" class="d-inline" onsubmit="return confirm('Empty this bin and clear its prediction records?');">
                            <input type="hidden" name="action" value="empty_bin">
                            <input type="hidden" name="bin_id" value="<?php echo (int) $row['bin_id']; ?>">
                            <button class="btn btn-sm btn-warning" type="submit">
                                <i class="bi bi-bucket me-1"></i>Empty Bin
                            </button>
                        </form>
                    </td>
                    <td><?php echo h($row['latest_prediction_at']); ?></td>
                    <td><?php echo h($row['location_name']); ?></td>
                    <td class="fw-semibold"><?php echo h($row['bin_code']); ?></td>
                    <td><?php echo h($row['bin_status']); ?></td>
                    <td><?php echo h($row['waste_type']); ?></td>
                    <td><?php echo h($row['fill_level']); ?></td>
                    <td><?php echo h($row['fill_percentage']); ?>%</td>
                    <td><?php echo h(round((float) $row['max_fill_percentage'], 1)); ?>%</td>
                    <td><?php echo h($row['temperature']); ?> C</td>
                    <td><?php echo h($row['humidity']); ?>%</td>
                    <td><?php echo h($row['weather_condition_group']); ?></td>
                    <td><span class="badge text-bg-<?php echo h(badge_class($row['predicted_priority'])); ?>"><?php echo h($row['predicted_priority']); ?></span></td>
                    <td><?php echo h($row['recommended_action']); ?></td>
                    <td><?php echo h($row['total_predictions']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="card-box p-4 mt-4">
    <h2 class="h5 fw-bold mb-3">Prediction History</h2>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Actions</th>
                <th>Date</th>
                <th>Location</th>
                <th>Bin</th>
                <th>Waste</th>
                <th>Fill Level</th>
                <th>Fill %</th>
                <th>Temp</th>
                <th>Humidity</th>
                <th>Weather</th>
                <th>Priority</th>
                <th>Recommendation</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!count($prediction_history)): ?>
                <tr><td colspan="12" class="text-center text-muted py-4">No prediction history found.</td></tr>
            <?php endif; ?>
            <?php foreach ($prediction_history as $row): ?>
                <tr>
                    <td class="text-nowrap">
                        <form method="post" class="d-inline" onsubmit="return confirm('Delete this prediction record?');">
                            <input type="hidden" name="action" value="delete_prediction">
                            <input type="hidden" name="prediction_id" value="<?php echo (int) $row['id']; ?>">
                            <button class="btn btn-sm btn-danger" type="submit">
                                <i class="bi bi-trash me-1"></i>Delete
                            </button>
                        </form>
                    </td>
                    <td><?php echo h($row['created_at']); ?></td>
                    <td><?php echo h($row['location_name']); ?></td>
                    <td class="fw-semibold"><?php echo h($row['bin_code']); ?></td>
                    <td><?php echo h($row['waste_type']); ?></td>
                    <td><?php echo h($row['fill_level']); ?></td>
                    <td><?php echo h($row['fill_percentage']); ?>%</td>
                    <td><?php echo h($row['temperature']); ?> C</td>
                    <td><?php echo h($row['humidity']); ?>%</td>
                    <td><?php echo h($row['weather_condition_group']); ?></td>
                    <td><span class="badge text-bg-<?php echo h(badge_class($row['predicted_priority'])); ?>"><?php echo h($row['predicted_priority']); ?></span></td>
                    <td><?php echo h($row['recommended_action']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require __DIR__ . '/footer.php'; ?>
