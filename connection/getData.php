<?php

header("Content-Type: text/plain");



$id = trim($_POST["id"] ?? "");
$name = trim($_POST["name"] ?? "");



http_response_code(200);
echo "OK: ID=$id, Name=$name";



