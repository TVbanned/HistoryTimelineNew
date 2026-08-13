<?php
/**
 * 时间线数据接口：从 MySQL 读取并返回前端所需 JSON
 * 部署位置：网站根目录（与 index.html 同级），如 /www/wwwroot/39.96.61.144/api.php
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('Access-Control-Allow-Origin: *');

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = (int)(getenv('DB_PORT') ?: 3306);
$user = getenv('DB_USER') ?: 'mydb_user';
$pass = getenv('DB_PASS');
$db   = getenv('DB_NAME') ?: 'mydb';

if ($pass === false || $pass === '') {
    http_response_code(500);
    echo json_encode(['error' => '数据库配置缺失'], JSON_UNESCAPED_UNICODE);
    exit;
}

mysqli_report(MYSQLI_REPORT_OFF);
$conn = @new mysqli($host, $user, $pass, $db, $port);
if ($conn->connect_errno) {
    http_response_code(500);
    echo json_encode(['error' => '数据库连接失败: ' . $conn->connect_error], JSON_UNESCAPED_UNICODE);
    exit;
}
$conn->set_charset('utf8mb4');

$result = $conn->query('SELECT side, kind, dynasty, name, start_year, end_year, note, priority FROM timeline_events ORDER BY id ASC');
if (!$result) {
    http_response_code(500);
    echo json_encode(['error' => '查询失败: ' . $conn->error], JSON_UNESCAPED_UNICODE);
    exit;
}

$ming = [];
$qing = [];
$republic = [];
$cn = [];
$we = [];
$west = [];
$eventPriority = [];
$expandedEvents = [];
$detailEvents = [];

while ($row = $result->fetch_assoc()) {
    $side = $row['side'];
    $kind = $row['kind'];
    $dynasty = $row['dynasty'];
    $name = $row['name'];
    $start = $row['start_year'];
    $end = $row['end_year'];
    $note = $row['note'];
    $priority = (int)$row['priority'];

    $noteVal = ($note !== null && $note !== '') ? $note : null;

    if ($side === 'china' && $kind === 'dynasty') {
        if ($dynasty === 'ming') {
            $ming[] = [$name, $start, $end, $noteVal];
        } elseif ($dynasty === 'qing') {
            $qing[] = [$name, $start, $end, $noteVal];
        } elseif ($dynasty === 'republic') {
            $republic[] = [$name, $start, $end, $noteVal];
        }
    } elseif ($side === 'west' && $kind === 'period') {
        $we[] = [$name, $start, $end, $noteVal];
    } elseif ($side === 'china' && $kind === 'event') {
        $cn[] = [$name, $start, $noteVal];
    } elseif ($side === 'west' && $kind === 'event') {
        $west[] = [$name, $start, $noteVal];
    }

    if ($priority === 1 || $priority === 2) {
        $eventPriority[$name] = $priority;
    } elseif ($priority === 4) {
        $expandedEvents[] = $name;
    } elseif ($priority === 5) {
        $detailEvents[] = $name;
    }
}

$conn->close();

echo json_encode([
    'ming' => $ming,
    'qing' => $qing,
    'republic' => $republic,
    'cn' => $cn,
    'we' => $we,
    'west' => $west,
    'eventPriority' => $eventPriority,
    'expandedEvents' => $expandedEvents,
    'detailEvents' => $detailEvents,
], JSON_UNESCAPED_UNICODE);
