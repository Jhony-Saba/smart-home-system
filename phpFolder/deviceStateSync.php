<?php
header("Content-Type: application/json");
require_once __DIR__ . "/connection.php";

$conn = startConnection();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "POST request required."
    ]);
    stopConnection($conn);
    exit;
}

$deviceId = isset($_POST["device_id"]) ? (int) $_POST["device_id"] : 0;
$roomId = isset($_POST["room_id"]) ? (int) $_POST["room_id"] : 0;
$status = trim(strtolower($_POST["status"] ?? ""));

if ($deviceId <= 0 || $roomId <= 0 || ($status !== "on" && $status !== "off")) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Invalid device_id, room_id, or status."
    ]);
    stopConnection($conn);
    exit;
}

$sql = $conn->prepare("UPDATE devices SET status = ? WHERE device_id = ? AND room_id = ?");
if (!$sql) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Database error."
    ]);
    stopConnection($conn);
    exit;
}

$sql->bind_param("sii", $status, $deviceId, $roomId);
$ok = $sql->execute();
$affected = $sql->affected_rows;
$sql->close();

echo json_encode([
    "success" => (bool) $ok,
    "device_id" => $deviceId,
    "room_id" => $roomId,
    "status" => $status,
    "affected_rows" => $affected
]);

stopConnection($conn);
