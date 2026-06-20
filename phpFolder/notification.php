<?php
header("Content-Type: application/json");
require_once __DIR__ . "/connection.php";

$conn = startConnection();

function respond(mysqli $conn, array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode($payload);
    stopConnection($conn);
    exit;
}

function readSensorValue(mysqli $conn, int $roomId, int $sensorId): ?float
{
    $stmt = $conn->prepare("SELECT value FROM sensor_data WHERE room_id = ? AND sensor_id = ? LIMIT 1");
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param("ii", $roomId, $sensorId);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    if (!$row || !isset($row["value"])) {
        return null;
    }

    return (float)$row["value"];
}

$roomId = isset($_GET["room_id"]) ? (int)$_GET["room_id"] : 1;
$tankRoomId = isset($_GET["tank_room_id"]) ? (int)$_GET["tank_room_id"] : 5;

$gasSensorId = isset($_GET["gas_sensor_id"]) ? (int)$_GET["gas_sensor_id"] : 1;
$tempSensorId = isset($_GET["temp_sensor_id"]) ? (int)$_GET["temp_sensor_id"] : 2;
$humiditySensorId = isset($_GET["humidity_sensor_id"]) ? (int)$_GET["humidity_sensor_id"] : 3;
$fireSensorId = isset($_GET["fire_sensor_id"]) ? (int)$_GET["fire_sensor_id"] : 4;
$tank1SensorId = isset($_GET["tank1_sensor_id"]) ? (int)$_GET["tank1_sensor_id"] : 5;
$tank2SensorId = isset($_GET["tank2_sensor_id"]) ? (int)$_GET["tank2_sensor_id"] : 6;

// "si" is used as gas safety threshold (percentage expected from ESP32 sender).
$gasNoticeableThreshold = isset($_GET["gas_noticeable"]) ? (float)$_GET["gas_noticeable"] : 30.0;
$gasSignificantThreshold = isset($_GET["gas_significant"]) ? (float)$_GET["gas_significant"] : 50.0;
$gasDangerThreshold = isset($_GET["gas_danger"]) ? (float)$_GET["gas_danger"] : 75.0;
$tempVeryHighThreshold = isset($_GET["temp_high"]) ? (float)$_GET["temp_high"] : 40.0;
$humidityHighThreshold = isset($_GET["humidity_high"]) ? (float)$_GET["humidity_high"] : 70.0;
$tankFullThreshold = isset($_GET["tank_full"]) ? (float)$_GET["tank_full"] : 95.0;
$tankEmptyThreshold = isset($_GET["tank_empty"]) ? (float)$_GET["tank_empty"] : 15.0;
$fireThreshold = isset($_GET["fire_risk"]) ? (int)$_GET["fire_risk"] : 0;

if ($roomId <= 0 || $tankRoomId <= 0) {
    respond($conn, [
        "success" => false,
        "message" => "Invalid room_id or tank_room_id."
    ], 400);
}

$gasValue = readSensorValue($conn, $roomId, $gasSensorId);
$tempValue = readSensorValue($conn, $roomId, $tempSensorId);
$humidityValue = readSensorValue($conn, $roomId, $humiditySensorId);
$fireValue = readSensorValue($conn, $roomId, $fireSensorId);
$tank1Value = readSensorValue($conn, $tankRoomId, $tank1SensorId);
$tank2Value = readSensorValue($conn, $tankRoomId, $tank2SensorId);

$alerts = [];

if ($gasValue !== null) {
    if ($gasValue >= $gasDangerThreshold) {
        $alerts[] = [
            "type" => "danger",
            "code" => "gas_high_leak",
            "title" => "Gas Alert",
            "message" => "High leak. Dangerous accumulation. Strong warning zone."
        ];
    } elseif ($gasValue >= $gasSignificantThreshold) {
        $alerts[] = [
            "type" => "danger",
            "code" => "gas_significant_leak",
            "title" => "Gas Alert",
            "message" => "Significant leak. Approaching hazardous buildup. Requires urgent ventilation."
        ];
    } elseif ($gasValue >= $gasNoticeableThreshold) {
        $alerts[] = [
            "type" => "warning",
            "code" => "gas_noticeable_leak",
            "title" => "Gas Alert",
            "message" => "Noticeable leak. Poor ventilation risk. Still below explosive threshold."
        ];
    }
}

if ($tempValue !== null && $tempValue > $tempVeryHighThreshold) {
    $alerts[] = [
        "type" => "danger",
        "code" => "temperature_very_high",
        "title" => "Temperature Alert",
        "message" => "Temperature is very high (" . $tempValue . " C) and exceeded limit (" . $tempVeryHighThreshold . " C)."
    ];
}

if ($humidityValue !== null && $humidityValue >= $humidityHighThreshold) {
    $alerts[] = [
        "type" => "warning",
        "code" => "humidity_high",
        "title" => "Humidity Alert",
        "message" => "Humidity is high (" . $humidityValue . "%)."
    ];
}

// --- Fire sensor logic: ensure fire risk alert is only present if fireThreshold == 0 ---
// Remove any fire_risk alert first

// Add fire risk alert only if fireThreshold == 1
if ($fireThreshold == $fireValue ) {
    $alerts[] = [
        "type" => "warning",
        "code" => "fire_risk",
        "title" => "Fire Risk Alert",
        "message" => "Fire risk is high."
    ];
}
if ($tank1Value !== null) {
    if ($tank1Value >= $tankFullThreshold) {
        $alerts[] = [
            "type" => "info",
            "code" => "tank1_full",
            "title" => "Tank 1 Full",
            "message" => "Tank 1 is full (" . $tank1Value . "%)."
        ];
    } elseif ($tank1Value <= $tankEmptyThreshold) {
        $alerts[] = [
            "type" => "warning",
            "code" => "tank1_empty",
            "title" => "Tank 1 Empty",
            "message" => "Tank 1 is near empty (" . $tank1Value . "%)."
        ];
    }
}

if ($tank2Value !== null) {
    if ($tank2Value >= $tankFullThreshold) {
        $alerts[] = [
            "type" => "info",
            "code" => "tank2_full",
            "title" => "Tank 2 Full",
            "message" => "Tank 2 is full (" . $tank2Value . "%)."
        ];
    } elseif ($tank2Value <= $tankEmptyThreshold) {
        $alerts[] = [
            "type" => "warning",
            "code" => "tank2_empty",
            "title" => "Tank 2 Empty",
            "message" => "Tank 2 is near empty (" . $tank2Value . "%)."
        ];
    }
}

respond($conn, [
    "success" => true,
    "room_id" => $roomId,
    "tank_room_id" => $tankRoomId,
    "thresholds" => [
        "gas_noticeable" => $gasNoticeableThreshold,
        "gas_significant" => $gasSignificantThreshold,
        "gas_danger" => $gasDangerThreshold,
        "temp_high" => $tempVeryHighThreshold,
        "humidity_high" => $humidityHighThreshold,
        "tank_full" => $tankFullThreshold,
        "tank_empty" => $tankEmptyThreshold
        
    ],
    "values" => [
        "gas" => $gasValue,
        "temperature" => $tempValue,
        "humidity" => $humidityValue,
        "tank1" => $tank1Value,
        "tank2" => $tank2Value
    ],
    "alerts_count" => count($alerts),
    "alerts" => $alerts,
    "last_updated" => date(DATE_ATOM)
]);
