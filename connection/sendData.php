<?php

function sendDeviceCommand($device_id, $room_id, $status, $door_code = null) {
    $device_id = (int) $device_id;
    $room_id = (int) $room_id;
    $status = trim((string) $status);
    $door_code = trim((string) ($door_code ?? ""));

    if ($device_id <= 0 || $room_id <= 0 || ($status !== "on" && $status !== "off")) {
        return [
            "command_done" => false,
            "command_response" => null,
            "message" => "Invalid command data"
        ];
    }

    $url = "http://esp32.local/command?device_id=" . urlencode((string) $device_id) .
        "&status=" . urlencode($status) .
        "&room_id=" . urlencode((string) $room_id);

    if ($door_code !== "") {
        $url .= "&door_code=" . urlencode($door_code);
    }

    $urlParts = parse_url($url);
    $host = $urlParts["host"] ?? "";
    $scheme = $urlParts["scheme"] ?? "http";
    $path = ($urlParts["path"] ?? "/") . (isset($urlParts["query"]) ? "?" . $urlParts["query"] : "");
    $port = isset($urlParts["port"]) ? (int) $urlParts["port"] : ($scheme === "https" ? 443 : 80);
    $transport = $scheme === "https" ? "ssl://" : "";

    $socket = @fsockopen($transport . $host, $port, $errorCode, $errorMessage, 2);

    if (!$socket) {
        return [
            "command_done" => false,
            "command_response" => null,
            "message" => "Device command could not be sent: " . $errorMessage
        ];
    }

    stream_set_blocking($socket, false);

    $request = "GET " . $path . " HTTP/1.1\r\n" .
        "Host: " . $host . "\r\n" .
        "Connection: Close\r\n\r\n";

    fwrite($socket, $request);
    fclose($socket);

    return [
        "command_done" => true,
        "command_response" => $status,
        "message" => "Device command sent asynchronously"
    ];
}

if (realpath(__FILE__) === realpath($_SERVER["SCRIPT_FILENAME"] ?? "")) {
    header("Content-Type: application/json");

    $device_id = $_POST["id"] ?? $_POST["device_id"] ?? 0;
    $room_id = $_POST["event"] ?? $_POST["room_id"] ?? 0;
    $status = $_POST["status"] ?? "";

    echo json_encode(sendDeviceCommand($device_id, $room_id, $status));
}






