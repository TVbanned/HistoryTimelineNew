<?php
/**
 * 时间线后台接口：登录鉴权 + 增删改查
 * 部署位置：网站根目录（与 index.html 同级），如 /www/wwwroot/39.96.61.144/admin_api.php
 * 数据库与管理密码均从环境变量读取，不在源码中暴露。
 */
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = (int)(getenv('DB_PORT') ?: 3306);
$user = getenv('DB_USER') ?: 'mydb_user';
$pass = getenv('DB_PASS');
$db   = getenv('DB_NAME') ?: 'mydb';
$adminPass = getenv('ADMIN_PASS');

function respond($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function requireAuth() {
    if (empty($_SESSION['admin'])) {
        respond(['error' => '未登录'], 401);
    }
}

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = [];
}
$action = $input['action'] ?? ($_GET['action'] ?? '');

$conn = @new mysqli($host, $user, $pass, $db, $port);
if ($conn->connect_errno) {
    respond(['error' => '数据库连接失败'], 500);
}
$conn->set_charset('utf8mb4');

switch ($action) {
    case 'login':
        $pw = $input['password'] ?? '';
        if ($adminPass !== null && $adminPass !== '' && hash_equals($adminPass, $pw)) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            respond(['ok' => true]);
        }
        respond(['ok' => false, 'error' => '密码错误'], 401);

    case 'logout':
        $_SESSION = [];
        session_destroy();
        respond(['ok' => true]);

    case 'check':
        respond(['authed' => !empty($_SESSION['admin'])]);

    case 'list':
        requireAuth();
        $sql = 'SELECT id, side, kind, dynasty, name, start_year, end_year, note, priority, sort_order FROM timeline_events ORDER BY id ASC';
        $result = $conn->query($sql);
        if (!$result) {
            respond(['error' => '查询失败: ' . $conn->error], 500);
        }
        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        respond(['ok' => true, 'rows' => $rows]);

    case 'create':
        requireAuth();
        respond(saveEvent($conn, $input, null));

    case 'update':
        requireAuth();
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) {
            respond(['error' => '缺少有效 id'], 400);
        }
        respond(saveEvent($conn, $input, $id));

    case 'delete':
        requireAuth();
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) {
            respond(['error' => '缺少有效 id'], 400);
        }
        $stmt = $conn->prepare('DELETE FROM timeline_events WHERE id = ?');
        $stmt->bind_param('i', $id);
        if (!$stmt->execute()) {
            respond(['error' => '删除失败: ' . $stmt->error], 500);
        }
        respond(['ok' => true]);

    default:
        respond(['error' => '未知操作'], 400);
}

/**
 * 校验并保存一条事件（create / update 共用）。
 * @param mysqli $conn
 * @param array  $in   输入数据
 * @param int|null $id  为 null 表示新增，否则更新该 id
 */
function saveEvent($conn, $in, $id) {
    $side    = $in['side'] ?? '';
    $kind    = $in['kind'] ?? '';
    $dynasty = $in['dynasty'] ?? '';
    $name    = trim((string)($in['name'] ?? ''));
    $start   = trim((string)($in['start_year'] ?? ''));
    $end     = trim((string)($in['end_year'] ?? ''));
    $note    = trim((string)($in['note'] ?? ''));
    $priority = (int)($in['priority'] ?? 3);

    if (!in_array($side, ['china', 'west'], true)) {
        return ['ok' => false, 'error' => 'side 取值无效'];
    }
    if (!in_array($kind, ['dynasty', 'period', 'event'], true)) {
        return ['ok' => false, 'error' => 'kind 取值无效'];
    }
    if ($name === '' || $start === '') {
        return ['ok' => false, 'error' => '名称和起始年份不能为空'];
    }
    if ($priority < 1 || $priority > 5) {
        return ['ok' => false, 'error' => 'priority 取值无效'];
    }

    $dynasty = ($dynasty === '') ? null : $dynasty;
    $end     = ($end === '') ? null : $end;
    $note    = ($note === '') ? null : $note;

    if ($id === null) {
        $stmt = $conn->prepare(
            'INSERT INTO timeline_events (side, kind, dynasty, name, start_year, end_year, note, priority, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)'
        );
        $stmt->bind_param('sssssssi', $side, $kind, $dynasty, $name, $start, $end, $note, $priority);
    } else {
        $stmt = $conn->prepare(
            'UPDATE timeline_events SET side=?, kind=?, dynasty=?, name=?, start_year=?, end_year=?, note=?, priority=? WHERE id=?'
        );
        $stmt->bind_param('sssssssii', $side, $kind, $dynasty, $name, $start, $end, $note, $priority, $id);
    }

    if (!$stmt->execute()) {
        return ['ok' => false, 'error' => '保存失败: ' . $stmt->error];
    }
    return ['ok' => true, 'id' => $id === null ? $conn->insert_id : $id];
}
