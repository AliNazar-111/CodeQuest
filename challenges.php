<?php
session_start();
require_once './config/database.php';

// Set timezone for consistent date/time operations
date_default_timezone_set('Asia/Karachi');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$conn = Database::getInstance()->getConnection();

$stmt = $conn->prepare("SELECT * FROM users WHERE id = ? AND is_active = 1");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit;
}

// Get programming languages
$stmt = $conn->prepare("SELECT * FROM languages WHERE is_active = 1 ORDER BY name");
$stmt->execute();
$languages = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get user's challenge statistics
$stmt = $conn->prepare("
    SELECT 
        COALESCE(COUNT(CASE WHEN is_correct = 1 THEN 1 END), 0) as total_completed,
        COALESCE(SUM(points_earned), 0) as total_points,
        COALESCE(COUNT(CASE WHEN is_correct = 1 THEN 1 END), 0) as correct_answers,
        MAX(completed_at) as last_completed
    FROM user_challenge_completions 
    WHERE user_id = ? AND is_correct = 1
");
$stmt->execute([$user['id']]);
$challengeStats = $stmt->fetch(PDO::FETCH_ASSOC);

// Get user level info
$totalPoints = $user['xp_points'] ?? 0; // Use xp_points from users table for level calculation
$currentLevel = calculateLevel($totalPoints);
$pointsForNextLevel = getPointsNeededForNextLevel($currentLevel);
$pointsInCurrentLevel = $totalPoints - (($currentLevel > 1) ? getPointsNeededForNextLevel($currentLevel - 1) : 0);
$pointsNeededForNext = $pointsForNextLevel - $totalPoints;

// Get recent completions
$stmt = $conn->prepare("
    SELECT dc.title, dc.difficulty, ucc.points_earned, ucc.completed_at, ucc.is_correct
    FROM user_challenge_completions ucc
    JOIN daily_challenges dc ON ucc.challenge_id = dc.id
    WHERE ucc.user_id = ? AND ucc.is_correct = 1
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
    <title>Daily Challenges - CodeQuest</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@300;400;500;600;700&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/codemirror.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/theme/monokai.min.css">
    <style>
        :root {
            /* Primary Theme Colors (Royal/Emerald inspired) */
            --primary-color: #6a11cb; /* Royal start */
            --secondary-color: #2575fc; /* Royal end */
            --accent-color: #00c6ff; /* Emerald start */
            --text-color: #e0e0e0; /* Light text for dark backgrounds */
            --text-dark: #1f2937; /* Dark text for light backgrounds */
            --background-light: #f0f9ff; /* Very light blue */
            --background-medium: #e0f2fe; /* Light blue */
            --background-dark: #1a202c; /* Dark background */

            /* Gradients */
            --gradient-royal: linear-gradient(135deg, #6a11cb 0%, #2575fc 100%);
            --gradient-emerald: linear-gradient(135deg, #00c6ff 0%, #0072ff 100%);
            --gradient-fire: linear-gradient(135deg, #ff4e50 0%, #fc913a 100%);
            --gradient-ocean: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            --gradient-cosmic: linear-gradient(135deg, #2c3e50 0%, #3498db 100%);
            --gradient-aurora: linear-gradient(135deg, #09203f 0%, #537895 100%);
            --gradient-amber: linear-gradient(135deg, #f7b733 0%, #fc4a1a 100%);
            --gradient-sunset: linear-gradient(135deg, #fdc830 0%, #f37335 100%);

            /* General UI Colors */
            --white: #ffffff;
            --black: #000000;
            --gray-50: #f9fafb;
            --gray-100: #f3f4f6;
            --gray-200: #e5e7eb;
            --gray-300: #d1d5db;
            --gray-400: #9ca3af;
            --gray-500: #6b7280;
            --gray-600: #4b5563;
            --gray-700: #374151;
            --gray-800: #1f2937;
            --gray-900: #111827;

            /* Status Colors */
            --success: #10b981;
            --success-light: #d1fae5;
            --warning: #f59e0b;
            --warning-light: #fef3c7;
            --danger: #ef4444;
            --danger-light: #fee2e2;

            /* Shadows */
            --shadow-sm: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            --shadow-2xl: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            --shadow-3d: 0 15px 30px rgba(0, 0, 0, 0.3), 0 5px 10px rgba(0, 0, 0, 0.2);
            --shadow-inset: inset 0 2px 4px rgba(0, 0, 0, 0.1);

            /* Radii */
            --radius-sm: 0.375rem;
            --radius-md: 0.5rem;
            --radius-lg: 0.75rem;
            --radius-xl: 1rem;
            --radius-2xl: 1.5rem;
            --radius-3xl: 2rem;

            /* Transitions */
            --transition-fast: 200ms ease-out;
            --transition-medium: 300ms ease-in-out;
            --transition-slow: 500ms ease-in-out;
        }
                * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
                body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: linear-gradient(135deg, var(--background-light) 0%, var(--background-medium) 50%, var(--gray-100) 100%);
            color: var(--gray-800);
            line-height: 1.6;
            min-height: 100vh;
        }
                .challenges-container {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
                /* Header */
        .header {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            box-shadow: var(--shadow-md);
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
        }
                .logo {
            display: flex;
            align-items: center;
            text-decoration: none;
            font-weight: 800;
            font-size: 1.5rem;
            background: var(--gradient-royal);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
                .logo-icon {
            margin-right: 0.75rem;
            font-size: 2rem;
            filter: drop-shadow(0 2px 4px rgba(106, 17, 203, 0.3)); /* Adjusted to royal gradient */
        }
                .header-actions {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
                .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: var(--radius-xl);
            font-weight: 600;
            cursor: pointer;
            transition: all var(--transition-medium);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
        }
                .btn-primary {
            background: var(--gradient-royal);
            color: var(--white);
        }
                .btn-secondary {
            background: var(--gray-100);
            color: var(--gray-700);
        }
                .btn:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow-3d);
        }
                /* Main Content */
        .main-content {
            flex: 1;
            display: flex;
            padding: 2rem;
            gap: 2rem;
            max-width: 1600px;
            margin: 0 auto;
            width: 100%;
        }
                /* Left Panel - Challenges */
        .challenges-panel {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 2rem;
        }
                /* Challenge Header */
        .challenge-header {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: var(--radius-3xl);
            padding: 2rem;
            box-shadow: var(--shadow-xl);
            text-align: center;
            position: relative;
            overflow: hidden;
        }
                .challenge-title {
            font-size: 2.5rem;
            font-weight: 800;
            background: var(--gradient-royal);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 1rem;
        }
                .challenge-subtitle {
            color: var(--gray-600);
            font-size: 1.1rem;
            margin-bottom: 2rem;
        }
                /* Level Progress */
        .level-progress {
            background: rgba(255, 255, 255, 0.6);
            backdrop-filter: blur(5px);
            border-radius: var(--radius-2xl);
            padding: 1.5rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-md);
            position: relative;
            overflow: hidden;
        }
                .level-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
                .level-badge {
            background: var(--gradient-emerald);
            color: var(--white);
            padding: 0.6rem 1.2rem;
            border-radius: var(--radius-xl);
            font-weight: 700;
            font-size: 1.2rem;
            box-shadow: var(--shadow-md);
            transform: translateZ(0); /* For 3D effect */
            position: relative;
            overflow: hidden;
        }
        .level-badge::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.3), transparent);
            animation: shimmer 2s infinite;
        }
                .level-points {
            color: var(--gray-600);
            font-size: 0.9rem;
        }
                .progress-bar {
            background: var(--gray-200);
            border-radius: var(--radius-md);
            height: 8px;
            overflow: hidden;
        }
                .progress-fill {
            background: var(--gradient-royal);
            height: 100%;
            transition: width 0.5s ease, box-shadow 0.3s ease;
            border-radius: var(--radius-md);
            position: relative;
            overflow: hidden;
        }
        .progress-fill::after {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.3), transparent);
            animation: shimmer 2s infinite;
        }
        @keyframes shimmer {
            0% { left: -100%; }
            100% { left: 100%; }
        }
                /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem;
        }
                .stat-card {
            background: var(--gray-50); /* Default, will be overridden by specific gradients */
            border-radius: var(--radius-2xl);
            padding: 1.8rem 1.5rem;
            text-align: center;
            box-shadow: var(--shadow-lg);
            transition: all var(--transition-medium);
            position: relative;
            overflow: hidden;
            transform: translateZ(0); /* For 3D effect */
            color: var(--white); /* Default text color for gradient cards */
        }
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: inherit; /* Inherit the specific gradient */
            z-index: -1;
            border-radius: inherit;
            opacity: 0.9; /* Slightly transparent for glass effect */
        }
        .stat-card:hover {
            transform: translateY(-5px) scale(1.02);
            box-shadow: var(--shadow-3d);
        }
        .stat-card:nth-child(1) { background: var(--gradient-royal); }
        .stat-card:nth-child(2) { background: var(--gradient-emerald); }
        .stat-card:nth-child(3) { background: var(--gradient-fire); }
        .stat-card:nth-child(4) { background: var(--gradient-ocean); }
        .stat-card .stat-number { color: var(--white); } /* Ensure numbers are white on gradient */
        .stat-card .stat-label { color: rgba(255, 255, 255, 0.8); }
                /* Challenge List */
        .challenges-list {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: var(--radius-3xl);
            padding: 2rem;
            box-shadow: var(--shadow-xl);
            position: relative;
            overflow: hidden;
        }
                .section-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }
                .challenge-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1.5rem;
            border: none; /* Removed border for cleaner look */
            border-radius: var(--radius-2xl);
            margin-bottom: 1rem;
            transition: all var(--transition-medium);
            cursor: pointer;
            background: var(--white);
            box-shadow: var(--shadow-md);
            position: relative;
            overflow: hidden;
        }
                .challenge-item:hover {
            transform: translateY(-5px) scale(1.01);
            box-shadow: var(--shadow-xl);
        }
                .challenge-item.completed {
            background: var(--success-light);
            border: 2px solid var(--success);
            box-shadow: var(--shadow-md);
        }
                .challenge-content {
            flex: 1;
        }
                .challenge-name {
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
            font-size: 1.1rem;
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
            box-shadow: var(--shadow-sm); /* Added subtle shadow */
        }
                .difficulty-easy {
            background: var(--success-light);
            color: var(--success);
        }
                .difficulty-medium {
            background: var(--warning-light);
            color: var(--warning);
        }
                .difficulty-hard {
            background: var(--danger-light);
            color: var(--danger);
        }
                .challenge-points {
            background: var(--primary-light);
            color: var(--primary-color); /* Changed to primary-color */
            padding: 0.5rem 1rem;
            border-radius: var(--radius-lg);
            font-weight: 600;
        }
                .challenge-language {
            background: var(--secondary-light);
            color: var(--secondary-color); /* Changed to secondary-color */
            padding: 0.25rem 0.75rem;
            border-radius: var(--radius-md);
            font-size: 0.8rem;
            font-weight: 600;
        }
                .challenge-status {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 1.2rem;
        }
                .status-completed {
            color: var(--success);
        }
                .status-pending {
            color: var(--gray-400);
        }
                /* Right Panel - Challenge Interface */
        .challenge-interface {
            width: 800px;
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
                /* Challenge Details */
        .challenge-details {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: var(--radius-3xl);
            padding: 2rem;
            box-shadow: var(--shadow-xl);
            display: none;
            position: relative;
            overflow: hidden;
        }
                .challenge-details.active {
            display: block;
        }
                .challenge-problem {
            margin-bottom: 2rem;
        }
                .problem-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1rem;
        }
                .problem-statement {
            color: var(--gray-600);
            line-height: 1.7;
            margin-bottom: 1.5rem;
        }
                .sample-section {
            background: var(--gray-50);
            border-radius: var(--radius-lg);
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: var(--shadow-sm);
        }
                .sample-title {
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
        }
                .sample-code {
            font-family: 'JetBrains Mono', monospace;
            background: var(--gray-800);
            color: var(--gray-100);
            padding: 1rem;
            border-radius: var(--radius-md);
            font-size: 0.9rem;
            box-shadow: var(--shadow-inset);
        }
                /* Multiple Choice */
        .multiple-choice {
            margin-bottom: 2rem;
        }
                .choice-title {
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 1rem;
        }
                .choice-option {
            display: flex;
            align-items: center;
            padding: 1rem;
            border: 2px solid var(--gray-200);
            border-radius: var(--radius-lg);
            margin-bottom: 0.5rem;
            cursor: pointer;
            transition: all var(--transition-fast);
            background: var(--white);
            box-shadow: var(--shadow-sm);
        }
                .choice-option:hover {
            border-color: var(--primary-color);
            background: var(--primary-light);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }
                .choice-option.selected {
            border-color: var(--primary-color);
            background: var(--primary-light);
            box-shadow: var(--shadow-md);
        }
                .choice-option.correct {
            border-color: var(--success);
            background: var(--success-light);
            box-shadow: var(--shadow-md);
        }
                .choice-option.incorrect {
            border-color: var(--danger);
            background: var(--danger-light);
            box-shadow: var(--shadow-md);
        }
                .choice-radio {
            margin-right: 1rem;
        }
                .choice-text {
            flex: 1;
            font-weight: 500;
        }
                /* Code Editor */
        .code-editor-section {
            background: var(--white);
            border-radius: var(--radius-3xl);
            box-shadow: var(--shadow-xl);
            overflow: hidden;
        }
                .editor-header {
            background: var(--gray-900);
            color: var(--white);
            padding: 1rem 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
                .editor-title {
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
                .language-selector {
            padding: 0.5rem;
            border: 1px solid var(--gray-700);
            border-radius: var(--radius-md);
            background: var(--gray-800);
            color: var(--white);
            cursor: pointer;
            transition: all var(--transition-fast);
        }
        .language-selector:hover {
            background: var(--gray-700);
        }
                .code-editor {
            height: 300px;
        }
                .CodeMirror {
            height: 100% !important;
            font-family: 'JetBrains Mono', monospace !important;
            font-size: 14px !important;
        }
                /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 1rem;
            padding: 1.5rem;
            background: var(--gray-50);
            border-bottom-left-radius: var(--radius-3xl);
            border-bottom-right-radius: var(--radius-3xl);
        }
                .btn-run {
            background: var(--success);
            color: var(--white);
        }
                .btn-submit {
            background: var(--gradient-royal);
            color: var(--white);
        }
                .btn-test {
            background: var(--warning);
            color: var(--white);
        }
                /* Output Panel */
        .output-panel {
            background: var(--gray-900);
            color: var(--gray-100);
            padding: 1rem;
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.9rem;
            white-space: pre-wrap;
            max-height: 200px;
            overflow-y: auto;
            border-bottom-left-radius: var(--radius-3xl);
            border-bottom-right-radius: var(--radius-3xl);
        }
                /* Result Modal */
        .result-modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(10px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
        }
                .result-modal.active {
            display: flex;
        }
                .result-content {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(15px);
            border-radius: var(--radius-3xl);
            padding: 2rem;
            max-width: 500px;
            width: 90%;
            text-align: center;
            box-shadow: var(--shadow-2xl);
            position: relative;
            overflow: hidden;
        }
                .result-icon {
            font-size: 4rem;
            margin-bottom: 1rem;
        }
                .result-icon.success {
            color: var(--success);
        }
                .result-icon.error {
            color: var(--danger);
        }
                .result-title {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 1rem;
        }
                .result-message {
            color: var(--gray-600);
            margin-bottom: 1.5rem;
        }
                .result-explanation {
            background: var(--gray-50);
            border-radius: var(--radius-lg);
            padding: 1rem;
            margin-bottom: 1.5rem;
            text-align: left;
            box-shadow: var(--shadow-sm);
        }
                .level-up-notification {
            background: var(--warning-light);
            border: 2px solid var(--warning);
            border-radius: var(--radius-lg);
            padding: 1rem;
            margin-bottom: 1rem;
            text-align: center;
            box-shadow: var(--shadow-md);
        }
                .level-up-title {
            font-weight: 700;
            color: var(--warning);
            margin-bottom: 0.5rem;
        }
                /* Loading States */
        .loading {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
        }
                .spinner {
            width: 20px;
            height: 20px;
            border: 2px solid var(--primary-light);
            border-top: 2px solid var(--primary-color); /* Changed to primary-color */
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
                @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
                /* Responsive */
        @media (max-width: 1200px) {
            .main-content {
                flex-direction: column;
            }
                        .challenge-interface {
                width: 100%;
            }
        }
                @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
                        .header {
                padding: 1rem;
                flex-direction: column;
                gap: 1rem;
            }
                        .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
                /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--gray-500);
        }
                .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }
                /* Recent Activity */
        .recent-activity {
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: var(--radius-3xl);
            padding: 2rem;
            box-shadow: var(--shadow-xl);
            position: relative;
            overflow: hidden;
        }
                .activity-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1rem;
            border-radius: var(--radius-lg);
            margin-bottom: 0.5rem;
            transition: all var(--transition-fast);
        }
                .activity-item:hover {
            background: var(--gray-50);
            transform: translateX(5px);
        }
                .activity-content {
            flex: 1;
        }
                .activity-title {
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
                .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255, 255, 255, 0.9);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 999;
        }
                .loading-overlay.active {
            display: flex;
        }
                .loading-content {
            text-align: center;
            padding: 2rem;
            background: var(--white);
            border-radius: var(--radius-2xl);
            box-shadow: var(--shadow-xl);
        }
                .loading-spinner {
            width: 50px;
            height: 50px;
            border: 4px solid var(--primary-light);
            border-top: 4px solid var(--primary-color); /* Changed to primary-color */
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto 1rem;
        }
    </style>
</head>
<body>
    <div class="challenges-container">
        <!-- Header -->
        <header class="header">
            <a href="dashboard.php" class="logo">
                <span class="logo-icon">🏆</span> Daily Challenges
            </a>
            <div class="header-actions">
                <a href="compiler.php" class="btn btn-secondary">
                    <i class="fas fa-code"></i> Compiler
                </a>
                <a href="quiz.php" class="btn btn-secondary">
                    <i class="fas fa-brain"></i> Quiz
                </a>
                <a href="dashboard.php" class="btn btn-primary">
                    <i class="fas fa-home"></i> Dashboard
                </a>
            </div>
        </header>
        <!-- Loading Overlay -->
        <div class="loading-overlay" id="loadingOverlay">
            <div class="loading-content">
                <div class="loading-spinner"></div>
                <h3>Generating Today's Challenges</h3>
                <p>Using Gemini AI to create personalized coding challenges...</p>
            </div>
        </div>
        <!-- Main Content -->
        <main class="main-content">
            <!-- Left Panel - Challenges -->
            <div class="challenges-panel">
                <!-- Challenge Header -->
                <section class="challenge-header">
                    <h1 class="challenge-title">
                        <i class="fas fa-calendar-day"></i> Today's Challenges
                    </h1>
                    <p class="challenge-subtitle">
                        Complete daily challenges powered by Gemini AI to earn XP and level up!
                    </p>
                    <!-- Level Progress -->
                    <div class="level-progress">
                        <div class="level-info">
                            <div class="level-badge">Level <?php echo $currentLevel; ?></div>
                            <div class="level-points">
                                <?php echo $totalPoints; ?> / <?php echo $pointsForNextLevel; ?> XP
                                <?php if ($pointsNeededForNext > 0): ?>
                                    (<?php echo $pointsNeededForNext; ?> needed for next level)
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: <?php echo $pointsForNextLevel > 0 ? ($pointsInCurrentLevel / ($pointsForNextLevel - (($currentLevel > 1) ? getPointsNeededForNextLevel($currentLevel - 1) : 0))) * 100 : 100; ?>%"></div>
                        </div>
                    </div>
                    <div class="stats-grid">
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $challengeStats['total_completed'] ?? 0; ?></div>
                            <div class="stat-label">Completed</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $user['xp_points'] ?? 0; ?></div>
                            <div class="stat-label">Total XP</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number"><?php echo $challengeStats['correct_answers'] ?? 0; ?></div>
                            <div class="stat-label">Correct Answers</div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-number" id="todaysChallengeCount">0</div>
                            <div class="stat-label">Today's Challenges</div>
                        </div>
                    </div>
                </section>
                <!-- Challenge List -->
                <section class="challenges-list">
                    <h2 class="section-title">
                        <i class="fas fa-list"></i> Available Challenges
                    </h2>
                    <div id="challengesList">
                        <div class="empty-state">
                            <i class="fas fa-robot"></i>
                            <p>Loading today's challenges...</p>
                        </div>
                    </div>
                </section>
                <!-- Recent Activity -->
                <section class="recent-activity">
                    <h2 class="section-title">
                        <i class="fas fa-history"></i> Recent Completions
                    </h2>
                    <?php if (empty($recentCompletions)): ?>
                        <div class="empty-state">
                            <i class="fas fa-clock"></i>
                            <p>No recent completions. Start a challenge to see your progress!</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($recentCompletions as $completion): ?>
                        <div class="activity-item">
                            <div class="activity-content">
                                <div class="activity-title"><?php echo htmlspecialchars($completion['title']); ?></div>
                                <div class="activity-time">
                                    <?php echo date('M j, Y H:i', strtotime($completion['completed_at'])); ?>
                                </div>
                            </div>
                            <div class="activity-points">
                                +<?php echo $completion['points_earned']; ?> XP
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>
            </div>
            <!-- Right Panel - Challenge Interface -->
            <div class="challenge-interface">
                <!-- Challenge Details -->
                <div class="challenge-details" id="challengeDetails">
                    <div class="challenge-problem">
                        <h3 class="problem-title" id="problemTitle">Select a Challenge</h3>
                        <p class="problem-statement" id="problemStatement">
                            Choose a challenge from the list to get started. Each challenge is powered by Gemini AI and provides a unique coding problem to solve.
                        </p>
                        <div class="sample-section" id="sampleSection" style="display: none;">
                            <div class="sample-title">Sample Input:</div>
                            <div class="sample-code" id="sampleInput"></div>
                        </div>
                        <div class="sample-section" id="outputSection" style="display: none;">
                            <div class="sample-title">Expected Output:</div>
                            <div class="sample-code" id="sampleOutput"></div>
                        </div>
                    </div>
                    <!-- Multiple Choice -->
                    <div class="multiple-choice" id="multipleChoice" style="display: none;">
                        <h4 class="choice-title">What is the best approach to solve this problem?</h4>
                        <div id="choiceOptions"></div>
                    </div>
                </div>
                <!-- Code Editor -->
                <div class="code-editor-section">
                    <div class="editor-header">
                        <div class="editor-title">
                            <i class="fas fa-code"></i> Code Editor
                        </div>
                        <select class="language-selector" id="languageSelector">
                            <?php foreach ($languages as $language): ?>
                            <option value="<?php echo $language['code']; ?>">
                                <?php echo htmlspecialchars($language['name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="code-editor">
                        <textarea id="codeEditor"># Select a challenge to start coding
# Your solution will be tested against multiple test cases
# Good luck!</textarea>
                    </div>
                    <div class="output-panel" id="outputPanel">
                        Welcome to CodeQuest Daily Challenges!
                        Select a challenge to start coding. Your code will be executed using JDoodle API.
                        Ready to test your skills? 🚀
                    </div>
                    <div class="action-buttons">
                        <button class="btn btn-run" onclick="runCode()" id="runBtn">
                            <i class="fas fa-play"></i> Run Code
                        </button>
                        <button class="btn btn-test" onclick="testCode()" id="testBtn">
                            <i class="fas fa-vial"></i> Test Cases
                        </button>
                        <button class="btn btn-submit" onclick="submitChallenge()" id="submitBtn" disabled>
                            <i class="fas fa-check"></i> Submit Answer
                        </button>
                    </div>
                </div>
            </div>
        </main>
    </div>
    <!-- Result Modal -->
    <div class="result-modal" id="resultModal">
        <div class="result-content">
            <div class="result-icon" id="resultIcon">
                <i class="fas fa-check-circle"></i>
            </div>
            <h3 class="result-title" id="resultTitle">Challenge Completed!</h3>
            <p class="result-message" id="resultMessage">Congratulations! You've earned 25 XP points.</p>
            <div class="level-up-notification" id="levelUpNotification" style="display: none;">
                <div class="level-up-title">🎉 LEVEL UP! 🎉</div>
                <p>You've reached Level <span id="newLevelNumber"></span>!</p>
            </div>
            <div class="result-explanation" id="resultExplanation" style="display: none;">
                <strong>Explanation:</strong>
                <p id="explanationText"></p>
            </div>
            <button class="btn btn-primary" onclick="closeResultModal()">
                <i class="fas fa-times"></i> Close
            </button>
        </div>
    </div>
    <!-- CodeMirror Scripts -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/codemirror.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/mode/python/python.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/mode/javascript/javascript.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/mode/clike/clike.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/mode/php/php.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/mode/sql/sql.min.js"></script>
    <script>
        let editor;
        let currentChallenge = null;
        let selectedAnswer = null;
        let currentLanguage = 'python3';
        let allChallenges = [];
                // Initialize CodeMirror
        document.addEventListener('DOMContentLoaded', function() {
            editor = CodeMirror.fromTextArea(document.getElementById('codeEditor'), {
                lineNumbers: true,
                mode: 'python',
                theme: 'monokai',
                autoCloseBrackets: true,
                matchBrackets: true,
                indentUnit: 4,
                lineWrapping: true
            });
                        // Language selector change
            document.getElementById('languageSelector').addEventListener('change', function() {
                currentLanguage = this.value;
                updateEditorMode();
                if (currentChallenge) {
                    loadStarterCode();
                }
            });
                        // Load challenges on page load
            loadTodaysChallenges();
        });
                function updateEditorMode() {
            const modes = {
                'python3': 'python',
                'javascript': 'javascript',
                'java': 'text/x-java',
                'cpp17': 'text/x-c++src',
                'c': 'text/x-csrc',
                'php': 'php',
                'sql': 'text/x-sql', // Added SQL mode
                'html': 'htmlmixed' // Added HTML mode
            };
            editor.setOption('mode', modes[currentLanguage] || 'python');
        }
                async function loadTodaysChallenges() {
            try {
                showLoadingOverlay(true);
                                const response = await fetch('api/generate-challenge.php', {
                    method: 'GET',
                    headers: {
                        'Content-Type': 'application/json',
                    }
                });
                                const result = await response.json();
                                if (result.success) {
                    allChallenges = result.challenges;
                    displayChallenges(allChallenges);
                                        if (result.generated) {
                        showNotification('🤖 Generated new challenges with Gemini AI!', 'success', 5000);
                    } else {
                        showNotification('📚 Loaded today\'s challenges!', 'info', 3000);
                    }
                    // If a challenge ID was in the URL hash, load it now
                    const hash = window.location.hash;
                    if (hash.startsWith('#')) { // Check if hash exists
                        const challengeId = parseInt(hash.substring(1)); // Remove '#' and parse
                        if (!isNaN(challengeId)) {
                            // Ensure challenges are loaded before attempting to load a specific one
                            // This is handled by the `allChallenges` being populated above.
                            // Now, find and load the challenge.
                            const challengeToLoad = allChallenges.find(c => c.id === challengeId);
                            if (challengeToLoad) {
                                loadChallenge(challengeId);
                                // Clear hash to prevent re-loading on refresh
                                history.replaceState(null, '', 'challenges.php');
                            } else {
                                showNotification('Challenge specified in URL not found.', 'warning');
                            }
                        }
                    }
                } else {
                    throw new Error(result.error || 'Failed to load challenges');
                }
                            } catch (error) {
                console.error('Error loading challenges:', error);
                showNotification('Error loading challenges: ' + escapeHtml(error.message) + '. Please refresh the page.', 'error');
                                // Show error state
                document.getElementById('challengesList').innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-exclamation-triangle"></i>
                        <p>Error loading challenges: ${escapeHtml(error.message)}</p>
                        <button class="btn btn-primary" onclick="loadTodaysChallenges()">
                            <i class="fas fa-refresh"></i> Retry
                        </button>
                    </div>
                `;
            } finally {
                // Add a small delay to ensure DOM updates are visible before hiding overlay
                setTimeout(() => {
                    showLoadingOverlay(false);
                }, 300);
             }
        }
                function displayChallenges(challenges) {
            const challengesList = document.getElementById('challengesList');
            const challengeCount = document.getElementById('todaysChallengeCount');
                        challengeCount.textContent = challenges.length;
                        if (challenges.length === 0) {
                challengesList.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-robot"></i>
                        <p>No challenges available for today</p>
                        <button class="btn btn-primary" onclick="loadTodaysChallenges()">
                            <i class="fas fa-magic"></i> Generate Challenges
                        </button>
                    </div>
                `;
                return;
            }
                        let html = '';
            challenges.forEach(challenge => {
                // The 'completed' flag from the backend now correctly reflects if it was a correct completion
                html += `
                    <div class="challenge-item ${challenge.completed ? 'completed' : ''}"
                          onclick="loadChallenge(${challenge.id})">
                        <div class="challenge-content">
                            <div class="challenge-name">${escapeHtml(challenge.title)}</div>
                            <div class="challenge-meta">
                                <span class="difficulty-badge difficulty-${challenge.difficulty.toLowerCase()}">
                                    ${challenge.difficulty}
                                </span>
                                <span class="challenge-points">
                                    ${challenge.points} XP
                                </span>
                                <span class="challenge-language">
                                    ${getLanguageName(challenge.language_code)}
                                </span>
                            </div>
                        </div>
                        <div class="challenge-status">
                            ${challenge.completed ?
                                 `<i class="fas fa-check-circle status-completed"></i>
                                 <span style="color: var(--success); font-weight: 600;">
                                     +${challenge.points_earned || challenge.points} XP
                                 </span>` :
                                `<i class="fas fa-play-circle status-pending"></i>
                                 <span style="color: var(--primary-color); font-weight: 600;">Start</span>` /* Changed to primary-color */
                            }
                        </div>
                    </div>
                `;
            });
                        challengesList.innerHTML = html;
        }
                function getLanguageName(languageCode) {
            const languages = <?php echo json_encode($languages); ?>;
            const language = languages.find(lang => lang.code === languageCode);
            return language ? language.name : languageCode;
        }
                function loadChallenge(challengeId) {
            try {
                // Find challenge in the current list
                currentChallenge = allChallenges.find(c => c.id == challengeId);
                                if (!currentChallenge) {
                    showNotification('Challenge not found in today\'s list. Please refresh.', 'error');
                    return;
                }
                                // Update UI
                document.getElementById('problemTitle').textContent = currentChallenge.title;
                document.getElementById('problemStatement').textContent = currentChallenge.problem_statement;
                                // Show sample input/output
                document.getElementById('sampleSection').style.display = 'none';
                document.getElementById('outputSection').style.display = 'none';
                if (currentChallenge.sample_input) {
                    document.getElementById('sampleInput').textContent = currentChallenge.sample_input;
                    document.getElementById('sampleSection').style.display = 'block';
                }
                                if (currentChallenge.sample_output) {
                    document.getElementById('sampleOutput').textContent = currentChallenge.sample_output;
                    document.getElementById('outputSection').style.display = 'block';
                }
                                // Load multiple choice options
                document.getElementById('multipleChoice').style.display = 'none';
                selectedAnswer = null; // Reset selected answer
                                if (currentChallenge.multiple_choice_options) {
                    let options;
                    try {
                        options = JSON.parse(currentChallenge.multiple_choice_options);
                    } catch (e) {
                        console.error("Error parsing multiple_choice_options:", e);
                        showNotification('Error loading challenge: Invalid options format.', 'error');
                        options = []; // Fallback to empty array to prevent forEach error
                    }
                    if (Array.isArray(options) && options.length > 0) { // Ensure it's an array and not empty
                        const choiceContainer = document.getElementById('choiceOptions');
                        choiceContainer.innerHTML = '';
                                                options.forEach((option, index) => {
                            const optionElement = document.createElement('div');
                            optionElement.className = 'choice-option';
                            optionElement.onclick = () => selectAnswer(option, optionElement);
                                                        optionElement.innerHTML = `
                                <input type="radio" name="answer" class="choice-radio" value="${escapeHtml(option)}">
                                <span class="choice-text">${escapeHtml(option)}</span>
                            `;
                                                        choiceContainer.appendChild(optionElement);
                        });
                                                document.getElementById('multipleChoice').style.display = 'block';
                    }
                }
                                // Set language selector to match challenge
                if (currentChallenge.language_code) {
                    document.getElementById('languageSelector').value = currentChallenge.language_code;
                    currentLanguage = currentChallenge.language_code;
                    updateEditorMode();
                }
                                // Load starter code
                loadStarterCode();
                                // Show challenge details
                document.getElementById('challengeDetails').classList.add('active');
                                // Enable submit button if not completed
                if (!currentChallenge.completed) { // 'completed' now means 'correctly completed'
                    document.getElementById('submitBtn').disabled = false;
                } else {
                    document.getElementById('submitBtn').disabled = true;
                    // If completed, show correct/incorrect answers
                    if (currentChallenge.multiple_choice_options) {
                        let options;
                        try {
                            options = JSON.parse(currentChallenge.multiple_choice_options);
                        } catch (e) {
                            console.error("Error parsing multiple_choice_options for completed challenge:", e);
                            options = [];
                        }
                        if (Array.isArray(options) && options.length > 0) {
                            const choiceElements = document.querySelectorAll('.choice-option');
                            choiceElements.forEach(optElement => {
                                const optionText = optElement.querySelector('.choice-text').textContent;
                                optElement.classList.remove('selected'); // Remove any temporary selection
                                optElement.style.pointerEvents = 'none'; // Disable further clicks
                                if (optionText === currentChallenge.correct_answer) {
                                    optElement.classList.add('correct');
                                } else if (optionText === currentChallenge.user_selected_answer && !currentChallenge.is_correct) {
                                    optElement.classList.add('incorrect');
                                }
                            });
                        }
                    }
                }
                                showNotification(`Loaded challenge: ${currentChallenge.title}`, 'success');
                            } catch (error) {
                console.error('Error loading challenge:', error);
                showNotification('Error loading challenge: ' + error.message, 'error');
            }
        }
                function loadStarterCode() {
            if (currentChallenge && currentChallenge.starter_code) {
                editor.setValue(currentChallenge.starter_code);
            } else {
                editor.setValue('# Select a challenge to start coding\n# Your solution will be tested against multiple test cases\n# Good luck!');
            }
        }
                function selectAnswer(answer, element) {
            // Remove previous selection
            document.querySelectorAll('.choice-option').forEach(opt => {
                opt.classList.remove('selected');
            });
                        // Select current option
            element.classList.add('selected');
            element.querySelector('input[type="radio"]').checked = true;
            selectedAnswer = answer;
                        // showNotification('Answer selected', 'info'); // Too many notifications
        }
                async function runCode() {
            const code = editor.getValue();
            const runBtn = document.getElementById('runBtn');
            const outputPanel = document.getElementById('outputPanel');
                        if (!code.trim()) {
                showNotification('Please write some code first!', 'warning');
                return;
            }
                        // Show loading state
            runBtn.innerHTML = '<div class="loading"><div class="spinner"></div> Running...</div>';
            runBtn.disabled = true;
            outputPanel.textContent = 'Executing code...\n';
                        try {
                const response = await fetch('api/execute-jdoodle.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        code: code,
                        language: currentLanguage,
                        input: currentChallenge?.sample_input || ''
                    })
                });
                                const result = await response.json();
                                let output = '';
                if (result.output) {
                    output += result.output;
                }
                                if (result.error) {
                    output += '\n--- Errors ---\n' + result.error;
                }
                                output += `\n--- Execution Info ---\nLanguage: ${result.language}\nStatus: ${result.status}\nExecution Time: ${result.execution_time}ms`;
                                outputPanel.textContent = output;
                                if (result.status === 'success') {
                    showNotification('Code executed successfully!', 'success');
                } else {
                    showNotification('Code execution completed with errors', 'warning');
                }
                            } catch (error) {
                outputPanel.textContent = `Error: ${error.message}\n\nPlease check your internet connection and try again.`;
                showNotification('Network error occurred', 'error');
            } finally {
                runBtn.innerHTML = '<i class="fas fa-play"></i> Run Code';
                runBtn.disabled = false;
            }
        }
                async function testCode() {
            if (!currentChallenge || !currentChallenge.test_cases) {
                showNotification('No test cases available for this challenge', 'warning');
                return;
            }
                        const code = editor.getValue();
            const testBtn = document.getElementById('testBtn');
            const outputPanel = document.getElementById('outputPanel');
                        if (!code.trim()) {
                showNotification('Please write some code first!', 'warning');
                return;
            }
                        testBtn.innerHTML = '<div class="loading"><div class="spinner"></div> Testing...</div>';
            testBtn.disabled = true;
                        try {
                const testCases = JSON.parse(currentChallenge.test_cases);
                let allPassed = true;
                let results = 'Running test cases...\n\n';
                                for (let i = 0; i < testCases.length; i++) {
                    const testCase = testCases[i];
                                        const response = await fetch('api/execute-jdoodle.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({
                            code: code,
                            language: currentLanguage,
                            input: testCase.input
                        })
                    });
                                        const result = await response.json();
                    const actualOutput = result.output?.trim() || '';
                    const expectedOutput = testCase.output?.trim() || '';
                                        const passed = actualOutput === expectedOutput;
                    allPassed = allPassed && passed;
                                        results += `Test Case ${i + 1}: ${passed ? '✅ PASSED' : '❌ FAILED'}\n`;
                    results += `Input: ${testCase.input}\n`;
                    results += `Expected: ${expectedOutput}\n`;
                    results += `Actual: ${actualOutput}\n\n`;
                }
                                results += `Overall: ${allPassed ? '✅ All tests passed!' : '❌ Some tests failed'}`;
                outputPanel.textContent = results;
                                if (allPassed) {
                    showNotification('All test cases passed! 🎉', 'success');
                } else {
                    showNotification('Some test cases failed. Keep trying!', 'warning');
                }
                            } catch (error) {
                outputPanel.textContent = `Error running tests: ${error.message}`;
                showNotification('Error running test cases', 'error');
            } finally {
                testBtn.innerHTML = '<i class="fas fa-vial"></i> Test Cases';
                testBtn.disabled = false;
            }
        }
                async function submitChallenge() {
            if (!currentChallenge) {
                showNotification('No challenge selected', 'warning');
                return;
            }
                        // Only require selected answer if it's a multiple choice challenge
            if (document.getElementById('multipleChoice').style.display === 'block' && !selectedAnswer) {
                showNotification('Please select an answer first', 'warning');
                return;
            }
                        const code = editor.getValue();
            const submitBtn = document.getElementById('submitBtn');
                        submitBtn.innerHTML = '<div class="loading"><div class="spinner"></div> Submitting...</div>';
            submitBtn.disabled = true;
                        try {
                const response = await fetch('api/submit-challenge.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        challenge_id: currentChallenge.id,
                        selected_answer: selectedAnswer,
                        code: code
                    })
                });
                                const result = await response.json();
                                if (result.success) {
                    showResultModal(result);
                                        // Update challenge in the list
                    const challengeIndex = allChallenges.findIndex(c => c.id === currentChallenge.id);
                    if (challengeIndex !== -1) {
                        // Mark as completed only if correct
                        allChallenges[challengeIndex].completed = result.correct ? 1 : 0;
                         allChallenges[challengeIndex].is_correct = result.correct ? 1 : 0;
                        allChallenges[challengeIndex].points_earned = result.points_earned;
                        // Store selected answer for review if it was an MCQ
                        if (document.getElementById('multipleChoice').style.display === 'block') {
                            allChallenges[challengeIndex].user_selected_answer = selectedAnswer;
                        }
                    }
                                        // Refresh the challenges display to show updated status
                    displayChallenges(allChallenges);
                                        // Update choice options for the currently loaded challenge
                    if (document.getElementById('multipleChoice').style.display === 'block') {
                        const choiceElements = document.querySelectorAll('.choice-option');
                        choiceElements.forEach(opt => {
                            const optionText = opt.querySelector('.choice-text').textContent;
                            opt.classList.remove('selected'); // Remove any temporary selection
                            opt.style.pointerEvents = 'none'; // Disable further clicks
                            if (optionText === result.correct_answer) {
                                opt.classList.add('correct');
                            } else if (optionText === selectedAnswer && !result.correct) {
                                opt.classList.add('incorrect');
                            }
                        });
                    }
                    // Update user stats on the page (XP, Level, Completed count)
                    updateUserStats(result.new_xp, result.new_level, result.points_earned, result.correct);
                } else {
                    if (result.already_completed) {
                        showNotification('Challenge already correctly completed!', 'info');
                        // If already completed, reload the challenge to show its completed state
                        loadChallenge(currentChallenge.id);
                    } else {
                        // Display the specific error message from the backend
                        showNotification(result.error || 'Submission failed', 'error');
                    }
                }
                            } catch (error) {
                console.error('Error submitting challenge:', error);
                showNotification('Network error occurred or invalid server response: ' + error.message, 'error');
            } finally {
                submitBtn.innerHTML = '<i class="fas fa-check"></i> Submit Answer';
                // Keep disabled after submission if it was a correct completion
                if (currentChallenge && currentChallenge.completed) {
                    submitBtn.disabled = true;
                } else {
                    submitBtn.disabled = false; // Allow re-submission if incorrect
                }
            }
        }
        function updateUserStats(newXp, newLevel, pointsEarned, isCorrect) {
            // Update XP and Level display
            const currentXpElement = document.querySelector('.level-points');
            const currentLevelBadge = document.querySelector('.level-badge');
            const totalPointsStat = document.querySelector('.stat-card:nth-child(2) .stat-number');
            const completedChallengesStat = document.querySelector('.stat-card:nth-child(1) .stat-number');
            const correctAnswersStat = document.querySelector('.stat-card:nth-child(3) .stat-number');
            // Update XP and Level
            currentXpElement.textContent = `${newXp} / ${getPointsNeededForLevel(newLevel)} XP`;
             currentLevelBadge.textContent = `Level ${newLevel}`;
                        // Update progress bar (re-calculate width based on new XP)
            const pointsInCurrentLevel = newXp - (newLevel > 1 ? getPointsNeededForLevel(newLevel - 1) : 0);
            const pointsToNextLevel = getPointsNeededForLevel(newLevel) - (newLevel > 1 ? getPointsNeededForLevel(newLevel - 1) : 0);
            const progressPercentage = pointsToNextLevel > 0 ? (pointsInCurrentLevel / pointsToNextLevel) * 100 : 100;
            document.querySelector('.progress-fill').style.width = `${progressPercentage}%`;
            // Update stats grid
            totalPointsStat.textContent = newXp;
            // Only increment if it was a new correct completion
            if (currentChallenge && !currentChallenge.completed && isCorrect) { // Check if it was NOT already completed AND is now correct
                completedChallengesStat.textContent = parseInt(completedChallengesStat.textContent) + 1;
                correctAnswersStat.textContent = parseInt(correctAnswersStat.textContent) + 1;
            }
                        // Update the currentChallenge object's completion status locally
            if (currentChallenge) {
                currentChallenge.completed = isCorrect; // Only mark as completed if correct
                currentChallenge.is_correct = isCorrect;
                currentChallenge.points_earned = pointsEarned;
            }
        }
        // Helper function to get points needed for a specific level (client-side mirror of PHP)
        function getPointsNeededForLevel(level) {
            if (level < 1) return 0;
            return Math.pow(level, 2) * 100; // Level 1 needs 100 XP for Level 2, Level 2 needs 400 XP for Level 3 etc.
        }
                function showResultModal(result) {
            const modal = document.getElementById('resultModal');
            const icon = document.getElementById('resultIcon');
            const title = document.getElementById('resultTitle');
            const message = document.getElementById('resultMessage');
            const explanation = document.getElementById('resultExplanation');
            const explanationText = document.getElementById('explanationText');
            const levelUpNotification = document.getElementById('levelUpNotification');
            const newLevelNumber = document.getElementById('newLevelNumber');
                        // Reset modal state
            explanation.style.display = 'none';
            levelUpNotification.style.display = 'none';
                        if (result.correct) {
                icon.innerHTML = '<i class="fas fa-check-circle"></i>';
                icon.className = 'result-icon success';
                title.textContent = 'Correct Answer! 🎉';
                message.textContent = `Congratulations! You've earned ${result.points_earned} XP points.`;
                                // Show level up notification if applicable
                if (result.leveled_up) {
                    levelUpNotification.style.display = 'block';
                    newLevelNumber.textContent = result.new_level;
                }
            } else {
                icon.innerHTML = '<i class="fas fa-times-circle"></i>';
                icon.className = 'result-icon error';
                title.textContent = 'Incorrect Answer';
                message.textContent = `The correct answer was: ${escapeHtml(result.correct_answer)}`;
            }
                        if (result.explanation) {
                explanationText.textContent = result.explanation;
                explanation.style.display = 'block';
            }
                        modal.classList.add('active');
        }
                function closeResultModal() {
            document.getElementById('resultModal').classList.remove('active');
            document.getElementById('levelUpNotification').style.display = 'none';
        }
                function showLoadingOverlay(show) {
            const overlay = document.getElementById('loadingOverlay');
            if (show) {
                overlay.classList.add('active');
            } else {
                overlay.classList.remove('active');
            }
        }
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
                    bgColor = 'var(--gradient-royal)'; /* Changed to gradient-royal */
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
                word-wrap: break-word;
                cursor: pointer;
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
                        notification.addEventListener('click', () => {
                notification.style.animation = 'slideOutRight 0.3s ease';
                setTimeout(() => {
                    if (notification.parentNode) {
                        notification.parentNode.removeChild(notification);
                    }
                }, 300);
            });
        }
                function escapeHtml(text) {
            const map = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            };
            return text.replace(/[&<>"']/g, function(m) { return map[m]; });
        }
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
        `;
        document.head.appendChild(notificationStyles);
                // Close modal when clicking outside
        document.getElementById('resultModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeResultModal();
            }
        });
                // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeResultModal();
            }
                        if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                e.preventDefault();
                runCode();
            }
        });
    </script>
</body>
</html>
