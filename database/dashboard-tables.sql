-- Create comprehensive tables for dashboard features

-- User achievements table
CREATE TABLE IF NOT EXISTS achievements (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description TEXT NOT NULL,
    icon VARCHAR(50) DEFAULT 'trophy',
    points_required INT DEFAULT 0,
    type ENUM('progress', 'streak', 'quiz', 'coding', 'special') DEFAULT 'progress',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- User earned achievements
CREATE TABLE IF NOT EXISTS user_achievements (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    achievement_id INT NOT NULL,
    earned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (achievement_id) REFERENCES achievements(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_achievement (user_id, achievement_id)
);

-- Daily challenges table
CREATE TABLE IF NOT EXISTS daily_challenges (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    difficulty ENUM('Easy', 'Medium', 'Hard') NOT NULL,
    points INT NOT NULL,
    challenge_date DATE NOT NULL,
    language_id INT,
    problem_statement TEXT,
    expected_output TEXT,
    test_cases JSON,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE SET NULL,
    INDEX idx_challenge_date (challenge_date)
);

-- User challenge completions
CREATE TABLE IF NOT EXISTS user_challenge_completions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    challenge_id INT NOT NULL,
    completed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    code_submitted TEXT,
    execution_time INT,
    points_earned INT,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (challenge_id) REFERENCES daily_challenges(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_challenge (user_id, challenge_id)
);

-- User activities table
CREATE TABLE IF NOT EXISTS user_activities (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    activity_type ENUM('quiz_completed', 'problem_solved', 'challenge_completed', 'streak_achieved', 'level_up', 'achievement_earned') NOT NULL,
    activity_description VARCHAR(255) NOT NULL,
    points_earned INT DEFAULT 0,
    metadata JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_created (user_id, created_at)
);

-- Quiz categories table
CREATE TABLE IF NOT EXISTS quiz_categories (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    language_id INT,
    difficulty_level ENUM('Beginner', 'Intermediate', 'Advanced') DEFAULT 'Beginner',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE SET NULL
);

-- Quizzes table
CREATE TABLE IF NOT EXISTS quizzes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    category_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    time_limit INT DEFAULT 300, -- in seconds
    total_questions INT DEFAULT 10,
    passing_score INT DEFAULT 70,
    points_reward INT DEFAULT 50,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id) REFERENCES quiz_categories(id) ON DELETE CASCADE
);

-- Quiz questions table
CREATE TABLE IF NOT EXISTS quiz_questions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    quiz_id INT NOT NULL,
    question_text TEXT NOT NULL,
    question_type ENUM('multiple_choice', 'true_false', 'code_completion', 'code_output') DEFAULT 'multiple_choice',
    options JSON, -- Store multiple choice options
    correct_answer TEXT NOT NULL,
    explanation TEXT,
    points INT DEFAULT 1,
    difficulty ENUM('Easy', 'Medium', 'Hard') DEFAULT 'Easy',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE
);

-- User quiz attempts table
CREATE TABLE IF NOT EXISTS user_quiz_attempts (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    quiz_id INT NOT NULL,
    score INT NOT NULL,
    total_questions INT NOT NULL,
    correct_answers INT NOT NULL,
    time_taken INT, -- in seconds
    completed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    answers JSON, -- Store user's answers
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE,
    INDEX idx_user_quiz (user_id, quiz_id)
);

-- Coding problems table
CREATE TABLE IF NOT EXISTS coding_problems (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    difficulty ENUM('Easy', 'Medium', 'Hard') NOT NULL,
    language_id INT NOT NULL,
    problem_statement TEXT NOT NULL,
    input_format TEXT,
    output_format TEXT,
    constraints TEXT,
    sample_input TEXT,
    sample_output TEXT,
    test_cases JSON,
    points INT DEFAULT 10,
    time_limit INT DEFAULT 1000, -- in milliseconds
    memory_limit INT DEFAULT 128, -- in MB
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE CASCADE,
    INDEX idx_difficulty_language (difficulty, language_id)
);

-- User problem submissions table
CREATE TABLE IF NOT EXISTS user_problem_submissions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    problem_id INT NOT NULL,
    code TEXT NOT NULL,
    language_id INT NOT NULL,
    status ENUM('Accepted', 'Wrong Answer', 'Time Limit Exceeded', 'Runtime Error', 'Compilation Error') NOT NULL,
    execution_time INT, -- in milliseconds
    memory_used INT, -- in KB
    test_cases_passed INT DEFAULT 0,
    total_test_cases INT DEFAULT 0,
    points_earned INT DEFAULT 0,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (problem_id) REFERENCES coding_problems(id) ON DELETE CASCADE,
    FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE CASCADE,
    INDEX idx_user_problem (user_id, problem_id),
    INDEX idx_status (status)
);

-- Learning paths table
CREATE TABLE IF NOT EXISTS learning_paths (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    language_id INT,
    difficulty_level ENUM('Beginner', 'Intermediate', 'Advanced') DEFAULT 'Beginner',
    estimated_hours INT DEFAULT 10,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE SET NULL
);

-- Learning path steps table
CREATE TABLE IF NOT EXISTS learning_path_steps (
    id INT PRIMARY KEY AUTO_INCREMENT,
    path_id INT NOT NULL,
    step_number INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    content_type ENUM('lesson', 'quiz', 'problem', 'project') NOT NULL,
    content_id INT, -- References quiz_id, problem_id, etc.
    is_required BOOLEAN DEFAULT TRUE,
    estimated_minutes INT DEFAULT 30,
    FOREIGN KEY (path_id) REFERENCES learning_paths(id) ON DELETE CASCADE,
    INDEX idx_path_step (path_id, step_number)
);

-- User learning path progress table
CREATE TABLE IF NOT EXISTS user_learning_progress (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    path_id INT NOT NULL,
    current_step INT DEFAULT 1,
    completed_steps INT DEFAULT 0,
    total_steps INT NOT NULL,
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_activity TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    completed_at TIMESTAMP NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (path_id) REFERENCES learning_paths(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_path (user_id, path_id)
);

-- User statistics table (enhanced)
CREATE TABLE IF NOT EXISTS user_statistics (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    total_problems_solved INT DEFAULT 0,
    total_quizzes_completed INT DEFAULT 0,
    total_challenges_completed INT DEFAULT 0,
    total_code_submissions INT DEFAULT 0,
    successful_submissions INT DEFAULT 0,
    total_time_coding INT DEFAULT 0, -- in minutes
    longest_streak INT DEFAULT 0,
    current_streak INT DEFAULT 0,
    last_activity_date DATE,
    favorite_language_id INT,
    total_points_earned INT DEFAULT 0,
    current_level INT DEFAULT 1,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (favorite_language_id) REFERENCES languages(id) ON DELETE SET NULL,
    UNIQUE KEY unique_user_stats (user_id)
);

-- Leaderboards table
CREATE TABLE IF NOT EXISTS leaderboards (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    category ENUM('overall', 'weekly', 'monthly', 'language_specific', 'challenge') NOT NULL,
    points INT NOT NULL,
    rank_position INT,
    language_id INT NULL,
    period_start DATE,
    period_end DATE,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE SET NULL,
    INDEX idx_category_points (category, points DESC),
    INDEX idx_period (period_start, period_end)
);

-- Insert sample achievements
INSERT IGNORE INTO achievements (name, description, icon, points_required, type) VALUES
('First Steps', 'Complete your first code compilation', 'baby', 0, 'coding'),
('Quiz Master', 'Score 100% on 5 quizzes', 'brain', 250, 'quiz'),
('Streak Warrior', 'Maintain a 7-day coding streak', 'fire', 350, 'streak'),
('Code Ninja', 'Solve 50 coding problems', 'code', 500, 'coding'),
('Speed Demon', 'Complete a challenge in under 5 minutes', 'bolt', 200, 'special'),
('Perfectionist', 'Get 10 problems right on first try', 'star', 300, 'coding'),
('Language Explorer', 'Write code in 5 different languages', 'globe', 400, 'progress'),
('Night Owl', 'Submit code after midnight', 'moon', 100, 'special'),
('Early Bird', 'Submit code before 6 AM', 'sun', 100, 'special'),
('Consistent Learner', 'Complete activities for 30 days', 'calendar', 600, 'streak');

-- Insert sample daily challenges for today
INSERT IGNORE INTO daily_challenges (title, description, difficulty, points, challenge_date, problem_statement) VALUES
('Array Sum Challenge', 'Calculate the sum of all elements in an array', 'Easy', 25, CURDATE(), 'Write a function that takes an array of integers and returns their sum.'),
('String Reversal', 'Reverse a string without using built-in functions', 'Medium', 50, CURDATE(), 'Write a function that reverses a string character by character.'),
('Prime Number Check', 'Determine if a number is prime', 'Hard', 100, CURDATE(), 'Write a function that checks if a given number is prime.');

-- Insert sample quiz categories
INSERT IGNORE INTO quiz_categories (name, description, difficulty_level) VALUES
('Python Basics', 'Fundamental concepts of Python programming', 'Beginner'),
('JavaScript Fundamentals', 'Core JavaScript concepts and syntax', 'Beginner'),
('Data Structures', 'Arrays, lists, stacks, queues, and trees', 'Intermediate'),
('Algorithms', 'Sorting, searching, and optimization algorithms', 'Advanced'),
('Object-Oriented Programming', 'Classes, objects, inheritance, and polymorphism', 'Intermediate');

-- Insert sample coding problems
INSERT IGNORE INTO coding_problems (title, description, difficulty, language_id, problem_statement, sample_input, sample_output, points) VALUES
('Hello World', 'Print Hello World to the console', 'Easy', 1, 'Write a program that prints "Hello, World!" to the console.', '', 'Hello, World!', 10),
('Sum of Two Numbers', 'Add two integers and return the result', 'Easy', 1, 'Write a function that takes two integers and returns their sum.', '5 3', '8', 15),
('Factorial Calculator', 'Calculate the factorial of a number', 'Medium', 1, 'Write a function that calculates the factorial of a given number.', '5', '120', 25);

-- Insert sample learning paths
INSERT IGNORE INTO learning_paths (name, description, difficulty_level, estimated_hours) VALUES
('Python for Beginners', 'Complete introduction to Python programming', 'Beginner', 20),
('Web Development with JavaScript', 'Learn JavaScript for web development', 'Beginner', 25),
('Data Structures and Algorithms', 'Master fundamental CS concepts', 'Intermediate', 40),
('Advanced Programming Concepts', 'Object-oriented and functional programming', 'Advanced', 30);
