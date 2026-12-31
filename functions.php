<?php
require_once __DIR__ . '/config.php';

function h($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect_to($path)
{
    header('Location: ' . $path);
    exit;
}

function db_all($conn, $sql)
{
    if (!$conn) {
        return array();
    }
    $result = mysqli_query($conn, $sql);
    if (!$result) {
        return array();
    }
    $rows = array();
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    mysqli_free_result($result);
    return $rows;
}

function db_one($conn, $sql)
{
    $rows = db_all($conn, $sql);
    return count($rows) ? $rows[0] : null;
}

function db_count($conn, $sql)
{
    $row = db_one($conn, $sql);
    if (!$row) {
        return 0;
    }
    $values = array_values($row);
    return (int) ($values[0] ?? 0);
}

function post_value($key, $default = '')
{
    return isset($_POST[$key]) ? trim((string) $_POST[$key]) : $default;
}

function get_value($key, $default = '')
{
    return isset($_GET[$key]) ? trim((string) $_GET[$key]) : $default;
}

function badge_class($priority)
{
    if ($priority === 'High') {
        return 'danger';
    }
    if ($priority === 'Medium') {
        return 'warning text-dark';
    }
    if ($priority === 'Low') {
        return 'success';
    }
    return 'secondary';
}

function weather_options()
{
    return array(
        'Sunny',
        'Clear',
        'Partly cloudy',
        'Cloudy',
        'Overcast',
        'Mist',
        'Fog',
        'Patchy rain nearby',
        'Light rain',
        'Moderate rain',
        'Thunderstorm',
        'Dust storm',
        'Sandstorm',
    );
}

function call_python_prediction($bin_capacity, $fill_level, $waste_type, $temperature, $humidity, $weather_condition)
{
    global $PYTHON_COMMAND, $PREDICT_SCRIPT;

    $command = escapeshellcmd($PYTHON_COMMAND)
        . ' ' . escapeshellarg($PREDICT_SCRIPT)
        . ' --bin-capacity ' . escapeshellarg((string) $bin_capacity)
        . ' --fill-level ' . escapeshellarg((string) $fill_level)
        . ' --waste-type ' . escapeshellarg((string) $waste_type)
        . ' --temperature ' . escapeshellarg((string) $temperature)
        . ' --humidity ' . escapeshellarg((string) $humidity)
        . ' --weather-condition ' . escapeshellarg((string) $weather_condition);

    $output = shell_exec($command);
    if (!$output) {
        return array(
            'ok' => false,
            'error' => 'Python prediction command returned no output.',
        );
    }

    $decoded = json_decode($output, true);
    if (!is_array($decoded)) {
        return array(
            'ok' => false,
            'error' => 'Python prediction output was not valid JSON.',
            'raw' => $output,
        );
    }

    $decoded['ok'] = true;
    return $decoded;
}

