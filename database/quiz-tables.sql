-- Quiz system tables

-- Quizzes table
CREATE TABLE IF NOT EXISTS quizzes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(255) NOT NULL,
    slug VARCHAR(255) UNIQUE NOT NULL,
    description TEXT,
    language_id INT NOT NULL,
    difficulty ENUM('beginner', 'intermediate', 'advanced') DEFAULT 'beginner',
    question_count INT DEFAULT 0,
    time_limit INT DEFAULT 30, -- in minutes
    points INT DEFAULT 50,
    passing_score DECIMAL(5,2) DEFAULT 70.00, -- percentage
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE CASCADE,
    INDEX idx_language_difficulty (language_id, difficulty),
    INDEX idx_slug (slug)
);

-- Quiz questions table
CREATE TABLE IF NOT EXISTS quiz_questions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    quiz_id INT NOT NULL,
    question_text TEXT NOT NULL,
    question_type ENUM('multiple_choice', 'true_false', 'code_completion', 'code_output') DEFAULT 'multiple_choice',
    code_snippet TEXT,
    explanation TEXT,
    points INT DEFAULT 1,
    question_order INT DEFAULT 0,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE,
    INDEX idx_quiz_order (quiz_id, question_order)
);

-- Quiz question options table
CREATE TABLE IF NOT EXISTS quiz_question_options (
    id INT PRIMARY KEY AUTO_INCREMENT,
    question_id INT NOT NULL,
    option_text TEXT NOT NULL,
    is_correct BOOLEAN DEFAULT FALSE,
    option_order INT DEFAULT 0,
    FOREIGN KEY (question_id) REFERENCES quiz_questions(id) ON DELETE CASCADE,
    INDEX idx_question_order (question_id, option_order)
);

-- Quiz attempts table
CREATE TABLE IF NOT EXISTS quiz_attempts (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    quiz_id INT NOT NULL,
    score INT DEFAULT 0,
    total_questions INT NOT NULL,
    points_earned INT DEFAULT 0,
    time_taken INT, -- in minutes
    started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    completed_at TIMESTAMP NULL,
    is_completed BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE,
    INDEX idx_user_quiz (user_id, quiz_id),
    INDEX idx_completed_at (completed_at)
);

-- Quiz answers table
CREATE TABLE IF NOT EXISTS quiz_answers (
    id INT PRIMARY KEY AUTO_INCREMENT,
    attempt_id INT NOT NULL,
    question_id INT NOT NULL,
    selected_option_id INT,
    answer_text TEXT,
    is_correct BOOLEAN DEFAULT FALSE,
    points_earned INT DEFAULT 0,
    answered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (attempt_id) REFERENCES quiz_attempts(id) ON DELETE CASCADE,
    FOREIGN KEY (question_id) REFERENCES quiz_questions(id) ON DELETE CASCADE,
    FOREIGN KEY (selected_option_id) REFERENCES quiz_question_options(id) ON DELETE SET NULL,
    UNIQUE KEY unique_attempt_question (attempt_id, question_id)
);

-- Insert sample quizzes and questions
INSERT IGNORE INTO quizzes (title, slug, description, language_id, difficulty, question_count, time_limit, points) VALUES
('Python Basics', 'python-basics', 'Test your understanding of basic Python concepts', 1, 'beginner', 10, 15, 50),
('Control Structures', 'control-structures', 'Master loops and conditionals', 1, 'intermediate', 12, 20, 75),
('Functions & Methods', 'functions-methods', 'Learn about functions and methods', 1, 'intermediate', 15, 25, 100),
('Data Structures', 'data-structures', 'Advanced data structures concepts', 1, 'advanced', 18, 30, 150),
('Algorithms', 'algorithms', 'Algorithmic thinking and problem solving', 1, 'advanced', 20, 35, 200),
('Best Practices', 'best-practices', 'Coding standards and best practices', 1, 'intermediate', 14, 22, 90);

-- Insert sample questions for Python Basics quiz
INSERT IGNORE INTO quiz_questions (quiz_id, question_text, question_type, points, question_order) VALUES
(1, 'What is the correct way to create a variable in Python?', 'multiple_choice', 1, 1),
(1, 'Which of the following is a valid Python data type?', 'multiple_choice', 1, 2),
(1, 'Python is case-sensitive.', 'true_false', 1, 3),
(1, 'What will be the output of: print(type(5.0))?', 'multiple_choice', 1, 4),
(1, 'Which operator is used for exponentiation in Python?', 'multiple_choice', 1, 5);

-- Insert options for the questions
INSERT IGNORE INTO quiz_question_options (question_id, option_text, is_correct, option_order) VALUES
-- Question 1 options
(1, 'var x = 5', FALSE, 1),
(1, 'x = 5', TRUE, 2),
(1, 'int x = 5', FALSE, 3),
(1, 'declare x = 5', FALSE, 4),

-- Question 2 options
(2, 'int', TRUE, 1),
(2, 'string', FALSE, 2),
(2, 'float', TRUE, 3),
(2, 'char', FALSE, 4),

-- Question 3 options (True/False)
(3, 'True', TRUE, 1),
(3, 'False', FALSE, 2),

-- Question 4 options
(4, '<class \'int\'>', FALSE, 1),
(4, '<class \'float\'>', TRUE, 2),
(4, '<class \'str\'>', FALSE, 3),
(4, '<class \'number\'>', FALSE, 4),

-- Question 5 options
(5, '^', FALSE, 1),
(5, '**', TRUE, 2),
(5, 'pow', FALSE, 3),
(5, '^^', FALSE, 4);
