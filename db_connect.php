<?php
require_once __DIR__ . '/config.php';

mysqli_report(MYSQLI_REPORT_OFF);
ini_set('mysqlnd.net_read_timeout', '2');
ini_set('default_socket_timeout', '2');

$conn = mysqli_init();
mysqli_options($conn, MYSQLI_OPT_CONNECT_TIMEOUT, 2);
if (defined('MYSQLI_OPT_READ_TIMEOUT')) {
    mysqli_options($conn, MYSQLI_OPT_READ_TIMEOUT, 2);
}

$connected = @mysqli_real_connect(
    $conn,
    $DB_HOST,
    $DB_USER,
    $DB_PASS,
    $DB_NAME,
    (int) $DB_PORT
);

if (!$connected) {
    $conn = false;
} else {
    mysqli_set_charset($conn, 'utf8mb4');
}
