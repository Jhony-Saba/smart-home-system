<?php
// phpFolder/Login.php
require_once "connection.php";// Include the connection file
session_start();

header("Content-Type: application/json");// Set the content type



//Check if the request method is POST//
if ($_SERVER["REQUEST_METHOD"] !== "POST")
 {// If the request method is not POST
    echo json_encode(["status" => "error", "message" => "Invalid request"]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true);// Decode the JSON data
// Check if the data is an array
if (!is_array($data)) {
    echo json_encode(["status" => "error", "message" => "Invalid data"]);// Send an error response
    exit;
}

$username = trim($data["username"] ?? "");// Trim the username
$password = trim($data["password"] ?? "");// Trim the password



// Check if the username and password are empty//
if ($username === "" || $password === "") {
    echo json_encode(["status" => "error", "message" => "Please fill in all fields"]);
    exit;
}


// Check if the password is at least 8 characters//
if (strlen($password) < 8) {
    echo json_encode(["status" => "error", "message" => "Password must be at least 8 characters"]);
    exit;
}

$conn = startConnection();// Start the connection


// Prepare the SQL statement//
$sql = $conn->prepare("SELECT * FROM users WHERE username = ? AND password = ?");


// Execute the SQL statement//
if (!$sql) {
    echo json_encode(["status" => "error", "message" => "Database error"]);
    stopConnection($conn);
    exit;
}
// Bind the parameters//
$sql->bind_param("ss", $username, $password);


// Execute the SQL statement//
if ($sql->execute()) {
    $result = $sql->get_result();


// Check if the query was successful//
    if ($result && $result->num_rows > 0) {
        $user = $result->fetch_assoc();// Fetch the user data

        $_SESSION["user_id"] = (int) ($user["id"] ?? $user["user_id"] ?? 0);
        $_SESSION["username"] = $username;
        $_SESSION["password"] = $password;

        echo json_encode(["status" => "success", "message" => "Login successful"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Invalid username or password"]);
    }
} else {
    echo json_encode(["status" => "error", "message" => "Login failed"]);
}

$sql->close();
stopConnection($conn);
