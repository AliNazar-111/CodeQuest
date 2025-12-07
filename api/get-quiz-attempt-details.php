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

    // 1. First, fetch the user's quiz attempt for today
    $stmt = $conn->prepare("
        SELECT uqa.answers, uqa.completed_at
        FROM user_quiz_attempts uqa 
        WHERE uqa.user_id = ? AND DATE(uqa.completed_at) = ?
        ORDER BY uqa.completed_at DESC 
        LIMIT 1
    ");
    $stmt->execute([$userId, $today]);
    $userAttempt = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$userAttempt) {
        echo json_encode(['success' => false, 'error' => 'No completed quiz found for today.']);
        exit;
    }

    $userAttemptAnswers = json_decode($userAttempt['answers'], true);
    $quizDate = date('Y-m-d', strtotime($userAttempt['completed_at'])); // Get the date the quiz was completed

    // 2. Now, fetch the daily quiz questions that were active on that specific quizDate
    $stmt = $conn->prepare("
        SELECT dq.id as question_id, dq.question_text, dq.question_type, dq.code_snippet, 
               dq.explanation, dq.points, dq.difficulty, l.name as language_name,
               GROUP_CONCAT(dqo.option_text ORDER BY dqo.option_order SEPARATOR '|||') as options,
               MAX(CASE WHEN dqo.is_correct = 1 THEN dqo.option_order END) as correct_answer_index
        FROM daily_quizzes dq
        JOIN daily_quiz_options dqo ON dq.id = dqo.question_id
        JOIN languages l ON dq.language_id = l.id
        WHERE dq.userid = ?
        GROUP BY dq.id
        ORDER BY dq.question_order
    ");
    $stmt->execute([$userId]);
    $quizQuestions = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($quizQuestions)) {
        echo json_encode(['success' => false, 'error' => 'Quiz questions for today could not be found.']);
        exit;
    }

    $formattedQuestions = [];
    foreach ($quizQuestions as $question) {
        $options = explode('|||', $question['options']);
        
        // Find the user's selected option for this question from the attempt's answers
        $selectedOption = null;
        foreach ($userAttemptAnswers as $attemptAnswer) {
            if ($attemptAnswer['question_id'] == $question['question_id']) {
                $selectedOption = $attemptAnswer['selected_option'];
                break;
            }
        }

        $formattedQuestions[] = [
            'id' => $question['question_id'],
            'question_text' => $question['question_text'],
            'question_type' => $question['question_type'],
            'code_snippet' => $question['code_snippet'],
            'options' => $options,
            'correct_answer' => (int)$question['correct_answer_index'],
            'explanation' => $question['explanation'],
            'points' => $question['points'],
            'difficulty' => $question['difficulty'],
            'language_name' => $question['language_name'],
            'selected_option' => $selectedOption // Add user's selected option
        ];
    }

    echo json_encode([
        'success' => true,
        'quiz' => $formattedQuestions,
        'user_answers' => $userAttemptAnswers,
        'message' => 'Quiz attempt details fetched successfully.'
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
