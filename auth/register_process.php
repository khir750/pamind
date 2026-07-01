<?php
session_start();
require_once 'db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../register.php');
    exit;
}

$name     = trim($_POST['name']             ?? '');
$email    = trim($_POST['email']            ?? '');
$password = trim($_POST['password']         ?? '');
$confirm  = trim($_POST['confirm_password'] ?? '');
$role     = trim($_POST['role']             ?? 'student');
$course_id = isset($_POST['course_id']) ? (int)$_POST['course_id'] : 0;

if ($role !== 'student' && $role !== 'instructor') {
    $role = 'student';
}

// -- Validation ------------------------------------------
if (empty($name) || empty($email) || empty($password) || empty($confirm)) {
    header('Location: ../register.php?error=All+fields+are+required&role=' . urlencode($role));
    exit;
}

if ($role === 'student' && $course_id <= 0) {
    header('Location: ../register.php?error=Sila+pilih+kelas+anda&role=student&name=' . urlencode($name) . '&email=' . urlencode($email));
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    header('Location: ../register.php?error=Invalid+email+address&name=' . urlencode($name) . '&role=' . urlencode($role));
    exit;
}

if (strlen($password) < 6) {
    header('Location: ../register.php?error=Password+must+be+at+least+6+characters&name=' . urlencode($name) . '&email=' . urlencode($email) . '&role=' . urlencode($role));
    exit;
}

if ($password !== $confirm) {
    header('Location: ../register.php?error=Passwords+do+not+match&name=' . urlencode($name) . '&email=' . urlencode($email) . '&role=' . urlencode($role));
    exit;
}

// -- Duplicate email check (across all roles) ------------
$stmt = $conn->prepare("SELECT UserID FROM users WHERE Email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows > 0) {
    header('Location: ../register.php?error=This+email+is+already+registered.+Please+sign+in.&name=' . urlencode($name) . '&role=' . urlencode($role));
    exit;
}
$stmt->close();

// -- Insert new user ----------------------------------
$hashed = password_hash($password, PASSWORD_DEFAULT);
$isApproved = ($role === 'instructor') ? 0 : 1;

$stmt = $conn->prepare("INSERT INTO users (Name, Email, Password, Role, IsApproved) VALUES (?, ?, ?, ?, ?)");
$stmt->bind_param("ssssi", $name, $email, $hashed, $role, $isApproved);

if ($stmt->execute()) {
    $newUserId = $conn->insert_id;
    $stmt->close();
    
    // Auto enroll student
    if ($role === 'student') {
        $st_enroll = $conn->prepare("INSERT INTO enrollment (UserID, CourseID, EnrollmentDate, Status) VALUES (?, ?, NOW(), 'active')");
        $st_enroll->bind_param("ii", $newUserId, $course_id);
        $st_enroll->execute();
        $st_enroll->close();
    }
    
    if ($role === 'instructor') {
        header('Location: ../register.php?success=Pendaftaran+berjaya!+Akaun+pengajar+anda+sedang+menunggu+kelulusan+pentadbir.&role=instructor');
    } else {
        header('Location: ../register.php?success=Pendaftaran+berjaya!+Anda+boleh+log+masuk+sekarang.&role=student');
    }
    exit;
} else {
    $stmt->close();
    header('Location: ../register.php?error=Pendaftaran+gagal.+Sila+cuba+lagi.&name=' . urlencode($name) . '&email=' . urlencode($email) . '&role=' . urlencode($role));
    exit;
}
?>
