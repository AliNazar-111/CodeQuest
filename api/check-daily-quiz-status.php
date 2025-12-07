<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

session_start();
require_once '../config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

try {
    $conn = Database::getInstance()->getConnection();
    $userId = $_SESSION['user_id'];

    // Set timezone to Asia/Karachi for accurate date comparison
    date_default_timezone_set('Asia/Karachi');
    $today = date('Y-m-d');

    // Check if user has already completed today's quiz
    $stmt = $conn->prepare("
        SELECT uqa.*, 
               JSON_LENGTH(uqa.answers) as answer_count
        FROM user_quiz_attempts uqa 
        WHERE uqa.user_id = ? AND DATE(uqa.completed_at) = ?
        ORDER BY uqa.completed_at DESC 
        LIMIT 1
    ");
    $stmt->execute([$userId, $today]);
    $existingAttempt = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existingAttempt && $existingAttempt['answer_count'] && $existingAttempt['answer_count'] > 0) {
        echo json_encode([
            'success' => true,
            'quiz_completed' => true,
            'results' => [
                'score' => $existingAttempt['score'],
                'total_questions' => $existingAttempt['total_questions'],
                'correct_answers' => $existingAttempt['correct_answers'],
                'time_taken' => $existingAttempt['time_taken'],
                'completed_at' => $existingAttempt['completed_at'],
                'answers' => json_decode($existingAttempt['answers'], true) // Decode answers for review
            ],
            'message' => 'You have already completed today\'s quiz!'
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'quiz_completed' => false,
            'message' => 'Quiz not yet completed today.'
        ]);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
