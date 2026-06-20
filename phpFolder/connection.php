<?php
function startConnection() {
    $host = "localhost";
    $root = "root";
    $pass = "";
    $db_name = "smart home system";

    $conn = new mysqli($host, $root, $pass, $db_name);

    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }

    return $conn;
}

function stopConnection($conn) {
    if ($conn instanceof mysqli) {
        $conn->close();
    }
}


















