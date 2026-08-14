<?php
/**
 * 时间线后台接口：登录鉴权 + 增删改查
 * 部署位置：网站根目录（与 index.html 同级），如 /www/wwwroot/39.96.61.144/admin_api.php
 * 数据库与管理密码均从环境变量读取，不在源码中暴露。
 *
 * 鉴权采用无状态 HMAC Token（通过 X-Auth-Token / Authorization: Bearer 头传递），
 * 避免跨域场景下依赖 Cookie/Session；本地开发页面可跨域直连本接口。
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// 安全说明：后台与接口同源部署（相对路径调用），无需 CORS；
// 移除 Access-Control-Allow-Origin 可阻断任意网站跨站调用本管理接口。

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = (int)(getenv('DB_PORT') ?: 3306);
$user = getenv('DB_USER') ?: 'mydb_user';
$pass = getenv('DB_PASS');
$db   = getenv('DB_NAME') ?: 'mydb';
$adminPass = getenv('ADMIN_PASS');

/**
 * 登录限流：基于文件记录每个 IP 的失败次数，超过阈值后临时锁定。
 * 状态文件写在脚本同目录（点文件，nginx 已屏蔽其 HTTP 访问）。
 */

function rateStateFile() {
    return __DIR__ . '/.admin_login_state.json';
}

function rateReadState() {
    $file = rateStateFile();
    if (!is_file($file)) return [];
    $raw = @file_get_contents($file);
    $state = json_decode((string)$raw, true);
    return is_array($state) ? $state : [];
}

function rateWriteState($state) {
    @file_put_contents(rateStateFile(), json_encode($state), LOCK_EX);
}

/** 检查是否被锁定；返回剩余锁定秒数，0 表示未锁定。只读，不计数。 */
function rateLockCheck($ip) {
    $state = rateReadState();
    $now = time();
    $rec = $state[$ip] ?? null;
    if ($rec && isset($rec['unlock']) && (int)$rec['unlock'] > $now) {
        return (int)$rec['unlock'] - $now;
    }
    return 0;
}

/** 记录一次登录尝试（成功/失败），失败计数达到阈值则锁定该 IP。 */
function rateRecord($ip, $success) {
    $state = rateReadState();
    $now = time();
    $window = 900;   // 失败计数窗口：15 分钟
    $maxFail = 5;    // 窗口内最多允许失败次数
    $lockSec = 900;  // 触发锁定后的锁定时长：15 分钟

    // 清理过期记录
    foreach ($state as $k => $v) {
        if (is_array($v) && (int)($v['unlock'] ?? 0) < $now
            && $now - (int)($v['last'] ?? 0) > $window * 2) {
            unset($state[$k]);
        }
    }

    $rec = $state[$ip] ?? ['fails' => 0, 'unlock' => 0, 'last' => 0];
    if ((int)$rec['unlock'] > $now) {
        return; // 已锁定期间不重复计数
    }
    if ($success) {
        $rec = ['fails' => 0, 'unlock' => 0, 'last' => $now];
    } else {
        if ($now - (int)($rec['last'] ?? 0) > $window) {
            $rec['fails'] = 0;
        }
        $rec['fails'] = (int)($rec['fails'] ?? 0) + 1;
        $rec['last'] = $now;
        if ($rec['fails'] >= $maxFail) {
            $rec['unlock'] = $now + $lockSec;
            $rec['fails'] = 0;
        }
    }
    $state[$ip] = $rec;
    rateWriteState($state);
}

function respond($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function base64url_encode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64url_decode($data) {
    return base64_decode(strtr($data, '-_', '+/'));
}

function makeToken($secret) {
    $payload = base64url_encode(json_encode([
        'exp' => time() + 604800, // 7 天有效
        'r'   => bin2hex(random_bytes(8)),
    ]));
    return $payload . '.' . hash_hmac('sha256', $payload, $secret);
}

function verifyToken($token, $secret) {
    if (!is_string($token) || $token === '') return false;
    $parts = explode('.', $token);
    if (count($parts) !== 2) return false;
    list($payload, $sig) = $parts;
    if (!hash_equals(hash_hmac('sha256', $payload, $secret), $sig)) return false;
    $data = json_decode(base64url_decode($payload), true);
    return is_array($data) && isset($data['exp']) && $data['exp'] > time();
}

function getToken() {
    $h = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '';
    if (is_string($h) && $h !== '') return $h;
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (is_string($auth) && stripos($auth, 'Bearer ') === 0) {
        return trim(substr($auth, 7));
    }
    return '';
}

function requireAuth($adminPass) {
    if (!verifyToken(getToken(), $adminPass)) {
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
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $retry = rateLockCheck($ip);
        if ($retry > 0) {
            respond(['ok' => false, 'error' => '尝试次数过多，请 ' . (int)ceil($retry / 60) . ' 分钟后再试'], 429);
        }
        $pw = $input['password'] ?? '';
        $ok = ($adminPass !== null && $adminPass !== '' && hash_equals($adminPass, $pw));
        rateRecord($ip, $ok);
        if ($ok) {
            respond(['ok' => true, 'token' => makeToken($adminPass)]);
        }
        respond(['ok' => false, 'error' => '密码错误'], 401);

    case 'logout':
        respond(['ok' => true]);

    case 'check':
        respond(['authed' => verifyToken(getToken(), $adminPass)]);

    case 'list':
        requireAuth($adminPass);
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
        requireAuth($adminPass);
        respond(saveEvent($conn, $input, null));

    case 'update':
        requireAuth($adminPass);
        $id = (int)($input['id'] ?? 0);
        if ($id <= 0) {
            respond(['error' => '缺少有效 id'], 400);
        }
        respond(saveEvent($conn, $input, $id));

    case 'delete':
        requireAuth($adminPass);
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
