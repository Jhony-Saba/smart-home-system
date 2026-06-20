<?php
session_start();

if (
    isset($_SESSION["username"], $_SESSION["password"]) &&
    trim((string) $_SESSION["username"]) !== "" &&
    trim((string) $_SESSION["password"]) !== ""
) {
    readfile("../htmlFolder/main.html");
    exit;
}

header("Location: ../htmlFolder/Login.html");
exit;
// readfile("../htmlFolder/main.html");
?>
