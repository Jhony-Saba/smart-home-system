<?php

header("Content-Type: application/json");

require_once __DIR__ . "/connection.php";
require_once __DIR__ . "/../connection/sendData.php";

$tableName = "sensor_data";
$conn = startConnection();

function getTankValue($conn, $roomId, $sensorId)
{
    global $tableName;

    $sql = "SELECT value FROM {$tableName} WHERE room_id = ? AND sensor_id = ? LIMIT 1";
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return null;
    }

    $stmt->bind_param("ii", $roomId, $sensorId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();

    if (!$row || !isset($row["value"])) {
        return null;
    }

    return (float) $row["value"];
}

function getPumpSafetyState($conn, $roomId)
{
    $tank1 = getTankValue($conn, $roomId, 5);
    $tank2 = getTankValue($conn, $roomId, 6);
    $reasons = [];

    if ($tank1 !== null && $tank1 > 80) {
        $reasons[] = "Tank 1 is above 80%";
    }

    if ($tank2 !== null && $tank2 < 20) {
        $reasons[] = "Tank 2 is below 20%";
    }

    return [
        "locked" => count($reasons) > 0,
        "message" => count($reasons) > 0 ? implode(". ", $reasons) . ". Water pump is forced off for safety." : "",
        "tank1" => $tank1,
        "tank2" => $tank2,
        "thresholds" => [
            "tank1_max" => 80,
            "tank2_min" => 20
        ]
    ];
}

function getPumpDeviceStatus($conn, $roomId, $deviceId = 14)
{
    $sql = $conn->prepare("SELECT status FROM devices WHERE room_id = ? AND device_id = ? LIMIT 1");
    if (!$sql) {
        return null;
    }

    $sql->bind_param("ii", $roomId, $deviceId);
    $sql->execute();
    $result = $sql->get_result();
    $row = $result->fetch_assoc();
    $sql->close();

    return $row["status"] ?? null;
}

function updatePumpDeviceStatus($conn, $roomId, $status, $deviceId = 14)
{
    $sql = $conn->prepare("UPDATE devices SET status = ? WHERE room_id = ? AND device_id = ?");
    if (!$sql) {
        return false;
    }

    $sql->bind_param("sii", $status, $roomId, $deviceId);
    $ok = $sql->execute();
    $sql->close();

    return $ok;
}

function syncPumpOffIfUnsafe($conn, $roomId, $safetyState)
{
    $result = [
        "forced_off" => false,
        "command_done" => false,
        "command_response" => null
    ];

    if (empty($safetyState["locked"])) {
        return $result;
    }

    $pumpStatus = getPumpDeviceStatus($conn, $roomId);

    if ($pumpStatus === "on") {
        $commandResult = sendDeviceCommand(14, $roomId, "off");
        updatePumpDeviceStatus($conn, $roomId, "off");

        $result["forced_off"] = true;
        $result["command_done"] = (bool) ($commandResult["command_done"] ?? false);
        $result["command_response"] = $commandResult["command_response"] ?? null;
    }

    return $result;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $data = json_decode(file_get_contents("php://input"), true);

    if (!is_array($data)) {
        echo json_encode(["status" => "error", "message" => "Invalid data"]);
        stopConnection($conn);
        exit;
    }

    $device_id = (int) ($data["device_id"] ?? 0);
    $room_id = (int) ($data["room_id"] ?? 0);
    $status = trim($data["status"] ?? "");

    if ($device_id <= 0 || $room_id <= 0 || ($status !== "on" && $status !== "off")) {
        echo json_encode(["status" => "error", "message" => "Please fill in all fields"]);
        stopConnection($conn);
        exit;
    }

    if ($room_id === 5 && $device_id === 14 && $status === "on") {
        $pumpSafety = getPumpSafetyState($conn, $room_id);
        $forcedOff = syncPumpOffIfUnsafe($conn, $room_id, $pumpSafety);

        if (!empty($pumpSafety["locked"])) {
            echo json_encode([
                "status" => "error",
                "message" => $pumpSafety["message"],
                "command_done" => false,
                "command_response" => $forcedOff["command_response"],
                "forced_off" => $forcedOff["forced_off"],
                "pump_safety" => $pumpSafety
            ]);
            stopConnection($conn);
            exit;
        }
    }

    $commandResult = sendDeviceCommand($device_id, $room_id, $status);

    if (!$commandResult["command_done"]) {
        echo json_encode([
            "status" => "error",
            "message" => $commandResult["message"],
            "command_done" => false,
            "command_response" => $commandResult["command_response"]
        ]);
        stopConnection($conn);
        exit;
    }

    $sql = $conn->prepare("UPDATE devices SET status = ? WHERE device_id = ? AND room_id = ?");
    if (!$sql) {
        echo json_encode(["status" => "error", "message" => "Database error"]);
        stopConnection($conn);
        exit;
    }

    $sql->bind_param("sii", $status, $device_id, $room_id);

    if ($sql->execute()) {
        $pumpSafety = ($room_id === 5) ? getPumpSafetyState($conn, $room_id) : null;
        echo json_encode([
            "status" => "success",
            "message" => $sql->affected_rows > 0
                ? "Device status updated successfully"
                : "No matching device found or status already set",
            "device_id" => $device_id,
            "room_id" => $room_id,
            "new_status" => $status,
            "command_done" => true,
            "command_response" => $commandResult["command_response"],
            "pump_safety" => $pumpSafety
        ]);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "Device status update failed",
            "command_done" => true,
            "command_response" => $commandResult["command_response"]
        ]);
    }

    $sql->close();
    stopConnection($conn);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    echo json_encode(["status" => "error", "message" => "Invalid request"]);
    stopConnection($conn);
    exit;
}

$roomId = isset($_GET["room_id"]) ? (int) $_GET["room_id"] : 5;
$tankNumber = isset($_GET["tank"]) ? (int) $_GET["tank"] : 0;
$pumpSafety = getPumpSafetyState($conn, $roomId);
$forcedOff = ($roomId === 5) ? syncPumpOffIfUnsafe($conn, $roomId, $pumpSafety) : ["forced_off" => false, "command_done" => false, "command_response" => null];

if ($tankNumber <= 0) {
    if ($roomId <= 0) {
        echo json_encode(["status" => "error", "message" => "room_id is required"]);
        stopConnection($conn);
        exit;
    }

    $sql = $conn->prepare("SELECT device_id, device_name, status FROM devices WHERE room_id = ? ORDER BY device_id ASC");
    if (!$sql) {
        echo json_encode(["status" => "error", "message" => "Database error"]);
        stopConnection($conn);
        exit;
    }

    $sql->bind_param("i", $roomId);
    $sql->execute();
    $result = $sql->get_result();

    $devices = [];
    while ($row = $result->fetch_assoc()) {
        $devices[] = $row;
    }

    if (count($devices) > 0) {
        echo json_encode([
            "status" => "success",
            "room_id" => $roomId,
            "devices" => $devices,
            "pump_safety" => $pumpSafety,
            "forced_off" => $forcedOff["forced_off"]
        ]);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "No devices found",
            "pump_safety" => $pumpSafety,
            "forced_off" => $forcedOff["forced_off"]
        ]);
    }

    $sql->close();
    stopConnection($conn);
    exit;
}

$tankSensorMap = [
    1 => 5,
    2 => 6
];

$defaultSensorId = $tankSensorMap[$tankNumber] ?? 5;
$tankSensorId = isset($_GET["sensor_id"])
    ? (int) $_GET["sensor_id"]
    : (isset($_GET["tank_sensor_id"]) ? (int) $_GET["tank_sensor_id"] : $defaultSensorId);

$tank = getTankValue($conn, $roomId, $tankSensorId);

if ($tank === null) {
    http_response_code(404);
    echo json_encode([
        "success" => false,
        "message" => "No tank value found for room_id = {$roomId}.",
        "room_id" => $roomId,
        "sensor_ids" => [
            "tank" => $tankSensorId
        ],
        "tank" => null,
        "tank_value" => null,
        "last_updated" => null,
        "pump_safety" => $pumpSafety,
        "forced_off" => $forcedOff["forced_off"]
    ]);

    stopConnection($conn);
    exit;
}

echo json_encode([
    "success" => true,
    "room_id" => $roomId,
    "sensor_ids" => [
        "tank" => $tankSensorId
    ],
    "tank" => $tank,
    "tank_value" => $tank,
    "last_updated" => date(DATE_ATOM),
    "pump_safety" => $pumpSafety,
    "forced_off" => $forcedOff["forced_off"]
]);

stopConnection($conn);
