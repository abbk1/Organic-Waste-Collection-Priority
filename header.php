<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo h($APP_NAME); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="web_assets/css/app.css" rel="stylesheet">
</head>
<body>
<aside class="sidebar">
    <div class="p-4 border-bottom">
        <div class="d-flex align-items-center gap-3">
            <span class="metric-icon"><i class="bi bi-recycle"></i></span>
            <div>
                <div class="fw-bold">SmartWaste DSS</div>
                <small class="text-muted">Python ML + PHP/MySQL</small>
            </div>
        </div>
    </div>
    <nav class="p-3">
        <a class="nav-link-app nav-link-highlight" href="predicted.php"><i class="bi bi-list-check"></i> Manage Predictions</a>
        <a class="nav-link-app" href="dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
        <a class="nav-link-app" href="location_add.php"><i class="bi bi-geo-alt"></i> Add Location</a>
        <a class="nav-link-app" href="bin_add.php"><i class="bi bi-trash3"></i> Add Bin</a>
        <a class="nav-link-app" href="bins.php"><i class="bi bi-list-ul"></i> Manage Bins</a>
        <a class="nav-link-app" href="predict.php"><i class="bi bi-cpu"></i> Predict Priority</a>
    </nav>
</aside>
<main class="main">
    <header class="topbar px-4 py-3">
        <div class="d-flex flex-wrap align-items-center gap-3">
            <div class="me-auto">
                <h1 class="h4 fw-bold mb-0"><?php echo h($APP_NAME); ?></h1>
                <small class="text-muted">Register bins, enter climate parameters, and predict priority using your trained Python model.</small>
            </div>
            <a class="btn btn-sm btn-outline-primary" href="predicted.php"><i class="bi bi-list-check me-1"></i>Manage Predictions</a>
            <span class="badge text-bg-light border px-3 py-2"><i class="bi bi-clock me-1"></i><?php echo h(date('D, d M Y H:i')); ?></span>
        </div>
    </header>
    <div class="p-4">
<?php if (!isset($conn) || !$conn): ?>
    <div class="alert alert-warning">
        <strong>MySQL is not connected.</strong>
        Import <code>sql/schema.sql</code> and update <code>config.php</code> if your MySQL credentials are different.
    </div>
<?php endif; ?>
