<?php

// session_start();
require_once "connection.php";
require_once __DIR__ . "/../connection/sendData.php";



header("Content-Type: application/json");

$conn = startConnection();//connect to database

// Check if the request is a GET request
if ($_SERVER["REQUEST_METHOD"] === "GET") {
    $device_id = (int) ($_GET["device_id"] ?? 0);// Get the device_id from the GET request
    $room_id = (int) ($_GET["room_id"] ?? 0); // Get the room_id from the GET request
 

    // Validate the device_id and room_id
    if ($device_id <= 0 || $room_id <= 0) {
        echo json_encode(["status" => "error", "message" => "device_id and room_id are required"]);
        stopConnection($conn);
        exit;
    }
// Get the status of the device
    $sql = $conn->prepare("SELECT status FROM devices WHERE device_id = ? AND room_id = ?");
    if (!$sql) {
        echo json_encode(["status" => "error", "message" => "Database error"]);
        stopConnection($conn);
        exit;
    }

// Bind the device_id and room_id to the prepared statement
    $sql->bind_param("ii", $device_id, $room_id);
    $sql->execute();// Execute the prepared statement
    $result = $sql->get_result();// Get the result
 
    if ($result && $result->num_rows > 0) {
        $device = $result->fetch_assoc();
        echo json_encode([
            "status" => "success",
            "device_id" => $device_id,
            "room_id" => $room_id,
            "device_status" => $device["status"]
        ]);
    } else {
        echo json_encode(["status" => "error", "message" => "Device not found"]);
    }

    $sql->close();
    stopConnection($conn);
    exit;
}




// Check if the request is a POST request
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(["status" => "error", "message" => "Invalid request"]);
    stopConnection($conn);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    echo json_encode(["status" => "error", "message" => "Invalid data"]);
    stopConnection($conn);
    exit;
}





$device_id = (int) ($data["device_id"] ?? 0);// Get the device_id from the POST data
$room_id = (int) ($data["room_id"] ?? 0);// Get the room_id from the POST data
$status = trim($data["status"] ?? "");// Get the status from the POST data


// Validate the device_id, room_id, and status
if ($device_id <= 0 || $room_id <= 0 || ($status !== "on" && $status !== "off")) {
    echo json_encode(["status" => "error", "message" => "Please fill in all fields"]);
    stopConnection($conn);
    exit;
}


// Send the device command
$commandResult = sendDeviceCommand($device_id, $room_id, $status);

// Check if the command was successful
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

// Update the status of the device
$sql = $conn->prepare("UPDATE devices SET status = ? WHERE device_id = ? AND room_id = ?");
if (!$sql) {
    echo json_encode(["status" => "error", "message" => "Database error"]);
    stopConnection($conn);
    exit;
}

$sql->bind_param("sii", $status, $device_id, $room_id);

if ($sql->execute()) {
    if ($sql->affected_rows > 0) {
        echo json_encode([
            "status" => "success",
            "message" => "Device status updated successfully",
            "device_id" => $device_id,
            "room_id" => $room_id,
            "new_status" => $status,
            "command_done" => true,
            "command_response" => $commandResult["command_response"]
        ]);
    } else {
        echo json_encode([
            "status" => "error",
            "message" => "No matching device found or status already set",
            "command_done" => true,
            "command_response" => $commandResult["command_response"]
        ]);
    }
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

