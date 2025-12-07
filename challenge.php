<?php
session_start();
require_once './config/database.php';


// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Get challenge ID from URL
$challengeId = $_GET['id'] ?? null;

if (!$challengeId) {
    header('Location: challenges.php');
    exit;
}

// Get challenge details
$conn = Database::getInstance()->getConnection();
$stmt = $conn->prepare("
    SELECT dc.*, 
           CASE WHEN ucc.id IS NOT NULL THEN 1 ELSE 0 END as completed,
           ucc.is_correct,
           ucc.points_earned
    FROM daily_challenges dc
    LEFT JOIN user_challenge_completions ucc ON dc.id = ucc.challenge_id AND ucc.user_id = ?
    WHERE dc.id = ? AND dc.is_active = 1
");
$stmt->execute([$_SESSION['user_id'], $challengeId]);
$challenge = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$challenge) {
    header('Location: challenges.php');
    exit;
}

// Redirect to main challenges page with this challenge loaded
$challengeId = htmlspecialchars($challengeId);
header("Location: challenges.php#$challengeId");
exit;
?>
