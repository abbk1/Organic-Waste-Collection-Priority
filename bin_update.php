<?php
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/functions.php';

$id = (int) get_value('id');
$message = '';
$locations = db_all($conn, 'SELECT * FROM locations ORDER BY location_name ASC');
$bin = $id ? db_one($conn, "SELECT * FROM bins WHERE id = $id") : null;

if (!$bin) {
    require __DIR__ . '/header.php';
    echo '<div class="alert alert-danger">Bin not found.</div>';
    require __DIR__ . '/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn) {
    $bin_code = mysqli_real_escape_string($conn, strtoupper(post_value('bin_code')));
    $bin_number = mysqli_real_escape_string($conn, post_value('bin_number'));
    $location_id = (int) post_value('location_id');
    $bin_capacity = (float) post_value('bin_capacity');
    $waste_type = mysqli_real_escape_string($conn, post_value('waste_type'));
    $status = mysqli_real_escape_string($conn, post_value('status'));

    $sql = "UPDATE bins
            SET bin_code = '$bin_code',
                bin_number = '$bin_number',
                location_id = $location_id,
                bin_capacity = $bin_capacity,
                waste_type = '$waste_type',
                status = '$status'
            WHERE id = $id";

    if (mysqli_query($conn, $sql)) {
        redirect_to('bins.php?message=Bin updated successfully');
    } else {
        $message = 'Database error: ' . mysqli_error($conn);
    }
}

require __DIR__ . '/header.php';
?>

<div class="card-box p-4">
    <h2 class="h5 fw-bold mb-3">Update Bin</h2>
    <?php if ($message): ?><div class="alert alert-danger"><?php echo h($message); ?></div><?php endif; ?>
    <form method="post" class="row g-3">
        <div class="col-md-4">
            <label class="form-label">Bin code</label>
            <input class="form-control" name="bin_code" required value="<?php echo h($bin['bin_code']); ?>">
        </div>
        <div class="col-md-4">
            <label class="form-label">Bin number</label>
            <input class="form-control" name="bin_number" value="<?php echo h($bin['bin_number']); ?>">
        </div>
        <div class="col-md-4">
            <label class="form-label">Location</label>
            <select class="form-select" name="location_id">
                <?php foreach ($locations as $location): ?>
                    <option value="<?php echo (int) $location['id']; ?>" <?php echo $bin['location_id'] == $location['id'] ? 'selected' : ''; ?>>
                        <?php echo h($location['location_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Bin capacity</label>
            <input class="form-control" type="number" step="0.01" name="bin_capacity" value="<?php echo h($bin['bin_capacity']); ?>">
        </div>
        <div class="col-md-4">
            <label class="form-label">Waste type</label>
            <select class="form-select" name="waste_type">
                <?php foreach (array('Organic', 'Mixed', 'Paper', 'Plastic', 'Metal', 'Recyclable/Inorganic') as $type): ?>
                    <option <?php echo $bin['waste_type'] === $type ? 'selected' : ''; ?>><?php echo h($type); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Status</label>
            <select class="form-select" name="status">
                <?php foreach (array('Active', 'Inactive', 'Maintenance') as $status): ?>
                    <option <?php echo $bin['status'] === $status ? 'selected' : ''; ?>><?php echo h($status); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12">
            <button class="btn btn-success"><i class="bi bi-save me-2"></i>Update Bin</button>
            <a class="btn btn-outline-secondary" href="bins.php">Cancel</a>
        </div>
    </form>
</div>

<?php require __DIR__ . '/footer.php'; ?>

