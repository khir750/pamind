<?php
session_start();
require_once '../auth/db.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

$userId = (int)$_SESSION['user_id'];
$userRole = $_SESSION['role'] ?? 'student';

header('Content-Type: application/json');

$action = $_POST['action'] ?? '';

if ($action === 'read_one') {
    $notifId = (int)($_POST['notification_id'] ?? 0);
    if ($notifId > 0) {
        $st = $conn->prepare("INSERT IGNORE INTO notification_read (NotificationID, UserID) VALUES (?, ?)");
        $st->bind_param("ii", $notifId, $userId);
        if ($st->execute()) {
            echo json_encode(['ok' => true]);
        } else {
            echo json_encode(['ok' => false, 'error' => $conn->error]);
        }
    } else {
        echo json_encode(['ok' => false, 'error' => 'Invalid ID']);
    }
} elseif ($action === 'read_all') {
    // Select all unread notifications for this user
    $res = $conn->query("
        SELECT n.NotificationID 
        FROM notification n
        LEFT JOIN notification_read r ON n.NotificationID = r.NotificationID AND r.UserID = $userId
        WHERE r.NotificationID IS NULL
        AND (
            n.TargetAudience = 'all'
            OR (n.TargetAudience = 'student' AND '$userRole' = 'student')
            OR (n.TargetAudience = 'instructor' AND '$userRole' = 'instructor')
            OR (n.TargetAudience = 'user' AND n.TargetUserID = $userId)
        )
    ");
    
    if ($res && $res->num_rows > 0) {
        $st = $conn->prepare("INSERT IGNORE INTO notification_read (NotificationID, UserID) VALUES (?, ?)");
        while ($row = $res->fetch_assoc()) {
            $notifId = (int)$row['NotificationID'];
            $st->bind_param("ii", $notifId, $userId);
            $st->execute();
        }
    }
    echo json_encode(['ok' => true]);
} else {
    echo json_encode(['ok' => false, 'error' => 'Unknown action']);
}
