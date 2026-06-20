<?php
// Start/resume the current user session so we can read login data.
session_start();

// Import database connection helpers (startConnection / stopConnection).
require_once "connection.php";
// Import ESP32 command sender function (sendDeviceCommand).
require_once __DIR__ . "/../connection/sendData.php";

// Tell client that this endpoint returns JSON data.
header("Content-Type: application/json");

// Fixed device id for Main Door.
const MAIN_DOOR_DEVICE_ID = 13;
// Fixed room id for Main Door room.
const MAIN_DOOR_ROOM_ID = 4;

// Helper function to return JSON response and close DB connection safely.
function respond(mysqli $conn, array $payload): void
{
    // Send JSON output to the client.
    echo json_encode($payload);
    // Close the MySQL connection.
    stopConnection($conn);
    // Stop script execution immediately.
    exit;
}

// Open database connection.
$conn = startConnection();

// Step 1: Validate that session contains username and password.
if (
    // Username/password keys must exist in session.
    !isset($_SESSION["username"], $_SESSION["password"]) ||
    // Username value must not be empty.
    trim((string) $_SESSION["username"]) === "" ||
    // Password value must not be empty.
    trim((string) $_SESSION["password"]) === ""
) {
    // Reject if session is missing/invalid.
    respond($conn, ["status" => "error", "message" => "Unauthorized"]);
}

// Read username from session and normalize spaces.
$username = trim((string) $_SESSION["username"]);
// Read password from session and normalize spaces.
$password = trim((string) $_SESSION["password"]);
// Read user_id from session if available, otherwise use 0.
$sessionUserId = (int) ($_SESSION["user_id"] ?? 0);

// Step 2: Re-check that session user is valid in users table.
// Prepare query to fetch the authenticated user by username/password.
$userSql = $conn->prepare("SELECT user_id FROM users WHERE username = ? AND password = ? LIMIT 1");
// Handle SQL prepare failure.
if (!$userSql) {
    // Return generic database error.
    respond($conn, ["status" => "error", "message" => "Database error"]);
}

// Bind username and password to placeholders as strings.
$userSql->bind_param("ss", $username, $password);
// Execute the user verification query.
$userSql->execute();
// Fetch query result object.
$userResult = $userSql->get_result();
// Read first row (if any) as associative array.
$userRow = $userResult ? $userResult->fetch_assoc() : null;
// Close prepared statement.
$userSql->close();

// If no user row found, session credentials are invalid.
if (!$userRow) {
    // Reject unauthorized request.
    respond($conn, ["status" => "error", "message" => "Unauthorized"]);
}

// Prefer session user_id; fallback to user_id from DB row.
$userId = $sessionUserId > 0 ? $sessionUserId : (int) $userRow["user_id"];

// GET branch: return current status of main door from devices table.
if ($_SERVER["REQUEST_METHOD"] === "GET") {
    // Prepare status lookup for fixed main door device+room.
    $statusSql = $conn->prepare("SELECT status FROM devices WHERE device_id = ? AND room_id = ? LIMIT 1");
    // Handle SQL prepare failure.
    if (!$statusSql) {
        // Return database error response.
        respond($conn, ["status" => "error", "message" => "Database error"]);
    }

    // Put constants into local variables for binding.
    $deviceId = MAIN_DOOR_DEVICE_ID;
    // Put constants into local variables for binding.
    $roomId = MAIN_DOOR_ROOM_ID;
    // Bind device id and room id as integers.
    $statusSql->bind_param("ii", $deviceId, $roomId);
    // Execute status query.
    $statusSql->execute();
    // Retrieve status query result.
    $statusResult = $statusSql->get_result();
    // Fetch single device row (or null if missing).
    $deviceRow = $statusResult ? $statusResult->fetch_assoc() : null;
    // Close statement.
    $statusSql->close();

    // If no matching device row, return not found.
    if (!$deviceRow) {
        respond($conn, ["status" => "error", "message" => "Device not found"]);
    }

    // Return successful GET response with current device status.
    respond($conn, [
        "status" => "success",
        "device_id" => MAIN_DOOR_DEVICE_ID,
        "room_id" => MAIN_DOOR_ROOM_ID,
        "device_status" => $deviceRow["status"]
    ]);
}

// Reject all methods except POST at this point.
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    // Return invalid method message.
    respond($conn, ["status" => "error", "message" => "Invalid request"]);
}

// Decode JSON request body into PHP array.
$data = json_decode(file_get_contents("php://input"), true);
// Ensure JSON payload decoded into array.
if (!is_array($data)) {
    // Return invalid payload error.
    respond($conn, ["status" => "error", "message" => "Invalid data"]);
}

// Read device_id from request body.
$deviceId = (int) ($data["device_id"] ?? 0);
// Read room_id from request body.
$roomId = (int) ($data["room_id"] ?? 0);
// Read requested status ("on"/"off") from request body.
$status = trim((string) ($data["status"] ?? ""));
// Read door pass from request body.
$pass = trim((string) ($data["pass"] ?? ""));

// Validate request fields and enforce fixed main door device/room.
if (
    // Request must target main door device id.
    $deviceId !== MAIN_DOOR_DEVICE_ID ||
    // Request must target main door room id.
    $roomId !== MAIN_DOOR_ROOM_ID ||
    // Status must be exactly "on" or "off".
    ($status !== "on" && $status !== "off") ||
    // Pass must be present.
    $pass === "" ||
    // Pass must be numeric.
    !ctype_digit($pass)
) {
    // Return validation error.
    respond($conn, ["status" => "error", "message" => "Invalid door request"]);
}

// Step 3: Authorize door action using main_door table rule.
// Query main_door by user_id + device_id + pass.
$doorSql = $conn->prepare("SELECT id FROM main_door WHERE user_id = ? AND device_id = ? AND pass = ? LIMIT 1");
// Handle SQL prepare failure.
if (!$doorSql) {
    // Return database error.
    respond($conn, ["status" => "error", "message" => "Database error"]);
}

// Convert pass to integer for SQL bind.
$passInt = (int) $pass;
// Bind user id, device id, and pass as integers.
$doorSql->bind_param("iii", $userId, $deviceId, $passInt);
// Execute access check query.
$doorSql->execute();
// Retrieve access-check result.
$doorResult = $doorSql->get_result();
// Determine whether at least one matching access row exists.
$doorAllowed = $doorResult && $doorResult->num_rows > 0;
// Close access-check statement.
$doorSql->close();

// Deny request if user has no matching main_door permission.
if (!$doorAllowed) {
    // Return access denied message.
    respond($conn, ["status" => "error", "message" => "Access denied"]);
}

// Step 4: Save new main door status in devices table.
// Prepare update statement for device status.
$updateSql = $conn->prepare("UPDATE devices SET status = ? WHERE device_id = ? AND room_id = ?");
// Handle SQL prepare failure.
if (!$updateSql) {
    // Return database error.
    respond($conn, ["status" => "error", "message" => "Database error"]);
}

// Bind new status, device id, and room id.
$updateSql->bind_param("sii", $status, $deviceId, $roomId);

// Execute update and handle execution failure.
if (!$updateSql->execute()) {
    // Close statement first.
    $updateSql->close();
    // Return update failure response.
    respond($conn, ["status" => "error", "message" => "Device status update failed"]);
}

// If no row changed, device may not exist or already had same status.
if ($updateSql->affected_rows === 0) {
    // Close statement.
    $updateSql->close();
    // Return no-change response.
    respond($conn, ["status" => "error", "message" => "No matching door found or status already set"]);
}

// Close update statement after successful DB update.
$updateSql->close();

// Step 5: Send command to ESP32 using shared method (same style as living room).
// Call command sender with device id, room id, and status.
$commandResult = sendDeviceCommand($deviceId, $roomId, $status);
// If command sending failed, return command error details.
if (!$commandResult["command_done"]) {
    respond($conn, [
        "status" => "error",
        "message" => $commandResult["message"],
        "command_done" => false,
        "command_response" => $commandResult["command_response"]
    ]);
}

// Final success response after DB update + ESP32 command send.
respond($conn, [
    "status" => "success",
    "message" => "Door status updated successfully",
    "device_id" => $deviceId,
    "room_id" => $roomId,
    "new_status" => $status,
    "command_done" => true,
    "command_response" => $commandResult["command_response"]
]);

