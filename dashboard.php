<?php
session_start();
require_once 'config.php';


// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Get user information
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ? AND is_active = 1");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Initialize user statistics if not exists
$stmt = $conn->prepare("INSERT IGNORE INTO user_statistics (user_id) VALUES (?)");
$stmt->execute([$user['id']]);

// Get user statistics
$stmt = $conn->prepare("SELECT * FROM user_statistics WHERE user_id = ?");
$stmt->execute([$user['id']]);
$userStats = $stmt->fetch(PDO::FETCH_ASSOC);

// Get programming languages
$stmt = $conn->prepare("SELECT * FROM languages WHERE is_active = 1 ORDER BY name");
$stmt->execute();
$languages = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $conn->prepare("
    SELECT 
        COALESCE(COUNT(*), 0) as total_completed,
        COALESCE(SUM(points_earned), 0) as total_points,
        COALESCE(COUNT(CASE WHEN is_correct = 1 THEN 1 END), 0) as correct_answers,
        MAX(completed_at) as last_completed
    FROM user_challenge_completions 
    WHERE user_id = ?
");
$stmt->execute([$user['id']]);
$challengeStats = $stmt->fetch(PDO::FETCH_ASSOC);

// Get user level info
$totalPoints = $challengeStats['total_points'] ?? 0;

// Get user progress by language
$stmt = $conn->prepare("
    SELECT l.*, 
           COALESCE(up.problems_solved, 0) as problems_solved,
           COALESCE(up.total_submissions, 0) as total_submissions,
           COALESCE(up.successful_submissions, 0) as successful_submissions
    FROM languages l
    LEFT JOIN user_progress up ON l.id = up.language_id AND up.user_id = ?
    WHERE l.is_active = 1
    ORDER BY l.name
");
$stmt->execute([$user['id']]);
$userLanguages = $stmt->fetchAll();

// Get recent activities
$stmt = $conn->prepare("
    SELECT activity_description as action, 
           points_earned as points,
           CASE 
               WHEN created_at >= NOW() - INTERVAL 1 HOUR THEN CONCAT(TIMESTAMPDIFF(MINUTE, created_at, NOW()), ' minutes ago')
               WHEN created_at >= NOW() - INTERVAL 1 DAY THEN CONCAT(TIMESTAMPDIFF(HOUR, created_at, NOW()), ' hours ago')
               ELSE CONCAT(TIMESTAMPDIFF(DAY, created_at, NOW()), ' days ago')
           END as time
    FROM user_activities 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT 5
");
$stmt->execute([$user['id']]);
$recentActivities = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get user achievements
$stmt = $conn->prepare("
    SELECT a.*, 
           CASE WHEN ua.id IS NOT NULL THEN 1 ELSE 0 END as earned
    FROM achievements a
    LEFT JOIN user_achievements ua ON a.id = ua.achievement_id AND ua.user_id = ?
    WHERE a.is_active = 1
    ORDER BY earned DESC, a.points_required ASC
    LIMIT 6
");
$stmt->execute([$user['id']]);
$achievements = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get today's challenges
$stmt = $conn->prepare("
    SELECT dc.*, 
           CASE WHEN ucc.id IS NOT NULL THEN 1 ELSE 0 END as completed
    FROM daily_challenges dc
    LEFT JOIN user_challenge_completions ucc ON dc.id = ucc.challenge_id AND ucc.user_id = ?
    WHERE dc.challenge_date = CURDATE() AND dc.is_active = 1
    ORDER BY dc.difficulty, dc.points
");
$stmt->execute([$user['id']]);
$dailyChallenges = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get available quizzes count
$stmt = $conn->prepare("SELECT COUNT(*) as quiz_count FROM quizzes WHERE is_active = 1");
$stmt->execute();
$quizCount = $stmt->fetch(PDO::FETCH_ASSOC)['quiz_count'];

// Get available problems count
$stmt = $conn->prepare("SELECT COUNT(*) as problem_count FROM coding_problems WHERE is_active = 1");
$stmt->execute();
$problemCount = $stmt->fetch(PDO::FETCH_ASSOC)['problem_count'];

// Calculate total stats
$stmt = $conn->prepare("SELECT COUNT(*) AS total_success_count FROM code_submissions;");
$stmt->execute();
$totalSubmissions = $stmt->fetch(PDO::FETCH_ASSOC)['total_success_count'];
$stmt = $conn->prepare("SELECT COUNT(*) AS success_count FROM code_submissions WHERE status = 'success';");
$stmt->execute();
$subCount = $stmt->fetch(PDO::FETCH_ASSOC)['success_count'];
$successRate = $totalSubmissions > 0 ? round(($subCount / $totalSubmissions) * 100) : 0;

// Set default values
$user['xp_points'] = $userStats['total_points_earned'] ?? 0;
$user['level'] = $user['level'] ?? 1;
$user['streak_days'] = $userStats['current_streak'] ?? 0;

// Update last activity
$stmt = $conn->prepare("UPDATE user_statistics SET last_activity_date = CURDATE() WHERE user_id = ?");
$stmt->execute([$user['id']]);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - CodeQuest</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
            --cosmic-gradient: linear-gradient(135deg, #d299c2 0%, rgba(178, 152, 180, 1) 100%);
            --royal-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            --tropical-gradient: linear-gradient(135deg, #0ba360 0%, #3cba92 100%);
            --lavender-gradient: linear-gradient(135deg, #ffecd2 0%, #fcb69f 100%);
            --midnight-gradient: linear-gradient(135deg, #2c3e50 0%, #3498db 100%);
            --rose-gradient: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            --emerald-gradient: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            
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
            line-height: 1.6;
            color: var(--gray-800);
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            font-feature-settings: 'kern' 1, 'liga' 1;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }
        
        .dashboard-container {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        
        /* Enhanced Header styles */
        .header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            box-shadow: var(--shadow-sm);
            position: fixed;
            width: 100%;
            top: 0;
            z-index: 100;
            border-bottom: 1px solid var(--gray-200);
            height: 80px;
        }
        
        .header-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem 2rem;
            height: 100%;
            max-width: 1400px;
            margin: 0 auto;
        }
        
        .logo {
            display: flex;
            align-items: center;
            font-weight: 800;
            font-size: 1.5rem;
            background: var(--royal-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            text-decoration: none;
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
        
        .user-menu {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.5rem 1rem;
            background: var(--gray-50);
            border-radius: var(--radius-lg);
            transition: var(--transition-normal);
            cursor: pointer;
        }
        
        .user-info:hover {
            background: var(--primary-light);
            transform: translateY(-1px);
        }
        
        .user-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: var(--royal-gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-weight: 700;
            font-size: 1.2rem;
            box-shadow: var(--shadow-md);
        }
        
        .user-details h4 {
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--gray-800);
        }
        
        .user-details p {
            font-size: 0.8rem;
            color: var(--gray-500);
        }
        
        .logout-btn {
            padding: 0.75rem 1.25rem;
            background: var(--fire-gradient);
            color: var(--white);
            border: none;
            border-radius: var(--radius-lg);
            cursor: pointer;
            font-weight: 600;
            transition: var(--transition-normal);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .logout-btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }
        
        /* Main Content */
        .main-content {
            flex: 1;
            padding: 2rem;
            max-width: 1400px;
            margin: 0 auto;
            width: 100%;
            margin-top: 80px;
        }
        
        /* Enhanced Welcome Section */
        .welcome-section {
            background: var(--cosmic-gradient);
            padding: 4rem 2rem;
            border-radius: var(--radius-3xl);
            margin-bottom: 2rem;
            text-align: center;
            position: relative;
            overflow: hidden;
            box-shadow: var(--shadow-2xl);
        }
        
        .welcome-section::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 100%;
            height: 100%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: float 8s ease-in-out infinite;
        }
        
        @keyframes float {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-30px) rotate(180deg); }
        }
        
        .welcome-content {
            position: relative;
            z-index: 2;
        }
        
        .welcome-title {
            font-size: 2.75rem;
            font-weight: 800;
            margin-bottom: 1rem;
            color: var(--white);
            text-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        
        .welcome-subtitle {
            font-size: 1.25rem;
            color: rgba(255, 255, 255, 0.9);
            margin-bottom: 2rem;
            max-width: 600px;
            margin-left: auto;
            margin-right: auto;
            line-height: 1.6;
        }
        
        .quick-actions {
            display: flex;
            gap: 1rem;
            justify-content: center;
            flex-wrap: wrap;
        }
        
        .quick-action-btn {
            padding: 1rem 2rem;
            background: rgba(255, 255, 255, 0.15);
            color: var(--white);
            border: 2px solid rgba(255, 255, 255, 0.3);
            border-radius: var(--radius-xl);
            text-decoration: none;
            font-weight: 600;
            transition: var(--transition-normal);
            backdrop-filter: blur(10px);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 1rem;
        }
        
        .quick-action-btn:hover {
            background: rgba(255, 255, 255, 0.25);
            border-color: rgba(255, 255, 255, 0.5);
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
        }
        
        /* Enhanced Stats Section with Different Gradients */
        .stats-section {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: linear-gradient(135deg, var(--white) 0%, var(--gray-50) 100%);
            border-radius: var(--radius-3xl);
            padding: 2rem 1.5rem;
            box-shadow: var(--shadow-lg);
            text-align: center;
            transition: var(--transition-normal);
            border: 1px solid var(--gray-200);
            position: relative;
            overflow: hidden;
        }
        
        .stat-card:nth-child(1) .stat-icon {
            background: var(--sunset-gradient);
        }
        
        .stat-card:nth-child(2) .stat-icon {
            background: var(--ocean-gradient);
        }
        
        .stat-card:nth-child(3) .stat-icon {
            background: var(--fire-gradient);
        }
        
        .stat-card:nth-child(4) .stat-icon {
            background: var(--forest-gradient);
        }
        
        .stat-card:nth-child(5) .stat-icon {
            background: var(--royal-gradient);
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: var(--primary-gradient);
            opacity: 0;
            transition: var(--transition-normal);
            z-index: 1;
        }
        
        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-colored);
        }
        
        .stat-card:hover::before {
            opacity: 0.02;
        }
        
        .stat-card > * {
            position: relative;
            z-index: 2;
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            margin: 0 auto 1rem;
            border-radius: var(--radius-xl);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 1.5rem;
            box-shadow: var(--shadow-md);
        }
        
        .stat-number {
            font-size: 2.5rem;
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
            font-size: 1rem;
        }
        
        .stat-description {
            color: var(--gray-500);
            font-size: 0.85rem;
            margin-top: 0.5rem;
        }
        
        /* Enhanced Features Grid with Different Gradients */
        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 2rem;
            margin-bottom: 2rem;
        }
        
        .feature-card {
            background: linear-gradient(135deg, var(--white) 0%, var(--gray-50) 100%);
            border-radius: var(--radius-3xl);
            padding: 2.5rem;
            box-shadow: var(--shadow-lg);
            transition: var(--transition-normal);
            border: 1px solid var(--gray-200);
            position: relative;
            overflow: hidden;
            height: 100%;
            display: flex;
            flex-direction: column;
        }
        
        .feature-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: var(--primary-gradient);
            opacity: 0;
            transition: var(--transition-normal);
            z-index: 1;
        }
        
        .feature-card:hover::before {
            opacity: 0.02;
        }
        
        .feature-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-colored);
        }
        
        .feature-card > * {
            position: relative;
            z-index: 2;
        }
        
        .feature-icon {
            width: 80px;
            height: 80px;
            border-radius: var(--radius-2xl);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            margin-bottom: 1.5rem;
            color: var(--white);
            box-shadow: var(--shadow-lg);
        }
        
        .feature-icon.code {
            background: var(--royal-gradient);
        }
        
        .feature-icon.quiz {
            background: var(--rose-gradient);
        }
        
        .feature-icon.progress {
            background: var(--emerald-gradient);
        }
        
        .feature-icon.challenge {
            background: var(--fire-gradient);
        }
        
        .feature-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1rem;
            background: var(--royal-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .feature-description {
            color: var(--gray-600);
            margin-bottom: 1.5rem;
            line-height: 1.7;
            font-size: 1rem;
            flex-grow: 1;
        }
        
        .feature-benefits {
            list-style: none;
            margin-bottom: 2rem;
        }
        
        .feature-benefits li {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 0.75rem;
            color: var(--gray-600);
            font-size: 0.9rem;
        }
        
        .feature-benefits li::before {
            content: '✓';
            color: var(--success);
            font-weight: bold;
            font-size: 1rem;
        }
        
        .feature-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            padding: 1rem 2rem;
            background: var(--royal-gradient);
            color: var(--white);
            text-decoration: none;
            border-radius: var(--radius-xl);
            font-weight: 600;
            transition: var(--transition-normal);
            font-size: 1rem;
            margin-top: auto;
        }
        
        .feature-btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }
        
        /* Dashboard Grid */
        .dashboard-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }
        
        /* Recent Activity */
        .activity-section {
            background: linear-gradient(135deg, var(--white) 0%, var(--gray-50) 100%);
            border-radius: var(--radius-3xl);
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            position: relative;
            overflow: hidden;
        }
        
        .activity-section::before {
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
        
        .activity-section > * {
            position: relative;
            z-index: 2;
        }
        
        .activity-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            border-radius: var(--radius-lg);
            transition: var(--transition-normal);
            margin-bottom: 0.5rem;
        }
        
        .activity-item:hover {
            background: rgba(102, 126, 234, 0.05);
        }
        
        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: var(--radius-lg);
            background: var(--sunset-gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 1rem;
        }
        
        .activity-content {
            flex: 1;
        }
        
        .activity-action {
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
        }
        
        .activity-time {
            font-size: 0.85rem;
            color: var(--gray-500);
        }
        
        .activity-points {
            background: var(--success-light);
            color: var(--success);
            padding: 0.25rem 0.75rem;
            border-radius: var(--radius-md);
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        /* Achievements */
        .achievements-section {
            background: linear-gradient(135deg, var(--white) 0%, var(--gray-50) 100%);
            border-radius: var(--radius-3xl);
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            position: relative;
            overflow: hidden;
        }
        
        .achievements-section::before {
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
        
        .achievements-section > * {
            position: relative;
            z-index: 2;
        }
        
        .achievement-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem;
            border-radius: var(--radius-lg);
            margin-bottom: 1rem;
            transition: var(--transition-normal);
        }
        
        .achievement-item.earned {
            background: linear-gradient(135deg, var(--success-light), #bbf7d0);
            border: 1px solid var(--success);
        }
        
        .achievement-item.locked {
            background: var(--gray-50);
            opacity: 0.6;
        }
        
        .achievement-badge {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: var(--white);
        }
        
        .achievement-badge.earned {
            background: var(--emerald-gradient);
        }
        
        .achievement-badge.locked {
            background: var(--gray-400);
        }
        
        .achievement-content h4 {
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
        }
        
        .achievement-content p {
            font-size: 0.85rem;
            color: var(--gray-600);
        }
        
        /* Daily Challenges */
        .challenges-section {
            background: linear-gradient(135deg, var(--white) 0%, var(--gray-50) 100%);
            border-radius: var(--radius-3xl);
            padding: 2rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid var(--gray-200);
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
        }
        
        .challenges-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: var(--tropical-gradient);
            opacity: 0.02;
            z-index: 1;
        }
        
        .challenges-section > * {
            position: relative;
            z-index: 2;
        }
        
        .challenge-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1.5rem;
            border: 2px solid var(--gray-200);
            border-radius: var(--radius-xl);
            margin-bottom: 1rem;
            transition: var(--transition-normal);
        }
        
        .challenge-item:hover {
            border-color: var(--primary);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }
        
        .challenge-item.completed {
            background: var(--success-light);
            border-color: var(--success);
        }
        
        .challenge-content {
            flex: 1;
        }
        
        .challenge-title {
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
        }
        
        .challenge-meta {
            display: flex;
            gap: 1rem;
            align-items: center;
        }
        
        .difficulty-badge {
            padding: 0.25rem 0.75rem;
            border-radius: var(--radius-md);
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .difficulty-badge.easy {
            background: var(--success-light);
            color: var(--success);
        }
        
        .difficulty-badge.medium {
            background: var(--warning-light);
            color: var(--warning);
        }
        
        .difficulty-badge.hard {
            background: var(--danger-light);
            color: var(--danger);
        }
        
        .challenge-points {
            background: var(--primary-light);
            color: var(--primary);
            padding: 0.5rem 1rem;
            border-radius: var(--radius-lg);
            font-weight: 600;
        }
        
        /* BEAUTIFUL ENHANCED LANGUAGES SECTION */
        .languages-section {
            background: linear-gradient(135deg, var(--white) 0%, var(--gray-50) 100%);
            border-radius: var(--radius-3xl);
            padding: 3rem;
            box-shadow: var(--shadow-2xl);
            margin-bottom: 2rem;
            border: 1px solid var(--gray-200);
            position: relative;
            overflow: hidden;
        }
        
        .languages-section::before {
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
        
        .languages-section > * {
            position: relative;
            z-index: 2;
        }
        
        .section-title {
            font-size: 2rem;
            font-weight: 800;
            color: var(--gray-800);
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            background: var(--royal-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            text-align: center;
            justify-content: center;
        }
        
        .section-subtitle {
            color: var(--gray-600);
            margin-bottom: 3rem;
            font-size: 1.2rem;
            text-align: center;
            max-width: 600px;
            margin-left: auto;
            margin-right: auto;
            margin-bottom: 3rem;
        }
        
        .languages-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 2rem;
        }
        
        /* STUNNING LANGUAGE CARDS */
        .language-card {
            padding: 2.5rem 2rem;
            border: 2px solid transparent;
            border-radius: var(--radius-3xl);
            text-align: center;
            transition: var(--transition-normal);
            cursor: pointer;
            background: linear-gradient(135deg, var(--white) 0%, var(--gray-50) 100%);
            position: relative;
            overflow: hidden;
            box-shadow: var(--shadow-lg);
            transform-style: preserve-3d;
        }
        
        /* Different gradient backgrounds for each language */
        .language-card:nth-child(1) {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .language-card:nth-child(2) {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            color: white;
        }
        
        .language-card:nth-child(3) {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
        }
        
        .language-card:nth-child(4) {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
            color: white;
        }
        
        .language-card:nth-child(5) {
            background: linear-gradient(135deg, #fc466b 0%, #3f5efb 100%);
            color: white;
        }
        
        .language-card:nth-child(6) {
            background: linear-gradient(135deg, #a8edea 0%, #fed6e3 100%);
            color: var(--gray-800);
        }
        
        .language-card:nth-child(7) {
            background: linear-gradient(135deg, #d299c2 0%, #fef9d7 100%);
            color: var(--gray-800);
        }
        
        .language-card:nth-child(8) {
            background: linear-gradient(135deg, #0ba360 0%, #3cba92 100%);
            color: white;
        }
        
        .language-card:nth-child(9) {
            background: linear-gradient(135deg, #ffecd2 0%, #fcb69f 100%);
            color: var(--gray-800);
        }
        
        .language-card:nth-child(10) {
            background: linear-gradient(135deg, #2c3e50 0%, #3498db 100%);
            color: white;
        }
        
        /* Animated background overlay */
        .language-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(45deg, transparent 30%, rgba(255,255,255,0.1) 50%, transparent 70%);
            transform: translateX(-100%);
            transition: var(--transition-slow);
            z-index: 1;
        }
        
        .language-card:hover::before {
            transform: translateX(100%);
        }
        
        /* Floating particles effect */
        .language-card::after {
            content: '';
            position: absolute;
            top: 20%;
            right: 20%;
            width: 6px;
            height: 6px;
            background: rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            animation: float-particle 3s ease-in-out infinite;
            z-index: 1;
        }
        
        @keyframes float-particle {
            0%, 100% { 
                transform: translateY(0px) scale(1);
                opacity: 0.3;
            }
            50% { 
                transform: translateY(-20px) scale(1.2);
                opacity: 0.8;
            }
        }
        
        .language-card:hover {
            transform: translateY(-12px) rotateX(5deg);
            box-shadow: var(--shadow-2xl);
            border-color: rgba(255, 255, 255, 0.2);
        }
        
        .language-card > * {
            position: relative;
            z-index: 2;
        }
        
        .language-icon {
            font-size: 4rem;
            margin-bottom: 1.5rem;
            display: block;
            filter: drop-shadow(0 4px 8px rgba(0, 0, 0, 0.1));
            transition: var(--transition-normal);
        }
        
        .language-card:hover .language-icon {
            transform: scale(1.1) rotateY(10deg);
        }
        
        .language-name {
            font-weight: 800;
            margin-bottom: 0.75rem;
            font-size: 1.4rem;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        
        .language-version {
            font-size: 1rem;
            margin-bottom: 1.5rem;
            opacity: 0.9;
            font-weight: 500;
        }
        
        .language-stats {
            display: flex;
            justify-content: space-between;
            font-size: 0.9rem;
            font-weight: 600;
            opacity: 0.9;
        }
        
        .language-stats span {
            padding: 0.5rem 1rem;
            background: rgba(255, 255, 255, 0.15);
            border-radius: var(--radius-full);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        /* Special hover effects for language cards */
        .language-card:hover .language-stats span {
            background: rgba(255, 255, 255, 0.25);
            transform: translateY(-2px);
        }
        
        /* Enhanced No Results */
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--gray-500);
            background: linear-gradient(135deg, var(--white) 0%, var(--gray-50) 100%);
            border-radius: var(--radius-3xl);
            border: 1px solid var(--gray-200);
            position: relative;
            overflow: hidden;
        }
        
        .empty-state::before {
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
        
        .empty-state > * {
            position: relative;
            z-index: 2;
        }
        
        .empty-state i {
            font-size: 4rem;
            margin-bottom: 1.5rem;
            opacity: 0.5;
            background: var(--royal-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        /* Responsive Design */
        @media (max-width: 1024px) {
            .dashboard-grid {
                grid-template-columns: 1fr;
            }
            
            .languages-grid {
                grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            }
        }
        
        @media (max-width: 768px) {
            .header-container {
                padding: 1rem;
                flex-direction: column;
                gap: 1rem;
            }
            
            .main-content {
                padding: 1rem;
            }
            
            .welcome-title {
                font-size: 2rem;
            }
            
            .welcome-subtitle {
                font-size: 1rem;
            }
            
            .quick-actions {
                flex-direction: column;
                align-items: center;
            }
            
            .features-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-section {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .languages-grid {
                grid-template-columns: 1fr;
            }
            
            .language-card {
                padding: 2rem 1.5rem;
            }
        }
        
        @media (max-width: 480px) {
            .stats-section {
                grid-template-columns: 1fr;
            }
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
        
        /* Additional beautiful animations */
        @keyframes shimmer {
            0% { background-position: -200% 0; }
            100% { background-position: 200% 0; }
        }
        
        .language-card:hover {
            animation: shimmer 2s ease-in-out infinite;
            background-size: 200% 100%;
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Enhanced Header -->
        <header class="header">
            <div class="header-container">
                <a href="dashboard.php" class="logo">
                    <span class="logo-icon">🚀</span> CodeQuest
                </a>
                
                <div class="user-menu">
                    <div class="user-info">
                        <div class="user-avatar">
                            <?php echo strtoupper(substr($user['name'], 0, 1)); ?>
                        </div>
                        <div class="user-details">
                            <h4><?php echo htmlspecialchars($user['name']); ?></h4>
                            <p><?php echo htmlspecialchars($user['email']); ?></p>
                        </div>
                    </div>
                    
                    <button class="logout-btn" onclick="logout()">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </button>
                </div>
            </div>
        </header>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Enhanced Welcome Section -->
            <section class="welcome-section loading">
                <div class="welcome-content">
                    <h1 class="welcome-title">Welcome back, <?php echo htmlspecialchars(explode(' ', $user['name'])[0]); ?>! 👋</h1>
                    <p class="welcome-subtitle">Ready to continue your coding journey? Let's build something amazing today and advance your programming skills!</p>
                    
                    <div class="quick-actions">
                        <a href="compiler.php" class="quick-action-btn">
                            <i class="fas fa-code"></i> Start Coding
                        </a>
                        <a href="quiz.php" class="quick-action-btn">
                            <i class="fas fa-brain"></i> Take Quiz
                        </a>
                        <a href="progress.php" class="quick-action-btn">
                            <i class="fas fa-chart-line"></i> View Progress
                        </a>
                        <a href="challenges.php" class="quick-action-btn">
                            <i class="fas fa-trophy"></i> Daily Challenge
                        </a>
                    </div>
                </div>
            </section>
            
            <!-- Enhanced Stats Section -->
            <section class="stats-section loading">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-star"></i>
                    </div>
                    <div class="stat-number"><?php echo $totalPoints; ?></div>
                    <div class="stat-label">XP Points</div>
                    <div class="stat-description">Experience points earned from completing challenges</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-level-up-alt"></i>
                    </div>
                    <div class="stat-number"><?php echo $user['level']; ?></div>
                    <div class="stat-label">Current Level</div>
                    <div class="stat-description">Your programming skill level</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-fire"></i>
                    </div>
                    <div class="stat-number"><?php echo $user['streak_days']; ?></div>
                    <div class="stat-label">Day Streak</div>
                    <div class="stat-description">Consecutive days of coding activity</div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-code"></i>
                    </div>
                    <div class="stat-number"><?php echo count($languages); ?></div>
                    <div class="stat-label">Languages</div>
                    <div class="stat-description">Programming languages available to learn</div>
                </div>
                  
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-percentage"></i>
                    </div>
                    <div class="stat-number"><?php echo $successRate; ?>%</div>
                    <div class="stat-label">Success Rate</div>
                    <div class="stat-description">Percentage of successful submissions</div>
                </div>
            </section>
            
            <!-- Dashboard Grid -->
            <div class="dashboard-grid loading">
                <!-- Enhanced Features Grid -->
                <section class="features-grid">
                    <div class="feature-card">
                        <div class="feature-icon code">
                            <i class="fas fa-code"></i>
                        </div>
                        <h3 class="feature-title">Advanced Code Compiler</h3>
                        <p class="feature-description">Write, compile, and run code in multiple programming languages with our powerful online compiler. Get instant feedback and debug your code in real-time.</p>
                        <ul class="feature-benefits">
                            <li>Support for <?php echo count($languages); ?>+ programming languages</li>
                            <li>Real-time syntax highlighting and error detection</li>
                            <li>Instant compilation and execution</li>
                            <li>Code sharing and collaboration features</li>
                        </ul>
                        <a href="compiler.php" class="feature-btn">
                            <i class="fas fa-play"></i> Start Coding Now
                        </a>
                    </div>
                    
                    <div class="feature-card">
                        <div class="feature-icon quiz">
                            <i class="fas fa-brain"></i>
                        </div>
                        <h3 class="feature-title">AI-Powered Smart Quizzes</h3>
                        <p class="feature-description">Test your knowledge with AI-generated quizzes tailored to your skill level. Learn from detailed explanations and track your progress over time.</p>
                        <ul class="feature-benefits">
                            <li><?php echo $quizCount; ?> quizzes available</li>
                            <li>Detailed explanations for each answer</li>
                            <li>Progress tracking and analytics</li>
                            <li>Multiple question types and formats</li>
                        </ul>
                        <a href="quiz.php" class="feature-btn">
                            <i class="fas fa-brain"></i> Take Quiz Now
                        </a>
                    </div>
                    
                    <div class="feature-card">
                        <div class="feature-icon progress">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <h3 class="feature-title">Comprehensive Progress Tracking</h3>
                        <p class="feature-description">Monitor your learning journey with detailed analytics, achievements, and personalized recommendations to improve your programming skills.</p>
                        <ul class="feature-benefits">
                            <li>Visual progress charts and graphs</li>
                            <li>Skill-based achievement system</li>
                            <li>Personalized learning recommendations</li>
                            <li>Performance comparison with peers</li>
                        </ul>
                        <a href="progress.php" class="feature-btn">
                            <i class="fas fa-chart-line"></i> View Progress
                        </a>
                    </div>
                    
                    <div class="feature-card">
                        <div class="feature-icon challenge">
                            <i class="fas fa-trophy"></i>
                        </div>
                        <h3 class="feature-title">Daily Coding Challenges</h3>
                        <p class="feature-description">Challenge yourself with daily coding problems designed to improve your problem-solving skills and keep you engaged in continuous learning.</p>
                        <ul class="feature-benefits">
                            <li><?php echo count($dailyChallenges); ?> challenges today</li>
                            <li>Multiple difficulty levels</li>
                            <li>Leaderboard and rankings</li>
                            <li>Streak rewards and bonuses</li>
                        </ul>
                        <a href="challenges.php" class="feature-btn">
                            <i class="fas fa-trophy"></i> Take Challenge
                        </a>
                    </div>
                </section>
                
                <!-- Sidebar Content -->
                <aside>
                    <!-- Recent Activity -->
                    <section class="activity-section">
                        <h3 class="section-title">
                            <i class="fas fa-clock"></i>
                            Recent Activity
                        </h3>
                        
                        <?php if (empty($recentActivities)): ?>
                            <div class="empty-state">
                                <i class="fas fa-history"></i>
                                <p>No recent activity yet. Start coding to see your progress here!</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($recentActivities as $activity): ?>
                            <div class="activity-item">
                                <div class="activity-icon">
                                    <i class="fas fa-trophy"></i>
                                </div>
                                <div class="activity-content">
                                    <div class="activity-action"><?php echo htmlspecialchars($activity['action']); ?></div>
                                    <div class="activity-time"><?php echo htmlspecialchars($activity['time']); ?></div>
                                </div>
                                <div class="activity-points">+<?php echo $activity['points']; ?> XP</div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </section>
                    
                    <!-- Achievements -->
                    <section class="achievements-section">
                        <h3 class="section-title">
                            <i class="fas fa-medal"></i>
                            Achievements
                        </h3>
                        
                        <?php foreach ($achievements as $achievement): ?>
                        <div class="achievement-item <?php echo $achievement['earned'] ? 'earned' : 'locked'; ?>">
                            <div class="achievement-badge <?php echo $achievement['earned'] ? 'earned' : 'locked'; ?>">
                                <i class="fas fa-<?php echo $achievement['earned'] ? $achievement['icon'] : 'lock'; ?>"></i>
                            </div>
                            <div class="achievement-content">
                                <h4><?php echo htmlspecialchars($achievement['name']); ?></h4>
                                <p><?php echo htmlspecialchars($achievement['description']); ?></p>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </section>
                </aside>
            </div>
            
            <!-- Daily Challenges -->
            <section class="challenges-section loading">
                <h2 class="section-title">
                    <i class="fas fa-calendar-day"></i>
                    Today's Challenges
                </h2>
                <p class="section-subtitle">Complete daily challenges to earn extra XP and maintain your coding streak!</p>
                
                <?php if (empty($dailyChallenges)): ?>
                    <div class="empty-state">
                        <i class="fas fa-trophy"></i>
                        <p>No challenges available today. Check back tomorrow for new challenges!</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($dailyChallenges as $challenge): ?>
                    <div class="challenge-item <?php echo $challenge['completed'] ? 'completed' : ''; ?>">
                        <div class="challenge-content">
                            <div class="challenge-title"><?php echo htmlspecialchars($challenge['title']); ?></div>
                            <div class="challenge-meta">
                                <span class="difficulty-badge <?php echo strtolower($challenge['difficulty']); ?>">
                                    <?php echo $challenge['difficulty']; ?>
                                </span>
                                <span class="challenge-points">
                                    <?php echo $challenge['points']; ?> XP
                                </span>
                            </div>
                        </div>
                        <div>
                            <?php if ($challenge['completed']): ?>
                                <i class="fas fa-check-circle" style="color: var(--success); font-size: 1.5rem;"></i>
                            <?php else: ?>
                                <a href="challenge.php?id=<?php echo $challenge['id']; ?>" class="feature-btn">
                                    Start
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
            
            <!-- STUNNING ENHANCED PROGRAMMING LANGUAGES SECTION -->
            <section class="languages-section loading">
                <h2 class="section-title">
                    <i class="fas fa-code"></i>
                    Available Programming Languages
                </h2>
                <p class="section-subtitle">Choose from our comprehensive collection of programming languages to start your coding journey. Each language card features beautiful gradients and interactive animations!</p>
                
                <div class="languages-grid">
                    <?php foreach ($languages as $language): ?>
                    <div class="language-card" onclick="selectLanguage('<?php echo $language['code']; ?>')">
                        <div class="language-icon">
                            <?php
                            $icons = [
                                'python3' => '🐍',
                                'java' => '☕',
                                'cpp17' => '⚡',
                                'c' => '🔧',
                                'javascript' => '🟨',
                                'php' => '🐘',
                                'ruby' => '💎',
                                'go' => '🐹',
                                'rust' => '🦀',
                                'swift' => '🍎'
                            ];
                            echo $icons[$language['code']] ?? '💻';
                            ?>
                        </div>
                        <div class="language-name"><?php echo htmlspecialchars($language['name']); ?></div>
                        <div class="language-version">Version <?php echo htmlspecialchars($language['version']); ?></div>
                        <div class="language-stats">
                            <span>Popular</span>
                            <span>Beginner Friendly</span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </main>
    </div>
    
    <!-- Enhanced Custom Dialog Box -->
    <div id="logoutDialog" style="display:none; position:fixed; top:50%; left:50%; transform:translate(-50%, -50%); background:var(--white); padding:2.5rem; border:none; border-radius:var(--radius-3xl); box-shadow:var(--shadow-2xl); z-index:1000; text-align:center; min-width:400px; backdrop-filter:blur(20px);">
        <div style="width:80px; height:80px; margin:0 auto 1.5rem; background:var(--fire-gradient); border-radius:50%; display:flex; align-items:center; justify-content:center; color:var(--white); font-size:2rem; box-shadow: var(--shadow-lg);">
            <i class="fas fa-sign-out-alt"></i>
        </div>
        <h3 style="margin-bottom:0.75rem; font-size:1.5rem; font-weight:700; color:var(--gray-800);">Confirm Logout</h3>
        <p style="margin-bottom:2rem; color:var(--gray-600); font-size:1rem; line-height:1.6;">Are you sure you want to logout? You'll need to sign in again to access your dashboard.</p>
        <div style="display:flex; gap:1rem; justify-content:center;">
            <button onclick="confirmLogout()" style="padding:0.75rem 2rem; background:var(--fire-gradient); color:var(--white); border:none; border-radius:var(--radius-lg); font-weight:600; cursor:pointer; transition:var(--transition-normal); display:flex; align-items:center; gap:0.5rem; font-size:1rem; box-shadow: var(--shadow-md);" onmouseover="this.style.transform='translateY(-2px)'; this.style.boxShadow='var(--shadow-lg)'" onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='var(--shadow-md)'">
                <i class="fas fa-check"></i> Yes, Logout
            </button>
            <button onclick="closeDialog()" style="padding:0.75rem 2rem; background:var(--white); color:var(--primary); border:2px solid var(--primary); border-radius:var(--radius-lg); font-weight:600; cursor:pointer; transition:var(--transition-normal); display:flex; align-items: center; gap:0.5rem; font-size:1rem;" onmouseover="this.style.background='var(--primary)'; this.style.color='var(--white)'; this.style.transform='translateY(-2px)'; this.style.boxShadow='var(--shadow-lg)'" onmouseout="this.style.background='var(--white)'; this.style.color='var(--primary)'; this.style.transform='translateY(0)'; this.style.boxShadow='none'">
                <i class="fas fa-times"></i> Cancel
            </button>
        </div>
    </div>
    
    <!-- Enhanced Background Overlay -->
    <div id="overlay" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(15, 23, 42, 0.6); z-index:999; backdrop-filter:blur(4px); animation:fadeIn 0.3s ease;"></div>
    
    <style>
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        @keyframes slideIn {
            from { 
                opacity: 0;
                transform: translate(-50%, -50%) scale(0.9); 
            }
            to { 
                opacity: 1;
                transform: translate(-50%, -50%) scale(1); 
            }
        }
        #logoutDialog {
            animation: slideIn 0.3s ease;
        }
        #logoutDialog::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--royal-gradient);
            border-radius: var(--radius-3xl) var(--radius-3xl) 0 0;
        }
    </style>
    
    <script>
        // Enhanced JavaScript functionality
        function logout() {
            const dialog = document.getElementById('logoutDialog');
            const overlay = document.getElementById('overlay');
            
            dialog.style.display = 'block';
            overlay.style.display = 'block';
            
            setTimeout(() => {
                dialog.style.animation = 'slideIn 0.3s ease';
            }, 10);
        }
        
        function confirmLogout() {
            const dialog = document.getElementById('logoutDialog');
            
            dialog.style.animation = 'slideIn 0.2s ease reverse';
            
            setTimeout(() => {
                dialog.innerHTML = `
                    <div style="padding:2rem; text-align:center;">
                        <div style="width:60px; height:60px; margin:0 auto 1rem; border:4px solid var(--primary-light); border-top:4px solid var(--primary); border-radius:50%; animation:spin 1s linear infinite;"></div>
                        <p style="color:var(--gray-600); font-weight:600;">Logging out...</p>
                    </div>
                `;
                
                const style = document.createElement('style');
                style.textContent = `
                    @keyframes spin {
                        0% { transform: rotate(0deg); }
                        100% { transform: rotate(360deg); }
                    }
                `;
                document.head.appendChild(style);
                
                setTimeout(() => {
                    window.location.href = 'logout.php';
                }, 1000);
            }, 200);
        }
        
        function closeDialog() {
            const dialog = document.getElementById('logoutDialog');
            const overlay = document.getElementById('overlay');
            
            dialog.style.animation = 'slideIn 0.2s ease reverse';
            overlay.style.animation = 'fadeIn 0.2s ease reverse';
            
            setTimeout(() => {
                dialog.style.display = 'none';
                overlay.style.display = 'none';
                
                dialog.style.animation = '';
                overlay.style.animation = '';
            }, 200);
        }
        
        // Close dialog when clicking overlay
        document.getElementById('overlay').addEventListener('click', closeDialog);
        
        // Close dialog with Escape key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                const dialog = document.getElementById('logoutDialog');
                if (dialog.style.display === 'block') {
                    closeDialog();
                }
            }
        });
        
        // Enhanced notification system
        function showNotification(message, type = 'info', duration = 3000) {
            const notification = document.createElement('div');
            notification.className = `notification ${type}`;
            
            let bgColor, icon;
            switch(type) {
                case 'success':
                    bgColor = 'var(--emerald-gradient)';
                    icon = 'fas fa-check-circle';
                    break;
                case 'warning':
                    bgColor = 'var(--sunset-gradient)';
                    icon = 'fas fa-exclamation-triangle';
                    break;
                case 'error':
                    bgColor = 'var(--fire-gradient)';
                    icon = 'fas fa-times-circle';
                    break;
                default:
                    bgColor = 'var(--royal-gradient)';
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
                border-radius: var(--radius-xl);
                box-shadow: var(--shadow-2xl);
                z-index: 1000;
                animation: slideInRight 0.3s ease;
                display: flex;
                align-items: center;
                font-weight: 600;
                max-width: 400px;
                word-wrap: break-word;
                cursor: pointer;
                backdrop-filter: blur(10px);
            `;
            
            document.body.appendChild(notification);
            
            // Auto dismiss
            setTimeout(() => {
                notification.style.animation = 'slideOutRight 0.3s ease';
                setTimeout(() => {
                    if (notification.parentNode) {
                        notification.parentNode.removeChild(notification);
                    }
                }, 300);
            }, duration);
            
            // Click to dismiss
            notification.addEventListener('click', () => {
                notification.style.animation = 'slideOutRight 0.3s ease';
                setTimeout(() => {
                    if (notification.parentNode) {
                        notification.parentNode.removeChild(notification);
                    }
                }, 300);
            });
        }
        
        function selectLanguage(languageCode) {
            showNotification(`🚀 Redirecting to ${languageCode.toUpperCase()} compiler...`, 'info', 2000);
            setTimeout(() => {
                window.location.href = `compiler.php?lang=${languageCode}`;
            }, 500);
        }
        
        // Enhanced animations and interactions
        document.addEventListener('DOMContentLoaded', function() {
            // Add notification styles
            const notificationStyles = document.createElement('style');
            notificationStyles.textContent = `
                @keyframes slideInRight {
                    from {
                        transform: translateX(100%);
                        opacity: 0;
                    }
                    to {
                        transform: translateX(0);
                        opacity: 1;
                    }
                }
                
                @keyframes slideOutRight {
                    from {
                        transform: translateX(0);
                        opacity: 1;
                    }
                    to {
                        transform: translateX(100%);
                        opacity: 0;
                    }
                }
                
                .notification {
                    transition: transform 0.2s ease;
                }
                
                .notification:hover {
                    transform: translateY(-2px);
                }
            `;
            document.head.appendChild(notificationStyles);
            
            // Animate stats on load with different colors
            const statNumbers = document.querySelectorAll('.stat-number');
            statNumbers.forEach((stat, index) => {
                const finalValue = parseInt(stat.textContent) || 0;
                let currentValue = 0;
                const increment = finalValue / 50;
                
                const timer = setInterval(() => {
                    currentValue += increment;
                    if (currentValue >= finalValue) {
                        stat.textContent = finalValue;
                        clearInterval(timer);
                    } else {
                        stat.textContent = Math.floor(currentValue);
                    }
                }, 30);
            });
            
            // Add loading animation delays
            const loadingElements = document.querySelectorAll('.loading');
            loadingElements.forEach((element, index) => {
                element.style.animationDelay = `${index * 0.1}s`;
            });
            
            // Add enhanced hover effects to cards
            const cards = document.querySelectorAll('.feature-card, .language-card, .stat-card');
            cards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-8px)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
            
            // Special effects for language cards
            const languageCards = document.querySelectorAll('.language-card');
            languageCards.forEach((card, index) => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-12px) rotateX(5deg)';
                    this.style.boxShadow = 'var(--shadow-2xl)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0) rotateX(0deg)';
                    this.style.boxShadow = 'var(--shadow-lg)';
                });
                
                // Add click ripple effect
                card.addEventListener('click', function(e) {
                    const ripple = document.createElement('div');
                    const rect = this.getBoundingClientRect();
                    const size = Math.max(rect.width, rect.height);
                    const x = e.clientX - rect.left - size / 2;
                    const y = e.clientY - rect.top - size / 2;
                    
                    ripple.style.cssText = `
                        position: absolute;
                        width: ${size}px;
                        height: ${size}px;
                        left: ${x}px;
                        top: ${y}px;
                        background: rgba(255, 255, 255, 0.3);
                        border-radius: 50%;
                        transform: scale(0);
                        animation: ripple 0.6s ease-out;
                        pointer-events: none;
                        z-index: 10;
                    `;
                    
                    this.appendChild(ripple);
                    
                    setTimeout(() => {
                        ripple.remove();
                    }, 600);
                });
            });
            
            // Add ripple animation
            const rippleStyle = document.createElement('style');
            rippleStyle.textContent = `
                @keyframes ripple {
                    to {
                        transform: scale(2);
                        opacity: 0;
                    }
                }
            `;
            document.head.appendChild(rippleStyle);
            
            // Welcome message with delay
            setTimeout(() => {
                showNotification('🎉 Welcome to your CodeQuest Dashboard!', 'success', 5000);
            }, 1000);

        });
        
        // Add keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.ctrlKey || e.metaKey) {
                switch(e.key) {
                    case '1':
                        e.preventDefault();
                        showNotification('🚀 Opening Code Compiler...', 'info', 1500);
                        setTimeout(() => window.location.href = 'compiler.php', 500);
                        break;
                    case '2':
                        e.preventDefault();
                        showNotification('🧠 Opening Quiz Section...', 'info', 1500);
                        setTimeout(() => window.location.href = 'quiz.php', 500);
                        break;
                    case '3':
                        e.preventDefault();
                        showNotification('📊 Opening Progress Tracker...', 'info', 1500);
                        setTimeout(() => window.location.href = 'progress.php', 500);
                        break;
                    case '4':
                        e.preventDefault();
                        showNotification('🏆 Opening Daily Challenges...', 'info', 1500);
                        setTimeout(() => window.location.href = 'challenges.php', 500);
                        break;
                }
            }
        });
        
        // Add scroll animations
        const observerOptions = {
            threshold: 0.1,
            rootMargin: '0px 0px -50px 0px'
        };
        
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.style.opacity = '1';
                    entry.target.style.transform = 'translateY(0)';
                }
            });
        }, observerOptions);
        
        // Observe all cards for scroll animations
        document.querySelectorAll('.stat-card, .feature-card, .language-card').forEach(card => {
            observer.observe(card);
        });
    </script>
</body>
</html>