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

// PHP-side check for quiz completion is removed, relying on JS and API
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daily Quiz - CodeQuest</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            color: var(--gray-800);
            line-height: 1.6;
            min-height: 100vh;
        }
        
        .quiz-container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 2rem;
        }
        
        /* Header */
        .header {
            background: var(--white);
            border-radius: var(--radius-xl);
            padding: 2rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-md);
            text-align: center;
            position: relative;
            overflow: hidden;
        }
        
        .header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--primary-gradient);
        }
        
        .header h1 {
            font-size: 2.5rem;
            font-weight: 800;
            background: var(--primary-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 0.5rem;
        }
        
        .header p {
            color: var(--gray-600);
            font-size: 1.1rem;
            margin-bottom: 1.5rem;
        }
        
        .quiz-stats {
            display: flex;
            justify-content: center;
            gap: 2rem;
            margin-top: 1rem;
        }
        
        .stat-item {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--gray-600);
            font-weight: 600;
        }
        
        .stat-icon {
            color: var(--primary);
        }
        
        /* Loading State */
        .loading {
            text-align: center;
            padding: 3rem;
        }
        
        .loading-spinner {
            width: 50px;
            height: 50px;
            border: 4px solid var(--gray-200);
            border-top: 4px solid var(--primary);
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto 1rem;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* Quiz Interface */
        .quiz-interface {
            display: none;
        }
        
        .question-card {
            background: var(--white);
            border-radius: var(--radius-xl);
            box-shadow: var(--shadow-lg);
            margin-bottom: 2rem;
            overflow: hidden;
            transition: var(--transition);
        }
        
        .question-card:hover {
            box-shadow: var(--shadow-xl);
        }
        
        .question-header {
            background: var(--primary-gradient);
            color: var(--white);
            padding: 1.5rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .question-number {
            font-weight: 700;
            font-size: 1.1rem;
        }
        
        .question-language {
            background: rgba(255, 255, 255, 0.2);
            padding: 0.25rem 0.75rem;
            border-radius: var(--radius-md);
            font-size: 0.9rem;
            font-weight: 600;
        }
        
        .question-difficulty {
            padding: 0.25rem 0.75rem;
            border-radius: var(--radius-md);
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .difficulty-easy {
            background: var(--success);
            color: var(--white);
        }
        
        .difficulty-medium {
            background: var(--warning);
            color: var(--white);
        }
        
        .difficulty-hard {
            background: var(--danger);
            color: var(--white);
        }
        
        .question-body {
            padding: 2rem;
        }
        
        .question-text {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--gray-800);
            margin-bottom: 1.5rem;
            line-height: 1.6;
        }
        
        .code-block {
            background: var(--gray-900);
            color: var(--gray-100);
            padding: 1.5rem;
            border-radius: var(--radius-lg);
            font-family: 'Fira Code', 'Monaco', 'Menlo', monospace;
            font-size: 0.9rem;
            margin: 1.5rem 0;
            overflow-x: auto;
            border-left: 4px solid var(--primary);
        }
        
        .options-container {
            display: grid;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        
        .option {
            padding: 1.25rem;
            border: 2px solid var(--gray-200);
            border-radius: var(--radius-lg);
            cursor: pointer;
            transition: var(--transition);
            background: var(--white);
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .option:hover {
            border-color: var(--primary);
            background: var(--primary-light);
            transform: translateY(-2px);
        }
        
        .option.selected {
            border-color: var(--primary);
            background: var(--primary-light);
        }
        
        .option.correct {
            border-color: var(--success);
            background: #dcfce7;
        }
        
        .option.incorrect {
            border-color: var(--danger);
            background: #fef2f2;
        }
        
        .option-label {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: var(--primary);
            color: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            flex-shrink: 0;
        }
        
        .option.selected .option-label {
            background: var(--primary-dark);
        }
        
        .option.correct .option-label {
            background: var(--success);
        }
        
        .option.incorrect .option-label {
            background: var(--danger);
        }
        
        .option-text {
            flex: 1;
            font-weight: 500;
        }
        
        /* Progress Bar */
        .progress-container {
            background: var(--white);
            border-radius: var(--radius-xl);
            padding: 1.5rem 2rem;
            margin-bottom: 2rem;
            box-shadow: var(--shadow-md);
        }
        
        .progress-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
        }
        
        .progress-text {
            font-weight: 600;
            color: var(--gray-700);
        }
        
        .progress-bar {
            height: 8px;
            background: var(--gray-200);
            border-radius: 4px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background: var(--primary-gradient);
            transition: width 0.3s ease;
            width: 0%;
        }
        
        /* Action Buttons */
        .quiz-actions {
            display: flex;
            justify-content: center;
            gap: 1rem;
            margin-top: 2rem;
        }
        
        .btn {
            padding: 0.75rem 2rem;
            border: none;
            border-radius: var(--radius-lg);
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
            font-size: 1rem;
        }
        
        .btn-primary {
            background: var(--primary-gradient);
            color: var(--white);
            box-shadow: var(--shadow-sm);
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }
        
        .btn-secondary {
            background: var(--gray-100);
            color: var(--gray-700);
            border: 2px solid var(--gray-200);
        }
        
        .btn-secondary:hover {
            background: var(--gray-200);
            transform: translateY(-2px);
        }
        
        .btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none !important;
        }
        
        /* Results */
        .quiz-results {
            display: none;
            text-align: center;
            background: var(--white);
            border-radius: var(--radius-xl);
            padding: 3rem;
            box-shadow: var(--shadow-xl);
        }
        
        .results-icon {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            margin: 0 auto 2rem;
            color: var(--white);
        }
        
        .results-icon.excellent {
            background: var(--success);
        }
        
        .results-icon.good {
            background: var(--primary);
        }
        
        .results-icon.needs-improvement {
            background: var(--warning);
        }
        
        .results-title {
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 1rem;
            color: var(--gray-800);
        }
        
        .results-score {
            font-size: 3rem;
            font-weight: 800;
            background: var(--primary-gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 1rem;
        }
        
        .results-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 2rem;
            margin: 2rem 0;
        }
        
        .stat-card {
            background: var(--gray-50);
            padding: 1.5rem;
            border-radius: var(--radius-lg);
        }
        
        .stat-value {
            font-size: 2rem;
            font-weight: 800;
            color: var(--primary);
        }
        
        .stat-label {
            color: var(--gray-600);
            font-weight: 600;
            margin-top: 0.5rem;
        }
        
        /* Completed Quiz Message */
        .completed-quiz {
            background: var(--white);
            border-radius: var(--radius-xl);
            padding: 3rem;
            box-shadow: var(--shadow-xl);
            text-align: center;
        }
        
        .completed-quiz .icon {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: var(--success);
            color: var(--white);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            margin: 0 auto 2rem;
        }
        
        .completed-quiz h2 {
            font-size: 2rem;
            font-weight: 800;
            color: var(--gray-800);
            margin-bottom: 1rem;
        }
        
        .completed-quiz p {
            color: var(--gray-600);
            font-size: 1.1rem;
            margin-bottom: 2rem;
        }
        
        .completed-quiz .score-display {
            background: var(--gray-50);
            padding: 2rem;
            border-radius: var(--radius-lg);
            margin: 2rem 0;
        }
        
        .completed-quiz .score-display .score {
            font-size: 2.5rem;
            font-weight: 800;
            color: var(--primary);
        }
        
        /* Review Modal */
        .review-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            overflow-y: auto;
        }
        
        .review-content {
            background: var(--white);
            margin: 2rem auto;
            padding: 2rem;
            border-radius: var(--radius-xl);
            max-width: 800px;
            position: relative;
        }
        
        .review-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 2px solid var(--gray-200);
        }
        
        .close-btn {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--gray-500);
            padding: 0.5rem;
            border-radius: var(--radius-md);
            transition: var(--transition);
        }
        
        .close-btn:hover {
            background: var(--gray-100);
            color: var(--gray-700);
        }
        
        .review-question {
            margin-bottom: 2rem;
            padding: 1.5rem;
            border: 1px solid var(--gray-200);
            border-radius: var(--radius-lg);
        }
        
        .review-question.correct {
            border-color: var(--success);
            background: #dcfce7;
        }
        
        .review-question.incorrect {
            border-color: var(--danger);
            background: #fef2f2;
        }
        
        /* Success/Error Messages */
        .message {
            padding: 1rem 1.5rem;
            border-radius: var(--radius-lg);
            margin-bottom: 1rem;
            font-weight: 600;
        }
        
        .message.success {
            background: #dcfce7;
            color: var(--success);
            border: 1px solid var(--success);
        }
        
        .message.error {
            background: #fef2f2;
            color: var(--danger);
            border: 1px solid var(--danger);
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .quiz-container {
                padding: 1rem;
            }
            
            .header h1 {
                font-size: 2rem;
            }
            
            .quiz-stats {
                flex-direction: column;
                gap: 1rem;
            }
            
            .question-header {
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }
            
            .question-body {
                padding: 1.5rem;
            }
            
            .quiz-actions {
                flex-direction: column;
            }
            
            .results-stats {
                grid-template-columns: 1fr;
            }
            
            .review-content {
                margin: 1rem;
                padding: 1.5rem;
            }
        }
        
        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .question-card {
            animation: fadeIn 0.5s ease;
        }
    </style>
</head>
<body>
    <div class="quiz-container">
        <!-- Header -->
        <div class="header">
            <h1><i class="fas fa-brain"></i> Daily Programming Quiz</h1>
            <p>Challenge yourself with 10 mixed programming questions updated daily!</p>
            <div class="quiz-stats">
                <div class="stat-item">
                    <i class="fas fa-calendar-day stat-icon"></i>
                    <span>Daily Challenge</span>
                </div>
                <div class="stat-item">
                    <i class="fas fa-question-circle stat-icon"></i>
                    <span>10 Questions</span>
                </div>
                <div class="stat-item">
                    <i class="fas fa-code stat-icon"></i>
                    <span>Mixed Languages</span>
                </div>
                <div class="stat-item">
                    <i class="fas fa-star stat-icon"></i>
                    <span>100 XP</span>
                </div>
            </div>
        </div>
        
        <!-- Loading State -->
        <div class="loading" id="loadingState">
            <div class="loading-spinner"></div>
            <h3>Checking quiz status...</h3>
            <p>Please wait while we prepare your daily quiz!</p>
        </div>
        
        <!-- Already Completed Quiz (Dynamically shown) -->
        <div class="completed-quiz" id="completedQuizState" style="display: none;">
            <div class="icon">
                <i class="fas fa-check"></i>
            </div>
            <h2>Quiz Completed!</h2>
            <p>You've already completed today's quiz. Great job!</p>
            
            <div class="score-display">
                <div class="score" id="completedScore"></div>
                <div class="stat-label" id="completedPercentage"></div>
            </div>
            
            <div class="quiz-actions">
                <button class="btn btn-secondary" onclick="reviewTodayAnswers()">
                    <i class="fas fa-eye"></i> Review Answers
                </button>
                <a href="dashboard.php" class="btn btn-primary">
                    <i class="fas fa-home"></i> Back to Dashboard
                </a>
            </div>
        </div>

        <!-- Progress Bar -->
        <div class="progress-container" id="progressContainer" style="display: none;">
            <div class="progress-header">
                <span class="progress-text" id="progressText">Question 1 of 10</span>
                <span class="progress-text" id="scoreText">Score: 0/0</span>
            </div>
            <div class="progress-bar">
                <div class="progress-fill" id="progressFill"></div>
            </div>
        </div>
        
        <!-- Quiz Interface -->
        <div class="quiz-interface" id="quizInterface">
            <!-- Questions will be populated here -->
        </div>
        
        <!-- Quiz Actions -->
        <div class="quiz-actions" id="quizActions" style="display: none;">
            <button class="btn btn-secondary" onclick="previousQuestion()" id="prevBtn" disabled>
                <i class="fas fa-arrow-left"></i> Previous
            </button>
            <button class="btn btn-primary" onclick="nextQuestion()" id="nextBtn">
                Next <i class="fas fa-arrow-right"></i>
            </button>
        </div>
        
        <!-- Quiz Results -->
        <div class="quiz-results" id="quizResults">
            <div class="results-icon excellent" id="resultsIcon">
                <i class="fas fa-trophy"></i>
            </div>
            <h2 class="results-title" id="resultsTitle">Excellent Work!</h2>
            <div class="results-score" id="resultsScore">85%</div>
            <p id="resultsMessage">You've demonstrated strong understanding of programming concepts!</p>
            
            <div class="results-stats">
                <div class="stat-card">
                    <div class="stat-value" id="correctAnswers">8</div>
                    <div class="stat-label">Correct Answers</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value" id="totalQuestions">10</div>
                    <div class="stat-label">Total Questions</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value" id="xpEarned">85</div>
                    <div class="stat-label">XP Earned</div>
                </div>
                <div class="stat-card">
                    <div class="stat-value" id="timeSpent">5:30</div>
                    <div class="stat-label">Time Spent</div>
                </div>
            </div>
            
            <div class="quiz-actions">
                <button class="btn btn-secondary" onclick="reviewAnswers()">
                    <i class="fas fa-eye"></i> Review Answers
                </button>
                <a href="dashboard.php" class="btn btn-primary">
                    <i class="fas fa-home"></i> Back to Dashboard
                </a>
            </div>
        </div>
    </div>
    
    <!-- Review Modal -->
    <div class="review-modal" id="reviewModal">
        <div class="review-content">
            <div class="review-header">
                <h3><i class="fas fa-clipboard-list"></i> Answer Review</h3>
                <button class="close-btn" onclick="closeReview()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div id="reviewQuestions">
                <!-- Review content will be populated here -->
            </div>
        </div>
    </div>
    
    <script>
        let currentQuiz = [];
        let currentQuestion = 0;
        let selectedAnswers = [];
        let startTime = null;
        let userAnswersForReview = []; // Stores answers from a completed quiz for review
        
        // Initialize quiz on page load
        document.addEventListener('DOMContentLoaded', function() {
            checkQuizStatus();
        });
        
        async function checkQuizStatus() {
            document.getElementById('loadingState').style.display = 'block';
            document.getElementById('completedQuizState').style.display = 'none';
            document.getElementById('quizInterface').style.display = 'none';
            document.getElementById('progressContainer').style.display = 'none';
            document.getElementById('quizActions').style.display = 'none';
            document.getElementById('quizResults').style.display = 'none';

            try {
                const response = await fetch('api/check-daily-quiz-status.php');
                const data = await response.json();
                
                if (data.success) {
                    if (data.quiz_completed) {
                        showCompletedMessage(data.results);
                    } else {
                        loadDailyQuiz(); // Generate new quiz
                    }
                } else {
                    showError('Failed to check quiz status: ' + data.error);
                }
            } catch (error) {
                showError('Error checking quiz status: ' + error.message);
            }
        }

        async function loadDailyQuiz() {
            document.getElementById('loadingState').querySelector('h3').textContent = 'Generating your daily quiz...';
            document.getElementById('loadingState').querySelector('p').textContent = 'Please wait while we prepare 10 exciting questions for you!';

            try {
                const response = await fetch('api/generate-daily-quiz.php');
                const data = await response.json();
                
                if (data.success) {
                    currentQuiz = data.quiz;
                    if (currentQuiz.length < 10) {
                        showError(`Warning: Only ${currentQuiz.length} questions generated. Expected 10 questions.`);
                        return;
                    }
                    initializeQuiz();
                } else {
                    showError('Failed to load daily quiz: ' + data.error);
                }
            } catch (error) {
                showError('Error loading quiz: ' + error.message);
            }
        }

        function showCompletedMessage(results) {
            document.getElementById('loadingState').style.display = 'none';
            document.getElementById('completedQuizState').style.display = 'block';
            
            document.getElementById('completedScore').textContent = `${results.correct_answers}/${results.total_questions}`;
            document.getElementById('completedPercentage').textContent = `${Math.round((results.correct_answers / results.total_questions) * 100)}% Score`;
            
            // Store user answers for review if available
            if (results.answers) {
                userAnswersForReview = results.answers;
            }
        }
        
        function initializeQuiz() {
            document.getElementById('loadingState').style.display = 'none';
            document.getElementById('progressContainer').style.display = 'block';
            document.getElementById('quizActions').style.display = 'flex';
            
            startTime = new Date();
            currentQuestion = 0; // Reset current question index
            selectedAnswers = new Array(currentQuiz.length).fill(null);
            userAnswersForReview = []; // Clear for new quiz
            
            renderAllQuestions();
            updateProgress();
            scrollToQuestion(currentQuestion); // Scroll to the first question
        }
        
        function renderAllQuestions() {
            const quizInterface = document.getElementById('quizInterface');
            quizInterface.innerHTML = '';
            quizInterface.style.display = 'block';
            
            currentQuiz.forEach((question, index) => {
                const questionCard = createQuestionCard(question, index);
                quizInterface.appendChild(questionCard);
            });
        }
        
        function createQuestionCard(question, index) {
            const card = document.createElement('div');
            card.className = 'question-card';
            card.id = `question-${index}`;
            
            const languageColors = {
                'Python': '#3776ab',
                'JavaScript': '#f7df1e',
                'Java': '#ed8b00',
                'C++': '#00599c',
                'C': '#a8b9cc',
                'PHP': '#777bb4'
            };
            
            const languageColor = languageColors[question.language_name] || '#6366f1';
            
            card.innerHTML = `
                <div class="question-header" style="background: linear-gradient(135deg, ${languageColor}, ${languageColor}dd);">
                    <div class="question-number">Question ${index + 1}</div>
                    <div style="display: flex; gap: 1rem; align-items: center;">
                        <div class="question-language">${question.language_name}</div>
                        <div class="question-difficulty difficulty-${question.difficulty}">${question.difficulty}</div>
                    </div>
                </div>
                <div class="question-body">
                    <div class="question-text">${question.question_text}</div>
                    ${question.code_snippet ? `<div class="code-block">${question.code_snippet}</div>` : ''}
                    <div class="options-container">
                        ${question.options.map((option, optIndex) => `
                            <div class="option" onclick="selectOption(${index}, ${optIndex})">
                                <div class="option-label">${String.fromCharCode(65 + optIndex)}</div>
                                <div class="option-text">${option}</div>
                            </div>
                        `).join('')}
                    </div>
                </div>
            `;
            
            return card;
        }
        
        function selectOption(questionIndex, optionIndex) {
            // Remove previous selections for this question
            const questionCard = document.getElementById(`question-${questionIndex}`);
            const options = questionCard.querySelectorAll('.option');
            options.forEach(opt => opt.classList.remove('selected'));
            
            // Add selection to clicked option
            options[optionIndex].classList.add('selected');
            
            // Store answer
            selectedAnswers[questionIndex] = optionIndex;
            
            updateProgress();
        }
        
        function updateProgress() {
            const answeredCount = selectedAnswers.filter(answer => answer !== null).length;
            const totalQuestions = currentQuiz.length;
            const progress = (answeredCount / totalQuestions) * 100;
            
            document.getElementById('progressFill').style.width = `${progress}%`;
            document.getElementById('progressText').textContent = `Answered ${answeredCount} of ${totalQuestions}`;
            
            // Update next button
            const nextBtn = document.getElementById('nextBtn');
            if (answeredCount === totalQuestions) {
                nextBtn.innerHTML = '<i class="fas fa-check"></i> Submit Quiz';
                nextBtn.onclick = submitQuiz;
            } else {
                nextBtn.innerHTML = 'Next <i class="fas fa-arrow-right"></i>';
                nextBtn.onclick = nextQuestion;
            }
        }
        
        function nextQuestion() {
            if (currentQuestion < currentQuiz.length - 1) {
                currentQuestion++;
                scrollToQuestion(currentQuestion);
            }
        }
        
        function previousQuestion() {
            if (currentQuestion > 0) {
                currentQuestion--;
                scrollToQuestion(currentQuestion);
            }
        }
        
        function scrollToQuestion(index) {
            const questionCard = document.getElementById(`question-${index}`);
            if (questionCard) {
                questionCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            
            // Update button states
            document.getElementById('prevBtn').disabled = index === 0;
            document.getElementById('nextBtn').disabled = false; // Enable next button
        }
        
        async function submitQuiz() {
            const answeredCount = selectedAnswers.filter(answer => answer !== null).length;
            
            if (answeredCount < currentQuiz.length) {
                if (!confirm(`You have ${currentQuiz.length - answeredCount} unanswered questions. Submit anyway?`)) {
                    return;
                }
            }
            
            const endTime = new Date();
            const timeSpent = Math.round((endTime - startTime) / 1000); // in seconds
            
            // Prepare answers for submission
            const answers = currentQuiz.map((question, index) => ({
                question_id: question.id,
                selected_option: selectedAnswers[index],
                is_correct: selectedAnswers[index] === question.correct_answer
            }));
            
            try {
                const response = await fetch('api/submit-daily-quiz.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        answers: answers,
                        time_spent: timeSpent
                    })
                });
                
                const result = await response.json();
                
                if (result.success) {
                    showResults(result);
                } else {
                    showError('Failed to submit quiz: ' + result.error);
                }
            } catch (error) {
                showError('Error submitting quiz: ' + error.message);
            }
        }
        
        function showResults(result) {
            document.getElementById('quizInterface').style.display = 'none';
            document.getElementById('progressContainer').style.display = 'none';
            document.getElementById('quizActions').style.display = 'none';
            document.getElementById('loadingState').style.display = 'none'; // Hide loading if it was visible
            document.getElementById('completedQuizState').style.display = 'none'; // Hide completed if it was visible
            document.getElementById('quizResults').style.display = 'block';
            
            const correctCount = result.correct_answers;
            const totalQuestions = result.total_questions;
            const percentage = Math.round((correctCount / totalQuestions) * 100);
            const xpEarned = result.xp_earned || (correctCount * 10);
            const timeSpent = formatTime(result.time_spent);
            
            // Update results display
            document.getElementById('resultsScore').textContent = `${percentage}%`;
            document.getElementById('correctAnswers').textContent = correctCount;
            document.getElementById('totalQuestions').textContent = totalQuestions;
            document.getElementById('xpEarned').textContent = xpEarned;
            document.getElementById('timeSpent').textContent = timeSpent;
            
            // Update results based on performance
            const resultsIcon = document.getElementById('resultsIcon');
            const resultsTitle = document.getElementById('resultsTitle');
            const resultsMessage = document.getElementById('resultsMessage');
            
            if (percentage >= 80) {
                resultsIcon.className = 'results-icon excellent';
                resultsIcon.innerHTML = '<i class="fas fa-trophy"></i>';
                resultsTitle.textContent = 'Outstanding!';
                resultsMessage.textContent = "Excellent work! You've mastered these programming concepts!";
            } else if (percentage >= 60) {
                resultsIcon.className = 'results-icon good';
                resultsIcon.innerHTML = '<i class="fas fa-thumbs-up"></i>';
                resultsTitle.textContent = 'Well Done!';
                resultsMessage.textContent = "Good job! You're making great progress in your programming journey!";
            } else {
                resultsIcon.className = 'results-icon needs-improvement';
                resultsIcon.innerHTML = '<i class="fas fa-book"></i>';
                resultsTitle.textContent = 'Keep Learning!';
                resultsMessage.textContent = "Don't give up! Review the concepts and come back tomorrow for a new challenge!";
            }
            
            // Scroll to results
            document.getElementById('quizResults').scrollIntoView({ behavior: 'smooth' });
        }
        
        async function reviewAnswers() {
            const reviewModal = document.getElementById('reviewModal');
            const reviewQuestionsContainer = document.getElementById('reviewQuestions');
            
            reviewQuestionsContainer.innerHTML = ''; // Clear previous review content

            // Determine which answers to use for review
            let answersToReview = selectedAnswers; // For a quiz just completed
            let quizQuestionsForReview = currentQuiz;

            // If the quiz was already completed (and we're reviewing from the completed state)
            if (userAnswersForReview.length > 0) {
                try {
                    const response = await fetch('api/get-quiz-attempt-details.php');
                    const data = await response.json();

                    if (data.success && data.quiz) {
                        quizQuestionsForReview = data.quiz;
                        answersToReview = data.user_answers.map(ua => ua.selected_option); // Map to simple array of selected options
                    } else {
                        showError('Failed to load quiz details for review: ' + data.error);
                        return;
                    }
                } catch (error) {
                    showError('Error fetching quiz details for review: ' + error.message);
                    return;
                }
            }
            
            quizQuestionsForReview.forEach((question, index) => {
                const userAnswer = answersToReview[index];
                const isCorrect = userAnswer === question.correct_answer;
                
                const reviewQuestion = document.createElement('div');
                reviewQuestion.className = `review-question ${isCorrect ? 'correct' : 'incorrect'}`;
                
                reviewQuestion.innerHTML = `
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                        <h4>Question ${index + 1} - ${question.language_name}</h4>
                        <span class="question-difficulty difficulty-${question.difficulty}">${question.difficulty}</span>
                    </div>
                    <div class="question-text">${question.question_text}</div>
                    ${question.code_snippet ? `<div class="code-block">${question.code_snippet}</div>` : ''}
                    <div style="margin: 1rem 0;">
                        <strong>Your Answer:</strong> 
                        <span style="color: ${isCorrect ? 'var(--success)' : 'var(--danger)'};">
                            ${userAnswer !== null && question.options[userAnswer] !== undefined ? question.options[userAnswer] : 'Not answered'}
                            ${isCorrect ? ' ✓' : ' ✗'}
                        </span>
                    </div>
                    ${!isCorrect ? `
                        <div style="margin: 1rem 0;">
                            <strong>Correct Answer:</strong> 
                            <span style="color: var(--success);">${question.options[question.correct_answer]} ✓</span>
                        </div>
                    ` : ''}
                    <div style="margin: 1rem 0; padding: 1rem; background: var(--gray-50); border-radius: var(--radius-md);">
                        <strong>Explanation:</strong> ${question.explanation}
                    </div>
                `;
                
                reviewQuestionsContainer.appendChild(reviewQuestion);
            });
            
            reviewModal.style.display = 'block';
        }
        
        // This function is called when reviewing from the "Quiz Completed" state
        async function reviewTodayAnswers() {
            await reviewAnswers(); // Call the main review function
        }
        
        function closeReview() {
            document.getElementById('reviewModal').style.display = 'none';
        }
        
        function formatTime(seconds) {
            const minutes = Math.floor(seconds / 60);
            const remainingSeconds = seconds % 60;
            return `${minutes}:${remainingSeconds.toString().padStart(2, '0')}`;
        }
        
        function showError(message) {
            document.getElementById('loadingState').style.display = 'none';
            document.getElementById('completedQuizState').style.display = 'none';
            document.getElementById('quizInterface').style.display = 'none';
            document.getElementById('progressContainer').style.display = 'none';
            document.getElementById('quizActions').style.display = 'none';
            document.getElementById('quizResults').style.display = 'none';
            
            const existingErrorDiv = document.querySelector('.quiz-container .message.error');
            if (existingErrorDiv) {
                existingErrorDiv.remove();
            }

            const errorDiv = document.createElement('div');
            errorDiv.className = 'message error';
            errorDiv.innerHTML = `
                <i class="fas fa-exclamation-triangle"></i>
                ${message}
                <br><br>
                <button class="btn btn-primary" onclick="location.reload()" style="margin-top: 1rem;">
                    <i class="fas fa-redo"></i> Try Again
                </button>
            `;
            
            document.querySelector('.quiz-container').appendChild(errorDiv);
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('reviewModal');
            if (event.target === modal) {
                closeReview();
            }
        }
        
        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeReview();
            }
        });
    </script>
</body>
</html>
