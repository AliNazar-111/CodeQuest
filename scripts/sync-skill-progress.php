<?php
require_once '../config/database.php';

$conn = Database::getInstance()->getConnection();

echo "Syncing skill progress from existing data...\n";

// Get all users
$stmt = $conn->prepare("SELECT id, name FROM users WHERE is_active = 1");
$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($users as $user) {
    echo "Processing user: {$user['name']} (ID: {$user['id']})\n";
    
    // Initialize user skill progress
    $stmt = $conn->prepare("
        INSERT IGNORE INTO user_skill_progress (user_id, skill_id)
        SELECT ?, s.id FROM skills s WHERE s.is_active = 1
    ");
    $stmt->execute([$user['id']]);
    
    // Update programming language skills based on code submissions
    $stmt = $conn->prepare("
        SELECT l.name as language_name, COUNT(*) as submissions, l.id as language_id
        FROM code_submissions cs
        JOIN languages l ON cs.language_id = l.id
        WHERE cs.user_id = ? AND cs.status = 'success'
        GROUP BY l.id, l.name
    ");
    $stmt->execute([$user['id']]);
    $languageStats = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($languageStats as $langStat) {
        $xp = $langStat['submissions'] * 10;
        $level = min(100, floor(sqrt($xp / 10)) + 1);
        
        $stmt = $conn->prepare("
            UPDATE user_skill_progress usp
            JOIN skills s ON usp.skill_id = s.id
            SET usp.current_level = GREATEST(usp.current_level, ?),
                usp.experience_points = GREATEST(usp.experience_points, ?),
                usp.problems_solved = GREATEST(usp.problems_solved, ?)
            WHERE usp.user_id = ? AND LOWER(s.name) = LOWER(?) AND s.category = 'programming_language'
        ");
        $stmt->execute([$level, $xp, $langStat['submissions'], $user['id'], $langStat['language_name']]);
    }
    
    // Update challenge completion stats
    $stmt = $conn->prepare("
        SELECT COUNT(*) as challenges_completed, SUM(points_earned) as total_points
        FROM user_challenge_completions
        WHERE user_id = ? AND is_correct = 1
    ");
    $stmt->execute([$user['id']]);
    $challengeStats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($challengeStats['challenges_completed'] > 0) {
        $xp = $challengeStats['total_points'];
        $level = min(100, floor(sqrt($xp / 10)) + 1);
        
        // Update Problem Solving skill
        $stmt = $conn->prepare("
            UPDATE user_skill_progress usp
            JOIN skills s ON usp.skill_id = s.id
            SET usp.current_level = GREATEST(usp.current_level, ?),
                usp.experience_points = GREATEST(usp.experience_points, ?),
                usp.problems_solved = GREATEST(usp.problems_solved, ?)
            WHERE usp.user_id = ? AND s.name = 'Problem Solving' AND s.category = 'concept'
        ");
        $stmt->execute([$level, $xp, $challengeStats['challenges_completed'], $user['id']]);
    }
    
    echo "  - Updated skills for {$user['name']}\n";
}

echo "Skill progress sync completed!\n";
?>
