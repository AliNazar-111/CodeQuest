<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

session_start();
require_once '../config/database.php';

// Set timezone for consistent date/time operations
date_default_timezone_set('Asia/Karachi');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$conn = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'];
$today = date('Y-m-d');

$input = json_decode(file_get_contents('php://input'), true);
$challengeId = $input['challenge_id'] ?? null;
$selectedAnswer = $input['selected_answer'] ?? null; // For multiple choice
$submittedCode = $input['code'] ?? '';

if (!$challengeId) {
    http_response_code(400); // Bad Request
    echo json_encode(['success' => false, 'error' => 'Challenge ID is required.']);
    exit;
}

try {
    // 1. Fetch challenge details
    $stmt = $conn->prepare("SELECT * FROM daily_challenges WHERE id = ? AND is_active = 1");
    $stmt->execute([$challengeId]);
    $challenge = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$challenge) {
        http_response_code(404); // Not Found
        echo json_encode(['success' => false, 'error' => 'Challenge not found or inactive.']);
        exit;
    }

    // 2. Check if user has already correctly completed this specific challenge today
    $stmt = $conn->prepare("
        SELECT id, is_correct, points_earned FROM user_challenge_completions 
        WHERE user_id = ? AND challenge_id = ? AND DATE(completed_at) = ? AND is_correct = 1
    ");
    $stmt->execute([$userId, $challengeId, $today]);
    $existingCorrectCompletion = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existingCorrectCompletion) {
        http_response_code(200); // OK, but inform client it's already completed
        echo json_encode([
            'success' => false,
            'already_completed' => true,
            'message' => 'You have already correctly completed this challenge today.',
            'correct' => (bool)$existingCorrectCompletion['is_correct'],
            'points_earned' => $existingCorrectCompletion['points_earned'],
            'explanation' => $challenge['explanation'],
            'correct_answer' => $challenge['correct_answer'] // Provide correct answer for review
        ]);
        exit;
    }

    $isCorrect = false;
    $pointsEarned = 0;
    $explanation = $challenge['explanation'];
    $correctAnswerText = $challenge['correct_answer'];

    // Determine if it's a multiple choice or coding challenge based on available data
    $isMultipleChoice = !empty($challenge['multiple_choice_options']);
    $isCodingChallenge = !empty($challenge['test_cases']);

    if ($isMultipleChoice) {
        // Handle multiple choice submission
        if ($selectedAnswer === null) {
            http_response_code(400); // Bad Request
            echo json_encode(['success' => false, 'error' => 'Selected answer is required for multiple choice challenges.']);
            exit;
        }
        $isCorrect = ($selectedAnswer === $challenge['correct_answer']);
    } 
    
    if ($isCodingChallenge) {
        // Handle coding challenge submission by running test cases
        $testCases = json_decode($challenge['test_cases'], true);
        if (!is_array($testCases) || empty($testCases)) {
            http_response_code(400); // Bad Request
            echo json_encode(['success' => false, 'error' => 'No valid test cases found for this coding challenge.']);
            exit;
        }

        $allTestsPassed = true;
        
        // JDoodle API configuration - Use environment variables
        $jdoodleClientId = '3eacc482ebe3e99ceaace4aa09545361'; 
        $jdoodleClientSecret = 'cdd62c9cbd56b7afc7e26e1cfbd29e72f18a92208ee3372f994f570f3dfa575e'; 
        $jdoodleApiUrl = 'https://api.jdoodle.com/v1/execute';

        if (!$jdoodleClientId || !$jdoodleClientSecret) {
            error_log("JDOODLE_CLIENT_ID or JDOODLE_CLIENT_SECRET environment variables are not set in submit-challenge.php.");
            http_response_code(500); // Internal Server Error
            throw new Exception('Server configuration error: JDoodle API keys missing.');
        }

        // Language mappings for JDoodle (replicated from execute-jdoodle.php)
        $languageMap = [
            'python3' => 'python3',
            'java' => 'java',
            'cpp17' => 'cpp17',
            'c' => 'c',
            'javascript' => 'nodejs',
            'php' => 'php',
            'html' => 'html'
        ];

        // Version index mappings for JDoodle (replicated from execute-jdoodle.php)
        $versionMap = [
            'python3' => '4',
            'java' => '4',
            'cpp17' => '2',
            'c' => '5',
            'nodejs' => '4',
            'php' => '4',
            'html' => ''
        ];

        // Ensure the challenge's language code is supported and get its JDoodle version
        if (!isset($languageMap[$challenge['language_code']])) {
            http_response_code(400); // Bad Request
            echo json_encode(['success' => false, 'error' => 'Unsupported language for coding challenge: ' . $challenge['language_code']]);
            exit;
        }
        $jdoodleLanguage = $languageMap[$challenge['language_code']];
        $jdoodleVersion = $versionMap[$challenge['language_code']];


        foreach ($testCases as $testCase) {
            $program = [
                'clientId' => $jdoodleClientId, 
                'clientSecret' => $jdoodleClientSecret, 
                'script' => $submittedCode,
                'language' => $jdoodleLanguage, // Use mapped language
                'versionIndex' => $jdoodleVersion, // Crucial: Add version index
                'stdin' => $testCase['input'] ?? ''
            ];

            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $jdoodleApiUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($program));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json'
            ]);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10); // 10 second timeout for JDoodle

            $jdoodleResponse = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            if ($curlError) {
                error_log("JDoodle cURL Error in submit-challenge.php for challenge {$challengeId}: " . $curlError);
                throw new Exception('Network Error during code execution for test cases: ' . $curlError);
            }
            
            if ($httpCode !== 200) {
                error_log("JDoodle API HTTP Error in submit-challenge.php for challenge {$challengeId}: HTTP " . $httpCode . " Response: " . $jdoodleResponse);
                throw new Exception('Code execution service unavailable. Please try again later. JDoodle HTTP ' . $httpCode . ' - ' . (json_decode($jdoodleResponse, true)['error'] ?? 'Unknown error from JDoodle'));
            }

            $jdoodleResult = json_decode($jdoodleResponse, true);

            if ($jdoodleResult === null && json_last_error() !== JSON_ERROR_NONE) {
                error_log("JDoodle response JSON decoding error in submit-challenge.php: " . json_last_error_msg() . " Raw response: " . $jdoodleResponse);
                throw new Exception('Failed to decode JDoodle API response. Please try again.');
            }

            $actualOutput = trim($jdoodleResult['output'] ?? '');
            $expectedOutput = trim($testCase['output'] ?? '');

            if ($actualOutput !== $expectedOutput) {
                $allTestsPassed = false;
                break; // Fail fast if any test case fails
            }
        }
        $isCorrect = $allTestsPassed;
    }

    // Calculate points
    if ($isCorrect) {
        $pointsEarned = $challenge['points'];
    } else {
        $pointsEarned = 0; // No points for incorrect answers
    }

    // Start transaction
    $conn->beginTransaction();

    // 3. Record completion (or update if already attempted incorrectly)
    // Check if there's an existing incorrect attempt for this challenge today
    $stmt = $conn->prepare("
        SELECT id FROM user_challenge_completions 
        WHERE user_id = ? AND challenge_id = ? AND DATE(completed_at) = ? AND is_correct = 0
    ");
    $stmt->execute([$userId, $challengeId, $today]);
    $existingIncorrectAttempt = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existingIncorrectAttempt) {
        // Update existing incorrect attempt
        $stmt = $conn->prepare("
            UPDATE user_challenge_completions 
            SET selected_answer = ?, submitted_code = ?, is_correct = ?, points_earned = ?, completed_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([
            $selectedAnswer, 
            $submittedCode, 
            (int)$isCorrect, 
            $pointsEarned,
            $existingIncorrectAttempt['id']
        ]);
    } else {
        // Insert new completion record
        $stmt = $conn->prepare("
            INSERT INTO user_challenge_completions 
            (user_id, challenge_id, selected_answer, submitted_code, is_correct, points_earned) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $userId, 
            $challengeId, 
            $selectedAnswer, 
            $submittedCode, 
            (int)$isCorrect, 
            $pointsEarned
        ]);
    }


    // 4. Update user's XP and level
    // Only add points if the answer is correct
    if ($isCorrect) {
        $stmt = $conn->prepare("UPDATE users SET xp_points = xp_points + ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$pointsEarned, $userId]);
    }

    // Recalculate user's level and update if changed
    $stmt = $conn->prepare("SELECT xp_points, level FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $updatedUser = $stmt->fetch(PDO::FETCH_ASSOC);
    $newXp = $updatedUser['xp_points'];
    $oldLevel = $updatedUser['level'];
    $newLevel = calculateLevel($newXp);

    $leveledUp = false;
    if ($newLevel > $oldLevel) {
        $stmt = $conn->prepare("UPDATE users SET level = ? WHERE id = ?");
        $stmt->execute([$newLevel, $userId]);
        $leveledUp = true;
    }

    // 5. Update user statistics (total challenges completed, total points earned)
    // Only increment total_challenges_completed if it's a new correct completion
    // Points are always added if isCorrect is true
    $stmt = $conn->prepare("
        INSERT INTO user_statistics (user_id, total_challenges_completed, total_points_earned, last_activity_date, level)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE 
            total_challenges_completed = total_challenges_completed + VALUES(total_challenges_completed), 
            total_points_earned = total_points_earned + VALUES(total_points_earned),
            last_activity_date = VALUES(last_activity_date),
            level = VALUES(level)
    ");
    $stmt->execute([
        $userId, 
        (int)$isCorrect, // Only increment if correct
        $pointsEarned, 
        $today, 
        $newLevel
    ]);

    // 6. Record user activity
    $activityDescription = $isCorrect ? "Completed daily challenge: " . $challenge['title'] : "Attempted daily challenge (incorrect): " . $challenge['title'];
    $stmt = $conn->prepare("
        INSERT INTO user_activities (user_id, activity_type, activity_description, points_earned)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$userId, 'challenge_completed', $activityDescription, $pointsEarned]);

    // 7. Check and award achievements
    checkAndAwardAchievements($conn, $userId, $newXp, $newLevel, $challenge['difficulty'], $isCorrect);

    $conn->commit();

    http_response_code(200); // OK
    echo json_encode([
        'success' => true,
        'correct' => $isCorrect,
        'points_earned' => $pointsEarned,
        'new_xp' => $newXp,
        'new_level' => $newLevel,
        'leveled_up' => $leveledUp,
        'explanation' => $explanation,
        'correct_answer' => $correctAnswerText,
        'message' => $isCorrect ? 'Challenge completed successfully!' : 'Incorrect answer. Try again!'
    ]);

} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log("Error in submit-challenge.php: " . $e->getMessage());
    http_response_code(500); // Internal Server Error for unexpected exceptions
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

function calculateLevel($totalPoints) {
    if ($totalPoints < 100) return 1;
    return floor(sqrt($totalPoints / 100)) + 1;
}

function checkAndAwardAchievements($conn, $userId, $totalXp, $currentLevel, $challengeDifficulty, $isCorrect) {
    // Fetch user's current stats for achievement checks
    $stmt = $conn->prepare("SELECT total_challenges_completed, current_streak FROM user_statistics WHERE user_id = ?");
    $stmt->execute([$userId]);
    $userStats = $stmt->fetch(PDO::FETCH_ASSOC);
    $totalChallengesCompleted = $userStats['total_challenges_completed'] ?? 0;

    // Fetch already earned achievements
    $stmt = $conn->prepare("SELECT achievement_id FROM user_achievements WHERE user_id = ?");
    $stmt->execute([$userId]);
    $earnedAchievements = $stmt->fetchAll(PDO::FETCH_COLUMN, 0);

    // Define achievements to check (simplified for example)
    $achievementsToCheck = [
        // Challenge completion achievements
        ['name' => 'First Challenge', 'description' => 'Complete your first daily challenge', 'type' => 'coding', 'condition' => $totalChallengesCompleted == 1, 'points' => 50],
        ['name' => 'Challenge Novice', 'description' => 'Complete 5 daily challenges', 'type' => 'coding', 'condition' => $totalChallengesCompleted == 5, 'points' => 125],
        ['name' => 'Challenge Expert', 'description' => 'Complete 10 daily challenges', 'type' => 'coding', 'condition' => $totalChallengesCompleted == 10, 'points' => 250],
        // Level up achievements
        ['name' => 'Level Up', 'description' => 'Reach level 5', 'type' => 'progress', 'condition' => $currentLevel == 5, 'points' => 500],
        ['name' => 'High Achiever', 'description' => 'Reach level 10', 'type' => 'progress', 'condition' => $currentLevel == 10, 'points' => 1000],
        // Correct answer achievements
        ['name' => 'Precision Coder', 'description' => 'Submit a solution with no errors', 'type' => 'coding', 'condition' => $isCorrect, 'points' => 100],
        // Hard challenge completion
        // This needs more complex tracking for 3 hard challenges. For now, it checks if the current submission is a correct hard one.
        // To properly track "3 hard challenges", you'd need a counter in user_statistics or a separate table.
        ['name' => 'Code Warrior', 'description' => 'Complete 3 hard challenges', 'type' => 'coding', 'condition' => (strtolower($challengeDifficulty) === 'hard' && $isCorrect), 'points' => 300], 
    ];

    foreach ($achievementsToCheck as $ach) {
        // Fetch achievement ID from the achievements table
        $stmt = $conn->prepare("SELECT id FROM achievements WHERE name = ?");
        $stmt->execute([$ach['name']]);
        $achievementId = $stmt->fetchColumn();

        if ($achievementId && !in_array($achievementId, $earnedAchievements)) {
            if ($ach['condition']) {
                // Award achievement
                $stmt = $conn->prepare("INSERT INTO user_achievements (user_id, achievement_id) VALUES (?, ?)");
                $stmt->execute([$userId, $achievementId]);

                // Add activity log for achievement
                $stmt = $conn->prepare("
                    INSERT INTO user_activities (user_id, activity_type, activity_description, points_earned)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([$userId, 'achievement_earned', 'Earned achievement: ' . $ach['name'], $ach['points']]);
            }
        }
    }
}
?>
