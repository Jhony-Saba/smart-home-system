<?php
// sendCommand.php
// Receives a natural language command, extracts room/device/status, updates DB only if ESP32 command succeeds.

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/connection.php';
require_once __DIR__ . '/../connection/sendData.php';

function norm($s) {
    $s = strtolower(trim((string)$s));
    $s = preg_replace('/\s+/', ' ', $s);
    return $s;
}

function detectStatus($command) {
    $c = norm($command);

    if (strpos($c, 'turn off') !== false || strpos($c, 'switch off') !== false || strpos($c, 'power off') !== false) {
        return 'off';
    }
    if (strpos($c, 'turn on') !== false || strpos($c, 'switch on') !== false || strpos($c, 'power on') !== false) {
        return 'on';
    }

    // Map open/close to on/off for backend
    if (preg_match('/\b(open|unlock|start)\b/', $c)) {
        return 'on';
    }
    if (preg_match('/\b(close|lock|stop)\b/', $c)) {
        return 'off';
    }

    if (preg_match('/\bon\b/', $c)) {
        return 'on';
    }
    if (preg_match('/\boff\b/', $c)) {
        return 'off';
    }

    return null;
}

function wantsAllDevices($command) {
    $c = norm($command);
    return (strpos($c, 'all') !== false) || (strpos($c, 'everything') !== false) || (strpos($c, 'all devices') !== false);
}

function detectRoomId($command) {
    $c = norm($command);

    if (strpos($c, 'kitchen') !== false) return 1;
    if (strpos($c, 'bedroom') !== false) return 2;
    if (strpos($c, 'living room') !== false || strpos($c, 'livingroom') !== false) return 3;
    if (strpos($c, 'main door') !== false || (strpos($c, 'door') !== false && strpos($c, 'bedroom') === false)) return 4;
    if (strpos($c, 'tank') !== false) return 5;

    return 0;
}

function detectDeviceId($roomId, $command) {
    $c = norm($command);

    $maps = [
        1 => [ // kitchen
            'light' => 4,
            'window' => 5,
            'gas' => 6,
            'stove' => 6,
            'refrigerator' => 7,
            'fridge' => 7,
        ],
        2 => [ // bedroom
            'light' => 10,
            'window' => 11,
            'curtain' => 12,
            'curtains' => 12,
        ],
        3 => [ // living room
            'light' => 1,
            'tv' => 2,
            'television' => 2,
            'ac' => 3,
            'air conditioner' => 3,
        ],
        4 => [ // main door
            'door' => 13,
            'main door' => 13,
            'lock' => 13,
        ],
        5 => [ // tank
            'pump' => 14,
            'water pump' => 14,
        ],
    ];

    if (!isset($maps[$roomId])) return 0;

    $keys = array_keys($maps[$roomId]);
    usort($keys, function($a, $b) { return strlen($b) - strlen($a); });

    foreach ($keys as $k) {
        if (strpos($c, $k) !== false) {
            return (int)$maps[$roomId][$k];
        }
    }

    return 0;
}

function getRoomDeviceIds($conn, $roomId) {
    $ids = [];
    $sql = $conn->prepare('SELECT device_id FROM devices WHERE room_id = ? ORDER BY device_id ASC');
    if (!$sql) {
        return $ids;
    }
    $sql->bind_param('i', $roomId);
    if ($sql->execute()) {
        $result = $sql->get_result();
        while ($row = $result->fetch_assoc()) {
            $ids[] = (int)$row['device_id'];
        }
    }
    $sql->close();
    return $ids;
}

function getDeviceRow($conn, $deviceId, $roomId) {
    $sql = $conn->prepare('SELECT device_id, device_name, status FROM devices WHERE device_id = ? AND room_id = ? LIMIT 1');
    if (!$sql) {
        return null;
    }
    $sql->bind_param('ii', $deviceId, $roomId);
    $sql->execute();
    $res = $sql->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $sql->close();
    if (!$row) return null;
    return [
        'device_id' => (int)$row['device_id'],
        'device_name' => (string)$row['device_name'],
        'status' => (string)$row['status'],
    ];
}

function updateDeviceStatus($conn, $deviceId, $roomId, $status) {
    $sql = $conn->prepare('UPDATE devices SET status = ? WHERE device_id = ? AND room_id = ?');
    if (!$sql) {
        return ['ok' => false, 'affected' => 0];
    }
    $sql->bind_param('sii', $status, $deviceId, $roomId);
    $ok = $sql->execute();
    $affected = $sql->affected_rows;
    $sql->close();
    return ['ok' => (bool)$ok, 'affected' => (int)$affected];
}

function requireDoorPassIfNeeded($roomId, $deviceId, $status, $pass) {
    if ((int)$roomId !== 4 || (int)$deviceId !== 13 || $status !== 'on') {
        return null;
    }

    $pass = trim((string)$pass);
    if ($pass === '' || !ctype_digit($pass)) {
        return 'Main door password is required (numbers only).';
    }

    return null;
}

function doorPassAllowed($conn, $pass) {
    // Requires authenticated session to check user access.
    session_start();

    if (!isset($_SESSION['username'], $_SESSION['password']) || trim((string)$_SESSION['username']) === '' || trim((string)$_SESSION['password']) === '') {
        return ['ok' => false, 'error' => 'Unauthorized'];
    }

    $username = trim((string)$_SESSION['username']);
    $password = trim((string)$_SESSION['password']);
    $sessionUserId = (int)($_SESSION['user_id'] ?? 0);

    $userSql = $conn->prepare('SELECT user_id FROM users WHERE username = ? AND password = ? LIMIT 1');
    if (!$userSql) {
        return ['ok' => false, 'error' => 'Database error'];
    }
    $userSql->bind_param('ss', $username, $password);
    $userSql->execute();
    $res = $userSql->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $userSql->close();

    if (!$row) {
        return ['ok' => false, 'error' => 'Unauthorized'];
    }

    $userId = $sessionUserId > 0 ? $sessionUserId : (int)$row['user_id'];
    $deviceId = 13;
    $passInt = (int)$pass;

    $doorSql = $conn->prepare('SELECT id FROM main_door WHERE user_id = ? AND device_id = ? AND pass = ? LIMIT 1');
    if (!$doorSql) {
        return ['ok' => false, 'error' => 'Database error'];
    }

    $doorSql->bind_param('iii', $userId, $deviceId, $passInt);
    $doorSql->execute();
    $doorRes = $doorSql->get_result();
    $allowed = $doorRes && $doorRes->num_rows > 0;
    $doorSql->close();

    if (!$allowed) {
        return ['ok' => false, 'error' => 'Access denied'];
    }

    return ['ok' => true, 'error' => null];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    echo json_encode(['success' => false, 'error' => 'Invalid JSON']);
    exit;
}

$command = trim((string)($data['command'] ?? ''));
$pass = trim((string)($data['pass'] ?? ''));

if ($command === '') {
    echo json_encode(['success' => false, 'error' => 'No command provided']);
    exit;
}

$roomId = detectRoomId($command);
$status = detectStatus($command);
$all = wantsAllDevices($command);
$deviceId = ($roomId > 0 && !$all) ? detectDeviceId($roomId, $command) : 0;

if ($roomId <= 0) {
    echo json_encode([
        'success' => false,
        'status' => 'error',
        'message' => 'Room not detected. Include: kitchen / bedroom / living room / main door / tank.',
        'received_command' => $command,
    ]);
    exit;
}

if ($status !== 'on' && $status !== 'off') {
    echo json_encode([
        'success' => false,
        'status' => 'error',
        'message' => 'Action not detected. Include: on/off or open/close.',
        'received_command' => $command,
        'analysis' => ['room_id' => $roomId],
    ]);
    exit;
}

$conn = startConnection();

if ($all) {
    $deviceIds = getRoomDeviceIds($conn, $roomId);
    if (count($deviceIds) === 0) {
        stopConnection($conn);
        echo json_encode([
            'success' => false,
            'status' => 'error',
            'message' => 'No devices found for this room',
            'received_command' => $command,
            'analysis' => ['room_id' => $roomId, 'status' => $status, 'all' => true],
        ]);
        exit;
    }

    $changed = 0;
    $failed = 0;

    foreach ($deviceIds as $did) {
        $before = getDeviceRow($conn, $did, $roomId);
        $beforeStatus = $before ? (string)$before['status'] : null;

        $cmdRes = sendDeviceCommand($did, $roomId, $status);
        $cmdOk = (bool)($cmdRes['command_done'] ?? false);

        if (!$cmdOk) {
            $failed++;
            continue;
        }

        $upd = updateDeviceStatus($conn, $did, $roomId, $status);
        if (!($upd['ok'] ?? false)) {
            $failed++;
            continue;
        }

        if ($beforeStatus !== null && strtolower(trim($beforeStatus)) !== $status) {
            $changed++;
        }
    }

    stopConnection($conn);

    echo json_encode([
        'success' => $failed === 0,
        'status' => $failed === 0 ? 'success' : 'partial',
        'message' => $failed === 0 ? 'Room devices updated' : 'Some devices could not be updated (ESP32 offline?)',
        'received_command' => $command,
        'analysis' => ['room_id' => $roomId, 'status' => $status, 'all' => true],
        'summary' => ['total' => count($deviceIds), 'changed' => $changed, 'failed' => $failed],
    ]);
    exit;
}

if ($deviceId <= 0) {
    stopConnection($conn);
    echo json_encode([
        'success' => false,
        'status' => 'error',
        'message' => 'Device not detected for this room. Include device name (light/tv/ac/window/curtains/gas/fridge/door/pump).',
        'received_command' => $command,
        'analysis' => ['room_id' => $roomId],
    ]);
    exit;
}

$passErr = requireDoorPassIfNeeded($roomId, $deviceId, $status, $pass);
if ($passErr !== null) {
    stopConnection($conn);
    echo json_encode([
        'success' => false,
        'status' => 'error',
        'message' => $passErr,
        'received_command' => $command,
        'analysis' => ['room_id' => $roomId, 'device_id' => $deviceId, 'status' => $status, 'all' => false],
    ]);
    exit;
}

if ((int)$roomId === 4 && (int)$deviceId === 13 && $status === 'on') {
    $auth = doorPassAllowed($conn, $pass);
    if (!($auth['ok'] ?? false)) {
        stopConnection($conn);
        echo json_encode([
            'success' => false,
            'status' => 'error',
            'message' => $auth['error'] ?? 'Unauthorized',
            'received_command' => $command,
            'analysis' => ['room_id' => $roomId, 'device_id' => $deviceId, 'status' => $status, 'all' => false],
        ]);
        exit;
    }
}

$before = getDeviceRow($conn, $deviceId, $roomId);
$beforeStatus = $before ? (string)$before['status'] : null;
$beforeName = $before ? (string)$before['device_name'] : null;

$commandResult = sendDeviceCommand($deviceId, $roomId, $status);
if (!($commandResult['command_done'] ?? false)) {
    stopConnection($conn);
    echo json_encode([
        'success' => false,
        'status' => 'error',
        'message' => $commandResult['message'] ?? 'Device command failed',
        'received_command' => $command,
        'analysis' => ['room_id' => $roomId, 'device_id' => $deviceId, 'status' => $status, 'all' => false],
        'device' => ['device_id' => $deviceId, 'device_name' => $beforeName, 'previous_status' => $beforeStatus, 'requested_status' => $status],
        'command_done' => false,
    ]);
    exit;
}

$upd = updateDeviceStatus($conn, $deviceId, $roomId, $status);
stopConnection($conn);

if (!($upd['ok'] ?? false)) {
    echo json_encode([
        'success' => false,
        'status' => 'error',
        'message' => 'Database update failed (status not changed).',
        'received_command' => $command,
        'analysis' => ['room_id' => $roomId, 'device_id' => $deviceId, 'status' => $status, 'all' => false],
        'device' => ['device_id' => $deviceId, 'device_name' => $beforeName, 'previous_status' => $beforeStatus, 'requested_status' => $status],
        'command_done' => true,
    ]);
    exit;
}

$changed = ($beforeStatus !== null && strtolower(trim($beforeStatus)) !== $status);

echo json_encode([
    'success' => true,
    'status' => 'success',
    'message' => $changed ? 'Device status changed' : 'Device status already set',
    'received_command' => $command,
    'analysis' => ['room_id' => $roomId, 'device_id' => $deviceId, 'status' => $status, 'all' => false],
    'device' => [
        'device_id' => $deviceId,
        'device_name' => $beforeName,
        'previous_status' => $beforeStatus,
        'new_status' => $status,
        'changed' => $changed,
    ],
    'command_done' => true,
]);
exit;
?>
