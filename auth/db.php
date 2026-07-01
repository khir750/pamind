<?php
date_default_timezone_set('Asia/Kuala_Lumpur');
$host     = "localhost";
$username = "root";
$password = "";
$dbname   = "elearningdb";

$conn = new mysqli($host, $username, $password, $dbname);

if ($conn->connect_error) {
    die(json_encode(["error" => "Connection failed: " . $conn->connect_error]));
}

$conn->set_charset("utf8mb4");

/**
 * System Activity Logger
 * Captures who, what, and when.
 * Used for audit trail, security, and productivity tracking.
 */
function logActivity($conn, $userId, $activityType, $lessonId = null, $testId = null) {
    if (!$userId || !$activityType) return false;
    $stmt = $conn->prepare("INSERT INTO activity_log (UserID, LessonID, TestID, ActivityType, ActivityDateTime) VALUES (?, ?, ?, ?, NOW())");
    if ($stmt) {
        $stmt->bind_param("iiis", $userId, $lessonId, $testId, $activityType);
        $stmt->execute();
        $stmt->close();
        return true;
    }
    return false;
}
?>
