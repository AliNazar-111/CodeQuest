<?php
session_start();
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Get user information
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

$selectedLang = $_GET['lang'] ?? 'python3';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Code Compiler - CodeQuest</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@300;400;500;600;700&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/codemirror.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/theme/monokai.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/theme/material.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/theme/dracula.min.css">
    
    <style>
        :root {
            /* Primary Colors - Royal Blue/Purple */
            --primary: #6366f1;
            --primary-dark: #4f46e5;
            --primary-light: #e0e7ff;
            --royal-gradient: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            
            /* Secondary Colors - Teal/Cyan */
            --secondary: #06b6d4;
            --secondary-dark: #0891b2;
            --secondary-light: #cffafe;

            /* Status Colors */
            --success: #10b981; /* Green */
            --success-light: #d1fae5;
            --warning: #f59e0b; /* Amber */
            --warning-light: #fef3c7;
            --danger: #ef4444; /* Red */
            --danger-light: #fee2e2;
            --info: #3b82f6; /* Blue */
            
            /* Grayscale Palette */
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
            
            /* Shadows */
            --shadow-sm: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            --shadow-2xl: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            
            /* Border Radii */
            --radius-sm: 0.375rem;
            --radius-md: 0.5rem;
            --radius-lg: 0.75rem;
            --radius-xl: 1rem;
            --radius-2xl: 1.5rem;
            --radius-3xl: 2rem;
            
            /* Transitions */
            --transition: 300ms ease-in-out;

            /* Additional Gradients for variety */
            --emerald-gradient: linear-gradient(135deg, #10b981 0%, #059669 100%);
            --fire-gradient: linear-gradient(135deg, #ef4444 0%, #f97316 100%);
            --ocean-gradient: linear-gradient(135deg, #0ea5e9 0%, #06b6d4 100%);
            --aurora-gradient: linear-gradient(135deg, #a855f7 0%, #d946ef 100%);
            --cosmic-gradient: linear-gradient(135deg, #6d28d9 0%, #4c1d95 100%);
            --amber-gradient: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%);
            --sunset-gradient: linear-gradient(135deg, #f97316 0%, #ef4444 100%);
            --lavender-gradient: linear-gradient(135deg, #a78bfa 0%, #c084fc 100%);
            --midnight-gradient: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);
            --rose-gradient: linear-gradient(135deg, #f43f5e 0%, #ec4899 100%);
            --sky-gradient: linear-gradient(135deg, #38bdf8 0%, #0ea5e9 100%);
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: linear-gradient(135deg, var(--gray-50) 0%, var(--gray-200) 100%); /* Subtle gradient background */
            color: var(--gray-800);
            min-height: 100vh;
            overflow-x: hidden;
        }
        
        .compiler-container {
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }
        
        /* Header */
        .header {
            background: var(--white);
            box-shadow: var(--shadow-xl); /* Stronger shadow */
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
            backdrop-filter: blur(8px); /* Glassmorphism */
            background-color: rgba(255, 255, 255, 0.8); /* Semi-transparent background */
        }
        
        .logo {
            display: flex;
            align-items: center;
            text-decoration: none;
            font-weight: 800;
            font-size: 1.5rem;
            background: var(--royal-gradient); /* Use royal gradient */
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .logo-icon {
            margin-right: 0.75rem;
            font-size: 2rem;
            filter: drop-shadow(0 4px 8px rgba(99, 102, 241, 0.4)); /* Enhanced shadow for icon */
        }
        
        .header-actions {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .btn {
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: var(--radius-lg);
            font-weight: 600;
            cursor: pointer;
            transition: all var(--transition); /* Smooth transition for all properties */
            display: flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
            font-size: 0.9rem;
            position: relative;
            overflow: hidden; /* For ripple effect */
        }
        
        .btn-primary {
            background: var(--royal-gradient); /* Use royal gradient */
            color: var(--white);
            box-shadow: 0 4px 15px rgba(99, 102, 241, 0.4); /* Deeper shadow */
        }
        
        .btn-secondary {
            background: var(--gray-100);
            color: var(--gray-700);
            border: 1px solid var(--gray-300);
        }
        
        .btn:hover {
            transform: translateY(-3px); /* More pronounced lift */
            box-shadow: 0 8px 20px rgba(99, 102, 241, 0.5); /* Even deeper shadow on hover */
        }
        
        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
            box-shadow: var(--shadow-sm);
        }

        /* Ripple effect for buttons */
        .btn::after {
            content: '';
            position: absolute;
            border-radius: 50%;
            background-color: rgba(255, 255, 255, 0.3);
            width: 100px;
            height: 100px;
            margin-top: -50px;
            margin-left: -50px;
            opacity: 0;
            transition: all 0.7s ease-out;
            transform: scale(0);
        }

        .btn:active::after {
            transform: scale(1);
            opacity: 1;
            transition: 0s;
        }
        
        /* Main Content */
        .main-content {
            flex: 1;
            display: flex;
            padding: 1.5rem; /* Slightly more padding */
            gap: 1.5rem; /* Slightly more gap */
        }
        
        /* Sidebar */
        .sidebar {
            width: 320px;
            background: var(--white);
            border-radius: var(--radius-2xl);
            padding: 1.5rem;
            box-shadow: var(--shadow-xl); /* Stronger shadow */
            height: fit-content;
            backdrop-filter: blur(8px); /* Glassmorphism */
            background-color: rgba(255, 255, 255, 0.8); /* Semi-transparent background */
            border: 1px solid rgba(255, 255, 255, 0.2); /* Subtle border */
        }
        
        .sidebar-section {
            margin-bottom: 2rem;
        }
        
        .sidebar-title {
            font-size: 1.2rem; /* Slightly larger */
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.75rem; /* More space for icon */
            background: var(--royal-gradient); /* Gradient for title */
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .language-selector {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid var(--gray-300); /* Stronger border */
            border-radius: var(--radius-lg);
            font-size: 1rem;
            background: var(--white);
            cursor: pointer;
            transition: all var(--transition);
            appearance: none; /* Remove default arrow */
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='currentColor'%3E%3Cpath fill-rule='evenodd' d='M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z' clip-rule='evenodd' /%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 0.75rem center;
            background-size: 1.5em 1.5em;
        }
        
        .language-selector:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.2); /* More prominent focus ring */
        }
        
        .template-btn {
            width: 100%;
            padding: 1rem;
            margin-bottom: 0.75rem;
            background: var(--gray-50);
            border: 1px solid var(--gray-200);
            border-radius: var(--radius-lg);
            text-align: left;
            cursor: pointer;
            transition: all var(--transition);
            box-shadow: var(--shadow-sm); /* Subtle shadow */
        }
        
        .template-btn:hover {
            background: var(--primary-light);
            border-color: var(--primary);
            transform: translateY(-2px); /* Lift effect */
            box-shadow: var(--shadow-md); /* Deeper shadow on hover */
        }
        
        .template-btn strong {
            display: block;
            color: var(--gray-800);
            margin-bottom: 0.25rem;
            font-weight: 600;
        }
        
        .template-btn small {
            color: var(--gray-600);
            font-size: 0.85rem;
        }
        
        /* Editor Area */
        .editor-area {
            flex: 1;
            display: flex;
            flex-direction: column;
            gap: 1.5rem; /* Consistent gap */
        }
        
        .editor-header {
            background: var(--white);
            border-radius: var(--radius-2xl); /* Larger radius */
            padding: 1rem 1.5rem;
            box-shadow: var(--shadow-xl); /* Stronger shadow */
            display: flex;
            justify-content: space-between;
            align-items: center;
            backdrop-filter: blur(8px); /* Glassmorphism */
            background-color: rgba(255, 255, 255, 0.8); /* Semi-transparent background */
            border: 1px solid rgba(255, 255, 255, 0.2); /* Subtle border */
        }
        
        .editor-title {
            font-size: 1.35rem; /* Slightly larger */
            font-weight: 700;
            color: var(--gray-800);
            display: flex;
            align-items: center;
            gap: 0.75rem;
            background: var(--royal-gradient); /* Gradient for title */
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .editor-actions {
            display: flex;
            gap: 0.75rem;
        }
        
        .theme-selector {
            padding: 0.5rem 1rem; /* More padding */
            border: 1px solid var(--gray-300);
            border-radius: var(--radius-md);
            background: var(--white);
            font-size: 0.9rem;
            cursor: pointer;
            transition: all var(--transition);
            appearance: none; /* Remove default arrow */
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='currentColor'%3E%3Cpath fill-rule='evenodd' d='M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z' clip-rule='evenodd' /%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 0.75rem center;
            background-size: 1.5em 1.5em;
        }

        .theme-selector:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
        }
        
        .editor-container {
            background: var(--white);
            border-radius: var(--radius-2xl); /* Larger radius */
            box-shadow: var(--shadow-xl); /* Stronger shadow */
            overflow: hidden;
            flex: 1;
            display: flex;
            flex-direction: column;
            border: 1px solid rgba(255, 255, 255, 0.2); /* Subtle border */
        }
        
        .editor-tabs {
            background: var(--gray-100); /* Lighter background for tabs */
            padding: 0.5rem 1rem;
            border-bottom: 1px solid var(--gray-200);
            display: flex;
            gap: 0.5rem;
        }
        
        .editor-tab {
            padding: 0.5rem 1rem;
            background: var(--white);
            border: 1px solid var(--gray-200);
            border-radius: var(--radius-lg);
            cursor: pointer;
            font-weight: 600;
            color: var(--gray-600);
            transition: all var(--transition);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            box-shadow: var(--shadow-sm);
        }
        
        .editor-tab.active {
            background: var(--primary);
            color: var(--white);
            border-color: var(--primary);
            box-shadow: var(--shadow-md);
            transform: translateY(-1px);
        }
        
        .code-editor {
            flex: 1;
            min-height: 400px;
        }
        
        .CodeMirror {
            height: 100% !important;
            font-size: 14px !important;
            font-family: 'JetBrains Mono', 'Fira Code', 'Monaco', 'Menlo', monospace !important;
            line-height: 1.5 !important;
        }
        
        /* Output Area */
        .output-area {
            width: 400px;
            display: flex;
            flex-direction: column;
            gap: 1.5rem; /* Consistent gap */
        }
        
        .output-container {
            background: var(--white);
            border-radius: var(--radius-2xl); /* Larger radius */
            box-shadow: var(--shadow-xl); /* Stronger shadow */
            overflow: hidden;
            flex: 1;
            display: flex;
            flex-direction: column;
            border: 1px solid rgba(255, 255, 255, 0.2); /* Subtle border */
        }
        
        .output-header {
            background: var(--gray-800); /* Dark header */
            color: var(--white);
            padding: 1rem 1.5rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        
        .output-title {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .output-content {
            padding: 1.5rem;
            min-height: 650px;
            font-family: 'JetBrains Mono', 'Fira Code', 'Monaco', 'Menlo', monospace;
            font-size: 14px;
            background: var(--gray-900); /* Dark background for output */
            color: var(--gray-100);
            white-space: pre-wrap;
            overflow-y: auto;
            line-height: 1.5;
        }
        
        .input-area {
            background: var(--white);
            border-radius: var(--radius-2xl); /* Larger radius */
            box-shadow: var(--shadow-xl); /* Stronger shadow */
            padding: 1.5rem;
            backdrop-filter: blur(8px); /* Glassmorphism */
            background-color: rgba(255, 255, 255, 0.8); /* Semi-transparent background */
            border: 1px solid rgba(255, 255, 255, 0.2); /* Subtle border */
        }
        
        .input-label {
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .input-field {
            width: 100%;
            min-height: 100px;
            padding: 1rem;
            border: 2px solid var(--gray-300); /* Stronger border */
            border-radius: var(--radius-lg);
            font-family: 'JetBrains Mono', 'Fira Code', 'Monaco', 'Menlo', monospace;
            font-size: 14px;
            resize: vertical;
            transition: all var(--transition);
            background: var(--gray-50); /* Slightly off-white background */
            color: var(--gray-800);
        }
        
        .input-field:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.2); /* More prominent focus ring */
        }
        
        /* Status indicators */
        .status-success {
            color: var(--success);
        }
        
        .status-error {
            color: var(--danger);
        }
        
        .status-warning {
            color: var(--warning);
        }
        
        .status-info {
            color: var(--info);
        }
        
        /* Loading States */
        .loading {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            color: var(--primary);
        }
        
        .spinner {
            width: 20px;
            height: 20px;
            border: 2px solid var(--primary-light);
            border-top: 2px solid var(--primary);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* API Status */
        .api-status {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.85rem;
            padding: 0.75rem 1.25rem; /* More padding */
            background: var(--gray-50);
            border-radius: var(--radius-xl); /* Larger radius */
            margin-bottom: 1.5rem; /* More space */
            box-shadow: var(--shadow-sm);
            font-weight: 600;
        }
        
        .api-status.online {
            background: var(--success-light);
            color: var(--success);
            border: 1px solid var(--success);
        }
        
        .api-status.offline {
            background: var(--danger);
            color: var(--white);
            border: 1px solid var(--danger);
        }
        
        /* Responsive */
        @media (max-width: 1200px) {
            .main-content {
                flex-direction: column;
            }
            
            .sidebar {
                width: 100%;
                order: 2;
            }
            
            .output-area {
                width: 100%;
                order: 3;
            }
            
            .editor-area {
                order: 1;
            }
        }
        
        @media (max-width: 768px) {
            .main-content {
                padding: 0.5rem;
            }
            
            .header {
                padding: 1rem;
                flex-direction: column;
                gap: 1rem;
            }
            
            .header-actions {
                flex-wrap: wrap;
                justify-content: center;
            }
            
            .sidebar {
                padding: 1rem;
            }
        }
        
        /* Notification styles */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 1rem 1.5rem;
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-xl);
            z-index: 1000;
            display: flex;
            align-items: center;
            font-weight: 600;
            max-width: 400px;
            animation: slideInRight 0.3s ease;
            cursor: pointer;
            word-wrap: break-word;
        }
        
        .notification.success {
            background: var(--success);
            color: var(--white);
        }
        
        .notification.error {
            background: var(--danger);
            color: var(--white);
        }
        
        .notification.warning {
            background: var(--warning);
            color: var(--white);
        }
        
        .notification.info {
            background: var(--primary);
            color: var(--white);
        }
        
        @keyframes slideInRight {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        
        @keyframes slideOutRight {
            from { transform: translateX(0); opacity: 1; }
            to { transform: translateX(100%); opacity: 0; }
        }
    </style>
</head>
<body>
    <div class="compiler-container">
        <!-- Header -->
        <header class="header">
            <a href="dashboard.php" class="logo">
                <span class="logo-icon">🚀</span> Compiler
            </a>
            
            <div class="header-actions">
                <button class="btn btn-secondary" onclick="saveCode()">
                    <i class="fas fa-save"></i> Save
                </button>
                <button class="btn btn-secondary" onclick="shareCode()">
                    <i class="fas fa-share"></i> Share
                </button>
                <a href="coding.php" class="btn btn-secondary">
                    <i class="fas fa-book"></i> Learn
                </a>
                <a href="dashboard.php" class="btn btn-primary">
                    <i class="fas fa-home"></i> Dashboard
                </a>
            </div>
        </header>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Sidebar -->
            <aside class="sidebar">
                <div class="api-status online" id="apiStatus">
                    <i class="fas fa-circle"></i> JDoodle API Connected
                </div>
                
                <div class="sidebar-section">
                    <h3 class="sidebar-title">
                        <i class="fas fa-code"></i> Language
                    </h3>
                    <select class="language-selector" id="languageSelector" onchange="changeLanguage()">
                        <?php foreach ($languages as $language): ?>
                        <option value="<?php echo $language['code']; ?>" <?php echo $selectedLang === $language['code'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($language['name']); ?> (<?php echo $language['version']; ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="sidebar-section">
                    <h3 class="sidebar-title">
                        <i class="fas fa-file-code"></i> Code Templates
                    </h3>
                    <button class="template-btn" onclick="loadTemplate('hello-world')">
                        <strong>Hello World</strong>
                        <small>Basic program structure</small>
                    </button>
                    <button class="template-btn" onclick="loadTemplate('input-output')">
                        <strong>Input/Output</strong>
                        <small>Read user input and display output</small>
                    </button>
                    <button class="template-btn" onclick="loadTemplate('loops')">
                        <strong>Loops Example</strong>
                        <small>For and while loop examples</small>
                    </button>
                    <button class="template-btn" onclick="loadTemplate('functions')">
                        <strong>Functions</strong>
                        <small>Function definition and usage</small>
                    </button>
                    <button class="template-btn" onclick="loadTemplate('data-structures')">
                        <strong>Data Structures</strong>
                        <small>Arrays, lists, and objects</small>
                    </button>
                </div>
                
                <div class="sidebar-section">
                    <h3 class="sidebar-title">
                        <i class="fas fa-info-circle"></i> Info
                    </h3>
                    <div style="font-size: 0.9rem; color: var(--gray-600); line-height: 1.6;">
                        <p><strong>Shortcuts:</strong></p>
                        <p>• Ctrl+Enter: Run Code</p>
                        <p>• Ctrl+S: Save</p>
                        <p>• Ctrl+/: Comment</p>
                        <p>• Tab: Auto-complete</p>
                        <br>
                    </div>
                </div>
            </aside>
            
            <!-- Editor Area -->
            <div class="editor-area">
                <div class="editor-header">
                    <h2 class="editor-title">
                        <i class="fas fa-code"></i> Code Editor
                    </h2>
                    <div class="editor-actions">
                        <select class="theme-selector" id="themeSelector" onchange="changeTheme(this.value)">
                            <option value="default">Light Theme</option>
                            <option value="monokai">Monokai</option>
                            <option value="material">Material</option>
                            <option value="dracula">Dracula</option>
                        </select>
                        
                        <button class="btn btn-secondary" onclick="formatCode()">
                            <i class="fas fa-magic"></i> Format
                        </button>
                        <button class="btn btn-primary" onclick="runCode()" id="runBtn">
                            <i class="fas fa-play"></i> Run Code
                        </button>
                    </div>
                </div>
                
                <div class="editor-container">
                    <div class="editor-tabs">
                        <div class="editor-tab active" onclick="switchTab('code')">
                            <i class="fas fa-code"></i> 
                            <span id="tabFileName">main.py</span>
                        </div>
                    </div>
                    <div class="code-editor">
                        <textarea id="codeEditor"># Welcome to CodeQuest Compiler!# Powered by JDoodle API for real-time code executionprint("Hello, World!")print("Welcome to your coding journey!")# Try some basic operationsname = input("What's your name? ")print(f"Hello, {name}! Ready to code?")# Example: Simple calculatornum1 = 10num2 = 20result = num1 + num2print(f"The sum of {num1} and {num2} is {result}")# Let's explore more!print("This compiler supports multiple languages!")print("Try switching languages from the sidebar.")</textarea>
                    </div>
                </div>
            </div>
            
            <!-- Output Area -->
            <div class="output-area">
                <div class="output-container">
                    <div class="output-header">
                        <div class="output-title">
                            <i class="fas fa-terminal"></i> Output
                        </div>
                        <span id="executionStatus" class="status-info">Ready</span>
                    </div>
                    <div class="output-content" id="outputContent">Welcome to CodeQuest Compiler!Powered by JDoodle API for secure, real-time code execution.Click "Run Code" to execute your program.Ready to start coding? 🚀Supported Languages:• Python 3• Java• C++• C• JavaScript (Node.js)• PHP
Happy coding! 💻</div>
                </div>
                
                <div class="input-area">
                    <div class="input-label">
                        <i class="fas fa-keyboard"></i> Input (stdin)
                    </div>
                    <textarea class="input-field" id="inputField" placeholder="Enter input for your program here...Each line will be sent as separate input to your program.Example:Alice25New York"></textarea>
                </div>
            </div>
        </main>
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
        let editor;
        let currentLanguage = '<?php echo $selectedLang; ?>';
        
        // JDoodle language mappings
        const jdoodleLanguages = {
            'python3': 'python3',
            'java': 'java',
            'cpp17': 'cpp17',
            'c': 'c',
            'javascript': 'nodejs',
            'php': 'php'
        };
        
        // Initialize CodeMirror
        document.addEventListener('DOMContentLoaded', function() {
            editor = CodeMirror.fromTextArea(document.getElementById('codeEditor'), {
                lineNumbers: true,
                mode: getMode(currentLanguage),
                theme: 'default',
                autoCloseBrackets: true,
                matchBrackets: true,
                styleActiveLine: true,
                indentUnit: 4,
                lineWrapping: true,
                extraKeys: {
                    "Ctrl-Enter": runCode,
                    "Ctrl-S": saveCode,
                    "Ctrl-/": "toggleComment"
                }
            });
            
            loadTemplate('hello-world');
            
            // Load saved code if exists
            const savedCode = localStorage.getItem(`codequest_${currentLanguage}`);
            if (savedCode) {
                editor.setValue(savedCode);
            }
            
            // Auto-save functionality
            editor.on('change', function() {
                clearTimeout(window.autoSaveTimer);
                window.autoSaveTimer = setTimeout(function() {
                    localStorage.setItem(`codequest_${currentLanguage}`, editor.getValue());
                }, 2000);
            });
        });
        
        function getMode(language) {
            const modes = {
                'python3': 'python',
                'javascript': 'javascript',
                'java': 'text/x-java',
                'cpp17': 'text/x-c++src',
                'c': 'text/x-csrc',
                'php': 'php'
            };
            return modes[language] || 'python';
        }
        
        function changeLanguage() {
            const selector = document.getElementById('languageSelector');
            currentLanguage = selector.value;
            editor.setOption('mode', getMode(currentLanguage));
            
            // Update tab name
            const extensions = {
                'python3': '.py',
                'javascript': '.js',
                'java': '.java',
                'cpp17': '.cpp',
                'c': '.c',
                'php': '.php'
            };
            document.getElementById('tabFileName').textContent = `main${extensions[currentLanguage] || '.py'}`;
            
            loadTemplate('hello-world');
            showNotification(`Switched to ${selector.options[selector.selectedIndex].text}`, 'success');
        }
        
        function changeTheme(theme) {
            editor.setOption('theme', theme);
            localStorage.setItem('codequest_theme', theme);
            showNotification(`Theme changed to ${theme}`, 'info');
        }
        
        function loadTemplate(templateName) {
            const templates = {
                'hello-world': {
                    'python3': '# Hello World in Python\nprint("Hello, World!")\nprint("Welcome to CodeQuest!")\n\n# This code runs on JDoodle API\nprint("Real-time execution powered by cloud compilation!")',
                    'javascript': '// Hello World in JavaScript (Node.js)\nconsole.log("Hello, World!");\nconsole.log("Welcome to CodeQuest!");\n\n// This code runs on JDoodle API\nconsole.log("Real-time execution powered by cloud compilation!");',
                    'java': 'public class Main {\n    public static void main(String[] args) {\n        System.out.println("Hello, World!");\n        System.out.println("Welcome to CodeQuest!");\n        \n        // This code runs on JDoodle API\n        System.out.println("Real-time execution powered by cloud compilation!");\n    }\n}',
                    'cpp17': '#include <iostream>\nusing namespace std;\n\nint main() {\n    cout << "Hello, World!" << endl;\n    cout << "Welcome to CodeQuest!" << endl;\n    \n    // This code runs on JDoodle API\n    cout << "Real-time execution powered by cloud compilation!" << endl;\n    return 0;\n}',
                    'c': '#include <stdio.h>\n\nint main() {\n    printf("Hello, World!\\n");\n    printf("Welcome to CodeQuest!\\n");\n    \n    // This code runs on JDoodle API\n    printf("Real-time execution powered by cloud compilation!\\n");\n    return 0;\n}',
                    'php': '<?php\necho "Hello, World!\\n";\necho "Welcome to CodeQuest!\\n";\n\n// This code runs on JDoodle API\necho "Real-time execution powered by cloud compilation!\\n";\n?>'
                },
                'input-output': {
                    'python3': '# Input/Output Example\nprint("Enter your details:")\nname = input("Name: ")\nage = input("Age: ")\ncity = input("City: ")\n\nprint(f"\\nHello {name}!")\nprint(f"You are {age} years old and live in {city}.")\nprint("Welcome to CodeQuest!")',
                    'javascript': '// Input/Output Example (Node.js)\nconst readline = require("readline");\nconst rl = readline.createInterface({\n    input: process.stdin,\n    output: process.stdout\n});\n\nconsole.log("Enter your name:");\nrl.question("", (name) => {\n    console.log(`Hello ${name}! Welcome to CodeQuest!`);\n    rl.close();\n});',
                    'java': 'import java.util.Scanner;\n\npublic class Main {\n    public static void main(String[] args) {\n        Scanner scanner = new Scanner(System.in);\n        \n        System.out.print("Enter your name: ");\n        String name = scanner.nextLine();\n        \n        System.out.print("Enter your age: ");\n        int age = scanner.nextInt();\n        \n        System.out.println("\\nHello " + name + "!");\n        System.out.println("You are " + age + " years old.");\n        System.out.println("Welcome to CodeQuest!");\n        \n        scanner.close();\n    }\n}',
                    'cpp17': '#include <iostream>\n#include <string>\nusing namespace std;\n\nint main() {\n    string name;\n    int age;\n    \n    cout << "Enter your name: ";\n    getline(cin, name);\n    \n    cout << "Enter your age: ";\n    cin >> age;\n    \n    cout << "\\nHello " << name << "!" << endl;\n    cout << "You are " << age << " years old." << endl;\n    cout << "Welcome to CodeQuest!" << endl;\n    \n    return 0;\n}',
                    'c': '#include <stdio.h>\n\nint main() {\n    char name[100];\n    int age;\n    \n    printf("Enter your name: ");\n    fgets(name, sizeof(name), stdin);\n    \n    printf("Enter your age: ");\n    scanf("%d", &age);\n    \n    printf("\\nHello %s", name);\n    printf("You are %d years old.\\n", age);\n    printf("Welcome to CodeQuest!\\n");\n    \n    return 0;\n}',
                    'php': '<?php\necho "Enter your name: ";\n$name = trim(fgets(STDIN));\n\necho "Enter your age: ";\n$age = trim(fgets(STDIN));\n\necho "\\nHello " . $name . "!\\n";\necho "You are " . $age . " years old.\\n";\necho "Welcome to CodeQuest!\\n";\n?>'
                },
                'loops': {
                    'python3': '# Loop Examples\n\n# For loop\nprint("Counting from 1 to 5:")\nfor i in range(1, 6):\n    print(f"Count: {i}")\n\n# While loop\nprint("\\nCountdown:")\ncount = 5\nwhile count > 0:\n    print(count)\n    count -= 1\nprint("Blast off!")\n\n# List iteration\nfruits = ["apple", "banana", "orange"]\nprint("\\nFruits:")\nfor fruit in fruits:\n    print(f"I like {fruit}")',
                    'javascript': '// Loop Examples\n\n// For loop\nconsole.log("Counting from 1 to 5:");\nfor (let i = 1; i <= 5; i++) {\n    console.log(`Count: ${i}`);\n}\n\n// While loop\nconsole.log("\\nCountdown:");\nlet count = 5;\nwhile (count > 0) {\n    console.log(count);\n    count--;\n}\nconsole.log("Blast off!");\n\n// Array iteration\nconst fruits = ["apple", "banana", "orange"];\nconsole.log("\\nFruits:");\nfruits.forEach(fruit => {\n    console.log(`I like ${fruit}`);\n});',
                    'java': 'public class Main {\n    public static void main(String[] args) {\n        // For loop\n        System.out.println("Counting from 1 to 5:");\n        for (int i = 1; i <= 5; i++) {\n            System.out.println("Count: " + i);\n        }\n        \n        // While loop\n        System.out.println("\\nCountdown:");\n        int count = 5;\n        while (count > 0) {\n            System.out.println(count);\n            count--;\n        }\n        System.out.println("Blast off!");\n        \n        // Array iteration\n        String[] fruits = {"apple", "banana", "orange"};\n        System.out.println("\\nFruits:");\n        for (String fruit : fruits) {\n            System.out.println("I like " + fruit);\n        }\n    }\n}',
                    'cpp17': '#include <iostream>\n#include <vector>\n#include <string>\nusing namespace std;\n\nint main() {\n    // For loop\n    cout << "Counting from 1 to 5:" << endl;\n    for (int i = 1; i <= 5; i++) {\n        cout << "Count: " << i << endl;\n    }\n    \n    // While loop\n    cout << "\\nCountdown:" << endl;\n    int count = 5;\n    while (count > 0) {\n        cout << count << endl;\n        count--;\n    }\n    cout << "Blast off!" << endl;\n    \n    // Vector iteration\n    vector<string> fruits = {"apple", "banana", "orange"};\n    cout << "\\nFruits:" << endl;\n    for (const string& fruit : fruits) {\n        cout << "I like " << fruit << endl;\n    }\n    \n    return 0;\n}',
                    'c': '#include <stdio.h>\n\nint main() {\n    // For loop\n    printf("Counting from 1 to 5:\\n");\n    for (int i = 1; i <= 5; i++) {\n        printf("Count: %d\\n", i);\n    }\n    \n    // While loop\n    printf("\\nCountdown:\\n");\n    int count = 5;\n    while (count > 0) {\n        printf("%d\\n", count);\n        count--;\n    }\n    printf("Blast off!\\n");\n    \n    // Array iteration\n    char fruits[][10] = {"apple", "banana", "orange"};\n    int size = sizeof(fruits) / sizeof(fruits[0]);\n    printf("\\nFruits:\\n");\n    for (int i = 0; i < size; i++) {\n        printf("I like %s\\n", fruits[i]);\n    }\n    \n    return 0;\n}',
                    'php': '<?php\n// For loop\necho "Counting from 1 to 5:\\n";\nfor ($i = 1; $i <= 5; $i++) {\n    echo "Count: $i\\n";\n}\n\n// While loop\necho "\\nCountdown:\\n";\n$count = 5;\nwhile ($count > 0) {\n    echo "$count\\n";\n    $count--;\n}\necho "Blast off!\\n";\n\n// Array iteration\n$fruits = ["apple", "banana", "orange"];\necho "\\nFruits:\\n";\nforeach ($fruits as $fruit) {\n    echo "I like $fruit\\n";\n}\n?>'
                },
                'functions': {
                    'python3': '# Function Examples\n\ndef greet(name):\n    """Function to greet a person"""\n    return f"Hello, {name}!"\n\ndef add_numbers(a, b):\n    """Function to add two numbers"""\n    return a + b\n\ndef calculate_area(radius):\n    """Function to calculate circle area"""\n    pi = 3.14159\n    return pi * radius * radius\n\ndef factorial(n):\n    """Calculate factorial recursively"""\n    if n <= 1:\n        return 1\n    return n * factorial(n - 1)\n\n# Using the functions\nprint(greet("Alice"))\nprint(f"5 + 3 = {add_numbers(5, 3)}")\nprint(f"Area of circle with radius 5: {calculate_area(5):.2f}")\nprint(f"Factorial of 5: {factorial(5)}")',
                    'javascript': '// Function Examples\n\nfunction greet(name) {\n    return `Hello, ${name}!`;\n}\n\nfunction addNumbers(a, b) {\n    return a + b;\n}\n\nfunction calculateArea(radius) {\n    const pi = 3.14159;\n    return pi * radius * radius;\n}\n\nfunction factorial(n) {\n    if (n <= 1) return 1;\n    return n * factorial(n - 1);\n}\n\n// Arrow functions\nconst multiply = (a, b) => a * b;\nconst square = x => x * x;\n\n// Using the functions\nconsole.log(greet("Alice"));\nconsole.log(`5 + 3 = ${addNumbers(5, 3)}`);\nconsole.log(`Area of circle with radius 5: ${calculateArea(5).toFixed(2)}`);\nconsole.log(`Factorial of 5: ${factorial(5)}`);\nconsole.log(`4 * 6 = ${multiply(4, 6)}`);\nconsole.log(`Square of 7: ${square(7)}`);',
                    'java': 'public class Main {\n    public static String greet(String name) {\n        return "Hello, " + name + "!";\n    }\n    \n    public static int addNumbers(int a, int b) {\n        return a + b;\n    }\n    \n    public static double calculateArea(double radius) {\n        double pi = 3.14159;\n        return pi * radius * radius;\n    }\n    \n    public static int factorial(int n) {\n        if (n <= 1) return 1;\n        return n * factorial(n - 1);\n    }\n    \n    public static void main(String[] args) {\n        System.out.println(greet("Alice"));\n        System.out.println("5 + 3 = " + addNumbers(5, 3));\n        System.out.printf("Area of circle with radius 5: %.2f%n", calculateArea(5));\n        System.out.println("Factorial of 5: " + factorial(5));\n    }\n}',
                    'cpp17': '#include <iostream>\n#include <string>\n#include <iomanip>\nusing namespace std;\n\nstring greet(string name) {\n    return "Hello, " + name + "!";\n}\n\nint addNumbers(int a, int b) {\n    return a + b;\n}\n\ndouble calculateArea(double radius) {\n    double pi = 3.14159;\n    return pi * radius * radius;\n}\n\nint factorial(int n) {\n    if (n <= 1) return 1;\n    return n * factorial(n - 1);\n}\n\nint main() {\n    cout << greet("Alice") << endl;\n    cout << "5 + 3 = " << addNumbers(5, 3) << endl;\n    cout << "Area of circle with radius 5: " << fixed << setprecision(2) << calculateArea(5) << endl;\n    cout << "Factorial of 5: " << factorial(5) << endl;\n    return 0;\n}',
                    'c': '#include <stdio.h>\n#include <string.h>\n\nvoid greet(char* name) {\n    printf("Hello, %s!\\n", name);\n}\n\nint addNumbers(int a, int b) {\n    return a + b;\n}\n\ndouble calculateArea(double radius) {\n    double pi = 3.14159;\n    return pi * radius * radius;\n}\n\nint factorial(int n) {\n    if (n <= 1) return 1;\n    return n * factorial(n - 1);\n}\n\nint main() {\n    greet("Alice");\n    printf("5 + 3 = %d\\n", addNumbers(5, 3));\n    printf("Area of circle with radius 5: %.2f\\n", calculateArea(5));\n    printf("Factorial of 5: %d\\n", factorial(5));\n    return 0;\n}',
                    'php': '<?php\nfunction greet($name) {\n    return "Hello, $name!";\n}\n\nfunction addNumbers($a, $b) {\n    return $a + $b;\n}\n\nfunction calculateArea($radius) {\n    $pi = 3.14159;\n    return $pi * $radius * $radius;\n}\n\nfunction factorial($n) {\n    if ($n <= 1) return 1;\n    return $n * factorial($n - 1);\n}\n\n// Using the functions\necho greet("Alice") . "\\n";\necho "5 + 3 = " . addNumbers(5, 3) . "\\n";\necho "Area of circle with radius 5: " . number_format(calculateArea(5), 2) . "\\n";\necho "Factorial of 5: " . factorial(5) . "\\n";\n?>'
                },
                'data-structures': {
                    'python3': '# Data Structures Examples\n\n# Lists\nfruits = ["apple", "banana", "orange"]\nprint("Fruits list:", fruits)\nfruits.append("grape")\nprint("After adding grape:", fruits)\n\n# Dictionaries\nstudent = {\n    "name": "Alice",\n    "age": 20,\n    "grade": "A"\n}\nprint("\\nStudent info:", student)\nprint(f"Name: {student[\'name\']}, Age: {student[\'age\']}")\n\n# Sets\nunique_numbers = {1, 2, 3, 3, 4, 5}\nprint("\\nUnique numbers:", unique_numbers)\n\n# Tuples\ncoordinates = (10, 20)\nprint(f"\\nCoordinates: x={coordinates[0]}, y={coordinates[1]}")',
                    'javascript': '// Data Structures Examples\n\n// Arrays\nlet fruits = ["apple", "banana", "orange"];\nconsole.log("Fruits array:", fruits);\nfruits.push("grape");\nconsole.log("After adding grape:", fruits);\n\n// Objects\nlet student = {\n    name: "Alice",\n    age: 20,\n    grade: "A"\n};\nconsole.log("\\nStudent info:", student);\nconsole.log(`Name: ${student.name}, Age: ${student.age}`);\n\n// Sets\nlet uniqueNumbers = new Set([1, 2, 3, 3, 4, 5]);\nconsole.log("\\nUnique numbers:", uniqueNumbers);\n\n// Maps\nlet grades = new Map();\ngrades.set("Alice", "A");\ngrades.set("Bob", "B");\nconsole.log("\\nGrades:", grades);',
                    'java': 'import java.util.*;\n\npublic class Main {\n    public static void main(String[] args) {\n        // ArrayList\n        ArrayList<String> fruits = new ArrayList<>();\n        fruits.add("apple");\n        fruits.add("banana");\n        fruits.add("orange");\n        System.out.println("Fruits list: " + fruits);\n        fruits.add("grape");\n        System.out.println("After adding grape: " + fruits);\n        \n        // HashMap\n        HashMap<String, Object> student = new HashMap<>();\n        student.put("name", "Alice");\n        student.put("age", 20);\n        student.put("grade", "A");\n        System.out.println("\\nStudent info: " + student);\n        System.out.println("Name: " + student.get("name") + ", Age: " + student.get("age"));\n        \n        // HashSet\n        HashSet<Integer> uniqueNumbers = new HashSet<>();\n        uniqueNumbers.add(1);\n        uniqueNumbers.add(2);\n        uniqueNumbers.add(3);\n        uniqueNumbers.add(3); // Duplicate\n        uniqueNumbers.add(4);\n        System.out.println("\\nUnique numbers: " + uniqueNumbers);\n    }\n}',
                    'cpp17': '#include <iostream>\n#include <vector>\n#include <map>\n#include <set>\n#include <string>\nusing namespace std;\n\nint main() {\n    // Vector\n    vector<string> fruits = {"apple", "banana", "orange"};\n    cout << "Fruits vector: ";\n    for (const string& fruit : fruits) {\n        cout << fruit << " ";\n    }\n    cout << endl;\n    fruits.push_back("grape");\n    cout << "After adding grape: ";\n    for (const string& fruit : fruits) {\n        cout << fruit << " ";\n    }\n    cout << endl;\n    \n    // Map\n    map<string, string> student;\n    student["name"] = "Alice";\n    student["age"] = "20";\n    student["grade"] = "A";\n    cout << "\\nStudent info:" << endl;\n    for (const auto& pair : student) {\n        cout << pair.first << ": " << pair.second << endl;\n    }\n    \n    // Set\n    set<int> uniqueNumbers = {1, 2, 3, 3, 4, 5};\n    cout << "\\nUnique numbers: ";\n    for (int num : uniqueNumbers) {\n        cout << num << " ";\n    }\n    cout << endl;\n    \n    return 0;\n}',
                    'c': '#include <stdio.h>\n#include <string.h>\n\nstruct Student {\n    char name[50];\n    int age;\n    char grade;\n};\n\nint main() {\n    // Arrays\n    char fruits[4][10] = {"apple", "banana", "orange", "grape"};\n    printf("Fruits array:\\n");\n    for (int i = 0; i < 4; i++) {\n        printf("%s ", fruits[i]);\n    }\n    printf("\\n");\n    \n    // Struct\n    struct Student student;\n    strcpy(student.name, "Alice");\n    student.age = 20;\n    student.grade = \'A\';\n    \n    printf("\\nStudent info:\\n");\n    printf("Name: %s\\n", student.name);\n    printf("Age: %d\\n", student.age);\n    printf("Grade: %c\\n", student.grade);\n    \n    // Array of integers\n    int numbers[] = {1, 2, 3, 4, 5};\n    int size = sizeof(numbers) / sizeof(numbers[0]);\n    printf("\\nNumbers: ");\n    for (int i = 0; i < size; i++) {\n        printf("%d ", numbers[i]);\n    }\n    printf("\\n");\n    \n    return 0;\n}',
                    'php': '<?php\n// Arrays\n$fruits = ["apple", "banana", "orange"];\necho "Fruits array: " . implode(", ", $fruits) . "\\n";\n$fruits[] = "grape";\necho "After adding grape: " . implode(", ", $fruits) . "\\n";\n\n// Associative Arrays\n$student = [\n    "name" => "Alice",\n    "age" => 20,\n    "grade" => "A"\n];\necho "\\nStudent info:\\n";\nforeach ($student as $key => $value) {\n    echo "$key: $value\\n";\n}\n\n// Multidimensional Array\n$students = [\n    ["name" => "Alice", "grade" => "A"],\n    ["name" => "Bob", "grade" => "B"],\n    ["name" => "Charlie", "grade" => "C"]\n];\n\necho "\\nAll students:\\n";\nforeach ($students as $student) {\n    echo $student["name"] . " - Grade: " . $student["grade"] . "\\n";\n}\n?>'
                }
            };
            
            const template = templates[templateName][currentLanguage];
            if (template) {
                editor.setValue(template);
                showNotification(`Loaded ${templateName} template`, 'success');
            }
        }
        
        async function runCode() {
            const code = editor.getValue().trim();
            const input = document.getElementById('inputField').value;
            const outputElement = document.getElementById('outputContent');
            const runBtn = document.getElementById('runBtn');
            const statusElement = document.getElementById('executionStatus');
            
            if (!code) {
                showNotification('Please write some code first!', 'warning');
                return;
            }
            
            // Show loading state
            runBtn.innerHTML = '<div class="spinner"></div> Running...';
            runBtn.disabled = true;
            outputElement.innerHTML = 'Executing code on JDoodle API...\nPlease wait...';
            statusElement.innerHTML = '<span class="status-warning">⏳ Running</span>';
            
            try {
                const response = await fetch('api/execute-jdoodle.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        code: code,
                        language: currentLanguage,
                        input: input
                    })
                });
                
                const result = await response.json();
                
                if (result.success) {
                    let output = '';
                    
                    if (result.output && result.output.trim()) {
                        output += result.output;
                    }
                    
                    if (result.error && result.error.trim()) {
                        output += '\n--- Compilation/Runtime Errors ---\n' + result.error;
                    }
                    
                    if (!output.trim()) {
                        output = '(No output)';
                    }
                    
                    output += `\n\n--- Execution Info ---\nLanguage: ${result.language}\nMemory Used: ${result.memory || 'N/A'}\nCPU Time: ${result.cpuTime || 'N/A'}\nStatus: ${result.statusCode === 200 ? 'SUCCESS' : 'ERROR'}`;
                    outputElement.innerHTML = output;
                    
                    if (result.statusCode === 200) {
                        statusElement.innerHTML = '<span class="status-success">✅ Success</span>';
                        showNotification('Code executed successfully!', 'success');
                    } else {
                        statusElement.innerHTML = '<span class="status-error">❌ Error</span>';
                        showNotification('Code execution completed with errors', 'warning');
                    }
                } else {
                    outputElement.innerHTML = `❌ Error: ${result.error}`;
                    statusElement.innerHTML = '<span class="status-error">❌ Error</span>';
                    showNotification('Code execution failed', 'error');
                }
                
            } catch (error) {
                outputElement.innerHTML = `❌ Network Error: ${error.message}\n\nPlease check your internet connection and try again.\nIf the problem persists, the JDoodle API might be temporarily unavailable.`;
                statusElement.innerHTML = '<span class="status-error">❌ Network Error</span>';
                showNotification('Network error occurred', 'error');
                console.error('Error:', error);
            } finally {
                // Reset button
                runBtn.innerHTML = '<i class="fas fa-play"></i> Run Code';
                runBtn.disabled = false;
            }
        }
        
        function formatCode() {
            // Basic code formatting
            showNotification('Code formatting feature coming soon!', 'info');
        }
        
        function saveCode() {
            const code = editor.getValue();
            localStorage.setItem(`codequest_${currentLanguage}`, code);
            
            // Also save to server (optional)
            fetch('api/save-code.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    code: code,
                    language: currentLanguage
                })
            }).catch(err => console.log('Server save failed:', err));
            
            showNotification('Code saved successfully!', 'success');
        }
        
        function shareCode() {
            const code = editor.getValue();
            const shareData = {
                code: code,
                language: currentLanguage,
                timestamp: new Date().toISOString()
            };
            
            const shareText = `// Shared from CodeQuest Compiler\n// Language: ${currentLanguage}\n// Date: ${new Date().toLocaleDateString()}\n\n${code}`;
            
            navigator.clipboard.writeText(shareText).then(() => {
                showNotification('Code copied to clipboard for sharing!', 'success');
            }).catch(() => {
                showNotification('Failed to copy code', 'error');
            });
        }
        
        function switchTab(tabName) {
            showNotification('Tab switching feature coming soon!', 'info');
        }
        
        // Notification system
        function showNotification(message, type = 'info', duration = 3000) {
            const notification = document.createElement('div');
            notification.className = `notification ${type}`;
            
            let icon;
            switch(type) {
                case 'success':
                    icon = 'fas fa-check-circle';
                    break;
                case 'warning':
                    icon = 'fas fa-exclamation-triangle';
                    break;
                case 'error':
                    icon = 'fas fa-times-circle';
                    break;
                default:
                    icon = 'fas fa-info-circle';
            }
            
            notification.innerHTML = `
                <i class="${icon}" style="margin-right: 0.5rem;"></i>
                ${message}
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
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                e.preventDefault();
                saveCode();
            }
        });
        
        // Auto-save every 30 seconds
        setInterval(() => {
            if (editor && editor.getValue().trim()) {
                const code = editor.getValue();
                localStorage.setItem(`codequest_${currentLanguage}`, code);
            }
        }, 30000);
        
        // Load saved theme
        const savedTheme = localStorage.getItem('codequest_theme');
        if (savedTheme) {
            document.getElementById('themeSelector').value = savedTheme;
            editor.setOption('theme', savedTheme);
        }
        
        // Show welcome message
        setTimeout(() => {
            showNotification('🚀 JDoodle compiler ready! Start coding now!', 'success', 4000);
        }, 1000);
    </script>
</body>
</html>
