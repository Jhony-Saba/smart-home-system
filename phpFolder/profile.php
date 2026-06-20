<?php
require_once "connection.php";
session_start();

if (!isset($_SESSION["username"], $_SESSION["password"])) {
    header("Location: ../htmlFolder/Login.html");
    exit;
}

$conn = startConnection();
$message = "";
$messageType = "";

$username = trim((string)$_SESSION["username"]);
$password = trim((string)$_SESSION["password"]);

$userStmt = $conn->prepare("SELECT user_id, username, role FROM users WHERE username = ? AND password = ? LIMIT 1");
if (!$userStmt) {
    die("Database error while reading user session.");
}

$userStmt->bind_param("ss", $username, $password);
$userStmt->execute();
$userResult = $userStmt->get_result();
$currentUser = $userResult ? $userResult->fetch_assoc() : null;
$userStmt->close();

if (!$currentUser) {
    session_unset();
    session_destroy();
    header("Location: ../htmlFolder/Login.html");
    exit;
}

$userId = (int)$currentUser["user_id"];
$userRole = $currentUser["role"] ?? "guest";
$userRoleNormalized = strtolower(trim((string)$userRole));
const MAIN_DOOR_DEVICE_ID = 13;

function loadMainDoorAccess(mysqli $conn, int $userId): array
{
    $doorStmt = $conn->prepare("SELECT id, pass FROM main_door WHERE user_id = ? AND device_id = ? LIMIT 1");
    if (!$doorStmt) {
        return [
            "exists" => false,
            "record_id" => 0,
            "has_password" => false
        ];
    }

    $deviceId = MAIN_DOOR_DEVICE_ID;
    $doorStmt->bind_param("ii", $userId, $deviceId);
    $doorStmt->execute();
    $doorResult = $doorStmt->get_result();
    $doorRow = $doorResult ? $doorResult->fetch_assoc() : null;
    $doorStmt->close();

    if (!$doorRow) {
        return [
            "exists" => false,
            "record_id" => 0,
            "has_password" => false
        ];
    }

    $storedPass = $doorRow["pass"] ?? null;
    $hasPassword = $storedPass !== null && trim((string)$storedPass) !== "";

    return [
        "exists" => true,
        "record_id" => (int)$doorRow["id"],
        "has_password" => $hasPassword
    ];
}

function loadUserInfo(mysqli $conn, int $userId): array
{
    $infoStmt = $conn->prepare("SELECT first_name, last_name, email, phone FROM UsersInfo WHERE user_id = ? LIMIT 1");
    if (!$infoStmt) {
        return [
            "first_name" => "",
            "last_name" => "",
            "email" => "",
            "phone" => ""
        ];
    }

    $infoStmt->bind_param("i", $userId);
    $infoStmt->execute();
    $infoResult = $infoStmt->get_result();
    $info = $infoResult ? $infoResult->fetch_assoc() : null;
    $infoStmt->close();

    return [
        "first_name" => $info["first_name"] ?? "",
        "last_name" => $info["last_name"] ?? "",
        "email" => $info["email"] ?? "",
        "phone" => $info["phone"] ?? ""
    ];
}

function loadGuestUsers(mysqli $conn): array
{
    $guests = [];
    $guestStmt = $conn->prepare("SELECT user_id, username FROM Users WHERE role = 'guest' ORDER BY username ASC");
    if (!$guestStmt) {
        return $guests;
    }

    $guestStmt->execute();
    $guestResult = $guestStmt->get_result();
    while ($row = $guestResult->fetch_assoc()) {
        $guests[] = $row;
    }
    $guestStmt->close();

    return $guests;
}

function deleteUserAndInfo(mysqli $conn, int $targetUserId, ?string $requiredRole = null): void
{
    if ($targetUserId <= 0) {
        throw new Exception("Invalid user id.");
    }

    if ($requiredRole !== null) {
        $roleCheckStmt = $conn->prepare("SELECT user_id FROM Users WHERE user_id = ? AND role = ? LIMIT 1");
        if (!$roleCheckStmt) {
            throw new Exception("Failed to prepare role check.");
        }
        $roleCheckStmt->bind_param("is", $targetUserId, $requiredRole);
        $roleCheckStmt->execute();
        $roleCheckResult = $roleCheckStmt->get_result();
        $roleOk = $roleCheckResult && $roleCheckResult->num_rows > 0;
        $roleCheckStmt->close();
        if (!$roleOk) {
            throw new Exception("User not found for requested role.");
        }
    }

    $deleteInfoStmt = $conn->prepare("DELETE FROM UsersInfo WHERE user_id = ?");
    if (!$deleteInfoStmt) {
        throw new Exception("Failed to prepare UsersInfo delete.");
    }
    $deleteInfoStmt->bind_param("i", $targetUserId);
    $deleteInfoStmt->execute();
    $deleteInfoStmt->close();

    $deleteMainDoorStmt = $conn->prepare("DELETE FROM main_door WHERE user_id = ?");
    if (!$deleteMainDoorStmt) {
        throw new Exception("Failed to prepare main door delete.");
    }
    $deleteMainDoorStmt->bind_param("i", $targetUserId);
    $deleteMainDoorStmt->execute();
    $deleteMainDoorStmt->close();

    if ($requiredRole !== null) {
        $deleteUserStmt = $conn->prepare("DELETE FROM Users WHERE user_id = ? AND role = ?");
        if (!$deleteUserStmt) {
            throw new Exception("Failed to prepare Users delete.");
        }
        $deleteUserStmt->bind_param("is", $targetUserId, $requiredRole);
    } else {
        $deleteUserStmt = $conn->prepare("DELETE FROM Users WHERE user_id = ?");
        if (!$deleteUserStmt) {
            throw new Exception("Failed to prepare Users delete.");
        }
        $deleteUserStmt->bind_param("i", $targetUserId);
    }

    if (!$deleteUserStmt->execute()) {
        throw new Exception("Failed to remove user account.");
    }
    if ($deleteUserStmt->affected_rows === 0) {
        throw new Exception("User not found.");
    }
    $deleteUserStmt->close();
}

$mainDoorAccess = loadMainDoorAccess($conn, $userId);
$userHasMainDoorPassword = $mainDoorAccess["has_password"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = $_POST["action"] ?? "";

    if ($action === "update_profile") {
        $firstName = trim($_POST["first_name"] ?? "");
        $lastName = trim($_POST["last_name"] ?? "");
        $email = trim($_POST["email"] ?? "");
        $phone = trim($_POST["phone"] ?? "");

        $existsStmt = $conn->prepare("SELECT user_id FROM UsersInfo WHERE user_id = ? LIMIT 1");
        if ($existsStmt) {
            $existsStmt->bind_param("i", $userId);
            $existsStmt->execute();
            $existsResult = $existsStmt->get_result();
            $exists = $existsResult && $existsResult->num_rows > 0;
            $existsStmt->close();

            if ($exists) {
                $updateStmt = $conn->prepare("UPDATE UsersInfo SET first_name = ?, last_name = ?, email = ?, phone = ? WHERE user_id = ?");
                if ($updateStmt) {
                    $updateStmt->bind_param("ssssi", $firstName, $lastName, $email, $phone, $userId);
                    if ($updateStmt->execute()) {
                        $message = "Profile updated successfully.";
                        $messageType = "success";
                    } else {
                        $message = "Failed to update profile.";
                        $messageType = "error";
                    }
                    $updateStmt->close();
                }
            } else {
                $insertStmt = $conn->prepare("INSERT INTO UsersInfo (user_id, first_name, last_name, email, phone) VALUES (?, ?, ?, ?, ?)");
                if ($insertStmt) {
                    $insertStmt->bind_param("issss", $userId, $firstName, $lastName, $email, $phone);
                    if ($insertStmt->execute()) {
                        $message = "Profile created successfully.";
                        $messageType = "success";
                    } else {
                        $message = "Failed to save profile.";
                        $messageType = "error";
                    }
                    $insertStmt->close();
                }
            }
        }
    }

    if ($action === "change_door_password" && in_array($userRoleNormalized, ["owner", "guest", "user"], true)) {
        $newDoorPass = trim($_POST["new_door_pass"] ?? "");
        $confirmDoorPass = trim($_POST["confirm_door_pass"] ?? "");

        if (!$userHasMainDoorPassword) {
            if ($newDoorPass === "" || $confirmDoorPass === "") {
                $message = "Please enter and confirm your main door password.";
                $messageType = "error";
            } elseif (!ctype_digit($newDoorPass) || !ctype_digit($confirmDoorPass)) {
                $message = "Door password must contain numbers only.";
                $messageType = "error";
            } elseif (strlen($newDoorPass) <= 6) {
                $message = "Main door password must be more than 6 digits.";
                $messageType = "error";
            } elseif ($newDoorPass !== $confirmDoorPass) {
                $message = "Door password and confirmation do not match.";
                $messageType = "error";
            } else {
                $newDoorPassInt = (int)$newDoorPass;

                if ($mainDoorAccess["exists"]) {
                    $createDoorPassStmt = $conn->prepare("UPDATE main_door SET pass = ? WHERE id = ?");
                    if (!$createDoorPassStmt) {
                        $message = "Database error while saving main door password.";
                        $messageType = "error";
                    } else {
                        $recordId = $mainDoorAccess["record_id"];
                        $createDoorPassStmt->bind_param("ii", $newDoorPassInt, $recordId);
                        if ($createDoorPassStmt->execute()) {
                            $message = "Main door password saved successfully.";
                            $messageType = "success";
                            $userHasMainDoorPassword = true;
                        } else {
                            $message = "Failed to save main door password.";
                            $messageType = "error";
                        }
                        $createDoorPassStmt->close();
                    }
                } else {
                    $createDoorPassStmt = $conn->prepare("INSERT INTO main_door (user_id, device_id, pass) VALUES (?, ?, ?)");
                    if (!$createDoorPassStmt) {
                        $message = "Database error while saving main door password.";
                        $messageType = "error";
                    } else {
                        $deviceId = MAIN_DOOR_DEVICE_ID;
                        $createDoorPassStmt->bind_param("iii", $userId, $deviceId, $newDoorPassInt);
                        if ($createDoorPassStmt->execute()) {
                            $message = "Main door password saved successfully.";
                            $messageType = "success";
                            $userHasMainDoorPassword = true;
                        } else {
                            $message = "Failed to save main door password.";
                            $messageType = "error";
                        }
                        $createDoorPassStmt->close();
                    }
                }
            }
        } else {
            $currentDoorPass = trim($_POST["current_door_pass"] ?? "");

            if ($currentDoorPass === "" || $newDoorPass === "" || $confirmDoorPass === "") {
                $message = "Please fill in all door password fields.";
                $messageType = "error";
            } elseif (!ctype_digit($currentDoorPass) || !ctype_digit($newDoorPass) || !ctype_digit($confirmDoorPass)) {
                $message = "Door password must contain numbers only.";
                $messageType = "error";
            } elseif (strlen($newDoorPass) <= 6) {
                $message = "New door password must be more than 6 digits.";
                $messageType = "error";
            } elseif ($newDoorPass !== $confirmDoorPass) {
                $message = "New door password and confirmation do not match.";
                $messageType = "error";
            } elseif ($newDoorPass === $currentDoorPass) {
                $message = "New door password must be different from current password.";
                $messageType = "error";
            } else {
                $currentDoorPassInt = (int)$currentDoorPass;
                $newDoorPassInt = (int)$newDoorPass;

                $doorPassStmt = $conn->prepare("UPDATE main_door SET pass = ? WHERE user_id = ? AND device_id = ? AND pass = ?");
                if (!$doorPassStmt) {
                    $message = "Database error while changing door password.";
                    $messageType = "error";
                } else {
                    $deviceId = MAIN_DOOR_DEVICE_ID;
                    $doorPassStmt->bind_param("iiii", $newDoorPassInt, $userId, $deviceId, $currentDoorPassInt);
                    if ($doorPassStmt->execute() && $doorPassStmt->affected_rows > 0) {
                        $message = "Door password changed successfully.";
                        $messageType = "success";
                    } else {
                        $message = "Current door password is incorrect or no door access record found.";
                        $messageType = "error";
                    }
                    $doorPassStmt->close();
                }
            }
        }
    }

    if ($action === "add_user" && $userRoleNormalized === "admin") {
        $newUsername = trim($_POST["new_username"] ?? "");
        $newPassword = trim($_POST["new_password"] ?? "");
        $newRole = trim($_POST["new_role"] ?? "guest");
        $newFirstName = trim($_POST["new_first_name"] ?? "");
        $newLastName = trim($_POST["new_last_name"] ?? "");
        $newEmail = trim($_POST["new_email"] ?? "");
        $newPhone = trim($_POST["new_phone"] ?? "");

        if ($newUsername === "" || $newPassword === "") {
            $message = "Username and password are required for new user.";
            $messageType = "error";
        } else {
            $conn->begin_transaction();
            try {
                $createUserStmt = $conn->prepare("INSERT INTO Users (username, password, role) VALUES (?, ?, ?)");
                if (!$createUserStmt) {
                    throw new Exception("Failed to prepare user insert.");
                }

                $createUserStmt->bind_param("sss", $newUsername, $newPassword, $newRole);
                if (!$createUserStmt->execute()) {
                    throw new Exception("Could not create user account.");
                }

                $newUserId = (int)$conn->insert_id;
                $createUserStmt->close();

                $createInfoStmt = $conn->prepare("INSERT INTO UsersInfo (user_id, first_name, last_name, email, phone) VALUES (?, ?, ?, ?, ?)");
                if (!$createInfoStmt) {
                    throw new Exception("Failed to prepare user info insert.");
                }

                $createInfoStmt->bind_param("issss", $newUserId, $newFirstName, $newLastName, $newEmail, $newPhone);
                if (!$createInfoStmt->execute()) {
                    throw new Exception("Could not create user info.");
                }

                $createInfoStmt->close();
                $conn->commit();
                $message = "New user added successfully.";
                $messageType = "success";
            } catch (Throwable $e) {
                $conn->rollback();
                $message = "Add user failed: " . $e->getMessage();
                $messageType = "error";
            }
        }
    }

    if ($action === "add_guest_owner" && $userRoleNormalized === "owner") {
        $guestUsername = trim($_POST["guest_username"] ?? "");
        $guestPassword = trim($_POST["guest_password"] ?? "");

        if ($guestUsername === "" || $guestPassword === "") {
            $message = "Guest username and password are required.";
            $messageType = "error";
        } else {
            $ownerAddStmt = $conn->prepare("INSERT INTO Users (username, password, role) VALUES (?, ?, 'guest')");
            if (!$ownerAddStmt) {
                $message = "Database error while adding guest user.";
                $messageType = "error";
            } else {
                $ownerAddStmt->bind_param("ss", $guestUsername, $guestPassword);
                if ($ownerAddStmt->execute()) {
                    $message = "Guest user added successfully.";
                    $messageType = "success";
                } else {
                    $message = "Failed to add guest user. Username may already exist.";
                    $messageType = "error";
                }
                $ownerAddStmt->close();
            }
        }
    }

    if ($action === "remove_guest_owner" && $userRoleNormalized === "owner") {
        $guestUserId = (int)($_POST["guest_user_id"] ?? 0);

        if ($guestUserId <= 0) {
            $message = "Invalid guest user.";
            $messageType = "error";
        } else {
            $conn->begin_transaction();
            try {
                deleteUserAndInfo($conn, $guestUserId, "guest");

                $conn->commit();
                $message = "Guest user removed successfully.";
                $messageType = "success";
            } catch (Throwable $e) {
                $conn->rollback();
                $message = "Remove guest failed: " . $e->getMessage();
                $messageType = "error";
            }
        }
    }

    if ($action === "remove_user" && $userRoleNormalized === "admin") {
        $removeFullName = trim($_POST["remove_full_name"] ?? "");

        if ($removeFullName === "") {
            $message = "Please enter full name to remove a user.";
            $messageType = "error";
        } else {
            $nameParts = preg_split('/\s+/', $removeFullName, 2);
            $removeFirstName = trim($nameParts[0] ?? "");
            $removeLastName = trim($nameParts[1] ?? "");

            if ($removeFirstName === "" || $removeLastName === "") {
                $message = "Enter full name as: FirstName LastName.";
                $messageType = "error";
            } else {
            $conn->begin_transaction();
            try {
                $findStmt = $conn->prepare("SELECT user_id FROM UsersInfo WHERE first_name = ? AND last_name = ? LIMIT 1");
                if (!$findStmt) {
                    throw new Exception("Failed to prepare user lookup.");
                }

                $findStmt->bind_param("ss", $removeFirstName, $removeLastName);
                $findStmt->execute();
                $findResult = $findStmt->get_result();
                $targetUser = $findResult ? $findResult->fetch_assoc() : null;
                $findStmt->close();

                if (!$targetUser) {
                    throw new Exception("No user found with this full name.");
                }

                $targetUserId = (int)$targetUser["user_id"];
                if ($targetUserId === $userId) {
                    throw new Exception("Admin cannot remove their own account from this form.");
                }

                deleteUserAndInfo($conn, $targetUserId);
                $conn->commit();
                $message = "User removed successfully.";
                $messageType = "success";
            } catch (Throwable $e) {
                $conn->rollback();
                $message = "Remove user failed: " . $e->getMessage();
                $messageType = "error";
            }
            }
        }
    }
}

$mainDoorAccess = loadMainDoorAccess($conn, $userId);
$userHasMainDoorPassword = $mainDoorAccess["has_password"];
$userInfo = loadUserInfo($conn, $userId);
$guestUsers = $userRoleNormalized === "owner" ? loadGuestUsers($conn) : [];
stopConnection($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile</title>
    <link rel="stylesheet" href="../cssFolder/profile.css">
</head>
<body>
    <iframe class="page-bg" src="../htmlFolder/main.html" title="Main page background"></iframe>
    <header class="topbar">
        <a class="topbar-main-link" href="../htmlFolder/main.html">Main Page</a>
    </header>
    <main class="container">
        <section class="card">
            <h1>My Profile</h1>
            <p class="meta">Logged in as <strong><?php echo htmlspecialchars($currentUser["username"]); ?></strong> | Role: <strong><?php echo htmlspecialchars($userRole); ?></strong></p>

            <?php if ($message !== ""): ?>
                <div class="message <?php echo $messageType === "success" ? "success" : "error"; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <form method="post" class="form-grid">
                <input type="hidden" name="action" value="update_profile">

                <label for="first_name">First Name</label>
                <input type="text" id="first_name" name="first_name" value="<?php echo htmlspecialchars($userInfo["first_name"]); ?>">

                <label for="last_name">Last Name</label>
                <input type="text" id="last_name" name="last_name" value="<?php echo htmlspecialchars($userInfo["last_name"]); ?>">

                <label for="email">Email</label>
                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($userInfo["email"]); ?>">

                <label for="phone">Phone</label>
                <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($userInfo["phone"]); ?>">

                <button type="submit">Update My Data</button>
            </form>

            <?php if (in_array($userRoleNormalized, ["owner", "guest", "user"], true)): ?>
                <form method="post" class="form-grid">
                    <input type="hidden" name="action" value="change_door_password">
                    <h2><?php echo $userHasMainDoorPassword ? "Change Main Door Password" : "Enter Your Main Door Password"; ?></h2>

                    <?php if ($userHasMainDoorPassword): ?>
                    <label for="current_door_pass">Current Door Password</label>
                    <input type="password" id="current_door_pass" name="current_door_pass" class="door-password-input" inputmode="numeric" pattern="[0-9]+" required>
                    <?php endif; ?>

                    <label for="new_door_pass"><?php echo $userHasMainDoorPassword ? "New Door Password" : "Main Door Password"; ?></label>
                    <input type="password" id="new_door_pass" name="new_door_pass" class="door-password-input" inputmode="numeric" pattern="[0-9]{7,}" minlength="7" required>

                    <label for="confirm_door_pass"><?php echo $userHasMainDoorPassword ? "Confirm New Door Password" : "Confirm Main Door Password"; ?></label>
                    <input type="password" id="confirm_door_pass" name="confirm_door_pass" class="door-password-input" inputmode="numeric" pattern="[0-9]{7,}" minlength="7" required>

                    <button type="submit"><?php echo $userHasMainDoorPassword ? "Change Door Password" : "Save Door Password"; ?></button>
                </form>
            <?php endif; ?>
        </section>

        <?php if ($userRoleNormalized === "admin"): ?>
            <section class="card admin-panel">
                <h2>Admin Actions</h2>

                <form method="post" class="form-grid">
                    <input type="hidden" name="action" value="add_user">
                    <h3>Add New User</h3>

                    <label for="new_username">Username</label>
                    <input type="text" id="new_username" name="new_username" required>

                    <label for="new_password">Password</label>
                    <input type="text" id="new_password" name="new_password" required>

                    <label for="new_role">Role</label>
                    <select id="new_role" name="new_role">
                        <option value="guest">guest</option>
                        <option value="admin">admin</option>
                    </select>

                    <label for="new_first_name">First Name</label>
                    <input type="text" id="new_first_name" name="new_first_name">

                    <label for="new_last_name">Last Name</label>
                    <input type="text" id="new_last_name" name="new_last_name">

                    <label for="new_email">Email</label>
                    <input type="email" id="new_email" name="new_email">

                    <label for="new_phone">Phone</label>
                    <input type="text" id="new_phone" name="new_phone">

                    <button type="submit" class="btn-add">Add User</button>
                </form>

                <form method="post" class="form-grid remove-form">
                    <input type="hidden" name="action" value="remove_user">
                    <h3>Remove User By Full Name</h3>

                    <label for="remove_full_name">Full Name</label>
                    <input type="text" id="remove_full_name" name="remove_full_name" placeholder="Enter full name" required>

                    <button type="submit" class="btn-remove">Remove User</button>
                </form>
            </section>
        <?php endif; ?>

        <?php if ($userRoleNormalized === "owner"): ?>
            <section class="card admin-panel">
                <h2>Owner Actions</h2>
                <form method="post" class="form-grid">
                    <input type="hidden" name="action" value="add_guest_owner">
                    <h3>Add New User</h3>

                    <label for="guest_username">Username</label>
                    <input type="text" id="guest_username" name="guest_username" placeholder="Enter your username" required>

                    <label for="guest_password">Password</label>
                    <input type="password" id="guest_password" name="guest_password" placeholder="Enter your password" required>

                    <button type="submit" class="btn-add">Add As Guest</button>
                </form>

                <div class="form-grid remove-form">
                    <h3>All Guest Users</h3>
                    <?php if (count($guestUsers) === 0): ?>
                        <p class="meta">No guest users found.</p>
                    <?php else: ?>
                        <?php foreach ($guestUsers as $guest): ?>
                            <form method="post" class="guest-row">
                                <input type="hidden" name="action" value="remove_guest_owner">
                                <input type="hidden" name="guest_user_id" value="<?php echo (int)$guest["user_id"]; ?>">
                                <span><?php echo htmlspecialchars($guest["username"]); ?></span>
                                <button type="submit" class="btn-remove">Remove</button>
                            </form>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
    </main>
    <script>
        const minDoorPasswordLength = 7;
        const doorPasswordInputs = document.querySelectorAll(".door-password-input");

        function updateDoorPasswordStyle(input) {
            const value = input.value.trim();

            input.classList.remove("is-valid", "is-invalid");

            if (value === "") {
                return;
            }

            if (/^\d+$/.test(value) && value.length >= minDoorPasswordLength) {
                input.classList.add("is-valid");
                return;
            }

            input.classList.add("is-invalid");
        }

        doorPasswordInputs.forEach((input) => {
            updateDoorPasswordStyle(input);
            input.addEventListener("input", () => updateDoorPasswordStyle(input));
        });
    </script>
</body>
</html>
