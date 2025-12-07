-- Additional tables for coding features

-- Practice problems table
CREATE TABLE IF NOT EXISTS practice_problems (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(255) NOT NULL,
    slug VARCHAR(255) UNIQUE NOT NULL,
    description TEXT NOT NULL,
    problem_statement TEXT NOT NULL,
    input_format TEXT,
    output_format TEXT,
    constraints TEXT,
    examples JSON,
    test_cases JSON,
    difficulty ENUM('beginner', 'intermediate', 'advanced') DEFAULT 'beginner',
    points INT DEFAULT 10,
    language_id INT NULL,
    tags JSON,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE SET NULL,
    INDEX idx_difficulty (difficulty),
    INDEX idx_language (language_id),
    INDEX idx_slug (slug)
);

-- Code submissions table
CREATE TABLE IF NOT EXISTS code_submissions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    language_id INT NOT NULL,
    problem_id INT NULL,
    code TEXT NOT NULL,
    output TEXT,
    error_message TEXT,
    status ENUM('success', 'error', 'timeout', 'compilation_error') DEFAULT 'success',
    execution_time DECIMAL(10,3),
    memory_used INT,
    test_results JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE CASCADE,
    FOREIGN KEY (problem_id) REFERENCES practice_problems(id) ON DELETE SET NULL,
    INDEX idx_user_language (user_id, language_id),
    INDEX idx_problem (problem_id),
    INDEX idx_created_at (created_at)
);

-- Learning materials table
CREATE TABLE IF NOT EXISTS learning_materials (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(255) NOT NULL,
    slug VARCHAR(255) UNIQUE NOT NULL,
    description TEXT,
    content TEXT NOT NULL,
    language_id INT NOT NULL,
    lesson_order INT DEFAULT 0,
    difficulty ENUM('beginner', 'intermediate', 'advanced') DEFAULT 'beginner',
    estimated_time INT DEFAULT 30, -- in minutes
    prerequisites JSON,
    learning_objectives JSON,
    code_examples JSON,
    exercises JSON,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE CASCADE,
    INDEX idx_language_order (language_id, lesson_order),
    INDEX idx_difficulty (difficulty),
    INDEX idx_slug (slug)
);

-- User lesson progress table
CREATE TABLE IF NOT EXISTS user_lesson_progress (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    lesson_id INT NOT NULL,
    status ENUM('not_started', 'in_progress', 'completed') DEFAULT 'not_started',
    progress_percentage DECIMAL(5,2) DEFAULT 0.00,
    time_spent INT DEFAULT 0, -- in minutes
    completed_exercises JSON,
    notes TEXT,
    started_at TIMESTAMP NULL,
    completed_at TIMESTAMP NULL,
    last_accessed TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (lesson_id) REFERENCES learning_materials(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_lesson (user_id, lesson_id),
    INDEX idx_user_status (user_id, status),
    INDEX idx_lesson (lesson_id)
);

-- Code snippets/templates table
CREATE TABLE IF NOT EXISTS code_templates (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(255) NOT NULL,
    description TEXT,
    language_id INT NOT NULL,
    template_code TEXT NOT NULL,
    category VARCHAR(100),
    tags JSON,
    is_public BOOLEAN DEFAULT TRUE,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_language_category (language_id, category),
    INDEX idx_public (is_public)
);

-- User achievements table
CREATE TABLE IF NOT EXISTS user_achievements (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    achievement_type ENUM('first_code', 'problem_solver', 'language_master', 'streak_keeper', 'fast_learner') NOT NULL,
    achievement_data JSON,
    earned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_type (user_id, achievement_type),
    INDEX idx_earned_at (earned_at)
);

-- Insert sample practice problems
INSERT IGNORE INTO practice_problems (title, slug, description, problem_statement, difficulty, points, examples, test_cases) VALUES
('Hello World', 'hello-world', 'Write a program that prints Hello, World!', 
'Write a program that outputs the text "Hello, World!" to the console.', 
'beginner', 10,
'[{"input": "", "output": "Hello, World!"}]',
'[{"input": "", "expected_output": "Hello, World!", "points": 10}]'),

('Sum of Two Numbers', 'sum-two-numbers', 'Calculate the sum of two integers', 
'Write a function that takes two integers as input and returns their sum.',
'beginner', 15,
'[{"input": "5 3", "output": "8"}, {"input": "10 -2", "output": "8"}]',
'[{"input": "5 3", "expected_output": "8", "points": 5}, {"input": "10 -2", "expected_output": "8", "points": 5}, {"input": "0 0", "expected_output": "0", "points": 5}]'),

('Fibonacci Sequence', 'fibonacci', 'Generate Fibonacci numbers', 
'Write a function that generates the first n numbers in the Fibonacci sequence.',
'intermediate', 25,
'[{"input": "5", "output": "[0, 1, 1, 2, 3]"}, {"input": "8", "output": "[0, 1, 1, 2, 3, 5, 8, 13]"}]',
'[{"input": "5", "expected_output": "[0, 1, 1, 2, 3]", "points": 10}, {"input": "8", "expected_output": "[0, 1, 1, 2, 3, 5, 8, 13]", "points": 15}]'),

('Palindrome Checker', 'palindrome', 'Check if a string is a palindrome', 
'Write a function to determine if a given string is a palindrome (reads the same forwards and backwards).',
'intermediate', 20,
'[{"input": "racecar", "output": "true"}, {"input": "hello", "output": "false"}]',
'[{"input": "racecar", "expected_output": "true", "points": 7}, {"input": "hello", "expected_output": "false", "points": 7}, {"input": "A man a plan a canal Panama", "expected_output": "true", "points": 6}]'),

('Binary Search', 'binary-search', 'Implement binary search algorithm', 
'Implement binary search to find the index of a target element in a sorted array.',
'advanced', 40,
'[{"input": "[1,3,5,7,9] 7", "output": "3"}, {"input": "[1,3,5,7,9] 2", "output": "-1"}]',
'[{"input": "[1,3,5,7,9] 7", "expected_output": "3", "points": 15}, {"input": "[1,3,5,7,9] 2", "expected_output": "-1", "points": 15}, {"input": "[1,2,3,4,5,6,7,8,9,10] 1", "expected_output": "0", "points": 10}]');

-- Insert sample learning materials for Python
INSERT IGNORE INTO learning_materials (title, slug, description, content, language_id, lesson_order, difficulty, estimated_time) VALUES
('Python Basics', 'python-basics', 'Introduction to Python programming', 
'<h2>Welcome to Python!</h2><p>Python is a high-level, interpreted programming language known for its simplicity and readability.</p><h3>Key Features:</h3><ul><li>Easy to learn and use</li><li>Interpreted language</li><li>Object-oriented</li><li>Large standard library</li></ul>', 
1, 1, 'beginner', 30),

('Variables and Data Types', 'python-variables', 'Learn about Python variables and data types', 
'<h2>Variables in Python</h2><p>Variables are used to store data values. Python has various data types including:</p><ul><li>int (integers)</li><li>float (decimal numbers)</li><li>str (strings)</li><li>bool (boolean)</li><li>list (arrays)</li><li>dict (dictionaries)</li></ul><pre><code>name = "Alice"\nage = 25\nheight = 5.6\nis_student = True</code></pre>', 
1, 2, 'beginner', 45),

('Control Structures', 'python-control', 'Loops and conditional statements', 
'<h2>Control Flow in Python</h2><p>Control structures allow you to control the flow of your program.</p><h3>If Statements:</h3><pre><code>if age >= 18:\n    print("Adult")\nelse:\n    print("Minor")</code></pre><h3>Loops:</h3><pre><code>for i in range(5):\n    print(i)\n\nwhile x < 10:\n    x += 1</code></pre>', 
1, 3, 'intermediate', 60);

-- Insert sample code templates
INSERT IGNORE INTO code_templates (name, description, language_id, template_code, category) VALUES
('Basic Python Function', 'Template for a basic Python function', 1, 
'def function_name(parameter1, parameter2):\n    """\n    Description of what the function does\n    \n    Args:\n        parameter1: Description\n        parameter2: Description\n    \n    Returns:\n        Description of return value\n    """\n    # Your code here\n    return result', 'functions'),

('Python Class Template', 'Template for a Python class', 1,
'class ClassName:\n    """\n    Description of the class\n    """\n    \n    def __init__(self, parameter):\n        """\n        Initialize the class\n        \n        Args:\n            parameter: Description\n        """\n        self.parameter = parameter\n    \n    def method_name(self):\n        """\n        Description of the method\n        """\n        # Your code here\n        pass', 'classes'),

('Java Main Method', 'Template for Java main method', 2,
'public class Main {\n    public static void main(String[] args) {\n        // Your code here\n        System.out.println("Hello, World!");\n    }\n}', 'basic'),

('C++ Basic Template', 'Template for C++ programs', 3,
'#include <iostream>\n#include <vector>\n#include <string>\nusing namespace std;\n\nint main() {\n    // Your code here\n    cout << "Hello, World!" << endl;\n    return 0;\n}', 'basic');
