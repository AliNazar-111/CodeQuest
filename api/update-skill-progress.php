<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

session_start();
require_once '../config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// Get request data
$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !isset($input['activity_type'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing required parameters']);
    exit;
}

$userId = $_SESSION['user_id'];
$activityType = $input['activity_type'];
$languageId = $input['language_id'] ?? null;
$pointsEarned = $input['points_earned'] ?? 10;
$timeSpent = $input['time_spent_minutes'] ?? 0;
$difficultyLevel = $input['difficulty_level'] ?? 'beginner';
$successRate = $input['success_rate'] ?? 100.0;

try {
    
    $conn->beginTransaction();

    // Record activity detail
    $stmt = $conn->prepare("
        INSERT INTO user_activity_details 
        (user_id, activity_type, language_id, points_earned, time_spent_minutes, difficulty_level, success_rate, metadata)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    
    $metadata = json_encode($input['metadata'] ?? []);
    $stmt->execute([
        $userId, $activityType, $languageId, 
        $pointsEarned, $timeSpent, $difficultyLevel, $successRate, $metadata
    ]);

    // Update language-based skill progress if language_id is provided
    if ($languageId) {
        // Find corresponding skill for the language
        $stmt = $conn->prepare("
            SELECT s.id FROM skills s 
            JOIN languages l ON LOWER(s.name) = LOWER(l.name)
            WHERE l.id = ? AND s.category = 'programming_language'
        ");
        $stmt->execute([$languageId]);
        $languageSkill = $stmt->fetch();

        if ($languageSkill) {
            // Update language skill progress
            $stmt = $conn->prepare("
                INSERT INTO user_skill_progress (user_id, skill_id, experience_points, problems_solved, time_spent_minutes)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                experience_points = experience_points + VALUES(experience_points),
                problems_solved = problems_solved + VALUES(problems_solved),
                time_spent_minutes = time_spent_minutes + VALUES(time_spent_minutes),
                current_level = FLOOR(SQRT((experience_points + VALUES(experience_points)) / 10)) + 1,
                last_activity = NOW()
            ");
            $stmt->execute([
                $userId, $languageSkill['id'], $pointsEarned,
                ($activityType === 'problem_solved' ? 1 : 0),
                $timeSpent
            ]);
        }
    }

    // Update general problem solving skill
    $stmt = $conn->prepare("
        SELECT id FROM skills WHERE name = 'Problem Solving' AND category = 'concept'
    ");
    $stmt->execute();
    $problemSolvingSkill = $stmt->fetch();

    if ($problemSolvingSkill && in_array($activityType, ['problem_solved', 'challenge_completion'])) {
        $stmt = $conn->prepare("
            INSERT INTO user_skill_progress (user_id, skill_id, experience_points, problems_solved, time_spent_minutes)
            VALUES (?, ?, ?, 1, ?)
            ON DUPLICATE KEY UPDATE
            experience_points = experience_points + VALUES(experience_points),
            problems_solved = problems_solved + VALUES(problems_solved),
            time_spent_minutes = time_spent_minutes + VALUES(time_spent_minutes),
            current_level = FLOOR(SQRT((experience_points + VALUES(experience_points)) / 10)) + 1,
            last_activity = NOW()
        ");
        $stmt->execute([$userId, $problemSolvingSkill['id'], $pointsEarned, $timeSpent]);
    }

    // Check for new achievements
    checkSkillAchievements($userId, $conn);

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Skill progress updated successfully'
    ]);

} catch (Exception $e) {
    $conn->rollBack();
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

function checkSkillAchievements($userId, $conn) {
    // Get user's current skill levels and stats
    $stmt = $conn->prepare("
        SELECT 
            s.name as skill_name,
            usp.current_level,
            usp.experience_points,
            usp.problems_solved
        FROM user_skill_progress usp
        JOIN skills s ON usp.skill_id = s.id
        WHERE usp.user_id = ?
    ");
    $stmt->execute([$userId]);
    $userSkills = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Check skill-specific achievements
    foreach ($userSkills as $skill) {
        $stmt = $conn->prepare("
            SELECT sa.* FROM skill_achievements sa
            LEFT JOIN user_skill_achievements usa ON sa.id = usa.achievement_id AND usa.user_id = ?
            WHERE sa.skill_id = (SELECT id FROM skills WHERE name = ?)
            AND usa.id IS NULL
            AND (
                (sa.required_level IS NULL OR ? >= sa.required_level) AND
                (sa.required_points IS NULL OR ? >= sa.required_points) AND
                (sa.required_problems IS NULL OR ? >= sa.required_problems)
            )
        ");
        $stmt->execute([
            $userId, $skill['skill_name'], 
            $skill['current_level'], $skill['experience_points'], $skill['problems_solved']
        ]);
        
        $newAchievements = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($newAchievements as $achievement) {
            // Award achievement
            $stmt = $conn->prepare("
                INSERT INTO user_skill_achievements (user_id, achievement_id)
                VALUES (?, ?)
            ");
            $stmt->execute([$userId, $achievement['id']]);
        }
    }
}
?>
