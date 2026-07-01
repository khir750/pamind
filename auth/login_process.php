<?php
session_start();
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../login.php');
    exit;
}

$role     = trim($_POST['role'] ?? '');
$email    = trim($_POST['email'] ?? '');
$password = trim($_POST['password'] ?? '');

if (empty($role) || empty($email) || empty($password)) {
    header('Location: ../login.php?error=All+fields+are+required&role=' . urlencode($role));
    exit;
}

// Validate role
$validRoles = ['student', 'instructor', 'admin'];
if (!in_array($role, $validRoles, true)) {
    header('Location: ../login.php?error=Invalid+role');
    exit;
}

// Single query against unified users table
$stmt = $conn->prepare("SELECT UserID, Name, Email, Password, Role, ProfilePicture, IsApproved FROM users WHERE Email = ? AND Role = ?");
$stmt->bind_param("ss", $email, $role);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    header('Location: ../login.php?error=Invalid+email+or+password&role=' . urlencode($role));
    exit;
}

$user = $result->fetch_assoc();
$stmt->close();

// Verify password (supports bcrypt hash or plain-text fallback for dev)
$verified = password_verify($password, $user['Password']) || $password === $user['Password'];

if (!$verified) {
    header('Location: ../login.php?error=Invalid+email+or+password&role=' . urlencode($role));
    exit;
}

// Block unapproved users
if ((int)$user['IsApproved'] === 0) {
    header('Location: ../login.php?error=Akaun+anda+belum+diluluskan+oleh+pentadbir.&role=' . urlencode($role));
    exit;
}

// Set session
$_SESSION['user_id']    = $user['UserID'];
$_SESSION['user_name']  = $user['Name'];
$_SESSION['user_email'] = $user['Email'];
$_SESSION['role']       = $user['Role'];
$_SESSION['profile_picture'] = $user['ProfilePicture'];

logActivity($conn, $user['UserID'], 'User login');

// Redirect to role dashboard
$redirectMap = [
    'admin'      => '../admin/dashboard.php',
    'instructor' => '../instructor/dashboard.php',
    'student'    => '../student/dashboard.php',
];
header('Location: ' . $redirectMap[$user['Role']]);
exit;
?>
