<?php
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/functions.php';

$message = '';
$locations = db_all($conn, 'SELECT * FROM locations ORDER BY location_name ASC');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn) {
    $bin_code = mysqli_real_escape_string($conn, strtoupper(post_value('bin_code')));
    $bin_number = mysqli_real_escape_string($conn, post_value('bin_number'));
    $location_id = (int) post_value('location_id');
    $bin_capacity = (float) post_value('bin_capacity');
    $waste_type = mysqli_real_escape_string($conn, post_value('waste_type'));
    $status = mysqli_real_escape_string($conn, post_value('status', 'Active'));

    $sql = "INSERT INTO bins (bin_code, bin_number, location_id, bin_capacity, waste_type, status)
            VALUES ('$bin_code', '$bin_number', $location_id, $bin_capacity, '$waste_type', '$status')";

    if (mysqli_query($conn, $sql)) {
        redirect_to('bins.php?message=Bin saved successfully');
    } else {
        $message = 'Database error: ' . mysqli_error($conn);
    }
}

require __DIR__ . '/header.php';
?>

<div class="card-box p-4">
    <h2 class="h5 fw-bold mb-3">Add Bin</h2>
    <?php if ($message): ?><div class="alert alert-danger"><?php echo h($message); ?></div><?php endif; ?>
    <form method="post" class="row g-3">
        <div class="col-md-4">
            <label class="form-label">Bin code</label>
            <input class="form-control" name="bin_code" required placeholder="BIN-001">
        </div>
        <div class="col-md-4">
            <label class="form-label">Bin number</label>
            <input class="form-control" name="bin_number" placeholder="B-01">
        </div>
        <div class="col-md-4">
            <label class="form-label">Location</label>
            <select class="form-select" name="location_id" required>
                <?php foreach ($locations as $location): ?>
                    <option value="<?php echo (int) $location['id']; ?>"><?php echo h($location['location_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Bin capacity</label>
            <input class="form-control" type="number" step="0.01" name="bin_capacity" required placeholder="100">
        </div>
        <div class="col-md-4">
            <label class="form-label">Waste type</label>
            <select class="form-select" name="waste_type">
                <option>Organic</option>
                <option>Mixed</option>
                <option>Paper</option>
                <option>Plastic</option>
                <option>Metal</option>
                <option>Recyclable/Inorganic</option>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Status</label>
            <select class="form-select" name="status">
                <option>Active</option>
                <option>Inactive</option>
                <option>Maintenance</option>
            </select>
        </div>
        <div class="col-12">
            <button class="btn btn-success" <?php echo $conn && count($locations) ? '' : 'disabled'; ?>><i class="bi bi-save me-2"></i>Save Bin</button>
            <a class="btn btn-outline-secondary" href="bins.php">Cancel</a>
        </div>
    </form>
</div>

<?php require __DIR__ . '/footer.php'; ?>

