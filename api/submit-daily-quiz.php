<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

session_start();
require_once 'database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// Get request data
$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !isset($input['answers']) || !isset($input['time_spent'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing required parameters']);
    exit;
}

$answers = $input['answers'];
$timeSpent = $input['time_spent'];
$userId = $_SESSION['user_id'];

try {
    $conn = Database::getInstance()->getConnection();
    
   
    
    // Start transaction
    $conn->beginTransaction();
    
    try {
        // Calculate results
        $correctAnswers = 0;
        $totalQuestions = count($answers);
        
        foreach ($answers as $answer) {
            if ($answer['is_correct']) {
                $correctAnswers++;
            }
        }
        
        $percentage = ($correctAnswers / $totalQuestions) * 100;
        $xpEarned = round($percentage); // 1 XP per percentage point
        
        // Insert quiz attempt
        $stmt = $conn->prepare("
            INSERT INTO user_quiz_attempts 
            (user_id, score, total_questions, correct_answers, time_taken, answers) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $userId,
            $correctAnswers,
            $totalQuestions,
            $correctAnswers,
            $timeSpent,
            json_encode($answers)
        ]);
        
        $attemptId = $conn->lastInsertId();
        
        // Insert individual answers
        foreach ($answers as $answer) {
            if ($answer['selected_option'] !== null) {
                // Get the option ID
                $stmt = $conn->prepare("
                    SELECT id FROM daily_quiz_options 
                    WHERE question_id = ? AND option_order = ?
                ");
                $stmt->execute([$answer['question_id'], $answer['selected_option']]);
                $optionId = $stmt->fetchColumn();
                
                // Insert user answer
                $stmt = $conn->prepare("
                    INSERT INTO user_daily_quiz_answers 
                    (user_id, question_id, selected_option_id, is_correct) 
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([
                    $userId,
                    $answer['question_id'],
                    $optionId,
                    $answer['is_correct'] ? 1 : 0
                ]);
            }
        }
        
        // Update user XP and level
        $stmt = $conn->prepare("
            UPDATE users 
            SET xp_points = xp_points + ?, 
                level = FLOOR(SQRT((xp_points + ?) / 100)) + 1 
            WHERE id = ?
        ");
        $stmt->execute([$xpEarned, $xpEarned, $userId]);
        
        // Add activity log
        $stmt = $conn->prepare("
            INSERT INTO user_activities 
            (user_id, activity_type, activity_description, points_earned) 
            VALUES (?, 'quiz_completed', ?, ?)
        ");
        $stmt->execute([
            $userId,
            "Completed daily quiz: {$correctAnswers}/{$totalQuestions} correct",
            $xpEarned
        ]);
        
        // Check for achievements
        checkQuizAchievements($userId, $correctAnswers, $totalQuestions, $conn);
        
        $conn->commit();
        
        echo json_encode([
            'success' => true,
            'correct_answers' => $correctAnswers,
            'total_questions' => $totalQuestions,
            'percentage' => round($percentage),
            'xp_earned' => $xpEarned,
            'time_spent' => $timeSpent
        ]);
        
    } catch (Exception $e) {
        $conn->rollBack();
        throw $e;
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

function checkQuizAchievements($userId, $correctAnswers, $totalQuestions, $conn) {
    $percentage = ($correctAnswers / $totalQuestions) * 100;
    
    // Get total quiz attempts
    $stmt = $conn->prepare("
        SELECT COUNT(*) as total_attempts,
               SUM(CASE WHEN (correct_answers / total_questions) * 100 = 100 THEN 1 ELSE 0 END) as perfect_scores
        FROM user_quiz_attempts 
        WHERE user_id = ? 
    ");
    $stmt->execute([$userId]);
    $stats = $stmt->fetch();
    
    $achievements = [];
    
    // Perfect score achievement
    if ($percentage == 100) {
        $achievements[] = 'Quiz Master';
    }
    
    // Multiple quiz achievements
    if ($stats['total_attempts'] >= 5) {
        $achievements[] = 'Quiz Rookie';
    }
    
    if ($stats['total_attempts'] >= 10) {
        $achievements[] = 'Knowledge Seeker';
    }
    
    if ($stats['perfect_scores'] >= 5) {
        $achievements[] = 'Quiz Genius';
    }
    
    // Award achievements
    foreach ($achievements as $achievementName) {
        $stmt = $conn->prepare("
            SELECT id FROM achievements WHERE name = ?
        ");
        $stmt->execute([$achievementName]);
        $achievement = $stmt->fetch();
        
        if ($achievement) {
            // Check if user already has this achievement
            $stmt = $conn->prepare("
                SELECT id FROM user_achievements 
                WHERE user_id = ? AND achievement_id = ?
            ");
            $stmt->execute([$userId, $achievement['id']]);
            
            if (!$stmt->fetch()) {
                // Award achievement
                $stmt = $conn->prepare("
                    INSERT INTO user_achievements (user_id, achievement_id) 
                    VALUES (?, ?)
                ");
                $stmt->execute([$userId, $achievement['id']]);
                
                // Add activity log
                $stmt = $conn->prepare("
                    INSERT INTO user_activities 
                    (user_id, activity_type, activity_description, points_earned) 
                    VALUES (?, 'achievement_earned', ?, 50)
                ");
                $stmt->execute([
                    $userId,
                    "Earned achievement: {$achievementName}"
                ]);
            }
        }
    }
}
?>
