<?php
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/functions.php';

$message = get_value('message');
$prediction_results = array();
$selected_location_id = (int) get_value('location_id');
$selected_bin_id = (int) get_value('bin_id');

$locations = db_all($conn, 'SELECT * FROM locations ORDER BY location_name ASC');

if (!$selected_location_id && $selected_bin_id) {
    $selected_bin = db_one($conn, "SELECT location_id FROM bins WHERE id = $selected_bin_id");
    if ($selected_bin) {
        $selected_location_id = (int) $selected_bin['location_id'];
    }
}

if (!$selected_location_id && count($locations)) {
    $selected_location_id = (int) $locations[0]['id'];
}

function save_prediction_for_bin($conn, $bin, $fill_level, $temperature, $humidity, $weather_condition)
{
    $prediction_result = call_python_prediction(
        $bin['bin_capacity'],
        $fill_level,
        $bin['waste_type'],
        $temperature,
        $humidity,
        $weather_condition
    );
    $prediction_result['bin'] = $bin;
    $prediction_result['saved'] = false;

    if (empty($prediction_result['ok'])) {
        return $prediction_result;
    }

    $priority = mysqli_real_escape_string($conn, $prediction_result['predicted_priority']);
    $action = mysqli_real_escape_string($conn, $prediction_result['recommended_action']);
    $weather_group = mysqli_real_escape_string($conn, $prediction_result['explanation']['weather_condition_group']);
    $waste_group = mysqli_real_escape_string($conn, $prediction_result['explanation']['waste_type_group']);
    $temp_level = mysqli_real_escape_string($conn, $prediction_result['explanation']['temperature_risk_level']);
    $hum_level = mysqli_real_escape_string($conn, $prediction_result['explanation']['humidity_risk_level']);
    $weather_raw = mysqli_real_escape_string($conn, $weather_condition);
    $confidence_value = $prediction_result['confidence'] ?? null;
    $confidence = is_null($confidence_value) ? 'NULL' : (float) $confidence_value;
    $fill_percentage = (float) $prediction_result['explanation']['fill_percentage'];
    $prob_high = isset($prediction_result['probabilities']['High']) ? (float) $prediction_result['probabilities']['High'] : 'NULL';
    $prob_medium = isset($prediction_result['probabilities']['Medium']) ? (float) $prediction_result['probabilities']['Medium'] : 'NULL';
    $prob_low = isset($prediction_result['probabilities']['Low']) ? (float) $prediction_result['probabilities']['Low'] : 'NULL';
    $bin_id = (int) $bin['id'];

    $sql = "INSERT INTO predictions (
                bin_id, fill_level, temperature, humidity, weather_condition,
                fill_percentage, weather_condition_group, waste_type_group,
                temperature_risk_level, humidity_risk_level,
                predicted_priority, confidence, recommended_action,
                probability_high, probability_medium, probability_low
            ) VALUES (
                $bin_id, $fill_level, $temperature, $humidity, '$weather_raw',
                $fill_percentage, '$weather_group', '$waste_group',
                '$temp_level', '$hum_level',
                '$priority', $confidence, '$action',
                $prob_high, $prob_medium, $prob_low
            )";

    if (mysqli_query($conn, $sql)) {
        $prediction_result['saved'] = true;
    } else {
        $prediction_result['save_error'] = mysqli_error($conn);
    }

    return $prediction_result;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn && isset($_POST['delete_prediction_id'])) {
    $delete_prediction_id = (int) post_value('delete_prediction_id');
    $selected_location_id = (int) post_value('location_id', $selected_location_id);

    if ($delete_prediction_id > 0) {
        if (mysqli_query($conn, "DELETE FROM predictions WHERE id = $delete_prediction_id")) {
            $redirect_path = 'predict.php?message=' . urlencode('Prediction deleted successfully.');
            if ($selected_location_id) {
                $redirect_path .= '&location_id=' . $selected_location_id;
            }
            redirect_to($redirect_path);
        } else {
            $message = 'Delete failed: ' . mysqli_error($conn);
        }
    } else {
        $message = 'Invalid prediction selected for deletion.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn) {
    $selected_location_id = (int) post_value('location_id');
    $fill_level = (float) post_value('fill_level');
    $temperature = (float) post_value('temperature');
    $humidity = (float) post_value('humidity');
    $weather_condition = post_value('weather_condition');

    $location = db_one($conn, "SELECT * FROM locations WHERE id = $selected_location_id");
    $location_bins = db_all($conn, "
        SELECT b.*, l.location_name, l.city_region
        FROM bins b
        JOIN locations l ON l.id = b.location_id
        WHERE b.location_id = $selected_location_id
        ORDER BY b.bin_code ASC
    ");

    if (!$location) {
        $message = 'Selected location was not found.';
    } elseif (!count($location_bins)) {
        $message = 'No bins were found for the selected location.';
    } else {
        $saved_count = 0;
        $ok_count = 0;
        foreach ($location_bins as $bin) {
            $result = save_prediction_for_bin($conn, $bin, $fill_level, $temperature, $humidity, $weather_condition);
            if (!empty($result['ok'])) {
                $ok_count++;
            }
            if (!empty($result['saved'])) {
                $saved_count++;
            }
            $prediction_results[] = $result;
        }

        if ($saved_count === count($location_bins)) {
            $message = $saved_count . ' bin predictions saved for ' . $location['location_name'] . '.';
        } elseif ($saved_count > 0) {
            $message = $saved_count . ' of ' . count($location_bins) . ' bin predictions were saved for ' . $location['location_name'] . '.';
        } elseif ($ok_count > 0) {
            $message = 'Predictions ran for ' . $location['location_name'] . ', but saving failed.';
        } else {
            $message = 'Prediction failed for the selected location.';
        }
    }
}

$recent_predictions = db_all($conn, "
    SELECT p.*, b.bin_code, b.waste_type, b.status AS bin_status, l.location_name
    FROM predictions p
    JOIN bins b ON b.id = p.bin_id
    JOIN locations l ON l.id = b.location_id
    ORDER BY p.created_at DESC
    LIMIT 20
");

require __DIR__ . '/header.php';
?>

<section class="row g-4">
    <div class="col-xl-5">
        <div class="card-box p-4 h-100">
            <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
                <h2 class="h5 fw-bold mb-0">Predict Collection Priority</h2>
                <a class="btn btn-outline-primary btn-sm" href="predicted.php">
                    <i class="bi bi-clipboard-data me-1"></i>Manage Predictions
                </a>
            </div>
            <?php if ($message): ?><div class="alert alert-info"><?php echo h($message); ?></div><?php endif; ?>

            <form method="post" class="row g-3">
                <div class="col-12">
                    <label class="form-label">Location</label>
                    <select class="form-select" name="location_id" required>
                        <?php foreach ($locations as $location): ?>
                            <option value="<?php echo (int) $location['id']; ?>" <?php echo $selected_location_id == $location['id'] ? 'selected' : ''; ?>>
                                <?php echo h($location['location_name'] . ' - ' . $location['city_region']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Fill level</label>
                    <input class="form-control" type="number" step="0.01" name="fill_level" required placeholder="12">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Temperature C</label>
                    <input class="form-control" type="number" step="0.1" name="temperature" required placeholder="36">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Humidity %</label>
                    <input class="form-control" type="number" step="0.1" name="humidity" required placeholder="75">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Weather condition</label>
                    <select class="form-select" name="weather_condition">
                        <?php foreach (weather_options() as $option): ?>
                            <option><?php echo h($option); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <button class="btn btn-primary" <?php echo $conn && count($locations) ? '' : 'disabled'; ?>>
                        <i class="bi bi-cpu me-2"></i>Predict Location Bins
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="col-xl-7">
        <div class="card-box p-4 h-100">
            <h2 class="h5 fw-bold mb-3">Latest Location Results</h2>
            <?php if (count($prediction_results)): ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                        <tr>
                            <th>Bin</th>
                            <th>Status</th>
                            <th>Waste</th>
                            <th>Fill level</th>
                            <th>Fill %</th>
                            <th>Temp</th>
                            <th>Humidity</th>
                            <th>Weather</th>
                            <th>Priority</th>
                            <th>Confidence</th>
                            <th>Action</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($prediction_results as $result): ?>
                            <?php $result_bin = $result['bin']; ?>
                            <tr>
                                <td class="fw-semibold"><?php echo h($result_bin['bin_code']); ?></td>
                                <td><?php echo h($result_bin['status']); ?></td>
                                <td><?php echo h($result_bin['waste_type']); ?></td>
                                <?php if (!empty($result['ok'])): ?>
                                    <td><?php echo h($result['explanation']['fill_level']); ?></td>
                                    <td><?php echo h($result['explanation']['fill_percentage']); ?>%</td>
                                    <td><?php echo h($result['input_features']['temperature']); ?> C</td>
                                    <td><?php echo h($result['input_features']['humidity']); ?>%</td>
                                    <td><?php echo h($result['explanation']['weather_condition_group']); ?></td>
                                    <td><span class="badge text-bg-<?php echo h(badge_class($result['predicted_priority'])); ?>"><?php echo h($result['predicted_priority']); ?></span></td>
                                    <?php $confidence_value = $result['confidence'] ?? null; ?>
                                    <td><?php echo is_null($confidence_value) ? 'N/A' : h(round($confidence_value * 100, 2) . '%'); ?></td>
                                    <td>
                                        <?php echo h($result['recommended_action']); ?>
                                        <?php if (empty($result['saved']) && !empty($result['save_error'])): ?>
                                            <div class="small text-danger">Save failed: <?php echo h($result['save_error']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                <?php else: ?>
                                    <td colspan="8" class="text-danger"><?php echo h($result['error'] ?? 'Prediction failed.'); ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted mb-0">Choose a location and submit conditions to see every bin prediction here.</p>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="card-box p-4 mt-4">
    <h2 class="h5 fw-bold mb-3">Recent Predictions</h2>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Actions</th>
                <th>Date</th>
                <th>Location</th>
                <th>Bin</th>
                <th>Status</th>
                <th>Waste</th>
                <th>Fill level</th>
                <th>Fill %</th>
                <th>Temp</th>
                <th>Humidity</th>
                <th>Weather</th>
                <th>Priority</th>
                <th>Recommendation</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!count($recent_predictions)): ?>
                <tr><td colspan="13" class="text-center text-muted py-4">No prediction history yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($recent_predictions as $row): ?>
                <tr>
                    <td class="text-nowrap">
                        <form method="post" class="d-inline" onsubmit="return confirm('Delete this prediction?');">
                            <input type="hidden" name="delete_prediction_id" value="<?php echo (int) $row['id']; ?>">
                            <input type="hidden" name="location_id" value="<?php echo (int) $selected_location_id; ?>">
                            <button class="btn btn-sm btn-danger" type="submit">
                                <i class="bi bi-trash me-1"></i>Delete
                            </button>
                        </form>
                    </td>
                    <td><?php echo h($row['created_at']); ?></td>
                    <td><?php echo h($row['location_name']); ?></td>
                    <td class="fw-semibold"><?php echo h($row['bin_code']); ?></td>
                    <td><?php echo h($row['bin_status']); ?></td>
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
