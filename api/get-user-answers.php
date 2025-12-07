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
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$userId = $_SESSION['user_id'];
date_default_timezone_set('Asia/Karachi');
$quizDate = $_GET['quiz_date'] ?? date('Y-m-d');

try {
    // Get user's answers for the specified date
    $stmt = $conn->prepare("
        SELECT 
            udqa.question_id,
            udqa.selected_option_id,
            udqa.is_correct,
            dqo.option_order as selected_option
        FROM user_daily_quiz_answers udqa
        LEFT JOIN daily_quiz_options dqo ON udqa.selected_option_id = dqo.id
        LEFT JOIN daily_quizzes dq ON udqa.question_id = dq.id
        WHERE udqa.user_id = ? AND dq.quiz_date = ?
    ");
    
    $stmt->execute([$userId, $quizDate]);
    $answers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $formattedAnswers = [];
    foreach ($answers as $answer) {
        $formattedAnswers[$answer['question_id']] = [
            'selected_option' => (int)$answer['selected_option'],
            'is_correct' => (bool)$answer['is_correct']
        ];
    }
    
    echo json_encode([
        'success' => true,
        'answers' => $formattedAnswers
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
