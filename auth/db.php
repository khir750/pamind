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
function logActivity($conn, $userId, $activityType, $testId = null) {
    if (!$userId || !$activityType) return false;
    $stmt = $conn->prepare("INSERT INTO activity_log (UserID, TestID, ActivityType, ActivityDateTime) VALUES (?, ?, ?, NOW())");
    if ($stmt) {
        $stmt->bind_param("iis", $userId, $testId, $activityType);
        $stmt->execute();
        $stmt->close();
        return true;
    }
    return false;
}

/**
 * Student Login Streak Calculator
 * Returns the number of consecutive calendar days the student has been active,
 * counting backward from today (or yesterday, to allow for timezone differences).
 */
function getStudentStreak($conn, $userId) {
    $stmt = $conn->prepare("
        SELECT DISTINCT DATE(ActivityDateTime) AS activity_date
        FROM activity_log
        WHERE UserID = ?
        ORDER BY activity_date DESC
    ");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $dates = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if (empty($dates)) return 0;

    $streak   = 0;
    $today    = new DateTime('today');
    $expected = clone $today;

    // If most recent activity is older than yesterday, streak is already broken
    $mostRecent = new DateTime($dates[0]['activity_date']);
    $diffDays   = (int)$today->diff($mostRecent)->format('%a');
    if ($diffDays > 1) return 0;

    foreach ($dates as $row) {
        $d = new DateTime($row['activity_date']);
        if ($d->format('Y-m-d') === $expected->format('Y-m-d')) {
            $streak++;
            $expected->modify('-1 day');
        } else {
            break;
        }
    }
    return $streak;
}
?>
