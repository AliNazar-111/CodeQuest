<?php
session_start();
require_once 'config.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = $_SESSION['user_id'];

// Initialize user skill progress if not exists
$stmt = $conn->prepare("
    INSERT IGNORE INTO user_skill_progress (user_id, skill_id)
    SELECT ?, s.id FROM skills s WHERE s.is_active = 1");
$stmt->execute([$userId]);

$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Get user progress analytics
$stmt = $conn->prepare("SELECT * FROM user_progress_analytics WHERE user_id = ?");
$stmt->execute([$userId]);
$userAnalytics = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$userAnalytics) {
    // Fallback if view doesn't work
    $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $userAnalytics = [
        'user_name' => $user['name'],
        'total_xp' => $user['xp_points'] ?? 0,
        'current_level' => $user['level'] ?? 1,
        'streak_days' => $user['streak_days'] ?? 0,
        'total_problems' => 0,
        'total_quizzes' => 0,
        'total_challenges' => 0,
        'skills_learned' => 0,
        'achievements_earned' => 0
    ];
}

$stmt = $conn->prepare("SELECT * FROM user_statistics WHERE user_id = ?");
$stmt->execute([$user['id']]);
$userStats = $stmt->fetch(PDO::FETCH_ASSOC);

// Get user skills with progress
$stmt = $conn->prepare("
    SELECT s.*,
           COALESCE(usp.current_level, 0) as current_level,
           COALESCE(usp.experience_points, 0) as experience_points,
           COALESCE(usp.problems_solved, 0) as problems_solved,
           COALESCE(usp.quizzes_completed, 0) as quizzes_completed,
           COALESCE(usp.time_spent_minutes, 0) as time_spent_minutes,
           ROUND((COALESCE(usp.current_level, 0) / s.max_level) * 100, 2) as progress_percentage,
           -- Calculate actual progress from user activities
           COALESCE(
               (SELECT COUNT(*) FROM code_submissions cs
                 JOIN languages l ON cs.language_id = l.id
                 WHERE cs.user_id = ? AND LOWER(l.name) = LOWER(s.name) AND cs.status = 'success'),
                0
           ) as actual_problems_solved,
           COALESCE(
               (SELECT COUNT(*) FROM user_challenge_completions ucc
                 JOIN daily_challenges dc ON ucc.challenge_id = dc.id
                 WHERE ucc.user_id = ? AND dc.language_code = (SELECT code FROM languages WHERE LOWER(name) = LOWER(s.name) LIMIT 1) AND ucc.is_correct = 1),
                0
           ) as challenges_completed
    FROM skills s
    LEFT JOIN user_skill_progress usp ON s.id = usp.skill_id AND usp.user_id = ?
    WHERE s.is_active = 1 AND s.category = 'programming_language'
    ORDER BY s.name");
$stmt->execute([$userId, $userId, $userId]);
$userSkills = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Update skill progress based on actual activities
foreach ($userSkills as &$skill) {
    $totalActivity = $skill['actual_problems_solved'] + $skill['challenges_completed'];
    $calculatedLevel = min(100, floor(sqrt($totalActivity * 10)) + 1);
    $calculatedXP = $totalActivity * 10;
    
    if ($calculatedLevel > $skill['current_level']) {
        // Update skill progress in database
        $stmt = $conn->prepare("
            INSERT INTO user_skill_progress (user_id, skill_id, current_level, experience_points, problems_solved)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
            current_level = GREATEST(current_level, VALUES(current_level)),
            experience_points = GREATEST(experience_points, VALUES(experience_points)),
            problems_solved = GREATEST(problems_solved, VALUES(problems_solved))
        ");
        $stmt->execute([$userId, $skill['id'], $calculatedLevel, $calculatedXP, $skill['actual_problems_solved']]);
        
        $skill['current_level'] = $calculatedLevel;
        $skill['experience_points'] = $calculatedXP;
        $skill['problems_solved'] = $skill['actual_problems_solved'];
    }
    
    $skill['progress_percentage'] = ($skill['current_level'] / $skill['max_level']) * 100;
}

// Get user achievements
$stmt = $conn->prepare("
    SELECT a.*,
           CASE WHEN ua.id IS NOT NULL THEN 1 ELSE 0 END as earned,
           ua.earned_at
    FROM achievements a
    LEFT JOIN user_achievements ua ON a.id = ua.achievement_id AND ua.user_id = ?
    WHERE a.is_active = 1
    ORDER BY earned DESC, a.points_required ASC
    LIMIT 8");
$stmt->execute([$userId]);
$achievements = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get weekly progress data for chart
$stmt = $conn->prepare("
    SELECT 
        DATE(created_at) as date,
        COUNT(CASE WHEN status = 'success' THEN 1 END) * 10 as daily_xp,
        COUNT(CASE WHEN status = 'success' THEN 1 END) as problems_solved
    FROM code_submissions 
    WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY DATE(created_at)
    
    UNION ALL
    
    SELECT 
        DATE(completed_at) as date,
        SUM(points_earned) as daily_xp,
        0 as problems_solved
    FROM user_challenge_completions 
    WHERE user_id = ? AND completed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY DATE(completed_at)
    
    ORDER BY date");
$stmt->execute([$userId, $userId]);
$weeklyProgress = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Aggregate daily data
$dailyData = [];
foreach ($weeklyProgress as $row) {
    $date = $row['date'];
    if (!isset($dailyData[$date])) {
        $dailyData[$date] = ['date' => $date, 'daily_xp' => 0, 'problems_solved' => 0];
    }
    $dailyData[$date]['daily_xp'] += $row['daily_xp'];
    $dailyData[$date]['problems_solved'] += $row['problems_solved'];
}
$weeklyProgress = array_values($dailyData);

// Get language distribution
$stmt = $conn->prepare("
    SELECT l.name, l.code, COUNT(cs.id) as activity_count
    FROM languages l
    LEFT JOIN code_submissions cs ON l.id = cs.language_id AND cs.user_id = ? AND cs.status = 'success'
    WHERE l.is_active = 1
    GROUP BY l.id, l.name, l.code
    HAVING activity_count > 0
    ORDER BY activity_count DESC
    LIMIT 6");
$stmt->execute([$userId]);
$languageDistribution = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $conn->prepare("
    SELECT 
        COALESCE(COUNT(*), 0) as total_completed,
        COALESCE(SUM(points_earned), 0) as total_points,
        COALESCE(COUNT(CASE WHEN is_correct = 1 THEN 1 END), 0) as correct_answers,
        MAX(completed_at) as last_completed
    FROM user_challenge_completions 
    WHERE user_id = ?");
$stmt->execute([$user['id']]);
$challengeStats = $stmt->fetch(PDO::FETCH_ASSOC);

// Get user level info
$totalPoints = $challengeStats['total_points'] ?? 0;
$currentLevel = calculateLevel($totalPoints);
$pointsForNextLevel = getPointsNeededForNextLevel($currentLevel);
$pointsInCurrentLevel = $totalPoints - (($currentLevel > 1) ? getPointsNeededForNextLevel($currentLevel - 1) : 0);
$pointsNeededForNext = $pointsForNextLevel - $totalPoints;
$levelProgress = $pointsNeededForNext > 0 ? (($pointsInCurrentLevel / ($pointsForNextLevel - (($currentLevel > 1) ? getPointsNeededForNextLevel($currentLevel - 1) : 0))) * 100) : 100;

// Get recent completions
$stmt = $conn->prepare("
    SELECT dc.title, dc.difficulty, ucc.points_earned, ucc.completed_at, ucc.is_correct
    FROM user_challenge_completions ucc
    JOIN daily_challenges dc ON ucc.challenge_id = dc.id
    WHERE ucc.user_id = ?
    ORDER BY ucc.completed_at DESC
    LIMIT 5");
$stmt->execute([$user['id']]);
$recentCompletions = $stmt->fetchAll(PDO::FETCH_ASSOC);

function calculateLevel($totalPoints) {
    if ($totalPoints < 100) return 1;
    return floor(sqrt($totalPoints / 100)) + 1;
}

function getPointsNeededForNextLevel($currentLevel) {
    $nextLevel = $currentLevel + 1;
    return pow($nextLevel - 1, 2) * 100;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Progress Analytics - CodeQuest</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            /* Enhanced Color Palette with Multiple Gradients */
            --primary: #667eea;
            --primary-dark: #5a67d8;
            --primary-light: #e6f3ff;
            --primary-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            
            --secondary: #f093fb;
            --secondary-dark: #f093fb;
            --secondary-light: #fdf2f8;
            --secondary-gradient: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            
            --accent: #4facfe;
            --accent-dark: #00f2fe;
            --accent-light: #e0f7ff;
            --accent-gradient: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            
            /* New Beautiful Gradients */
            --sunset-gradient: linear-gradient(135deg, #ff9a9e 0%, #fecfef 50%, #fecfef 100%);
            --ocean-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --forest-gradient: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            --fire-gradient: linear-gradient(135deg, #fc466b 0%, #3f5efb 100%);
            --aurora-gradient: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%);
            --cosmic-gradient: linear-gradient(135deg, #d299c2 0%, #fef9d7 100%);
            --royal-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --tropical-gradient: linear-gradient(135deg, #0ba360 0%, #3cba92 100%);
            --lavender-gradient: linear-gradient(135deg, #ffecd2 0%, #fcb69f 100%);
            --midnight-gradient: linear-gradient(135deg, #2c3e50 0%, #3498db 100%);
            --rose-gradient: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            --emerald-gradient: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            --violet-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --amber-gradient: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
            
            --success: #10b981;
            --success-light: #d1fae5;
            --warning: #f59e0b;
            --warning-light: #fef3c7;
            --danger: #ef4444;
            --danger-light: #fee2e2;
            
            --dark: #1f2937;
            --gray-900: #111827;
            --gray-800: #1f2937;
            --gray-700: #374151;
            --gray-600: #4b5563;
            --gray-500: #6b7280;
            --gray-400: #9ca3af;
            --gray-300: #d1d5db;
            --gray-200: #e5e7eb;
            --gray-100: #f3f4f6;
            --gray-50: #f9fafb;
            --white: #ffffff;
            
            /* Enhanced Shadows */
            --shadow-xs: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-sm: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            --shadow-2xl: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            --shadow-colored: 0 25px 50px -12px rgba(102, 126, 234, 0.25);
            
            /* Enhanced Border Radius */
            --radius-sm: 0.375rem;
            --radius-md: 0.5rem;
            --radius-lg: 0.75rem;
            --radius-xl: 1rem;
            --radius-2xl: 1.5rem;
            --radius-3xl: 2rem;
            --radius-full: 9999px;
            
            /* Enhanced Transitions */
            --transition-fast: 150ms ease-in-out;
            --transition-normal: 300ms ease-in-out;
            --transition-slow: 500ms ease-in-out;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            color: var(--gray-800);
            min-height: 100vh;
            font-feature-settings: 'kern' 1, 'liga' 1;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        .progress-container {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }

        /* Enhanced Header */
        .header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            box-shadow: var(--shadow-lg);
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
            border-bottom: 1px solid var(--gray-200);
        }

        .logo {
            display: flex;
            align-items: center;
            text-decoration: none;
            font-weight: 800;
            font-size: 1.5rem;
            background: var(--royal-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            transition: var(--transition-normal);
        }

        .logo:hover {
            transform: translateY(-1px);
        }

        .logo-icon {
            margin-right: 0.75rem;
            font-size: 2rem;
            filter: drop-shadow(0 2px 4px rgba(102, 126, 234, 0.3));
        }

        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: var(--radius-lg);
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition-normal);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
            position: relative;
            overflow: hidden;
        }

        .btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            transition: var(--transition-normal);
        }

        .btn:hover::before {
            left: 100%;
        }

        .btn-primary {
            background: var(--royal-gradient);
            color: var(--white);
            box-shadow: var(--shadow-md);
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-xl);
        }

        /* Main Content */
        .main-content {
            flex: 1;
            padding: 2rem;
            max-width: 1400px;
            margin: 0 auto;
            width: 100%;
        }

        .page-header {
            text-align: center;
            margin-bottom: 3rem;
            position: relative;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: -20px;
            left: 50%;
            transform: translateX(-50%);
            width: 100px;
            height: 4px;
            background: var(--royal-gradient);
            border-radius: var(--radius-full);
        }

        .page-title {
            font-size: 3rem;
            font-weight: 800;
            background: var(--royal-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 1rem;
            text-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }

        .page-subtitle {
            font-size: 1.3rem;
            color: var(--gray-600);
            max-width: 600px;
            margin: 0 auto;
            line-height: 1.6;
        }

        /* Enhanced Level Progress */
        .level-section {
            background: linear-gradient(135deg, var(--white) 0%, var(--gray-50) 100%);
            border-radius: var(--radius-3xl);
            padding: 3rem 2rem;
            box-shadow: var(--shadow-2xl);
            margin-bottom: 3rem;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .level-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: var(--cosmic-gradient);
            opacity: 0.03;
            z-index: 1;
        }

        .level-section > * {
            position: relative;
            z-index: 2;
        }

        .level-info {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 2rem;
            margin-bottom: 2rem;
        }

        .level-badge {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: var(--royal-gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 2.5rem;
            font-weight: 800;
            box-shadow: var(--shadow-2xl);
            position: relative;
        }

        .level-badge::before {
            content: '';
            position: absolute;
            top: -10px;
            left: -10px;
            right: -10px;
            bottom: -10px;
            background: var(--royal-gradient);
            border-radius: 50%;
            opacity: 0.2;
            z-index: -1;
            animation: pulse 2s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); opacity: 0.2; }
            50% { transform: scale(1.1); opacity: 0.1; }
        }

        .level-details h2 {
            font-size: 2.5rem;
            margin-bottom: 0.5rem;
            background: var(--royal-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .level-details p {
            color: var(--gray-600);
            font-size: 1.2rem;
            font-weight: 500;
        }

        .level-progress-bar {
            width: 100%;
            height: 24px;
            background: var(--gray-200);
            border-radius: var(--radius-full);
            overflow: hidden;
            margin-bottom: 1rem;
            box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .level-progress-fill {
            height: 100%;
            background: var(--royal-gradient);
            transition: width 1.5s ease;
            border-radius: var(--radius-full);
            position: relative;
        }

        .level-progress-fill::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
            animation: shimmer 2s ease-in-out infinite;
        }

        @keyframes shimmer {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }

        .level-progress-text {
            color: var(--gray-600);
            font-size: 1rem;
            font-weight: 600;
        }

        /* Enhanced Stats Overview */
        .stats-overview {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .stat-card {
            background: linear-gradient(135deg, var(--white) 0%, var(--gray-50) 100%);
            border-radius: var(--radius-3xl);
            padding: 2.5rem 2rem;
            box-shadow: var(--shadow-lg);
            text-align: center;
            position: relative;
            overflow: hidden;
            transition: var(--transition-normal);
            border: 1px solid var(--gray-200);
        }

        .stat-card:nth-child(1) {
            background: linear-gradient(135deg, var(--white) 0%, #fef3c7 100%);
        }

        .stat-card:nth-child(1) .stat-icon {
            background: var(--amber-gradient);
        }

        .stat-card:nth-child(2) {
            background: linear-gradient(135deg, var(--white) 0%, #dbc3c3ff 100%);
        }

        .stat-card:nth-child(2) .stat-icon {
            background: var(--fire-gradient);
        }

        .stat-card:nth-child(3) {
            background: linear-gradient(135deg, var(--white) 0%, #b1ccd4ff 100%);
        }

        .stat-card:nth-child(3) .stat-icon {
            background: var(--ocean-gradient);
        }

        .stat-card:nth-child(4) {
            background: linear-gradient(135deg, var(--white) 0%, #b8e4cdff 100%);
        }

        .stat-card:nth-child(4) .stat-icon {
            background: var(--emerald-gradient);
        }

        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-colored);
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--royal-gradient);
            border-radius: var(--radius-3xl) var(--radius-3xl) 0 0;
        }

        .stat-icon {
            width: 90px;
            height: 90px;
            margin: 0 auto 1.5rem;
            border-radius: var(--radius-2xl);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 2.2rem;
            box-shadow: var(--shadow-lg);
        }

        .stat-value {
            font-size: 3.5rem;
            font-weight: 800;
            background: var(--royal-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 0.5rem;
        }

        .stat-label {
            color: var(--gray-600);
            font-weight: 600;
            font-size: 1.2rem;
            margin-bottom: 0.5rem;
        }

        .stat-change {
            font-size: 1rem;
            font-weight: 600;
            padding: 0.5rem 1rem;
            border-radius: var(--radius-full);
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }

        .stat-change.positive {
            background: var(--success-light);
            color: var(--success);
        }

        /* Enhanced Charts Section */
        .charts-section {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .chart-card {
            background: linear-gradient(135deg, var(--white) 0%, var(--gray-50) 100%);
            border-radius: var(--radius-3xl);
            padding: 2.5rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            position: relative;
            overflow: hidden;
        }

        .chart-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: var(--aurora-gradient);
            opacity: 0.02;
            z-index: 1;
        }

        .chart-card > * {
            position: relative;
            z-index: 2;
        }

        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }

        .chart-title {
            font-size: 1.75rem;
            font-weight: 700;
            background: var(--royal-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .chart-container {
            height: 350px;
            position: relative;
        }

        /* Enhanced Skills Section */
        .skills-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-bottom: 3rem;
        }

        .skills-card {
            background: linear-gradient(135deg, var(--white) 0%, var(--gray-50) 100%);
            border-radius: var(--radius-3xl);
            padding: 2.5rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            position: relative;
            overflow: hidden;
        }

        .skills-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: var(--lavender-gradient);
            opacity: 0.02;
            z-index: 1;
        }

        .skills-card > * {
            position: relative;
            z-index: 2;
        }

        .skills-title {
            font-size: 1.75rem;
            font-weight: 700;
            background: var(--royal-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .skill-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding: 1.5rem;
            border-radius: var(--radius-xl);
            transition: var(--transition-normal);
            background: rgba(255, 255, 255, 0.5);
            border: 1px solid var(--gray-200);
        }

        .skill-item:hover {
            background: rgba(255, 255, 255, 0.8);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .skill-info {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .skill-icon {
            width: 60px;
            height: 60px;
            border-radius: var(--radius-xl);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            color: var(--white);
            box-shadow: var(--shadow-md);
        }

        .skill-details h4 {
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
            font-size: 1.1rem;
        }

        .skill-details p {
            font-size: 0.95rem;
            color: var(--gray-600);
        }

        .skill-progress {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .progress-bar {
            width: 140px;
            height: 12px;
            background: var(--gray-200);
            border-radius: var(--radius-full);
            overflow: hidden;
            box-shadow: inset 0 1px 2px rgba(0, 0, 0, 0.1);
        }

        .progress-fill {
            height: 100%;
            background: var(--royal-gradient);
            transition: width 0.8s ease;
            border-radius: var(--radius-full);
            position: relative;
        }

        .progress-fill::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
            animation: shimmer 2s ease-in-out infinite;
        }

        .progress-text {
            font-weight: 700;
            background: var(--royal-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            font-size: 1rem;
            min-width: 50px;
        }

        /* Enhanced Achievements */
        .achievements-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1.5rem;
        }

        .achievement-card {
            background: linear-gradient(135deg, var(--white) 0%, var(--gray-50) 100%);
            border-radius: var(--radius-2xl);
            padding: 2rem 1.5rem;
            box-shadow: var(--shadow-lg);
            text-align: center;
            transition: var(--transition-normal);
            border: 2px solid transparent;
            cursor: pointer;
            position: relative;
            overflow: hidden;
        }

        .achievement-card.earned {
            border-color: var(--success);
            background: linear-gradient(135deg, var(--success-light), #bbf7d0);
        }

        .achievement-card.earned::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: var(--emerald-gradient);
            opacity: 0.05;
            z-index: 1;
        }

        .achievement-card.locked {
            opacity: 0.6;
        }

        .achievement-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-xl);
        }

        .achievement-card > * {
            position: relative;
            z-index: 2;
        }

        .achievement-icon {
            width: 70px;
            height: 70px;
            margin: 0 auto 1rem;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            color: var(--white);
            box-shadow: var(--shadow-lg);
        }

        .achievement-icon.earned {
            background: var(--emerald-gradient);
        }

        .achievement-icon.locked {
            background: var(--gray-400);
        }

        .achievement-title {
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
            font-size: 1.1rem;
        }

        .achievement-description {
            font-size: 0.95rem;
            color: var(--gray-600);
            line-height: 1.5;
        }

        /* Loading Animation */
        .loading {
            opacity: 0;
            transform: translateY(20px);
            animation: fadeInUp 0.6s ease forwards;
        }

        @keyframes fadeInUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .charts-section {
                grid-template-columns: 1fr;
            }
            
            .skills-section {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            
            .stats-overview {
                grid-template-columns: 1fr;
            }
            
            .header {
                padding: 1rem;
                flex-direction: column;
                gap: 1rem;
            }
            
            .level-info {
                flex-direction: column;
                gap: 1rem;
            }

            .page-title {
                font-size: 2rem;
            }

            .page-subtitle {
                font-size: 1rem;
            }

            .achievements-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="progress-container">
        <!-- Enhanced Header -->
        <header class="header">
            <a href="dashboard.php" class="logo">
                <span class="logo-icon">🚀</span> CodeQuest
            </a>
            
            <a href="dashboard.php" class="btn btn-primary">
                <i class="fas fa-home"></i> Dashboard
            </a>
        </header>

        <!-- Main Content -->
        <main class="main-content">
            <div class="page-header loading">
                <h1 class="page-title">Progress Analytics</h1>
                <p class="page-subtitle">Track your coding journey and celebrate your achievements with beautiful insights</p>
            </div>

            <!-- Enhanced Level Progress -->
            <section class="level-section loading">
                <div class="level-info">
                    <div class="level-badge">
                        <?php echo $currentLevel; ?>
                    </div>
                    <div class="level-details">
                        <h2>Level <?php echo $currentLevel; ?></h2>
                        <p><?php echo htmlspecialchars($userAnalytics['user_name']); ?></p>
                    </div>
                </div>
                <div class="level-progress-bar">
                    <div class="level-progress-fill" style="width: <?php echo min(100, max(0, $levelProgress)); ?>%;"></div>
                </div>
                <div class="level-progress-text">
                    <?php echo $totalPoints; ?> / <?php echo $pointsForNextLevel; ?> XP
                    <?php if ($pointsNeededForNext > 0): ?>
                        (<?php echo $pointsNeededForNext; ?> needed for next level)
                    <?php endif; ?>
                </div>
            </section>

            <!-- Enhanced Stats Overview -->
            <section class="stats-overview loading">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-star"></i>
                    </div>
                    <div class="stat-value"><?php echo $totalPoints; ?></div>
                    <div class="stat-label">Total XP</div>
                    <div class="stat-change positive">
                        <i class="fas fa-arrow-up"></i> Growing strong!
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-fire"></i>
                    </div>
                    <div class="stat-value"><?php echo $userStats['current_streak'] ?? 0; ?></div>
                    <div class="stat-label">Day Streak</div>
                    <div class="stat-change positive">
                        <i class="fas fa-arrow-up"></i> Keep it up!
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-code"></i>
                    </div>
                    <div class="stat-value"><?php echo $userAnalytics['total_problems']; ?></div>
                    <div class="stat-label">Problems Solved</div>
                    <div class="stat-change positive">
                        <i class="fas fa-arrow-up"></i> Excellent progress!
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-trophy"></i>
                    </div>
                    <div class="stat-value"><?php echo $userAnalytics['achievements_earned']; ?></div>
                    <div class="stat-label">Achievements</div>
                    <div class="stat-change positive">
                        <i class="fas fa-arrow-up"></i> Well earned!
                    </div>
                </div>
            </section>

            <!-- Charts Section -->
            <section class="charts-section loading">
                <div class="chart-card">
                    <div class="chart-header">
                        <h3 class="chart-title">Weekly Progress</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="progressChart"></canvas>
                    </div>
                </div>

                <div class="chart-card">
                    <div class="chart-header">
                        <h3 class="chart-title">Language Activity</h3>
                    </div>
                    <div class="chart-container">
                        <canvas id="languageChart"></canvas>
                    </div>
                </div>
            </section>

            <!-- Skills Section -->
            <section class="skills-section loading">
                <div class="skills-card">
                    <h3 class="skills-title">
                        <i class="fas fa-code"></i> Programming Skills
                    </h3>
                    <?php foreach ($userSkills as $skill): ?>
                    <div class="skill-item">
                        <div class="skill-info">
                            <div class="skill-icon" style="background: <?php echo $skill['color'] ?? 'var(--royal-gradient)'; ?>;">
                                <?php echo $skill['icon'] ?? '💻'; ?>
                            </div>
                            <div class="skill-details">
                                <h4><?php echo htmlspecialchars($skill['name']); ?></h4>
                                <p>Level <?php echo $skill['current_level']; ?> • <?php echo $skill['actual_problems_solved']; ?> problems solved</p>
                            </div>
                        </div>
                        <div class="skill-progress">
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo min(100, $skill['progress_percentage']); ?>%;"></div>
                            </div>
                            <span class="progress-text"><?php echo round($skill['progress_percentage']); ?>%</span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="skills-card">
                    <h3 class="skills-title">
                        <i class="fas fa-medal"></i> Achievements
                    </h3>
                    <div class="achievements-grid">
                        <?php foreach ($achievements as $achievement): ?>
                        <div class="achievement-card <?php echo $achievement['earned'] ? 'earned' : 'locked'; ?>"
                             onclick="showAchievementDetails('<?php echo htmlspecialchars($achievement['name']); ?>', <?php echo $achievement['earned']; ?>)">
                            <div class="achievement-icon <?php echo $achievement['earned'] ? 'earned' : 'locked'; ?>">
                                <i class="fas fa-<?php echo $achievement['earned'] ? ($achievement['icon'] ?? 'trophy') : 'lock'; ?>"></i>
                            </div>
                            <h4 class="achievement-title"><?php echo htmlspecialchars($achievement['name']); ?></h4>
                            <p class="achievement-description"><?php echo htmlspecialchars($achievement['description']); ?></p>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <script>
        // Chart data from PHP
        const weeklyData = <?php echo json_encode($weeklyProgress); ?>;
        const languageData = <?php echo json_encode($languageDistribution); ?>;

        // Initialize charts
        let progressChart, languageChart;

        document.addEventListener('DOMContentLoaded', function() {
            initializeCharts();
            animateProgressBars();
            showNotification('📊 Progress analytics loaded successfully!', 'success');
        });

        function initializeCharts() {
            // Progress Chart
            const progressCtx = document.getElementById('progressChart').getContext('2d');
            
            // Prepare weekly data
            const labels = [];
            const xpData = [];
            const problemsData = [];
            
            // Fill in the last 7 days
            for (let i = 6; i >= 0; i--) {
                const date = new Date();
                date.setDate(date.getDate() - i);
                const dateStr = date.toISOString().split('T')[0];
                
                labels.push(date.toLocaleDateString('en-US', { weekday: 'short' }));
                
                const dayData = weeklyData.find(d => d.date === dateStr);
                xpData.push(dayData ? parseInt(dayData.daily_xp) : 0);
                problemsData.push(dayData ? parseInt(dayData.problems_solved) : 0);
            }

            progressChart = new Chart(progressCtx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'XP Gained',
                        data: xpData,
                        borderColor: '#667eea',
                        backgroundColor: 'rgba(102, 126, 234, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4
                    }, {
                        label: 'Problems Solved',
                        data: problemsData,
                        borderColor: '#11998e',
                        backgroundColor: 'rgba(17, 153, 142, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: {
                                color: '#e2e8f0'
                            }
                        },
                        x: {
                            grid: {
                                color: '#e2e8f0'
                            }
                        }
                    }
                }
            });

            // Language Chart
            const languageCtx = document.getElementById('languageChart').getContext('2d');
            
            const languageLabels = languageData.map(lang => lang.name);
            const languageValues = languageData.map(lang => parseInt(lang.activity_count));
            const languageColors = ['#3776ab', '#f7df1e', '#ed8b00', '#00599c', '#777bb4', '#a8b9cc'];

            languageChart = new Chart(languageCtx, {
                type: 'doughnut',
                data: {
                    labels: languageLabels,
                    datasets: [{
                        data: languageValues,
                        backgroundColor: languageColors.slice(0, languageLabels.length),
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                        }
                    }
                }
            });
        }

        function animateProgressBars() {
            const progressBars = document.querySelectorAll('.progress-fill');
            progressBars.forEach((bar, index) => {
                setTimeout(() => {
                    const width = bar.style.width;
                    bar.style.width = '0%';
                    setTimeout(() => {
                        bar.style.width = width;
                    }, 100);
                }, index * 200);
            });

            // Animate level progress bar
            const levelBar = document.querySelector('.level-progress-fill');
            if (levelBar) {
                const width = levelBar.style.width;
                levelBar.style.width = '0%';
                setTimeout(() => {
                    levelBar.style.width = width;
                }, 500);
            }
        }

        function showAchievementDetails(name, earned) {
            if (earned) {
                showNotification(`🏆 Achievement: ${name} - Well done!`, 'success');
            } else {
                showNotification(`🔒 Achievement: ${name} - Keep working towards this goal!`, 'info');
            }
        }

        // Notification system
        function showNotification(message, type = 'info', duration = 3000) {
            const notification = document.createElement('div');
            notification.className = `notification ${type}`;
            
            let bgColor, icon;
            switch(type) {
                case 'success':
                    bgColor = 'var(--success)';
                    icon = 'fas fa-check-circle';
                    break;
                case 'warning':
                    bgColor = 'var(--warning)';
                    icon = 'fas fa-exclamation-triangle';
                    break;
                case 'error':
                    bgColor = 'var(--danger)';
                    icon = 'fas fa-times-circle';
                    break;
                default:
                    bgColor = 'var(--primary)';
                    icon = 'fas fa-info-circle';
            }
            
            notification.innerHTML = `
                <i class="${icon}" style="margin-right: 0.5rem;"></i>
                ${message}
            `;
            
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                padding: 1rem 1.5rem;
                background: ${bgColor};
                color: white;
                border-radius: var(--radius-lg);
                box-shadow: var(--shadow-xl);
                z-index: 1000;
                animation: slideInRight 0.3s ease;
                display: flex;
                align-items: center;
                font-weight: 600;
                max-width: 400px;
            `;
            
            document.body.appendChild(notification);
            
            setTimeout(() => {
                notification.style.animation = 'slideOutRight 0.3s ease';
                setTimeout(() => {
                    if (notification.parentNode) {
                        notification.parentNode.removeChild(notification);
                    }
                }, 300);
            }, duration);
        }

        // Add notification animations
        const style = document.createElement('style');
        style.textContent = `
            @keyframes slideInRight {
                from { transform: translateX(100%); opacity: 0; }
                to { transform: translateX(0); opacity: 1; }
            }
            @keyframes slideOutRight {
                from { transform: translateX(0); opacity: 1; }
                to { transform: translateX(100%); opacity: 0; }
            }
        `;
        document.head.appendChild(style);

        // Add loading animations
        document.querySelectorAll('.loading').forEach((element, index) => {
            element.style.animationDelay = `${index * 0.1}s`;
        });
    </script>
</body>
</html>