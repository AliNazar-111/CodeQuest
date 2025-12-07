<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Get user information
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

// Get selected language (default to Python)
$selectedLang = $_GET['lang'] ?? 'python3';
$currentLanguage = null;
foreach ($languages as $lang) {
    if ($lang['code'] === $selectedLang) {
        $currentLanguage = $lang;
        break;
    }
}

if (!$currentLanguage) {
    $currentLanguage = $languages[0]; // Default to first language
}

// Get practice problems for the selected language
$stmt = $conn->prepare("
    SELECT * FROM practice_problems 
    WHERE language_id = ? OR language_id IS NULL 
    ORDER BY difficulty, title
");
$stmt->execute([$currentLanguage['id']]);
$problems = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get user's submissions for this language
$stmt = $conn->prepare("
    SELECT cs.*, pp.title as problem_title 
    FROM code_submissions cs 
    LEFT JOIN practice_problems pp ON cs.problem_id = pp.id
    WHERE cs.user_id = ? AND cs.language_id = ? 
    ORDER BY cs.created_at DESC 
    LIMIT 10
");
$stmt->execute([$user['id'], $currentLanguage['id']]);
$recentSubmissions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get learning materials
$stmt = $conn->prepare("
    SELECT * FROM learning_materials 
    WHERE language_id = ? 
    ORDER BY lesson_order
");
$stmt->execute([$currentLanguage['id']]);
$learningMaterials = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Code Editor - CodeQuest</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@300;400;500;600;700&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/codemirror.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/theme/monokai.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/theme/material.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/theme/dracula.min.css">
    
    <style>
        :root {
            --primary: #6366f1;
            --primary-dark: #4f46e5;
            --primary-light: #e0e7ff;
            --primary-gradient: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            
            --secondary: #06b6d4;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --info: #3b82f6;
            
            --dark: #1e293b;
            --gray-900: #0f172a;
            --gray-800: #1e293b;
            --gray-700: #334155;
            --gray-600: #475569;
            --gray-500: #64748b;
            --gray-400: #94a3b8;
            --gray-300: #cbd5e1;
            --gray-200: #e2e8f0;
            --gray-100: #f1f5f9;
            --gray-50: #f8fafc;
            --white: #ffffff;
            
            --shadow-sm: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            
            --radius-sm: 0.375rem;
            --radius-md: 0.5rem;
            --radius-lg: 0.75rem;
            --radius-xl: 1rem;
            --radius-2xl: 1.5rem;
            
            --transition: 300ms ease-in-out;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--gray-50);
            color: var(--gray-800);
            line-height: 1.6;
            overflow-x: hidden;
        }
        
        .coding-container {
            display: flex;
            height: 100vh;
            flex-direction: column;
        }
        
        /* Header */
        .header {
            background: var(--white);
            border-bottom: 1px solid var(--gray-200);
            padding: 1rem 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            z-index: 100;
        }
        
        .logo {
            display: flex;
            align-items: center;
            text-decoration: none;
            font-weight: 800;
            font-size: 1.25rem;
            background: var(--primary-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .logo-icon {
            margin-right: 0.5rem;
            font-size: 1.5rem;
        }
        
        .header-controls {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .language-selector {
            padding: 0.5rem 1rem;
            border: 2px solid var(--gray-200);
            border-radius: var(--radius-lg);
            background: var(--white);
            font-weight: 600;
            color: var(--gray-700);
            cursor: pointer;
            transition: var(--transition);
        }
        
        .language-selector:hover {
            border-color: var(--primary);
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.5rem 1rem;
            background: var(--gray-50);
            border-radius: var(--radius-lg);
        }
        
        .user-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: var(--primary-gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        /* Main Content */
        .main-content {
            display: flex;
            flex: 1;
            overflow: hidden;
        }
        
        /* Sidebar */
        .sidebar {
            width: 300px;
            background: var(--white);
            border-right: 1px solid var(--gray-200);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        
        .sidebar-tabs {
            display: flex;
            border-bottom: 1px solid var(--gray-200);
        }
        
        .sidebar-tab {
            flex: 1;
            padding: 1rem;
            text-align: center;
            cursor: pointer;
            font-weight: 600;
            color: var(--gray-600);
            transition: var(--transition);
            border-bottom: 3px solid transparent;
        }
        
        .sidebar-tab.active {
            color: var(--primary);
            border-bottom-color: var(--primary);
            background: var(--primary-light);
        }
        
        .sidebar-content {
            flex: 1;
            overflow-y: auto;
            padding: 1rem;
        }
        
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
        }
        
        /* Learning Materials */
        .lesson-item {
            padding: 1rem;
            border: 1px solid var(--gray-200);
            border-radius: var(--radius-lg);
            margin-bottom: 1rem;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .lesson-item:hover {
            border-color: var(--primary);
            box-shadow: var(--shadow-sm);
        }
        
        .lesson-title {
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
        }
        
        .lesson-description {
            font-size: 0.9rem;
            color: var(--gray-600);
        }
        
        .lesson-difficulty {
            display: inline-block;
            padding: 0.25rem 0.5rem;
            border-radius: var(--radius-sm);
            font-size: 0.75rem;
            font-weight: 600;
            margin-top: 0.5rem;
        }
        
        .difficulty-beginner {
            background: var(--success);
            color: var(--white);
        }
        
        .difficulty-intermediate {
            background: var(--warning);
            color: var(--white);
        }
        
        .difficulty-advanced {
            background: var(--danger);
            color: var(--white);
        }
        
        /* Practice Problems */
        .problem-item {
            padding: 1rem;
            border: 1px solid var(--gray-200);
            border-radius: var(--radius-lg);
            margin-bottom: 1rem;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .problem-item:hover {
            border-color: var(--primary);
            box-shadow: var(--shadow-sm);
        }
        
        .problem-title {
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.5rem;
        }
        
        .problem-description {
            font-size: 0.9rem;
            color: var(--gray-600);
            margin-bottom: 0.5rem;
        }
        
        .problem-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .problem-points {
            font-size: 0.8rem;
            color: var(--primary);
            font-weight: 600;
        }
        
        /* Code Editor Area */
        .editor-area {
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        
        .editor-header {
            background: var(--white);
            border-bottom: 1px solid var(--gray-200);
            padding: 1rem 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .editor-title {
            font-weight: 700;
            color: var(--gray-800);
        }
        
        .editor-controls {
            display: flex;
            gap: 1rem;
            align-items: center;
        }
        
        .theme-selector {
            padding: 0.5rem;
            border: 1px solid var(--gray-200);
            border-radius: var(--radius-md);
            background: var(--white);
            font-size: 0.9rem;
        }
        
        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: var(--radius-lg);
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .btn-primary {
            background: var(--primary-gradient);
            color: var(--white);
            box-shadow: var(--shadow-sm);
        }
        
        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: var(--shadow-md);
        }
        
        .btn-secondary {
            background: var(--gray-100);
            color: var(--gray-700);
        }
        
        .btn-secondary:hover {
            background: var(--gray-200);
        }
        
        .btn-success {
            background: var(--success);
            color: var(--white);
        }
        
        .btn-success:hover {
            background: #059669;
        }
        
        /* Code Editor */
        .code-editor-container {
            flex: 1;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        
        .CodeMirror {
            height: 100% !important;
            font-family: 'JetBrains Mono', 'Courier New', monospace !important;
            font-size: 14px !important;
            line-height: 1.5 !important;
        }
        
        /* Output Panel */
        .output-panel {
            height: 300px;
            width: 940px;
            margin-left: 30px;
            margin-bottom:10px;
            background: var(--gray-900);
            color: var(--white);
            border-top: 1px solid var(--gray-200);
            display: flex;
            flex-direction: column;
        }
        
        .output-header {
            background: var(--gray-800);
            padding: 0.75rem 1rem;
            border-bottom: 1px solid var(--gray-700);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .output-title {
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .output-content {
            flex: 1;
            margin-top: 40px;
            margin-left: 12 0px;
            overflow-y: auto;
            font-family: 'JetBrains Mono', 'Courier New', monospace;
            font-size: 0.9rem;
            line-height: 1.4;

        }
        
        .output-loading {
            color: var(--warning);
        }
        
        .output-success {
            color: var(--success);
        }
        
        .output-error {
            color: var(--danger);
        }
        
        /* Problem Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            backdrop-filter: blur(4px);
        }
        
        .modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .modal-content {
            background: var(--white);
            border-radius: var(--radius-xl);
            padding: 2rem;
            max-width: 800px;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: var(--shadow-xl);
            margin: 1rem;
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--gray-200);
        }
        
        .modal-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--gray-800);
        }
        
        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            color: var(--gray-400);
            cursor: pointer;
            padding: 0.5rem;
            border-radius: var(--radius-md);
            transition: var(--transition);
        }
        
        .modal-close:hover {
            background: var(--gray-100);
            color: var(--gray-600);
        }
        
        .problem-content {
            line-height: 1.6;
        }
        
        .problem-content h3 {
            color: var(--gray-800);
            margin: 1.5rem 0 1rem 0;
        }
        
        .problem-content pre {
            background: var(--gray-100);
            padding: 1rem;
            border-radius: var(--radius-lg);
            overflow-x: auto;
            font-family: 'JetBrains Mono', monospace;
            margin: 1rem 0;
        }
        
        .problem-content code {
            background: var(--gray-100);
            padding: 0.25rem 0.5rem;
            border-radius: var(--radius-sm);
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.9rem;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: 300px;
            }
            
            .main-content {
                flex-direction: column;
            }
            
            .header {
                padding: 0.75rem 1rem;
            }
            
            .header-controls {
                gap: 0.5rem;
            }
            
            .user-info span {
                display: none;
            }
        }
        
        /* Loading Animation */
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s ease-in-out infinite;
        }
        
        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }
        
        /* Syntax highlighting for different languages */
        .language-python { color: #3776ab; }
        .language-java { color: #ed8b00; }
        .language-cpp { color: #00599c; }
        .language-javascript { color: #f7df1e; }
        .language-php { color: #777bb4; }
        .language-c { color: #a8b9cc; }
    </style>
</head>
<body>
    <div class="coding-container">
        <!-- Header -->
        <header class="header">
            <a href="dashboard.php" class="logo">
                <span class="logo-icon">🚀</span> CodeQuest
            </a>
            
            <div class="header-controls">
                <select class="language-selector" id="languageSelector" onchange="changeLanguage(this.value)">
                    <?php foreach ($languages as $lang): ?>
                        <option value="<?php echo $lang['code']; ?>" <?php echo $lang['code'] === $selectedLang ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($lang['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                
                <div class="user-info">
                    <div class="user-avatar">
                        <?php echo strtoupper(substr($user['name'], 0, 1)); ?>
                    </div>
                    <span><?php echo htmlspecialchars($user['name']); ?></span>
                </div>
            </div>
        </header>
        
        <!-- Main Content -->
        <div class="main-content">
            <!-- Sidebar -->
            <aside class="sidebar">
                <div class="sidebar-tabs">
                    <div class="sidebar-tab active" onclick="switchTab('learn')">
                        <i class="fas fa-book"></i> Learn
                    </div>
                    <div class="sidebar-tab" onclick="switchTab('practice')">
                        <i class="fas fa-code"></i> Practice
                    </div>
                    <div class="sidebar-tab" onclick="switchTab('history')">
                        <i class="fas fa-history"></i> History
                    </div>
                </div>
                
                <div class="sidebar-content">
                    <!-- Learn Tab -->
                    <div class="tab-content active" id="learn-tab">
                        <h3 style="margin-bottom: 1rem; color: var(--gray-800);">
                            <i class="fas fa-graduation-cap"></i> Learning Materials
                        </h3>
                        
                        <?php if (empty($learningMaterials)): ?>
                            <div class="lesson-item">
                                <div class="lesson-title">Getting Started with <?php echo htmlspecialchars($currentLanguage['name']); ?></div>
                                <div class="lesson-description">Learn the basics of <?php echo htmlspecialchars($currentLanguage['name']); ?> programming.</div>
                                <span class="lesson-difficulty difficulty-beginner">Beginner</span>
                            </div>
                            
                            <div class="lesson-item">
                                <div class="lesson-title">Variables and Data Types</div>
                                <div class="lesson-description">Understanding different data types and how to use variables.</div>
                                <span class="lesson-difficulty difficulty-beginner">Beginner</span>
                            </div>
                            
                            <div class="lesson-item">
                                <div class="lesson-title">Control Structures</div>
                                <div class="lesson-description">Learn about loops, conditionals, and control flow.</div>
                                <span class="lesson-difficulty difficulty-intermediate">Intermediate</span>
                            </div>
                            
                            <div class="lesson-item">
                                <div class="lesson-title">Functions and Methods</div>
                                <div class="lesson-description">Creating reusable code with functions and methods.</div>
                                <span class="lesson-difficulty difficulty-intermediate">Intermediate</span>
                            </div>
                            
                            <div class="lesson-item">
                                <div class="lesson-title">Advanced Concepts</div>
                                <div class="lesson-description">Object-oriented programming and advanced features.</div>
                                <span class="lesson-difficulty difficulty-advanced">Advanced</span>
                            </div>
                        <?php else: ?>
                            <?php foreach ($learningMaterials as $material): ?>
                                <div class="lesson-item" onclick="loadLesson(<?php echo $material['id']; ?>)">
                                    <div class="lesson-title"><?php echo htmlspecialchars($material['title']); ?></div>
                                    <div class="lesson-description"><?php echo htmlspecialchars($material['description']); ?></div>
                                    <span class="lesson-difficulty difficulty-<?php echo $material['difficulty']; ?>">
                                        <?php echo ucfirst($material['difficulty']); ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Practice Tab -->
                    <div class="tab-content" id="practice-tab">
                        <h3 style="margin-bottom: 1rem; color: var(--gray-800);">
                            <i class="fas fa-dumbbell"></i> Practice Problems
                        </h3>
                        
                        <?php if (empty($problems)): ?>
                            <div class="problem-item" onclick="loadProblem('hello-world')">
                                <div class="problem-title">Hello World</div>
                                <div class="problem-description">Write a program that prints "Hello, World!" to the console.</div>
                                <div class="problem-meta">
                                    <span class="lesson-difficulty difficulty-beginner">Beginner</span>
                                    <span class="problem-points">10 XP</span>
                                </div>
                            </div>
                            
                            <div class="problem-item" onclick="loadProblem('sum-two-numbers')">
                                <div class="problem-title">Sum of Two Numbers</div>
                                <div class="problem-description">Write a function that returns the sum of two numbers.</div>
                                <div class="problem-meta">
                                    <span class="lesson-difficulty difficulty-beginner">Beginner</span>
                                    <span class="problem-points">15 XP</span>
                                </div>
                            </div>
                            
                            <div class="problem-item" onclick="loadProblem('fibonacci')">
                                <div class="problem-title">Fibonacci Sequence</div>
                                <div class="problem-description">Generate the first n numbers in the Fibonacci sequence.</div>
                                <div class="problem-meta">
                                    <span class="lesson-difficulty difficulty-intermediate">Intermediate</span>
                                    <span class="problem-points">25 XP</span>
                                </div>
                            </div>
                            
                            <div class="problem-item" onclick="loadProblem('palindrome')">
                                <div class="problem-title">Palindrome Checker</div>
                                <div class="problem-description">Check if a given string is a palindrome.</div>
                                <div class="problem-meta">
                                    <span class="lesson-difficulty difficulty-intermediate">Intermediate</span>
                                    <span class="problem-points">20 XP</span>
                                </div>
                            </div>
                            
                            <div class="problem-item" onclick="loadProblem('binary-search')">
                                <div class="problem-title">Binary Search</div>
                                <div class="problem-description">Implement binary search algorithm to find an element in a sorted array.</div>
                                <div class="problem-meta">
                                    <span class="lesson-difficulty difficulty-advanced">Advanced</span>
                                    <span class="problem-points">40 XP</span>
                                </div>
                            </div>
                        <?php else: ?>
                            <?php foreach ($problems as $problem): ?>
                                <div class="problem-item" onclick="loadProblem('<?php echo $problem['slug']; ?>')">
                                    <div class="problem-title"><?php echo htmlspecialchars($problem['title']); ?></div>
                                    <div class="problem-description"><?php echo htmlspecialchars($problem['description']); ?></div>
                                    <div class="problem-meta">
                                        <span class="lesson-difficulty difficulty-<?php echo $problem['difficulty']; ?>">
                                            <?php echo ucfirst($problem['difficulty']); ?>
                                        </span>
                                        <span class="problem-points"><?php echo $problem['points']; ?> XP</span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    
                    <!-- History Tab -->
                    <div class="tab-content" id="history-tab">
                        <h3 style="margin-bottom: 1rem; color: var(--gray-800);">
                            <i class="fas fa-clock"></i> Recent Submissions
                        </h3>
                        
                        <?php if (empty($recentSubmissions)): ?>
                            <p style="color: var(--gray-600); text-align: center; padding: 2rem;">
                                No submissions yet. Start coding to see your history!
                            </p>
                        <?php else: ?>
                            <?php foreach ($recentSubmissions as $submission): ?>
                                <div class="problem-item" onclick="loadSubmission(<?php echo $submission['id']; ?>)">
                                    <div class="problem-title">
                                        <?php echo $submission['problem_title'] ?: 'Free Code'; ?>
                                    </div>
                                    <div class="problem-description">
                                        Status: 
                                        <span style="color: <?php echo $submission['status'] === 'success' ? 'var(--success)' : 'var(--danger)'; ?>">
                                            <?php echo ucfirst($submission['status']); ?>
                                        </span>
                                    </div>
                                    <div class="problem-meta">
                                        <span style="font-size: 0.8rem; color: var(--gray-500);">
                                            <?php echo date('M j, Y H:i', strtotime($submission['created_at'])); ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </aside>
            
            <!-- Editor Area -->
            <main class="editor-area">
                <div class="editor-header">
                    <h2 class="editor-title">
                        <i class="fas fa-code"></i> 
                        <span id="currentProblemTitle">Code Editor - <?php echo htmlspecialchars($currentLanguage['name']); ?></span>
                    </h2>
                    
                    <div class="editor-controls">
                        <select class="theme-selector" id="themeSelector" onchange="changeTheme(this.value)">
                            <option value="default">Light Theme</option>
                            <option value="monokai">Monokai</option>
                            <option value="material">Material</option>
                            <option value="dracula">Dracula</option>
                        </select>
                        
                        <button class="btn btn-secondary" onclick="clearEditor()">
                            <i class="fas fa-trash"></i> Clear
                        </button>
                        
                        <button class="btn btn-success" onclick="saveCode()">
                            <i class="fas fa-save"></i> Save
                        </button>
                        
                        <button class="btn btn-primary" onclick="runCode()" id="runButton">
                            <i class="fas fa-play"></i> Run Code
                        </button>
                    </div>
                </div>
                
                <div class="code-editor-container">
                    <textarea id="codeEditor"></textarea>
                </div>
                
                <div class="output-panel">
                    <div class="output-header">
                        <span class="output-title">
                            <i class="fas fa-terminal"></i> Output
                        </span>
                        <button class="btn btn-secondary" style="padding: 0.25rem 0.5rem; font-size: 0.8rem;" onclick="clearOutput()">
                            Clear
                        </button>
                    </div>
                    <div class="output-content" id="outputContent">
                        Welcome to CodeQuest! Write your code above and click "Run Code" to see the output.
                    </div>
                </div>
            </main>
        </div>
    </div>
    
    <!-- Problem Modal -->
    <div class="modal" id="problemModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title" id="modalTitle">Problem Title</h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="problem-content" id="modalContent">
                <!-- Problem content will be loaded here -->
            </div>
        </div>
    </div>
    
    <!-- CodeMirror Scripts -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/codemirror.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/mode/python/python.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/mode/javascript/javascript.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/mode/clike/clike.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/mode/php/php.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/addon/edit/closebrackets.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/addon/edit/matchbrackets.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/addon/selection/active-line.min.js"></script>
    
    <script>
        // Global variables
        let editor;
        let currentLanguage = '<?php echo $selectedLang; ?>';
        let currentProblem = null;
        
        // Language configurations
        const languageConfigs = {
            'python3': {
                mode: 'python',
                template: `# Welcome to Python!\n# Write your code below\n\nprint("Hello, World!")\n`,
                extension: '.py'
            },
            'java': {
                mode: 'text/x-java',
                template: `public class Main {\n    public static void main(String[] args) {\n        System.out.println("Hello, World!");\n    }\n}`,
                extension: '.java'
            },
            'cpp17': {
                mode: 'text/x-c++src',
                template: `#include <iostream>\nusing namespace std;\n\nint main() {\n    cout << "Hello, World!" << endl;\n    return 0;\n}`,
                extension: '.cpp'
            },
            'c': {
                mode: 'text/x-csrc',
                template: `#include <stdio.h>\n\nint main() {\n    printf("Hello, World!\\n");\n    return 0;\n}`,
                extension: '.c'
            },
            'javascript': {
                mode: 'javascript',
                template: `// Welcome to JavaScript!\n// Write your code below\n\nconsole.log("Hello, World!");`,
                extension: '.js'
            },
            'php': {
                mode: 'php',
                template: `<?php\n// Welcome to PHP!\n// Write your code below\n\necho "Hello, World!";\n?>`,
                extension: '.php'
            }
        };
        
        // Problem templates
        const problemTemplates = {
            'hello-world': {
                title: 'Hello World',
                content: `
                    <h3>Problem Description</h3>
                    <p>Write a program that prints "Hello, World!" to the console.</p>
                    
                    <h3>Expected Output</h3>
                    <pre>Hello, World!</pre>
                    
                    <h3>Hints</h3>
                    <ul>
                        <li>Use the appropriate print/output function for your chosen language</li>
                        <li>Make sure the output matches exactly (case-sensitive)</li>
                    </ul>
                `,
                template: {
                    'python3': 'print("Hello, World!")',
                    'java': 'public class Main {\n    public static void main(String[] args) {\n        System.out.println("Hello, World!");\n    }\n}',
                    'cpp17': '#include <iostream>\nusing namespace std;\n\nint main() {\n    cout << "Hello, World!" << endl;\n    return 0;\n}',
                    'c': '#include <stdio.h>\n\nint main() {\n    printf("Hello, World!\\n");\n    return 0;\n}',
                    'javascript': 'console.log("Hello, World!");'
                }
            },
            'sum-two-numbers': {
                title: 'Sum of Two Numbers',
                content: `
                    <h3>Problem Description</h3>
                    <p>Write a function that takes two numbers as input and returns their sum.</p>
                    
                    <h3>Example</h3>
                    <pre>Input: 5, 3
Output: 8</pre>
                    
                    <h3>Requirements</h3>
                    <ul>
                        <li>Create a function named <code>add</code> or <code>sum</code></li>
                        <li>The function should accept two parameters</li>
                        <li>Return the sum of the two numbers</li>
                        <li>Test your function with the example values</li>
                    </ul>
                `,
                template: {
                    'python3': 'def add(a, b):\n    return a + b\n\n# Test your function\nresult = add(5, 3)\nprint(result)',
                    'java': 'public class Main {\n    public static int add(int a, int b) {\n        return a + b;\n    }\n    \n    public static void main(String[] args) {\n        int result = add(5, 3);\n        System.out.println(result);\n    }\n}',
                    'cpp17': '#include <iostream>\nusing namespace std;\n\nint add(int a, int b) {\n    return a + b;\n}\n\nint main() {\n    int result = add(5, 3);\n    cout << result << endl;\n    return 0;\n}',
                    'c': '#include <stdio.h>\n\nint add(int a, int b) {\n    return a + b;\n}\n\nint main() {\n    int result = add(5, 3);\n    printf("%d\\n", result);\n    return 0;\n}',
                    'javascript': 'function add(a, b) {\n    return a + b;\n}\n\n// Test your function\nconst result = add(5, 3);\nconsole.log(result);'                }
            },
            'fibonacci': {
                title: 'Fibonacci Sequence',
                content: `
                    <h3>Problem Description</h3>
                    <p>Generate the first n numbers in the Fibonacci sequence.</p>
                    
                    <h3>What is Fibonacci?</h3>
                    <p>The Fibonacci sequence starts with 0 and 1, and each subsequent number is the sum of the previous two numbers.</p>
                    <p>Sequence: 0, 1, 1, 2, 3, 5, 8, 13, 21, 34, ...</p>
                    
                    <h3>Example</h3>
                    <pre>Input: n = 5
Output: [0, 1, 1, 2, 3]</pre>
                    
                    <h3>Requirements</h3>
                    <ul>
                        <li>Write a function that generates the first n Fibonacci numbers</li>
                        <li>Return the result as a list/array</li>
                        <li>Handle edge cases (n = 0, n = 1)</li>
                    </ul>
                `,
                template: {
                    'python3': 'def fibonacci(n):\n    if n <= 0:\n        return []\n    elif n == 1:\n        return [0]\n    elif n == 2:\n        return [0, 1]\n    \n    fib = [0, 1]\n    for i in range(2, n):\n        fib.append(fib[i-1] + fib[i-2])\n    \n    return fib\n\n# Test your function\nresult = fibonacci(5)\nprint(result)',
                    'java': 'import java.util.*;\n\npublic class Main {\n    public static List<Integer> fibonacci(int n) {\n        List<Integer> fib = new ArrayList<>();\n        if (n <= 0) return fib;\n        \n        fib.add(0);\n        if (n > 1) fib.add(1);\n        \n        for (int i = 2; i < n; i++) {\n            fib.add(fib.get(i-1) + fib.get(i-2));\n        }\n        \n        return fib;\n    }\n    \n    public static void main(String[] args) {\n        List<Integer> result = fibonacci(5);\n        System.out.println(result);\n    }\n}',
                    'cpp17': '#include <iostream>\n#include <vector>\nusing namespace std;\n\nvector<int> fibonacci(int n) {\n    vector<int> fib;\n    if (n <= 0) return fib;\n    \n    fib.push_back(0);\n    if (n > 1) fib.push_back(1);\n    \n    for (int i = 2; i < n; i++) {\n        fib.push_back(fib[i-1] + fib[i-2]);\n    }\n    \n    return fib;\n}\n\nint main() {\n    vector<int> result = fibonacci(5);\n    for (int num : result) {\n        cout << num << " ";\n    }\n    cout << endl;\n    return 0;\n}',
                    'javascript': 'function fibonacci(n) {\n    if (n <= 0) return [];\n    if (n === 1) return [0];\n    if (n === 2) return [0, 1];\n    \n    const fib = [0, 1];\n    for (let i = 2; i < n; i++) {\n        fib.push(fib[i-1] + fib[i-2]);\n    }\n    \n    return fib;\n}\n\n// Test your function\nconst result = fibonacci(5);\nconsole.log(result);'
                }
            },
            'palindrome': {
                title: 'Palindrome Checker',
                content: `
                    <h3>Problem Description</h3>
                    <p>Write a function to check if a given string is a palindrome.</p>
                    
                    <h3>What is a Palindrome?</h3>
                    <p>A palindrome is a word, phrase, or sequence that reads the same backward as forward.</p>
                    
                    <h3>Examples</h3>
                    <pre>Input: "racecar"
Output: true

Input: "hello"
Output: false

Input: "A man a plan a canal Panama"
Output: true (ignoring spaces and case)</pre>
                    
                    <h3>Requirements</h3>
                    <ul>
                        <li>Function should be case-insensitive</li>
                        <li>Ignore spaces and punctuation</li>
                        <li>Return true if palindrome, false otherwise</li>
                    </ul>
                `,
                template: {
                    'python3': 'def is_palindrome(s):\n    # Remove spaces and convert to lowercase\n    cleaned = "".join(s.split()).lower()\n    \n    # Check if string equals its reverse\n    return cleaned == cleaned[::-1]\n\n# Test your function\nprint(is_palindrome("racecar"))  # True\nprint(is_palindrome("hello"))    # False\nprint(is_palindrome("A man a plan a canal Panama"))  # True',
                    'java': 'public class Main {\n    public static boolean isPalindrome(String s) {\n        // Remove spaces and convert to lowercase\n        String cleaned = s.replaceAll("\\\\s+", "").toLowerCase();\n        \n        // Check if string equals its reverse\n        String reversed = new StringBuilder(cleaned).reverse().toString();\n        return cleaned.equals(reversed);\n    }\n    \n    public static void main(String[] args) {\n        System.out.println(isPalindrome("racecar"));  // true\n        System.out.println(isPalindrome("hello"));    // false\n    }\n}',
                    'javascript': 'function isPalindrome(s) {\n    // Remove spaces and convert to lowercase\n    const cleaned = s.replace(/\\s+/g, "").toLowerCase();\n    \n    // Check if string equals its reverse\n    return cleaned === cleaned.split("").reverse().join("");\n}\n\n// Test your function\nconsole.log(isPalindrome("racecar"));  // true\nconsole.log(isPalindrome("hello"));    // false\nconsole.log(isPalindrome("A man a plan a canal Panama"));  // true'
                }
            },
            'binary-search': {
                title: 'Binary Search',
                content: `
                    <h3>Problem Description</h3>
                    <p>Implement the binary search algorithm to find an element in a sorted array.</p>
                    
                    <h3>How Binary Search Works</h3>
                    <p>Binary search works by repeatedly dividing the search interval in half. If the target value is less than the middle element, search the left half; otherwise, search the right half.</p>
                    
                    <h3>Example</h3>
                    <pre>Array: [1, 3, 5, 7, 9, 11, 13, 15]
Target: 7
Output: 3 (index of element 7)</pre>
                    
                    <h3>Requirements</h3>
                    <ul>
                        <li>Function should take a sorted array and target value</li>
                        <li>Return the index of the target if found</li>
                        <li>Return -1 if target is not found</li>
                        <li>Time complexity should be O(log n)</li>
                    </ul>
                `,
                template: {
                    'python3': 'def binary_search(arr, target):\n    left, right = 0, len(arr) - 1\n    \n    while left <= right:\n        mid = (left + right) // 2\n        \n        if arr[mid] == target:\n            return mid\n        elif arr[mid] < target:\n            left = mid + 1\n        else:\n            right = mid - 1\n    \n    return -1\n\n# Test your function\narr = [1, 3, 5, 7, 9, 11, 13, 15]\nresult = binary_search(arr, 7)\nprint(f"Index of 7: {result}")  # Should print 3',
                    'java': 'public class Main {\n    public static int binarySearch(int[] arr, int target) {\n        int left = 0, right = arr.length - 1;\n        \n        while (left <= right) {\n            int mid = left + (right - left) / 2;\n            \n            if (arr[mid] == target) {\n                return mid;\n            } else if (arr[mid] < target) {\n                left = mid + 1;\n            } else {\n                right = mid - 1;\n            }\n        }\n        \n        return -1;\n    }\n    \n    public static void main(String[] args) {\n        int[] arr = {1, 3, 5, 7, 9, 11, 13, 15};\n        int result = binarySearch(arr, 7);\n        System.out.println("Index of 7: " + result);  // Should print 3\n    }\n}',
                    'javascript': 'function binarySearch(arr, target) {\n    let left = 0, right = arr.length - 1;\n    \n    while (left <= right) {\n        const mid = Math.floor((left + right) / 2);\n        \n        if (arr[mid] === target) {\n            return mid;\n        } else if (arr[mid] < target) {\n            left = mid + 1;\n        } else {\n            right = mid - 1;\n        }\n    }\n    \n    return -1;\n}\n\n// Test your function\nconst arr = [1, 3, 5, 7, 9, 11, 13, 15];\nconst result = binarySearch(arr, 7);\nconsole.log(`Index of 7: ${result}`);  // Should print 3'
                }
            }
        };
        
        // Initialize CodeMirror editor
        document.addEventListener('DOMContentLoaded', function() {
            editor = CodeMirror.fromTextArea(document.getElementById('codeEditor'), {
                lineNumbers: true,
                mode: languageConfigs[currentLanguage].mode,
                theme: 'default',
                autoCloseBrackets: true,
                matchBrackets: true,
                styleActiveLine: true,
                indentUnit: 4,
                lineWrapping: true,
                extraKeys: {
                    "Ctrl-Enter": runCode,
                    "Cmd-Enter": runCode,
                    "F5": runCode
                }
            });
            
            // Set initial template
            editor.setValue(languageConfigs[currentLanguage].template);
            
            // Auto-resize editor
            editor.setSize(null, "100%");
        });
        
        // Switch sidebar tabs
        function switchTab(tabName) {
            // Remove active class from all tabs and contents
            document.querySelectorAll('.sidebar-tab').forEach(tab => tab.classList.remove('active'));
            document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
            
            // Add active class to selected tab and content
            event.target.classList.add('active');
            document.getElementById(tabName + '-tab').classList.add('active');
        }
        
        // Change programming language
        function changeLanguage(langCode) {
            if (confirm('Changing language will clear your current code. Continue?')) {
                window.location.href = `coding.php?lang=${langCode}`;
            } else {
                // Reset selector to current language
                document.getElementById('languageSelector').value = currentLanguage;
            }
        }
        
        // Change editor theme
        function changeTheme(theme) {
            editor.setOption('theme', theme);
        }
        
        // Clear editor
        function clearEditor() {
            if (confirm('Are you sure you want to clear the editor?')) {
                editor.setValue(languageConfigs[currentLanguage].template);
            }
        }
        
        // Clear output
        function clearOutput() {
            document.getElementById('outputContent').textContent = '';
        }
        
        // Save code
        function saveCode() {
            const code = editor.getValue();
            const filename = `code_${Date.now()}${languageConfigs[currentLanguage].extension}`;
            
            // Create blob and download
            const blob = new Blob([code], { type: 'text/plain' });
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.URL.revokeObjectURL(url);
        }
        
        // Run code
        async function runCode() {
            const code = editor.getValue().trim();
            if (!code) {
                alert('Please write some code first!');
                return;
            }
            
            const runButton = document.getElementById('runButton');
            const outputContent = document.getElementById('outputContent');
            
            // Show loading state
            runButton.innerHTML = '<div class="loading"></div> Running...';
            runButton.disabled = true;
            outputContent.innerHTML = '<span class="output-loading">Executing code...</span>';
            
            try {
                const response = await fetch('api/execute-code.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        code: code,
                        language: currentLanguage,
                        problem_id: currentProblem
                    })
                });
                
                const result = await response.json();
                
                if (result.success) {
                    outputContent.innerHTML = `<span class="output-success">✓ Execution completed</span>\n\n${result.output}`;
                    
                    // If it's a problem submission, show additional feedback
                    if (result.test_results) {
                        outputContent.innerHTML += `\n\n<span class="output-info">Test Results:</span>\n${result.test_results}`;
                    }
                } else {
                    outputContent.innerHTML = `<span class="output-error">✗ Execution failed</span>\n\n${result.error}`;
                }
            } catch (error) {
                outputContent.innerHTML = `<span class="output-error">✗ Network error</span>\n\nFailed to execute code. Please try again.`;
                console.error('Error:', error);
            } finally {
                // Reset button state
                runButton.innerHTML = '<i class="fas fa-play"></i> Run Code';
                runButton.disabled = false;
            }
        }
        
        // Load problem
        function loadProblem(problemSlug) {
            currentProblem = problemSlug;
            const problem = problemTemplates[problemSlug];
            
            if (problem) {
                // Update editor title
                document.getElementById('currentProblemTitle').textContent = `Problem: ${problem.title}`;
                
                // Load problem template if available
                if (problem.template && problem.template[currentLanguage]) {
                    if (confirm('Load problem template? This will replace your current code.')) {
                        editor.setValue(problem.template[currentLanguage]);
                    }
                }
                
                // Show problem modal
                document.getElementById('modalTitle').textContent = problem.title;
                document.getElementById('modalContent').innerHTML = problem.content;
                document.getElementById('problemModal').classList.add('active');
            }
        }
        
        // Load lesson
        function loadLesson(lessonId) {
            // This would typically load lesson content from the database
            alert('Lesson loading functionality will be implemented with database integration.');
        }
        
        // Load submission
        function loadSubmission(submissionId) {
            // This would typically load previous submission from the database
            alert('Submission loading functionality will be implemented with database integration.');
        }
        
        // Close modal
        function closeModal() {
            document.getElementById('problemModal').classList.remove('active');
        }
        
        // Close modal when clicking outside
        document.getElementById('problemModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Escape to close modal
            if (e.key === 'Escape') {
                closeModal();
            }
            
            // Ctrl/Cmd + S to save
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                e.preventDefault();
                saveCode();
            }
        });
        
        // Auto-save functionality (optional)
        let autoSaveTimer;
        editor.on('change', function() {
            clearTimeout(autoSaveTimer);
            autoSaveTimer = setTimeout(function() {
                // Auto-save to localStorage
                localStorage.setItem(`codequest_${currentLanguage}`, editor.getValue());
            }, 2000);
        });
        
        // Load auto-saved code on page load
        window.addEventListener('load', function() {
            const savedCode = localStorage.getItem(`codequest_${currentLanguage}`);
            if (savedCode && savedCode !== languageConfigs[currentLanguage].template) {
                if (confirm('Found auto-saved code. Would you like to restore it?')) {
                    editor.setValue(savedCode);
                }
            }
        });
    </script>
</body>
</html>
