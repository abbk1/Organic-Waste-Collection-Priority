<?php
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/functions.php';

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn) {
    $location_name = mysqli_real_escape_string($conn, post_value('location_name'));
    $city_region = mysqli_real_escape_string($conn, post_value('city_region'));
    $location_type = mysqli_real_escape_string($conn, post_value('location_type'));
    $notes = mysqli_real_escape_string($conn, post_value('notes'));

    $sql = "INSERT INTO locations (location_name, city_region, location_type, notes)
            VALUES ('$location_name', '$city_region', '$location_type', '$notes')";

    if (mysqli_query($conn, $sql)) {
        $message = 'Location saved successfully.';
    } else {
        $message = 'Database error: ' . mysqli_error($conn);
    }
}

require __DIR__ . '/header.php';
?>

<div class="card-box p-4">
    <h2 class="h5 fw-bold mb-3">Add Location</h2>
    <?php if ($message): ?><div class="alert alert-info"><?php echo h($message); ?></div><?php endif; ?>
    <form method="post" class="row g-3">
        <div class="col-md-6">
            <label class="form-label">Location name</label>
            <input class="form-control" name="location_name" required placeholder="Market Area">
        </div>
        <div class="col-md-6">
            <label class="form-label">City / Region</label>
            <input class="form-control" name="city_region" required placeholder="Lagos, Nigeria">
        </div>
        <div class="col-md-6">
            <label class="form-label">Location type</label>
            <select class="form-select" name="location_type" required>
                <option>Market</option>
                <option>Restaurant/Food Court</option>
                <option>Residential</option>
                <option>School</option>
                <option>Hospital</option>
                <option>Bus Station</option>
            </select>
        </div>
        <div class="col-12">
            <label class="form-label">Notes</label>
            <textarea class="form-control" name="notes" rows="3"></textarea>
        </div>
        <div class="col-12">
            <button class="btn btn-success" <?php echo $conn ? '' : 'disabled'; ?>><i class="bi bi-save me-2"></i>Save Location</button>
            <a class="btn btn-outline-secondary" href="dashboard.php">Back</a>
        </div>
    </form>
</div>

<?php require __DIR__ . '/footer.php'; ?>

