<?php
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/functions.php';

$message = get_value('message');
$location_filter = get_value('location_id');
$waste_filter = get_value('waste_type');
$status_filter = get_value('status');

$where = array();
if ($location_filter !== '') {
    $where[] = 'l.id = ' . (int) $location_filter;
}
if ($conn && $waste_filter !== '') {
    $where[] = "b.waste_type = '" . mysqli_real_escape_string($conn, $waste_filter) . "'";
}
if ($conn && $status_filter !== '') {
    $where[] = "b.status = '" . mysqli_real_escape_string($conn, $status_filter) . "'";
}
$where_sql = count($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$locations = db_all($conn, 'SELECT * FROM locations ORDER BY location_name ASC');
$bins = db_all($conn, "
    SELECT b.*, l.location_name, l.city_region
    FROM bins b
    JOIN locations l ON l.id = b.location_id
    $where_sql
    ORDER BY b.updated_at DESC
");

require __DIR__ . '/header.php';
?>

<section class="card-box p-4">
    <div class="d-flex flex-wrap gap-3 justify-content-between align-items-end mb-3">
        <div>
            <h2 class="h5 fw-bold mb-1">Manage Bins</h2>
            <p class="text-muted mb-0">Register, update, filter, and select bins for prediction.</p>
        </div>
        <a class="btn btn-success" href="bin_add.php"><i class="bi bi-plus-lg me-2"></i>Add Bin</a>
    </div>

    <?php if ($message): ?><div class="alert alert-success"><?php echo h($message); ?></div><?php endif; ?>

    <form method="get" class="row g-2 mb-3">
        <div class="col-md-4">
            <select class="form-select" name="location_id">
                <option value="">All locations</option>
                <?php foreach ($locations as $location): ?>
                    <option value="<?php echo (int) $location['id']; ?>" <?php echo $location_filter == $location['id'] ? 'selected' : ''; ?>>
                        <?php echo h($location['location_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <select class="form-select" name="waste_type">
                <option value="">All waste types</option>
                <?php foreach (array('Organic', 'Mixed', 'Paper', 'Plastic', 'Metal', 'Recyclable/Inorganic') as $type): ?>
                    <option <?php echo $waste_filter === $type ? 'selected' : ''; ?>><?php echo h($type); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <select class="form-select" name="status">
                <option value="">All statuses</option>
                <?php foreach (array('Active', 'Inactive', 'Maintenance') as $status): ?>
                    <option <?php echo $status_filter === $status ? 'selected' : ''; ?>><?php echo h($status); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <button class="btn btn-outline-secondary w-100">Filter</button>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
            <tr>
                <th>Bin Code</th>
                <th>Bin Number</th>
                <th>Location</th>
                <th>Waste Type</th>
                <th>Capacity</th>
                <th>Status</th>
                <th>Updated</th>
                <th>Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php if (!count($bins)): ?>
                <tr><td colspan="8" class="text-center text-muted py-4">No bins found.</td></tr>
            <?php endif; ?>
            <?php foreach ($bins as $bin): ?>
                <tr>
                    <td class="fw-semibold"><?php echo h($bin['bin_code']); ?></td>
                    <td><?php echo h($bin['bin_number']); ?></td>
                    <td><?php echo h($bin['location_name']); ?></td>
                    <td><?php echo h($bin['waste_type']); ?></td>
                    <td><?php echo h($bin['bin_capacity']); ?></td>
                    <td><?php echo h($bin['status']); ?></td>
                    <td><?php echo h($bin['updated_at']); ?></td>
                    <td>
                        <a class="btn btn-sm btn-outline-primary" href="bin_update.php?id=<?php echo (int) $bin['id']; ?>">
                            <i class="bi bi-pencil"></i>
                        </a>
                        <a class="btn btn-sm btn-outline-success" href="predict.php?bin_id=<?php echo (int) $bin['id']; ?>">
                            <i class="bi bi-cpu"></i>
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require __DIR__ . '/footer.php'; ?>
