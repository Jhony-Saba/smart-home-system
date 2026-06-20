<?php

header("Content-Type: application/json");

require_once __DIR__ . "/connection.php";

$tableName = "sensor_data";

$roomId = isset($_GET["room_id"]) ? (int) $_GET["room_id"] : 1;
$gasSensorId = isset($_GET["gas_sensor_id"]) ? (int) $_GET["gas_sensor_id"] : 1;
$tempSensorId = isset($_GET["temp_sensor_id"]) ? (int) $_GET["temp_sensor_id"] : 2;
$humiditySensorId = isset($_GET["humidity_sensor_id"]) ? (int) $_GET["humidity_sensor_id"] : 3;

$conn = startConnection();

$sql = "SELECT sensor_id, value FROM {$tableName} WHERE room_id = ? AND sensor_id IN (?, ?, ?)";
$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Failed to prepare query."
    ]);
    stopConnection($conn);
    exit;
}

$stmt->bind_param("iiii", $roomId, $gasSensorId, $tempSensorId, $humiditySensorId);
$stmt->execute();
$result = $stmt->get_result();

$valuesBySensor = [];
while ($row = $result->fetch_assoc()) {
    $valuesBySensor[(int) $row["sensor_id"]] = (float) $row["value"];
}

$gas = $valuesBySensor[$gasSensorId] ?? null;
$temperature = $valuesBySensor[$tempSensorId] ?? null;
$humidity = $valuesBySensor[$humiditySensorId] ?? null;

$hasAnyValue = $gas !== null || $temperature !== null || $humidity !== null;

if (!$hasAnyValue) {
    http_response_code(404);
    echo json_encode([
        "success" => false,
        "message" => "No sensor values found for room_id = {$roomId}.",
        "room_id" => $roomId,
        "sensor_ids" => [
            "gas" => $gasSensorId,
            "temperature" => $tempSensorId,
            "humidity" => $humiditySensorId
        ],
        "temperature" => null,
        "humidity" => null,
        "gas" => null,
        "gas_value" => null,
        "last_updated" => null
    ]);

    $stmt->close();
    stopConnection($conn);
    exit;
}

echo json_encode([
    "success" => true,
    "room_id" => $roomId,
    "sensor_ids" => [
        "gas" => $gasSensorId,
        "temperature" => $tempSensorId,
        "humidity" => $humiditySensorId
    ],
    "temperature" => $temperature,
    "humidity" => $humidity,
    "gas" => $gas,
    "gas_value" => $gas,
    "last_updated" => date(DATE_ATOM)
]);

$stmt->close();
stopConnection($conn);
