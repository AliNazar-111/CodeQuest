-- Enhanced daily challenges table
DROP TABLE IF EXISTS daily_challenges;
CREATE TABLE daily_challenges (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    difficulty ENUM('Easy', 'Medium', 'Hard') NOT NULL,
    points INT NOT NULL,
    challenge_date DATE NOT NULL,
    language_code VARCHAR(20),
    problem_statement TEXT NOT NULL,
    sample_input TEXT,
    sample_output TEXT,
    multiple_choice_options JSON,
    correct_answer VARCHAR(500),
    explanation TEXT,
    starter_code TEXT,
    test_cases JSON,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_challenge_date_difficulty (challenge_date, difficulty),
    INDEX idx_language_date (language_code, challenge_date)
);

-- Enhanced user challenge completions table
DROP TABLE IF EXISTS user_challenge_completions;
CREATE TABLE user_challenge_completions (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    challenge_id INT NOT NULL,
    selected_answer VARCHAR(500),
    submitted_code TEXT,
    is_correct BOOLEAN DEFAULT FALSE,
    points_earned INT DEFAULT 0,
    time_taken INT, -- in seconds
    completed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (challenge_id) REFERENCES daily_challenges(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_challenge (user_id, challenge_id),
    INDEX idx_user_completed (user_id, completed_at),
    INDEX idx_challenge_stats (challenge_id, is_correct)
);

-- Add challenge-related achievements
INSERT IGNORE INTO achievements (name, description, icon, points_required, type) VALUES
('First Challenge', 'Complete your first daily challenge', 'trophy', 0, 'challenge'),
('Challenge Novice', 'Complete 5 daily challenges', 'medal', 125, 'challenge'),
('Challenge Expert', 'Complete 10 daily challenges', 'star', 250, 'challenge'),
('Challenge Master', 'Complete 25 daily challenges', 'crown', 625, 'challenge'),
('Challenge Legend', 'Complete 50 daily challenges', 'gem', 1250, 'challenge'),
('Perfect Week', 'Complete challenges for 7 consecutive days', 'calendar-check', 350, 'streak'),
('Speed Demon', 'Complete a challenge in under 2 minutes', 'bolt', 200, 'special'),
('Code Warrior', 'Complete 3 hard challenges', 'sword', 300, 'challenge'),
('Early Bird', 'Complete a challenge before 8 AM', 'sun', 150, 'special'),
('Night Owl', 'Complete a challenge after 10 PM', 'moon', 150, 'special');

-- Sample challenges for fallback
INSERT IGNORE INTO daily_challenges 
(title, description, difficulty, points, challenge_date, language_code, problem_statement, sample_input, sample_output, multiple_choice_options, correct_answer, explanation, starter_code, test_cases) 
VALUES
('Array Sum Challenge', 'Calculate the sum of all elements in an array', 'Easy', 25, CURDATE(), 'python3', 
'Write a function that takes an array of integers and returns their sum.', 
'[1, 2, 3, 4, 5]', '15',
'["Option A: Use a for loop to iterate and sum", "Option B: Use recursion to sum elements", "Option C: Use built-in sum() function", "Option D: Use while loop with index"]',
'Option A', 'A for loop is the most straightforward and efficient approach for summing array elements.',
'def array_sum(arr):\n    # Your code here\n    pass',
'[{"input": "[1,2,3]", "output": "6"}, {"input": "[10,20,30]", "output": "60"}]'),

('String Reversal', 'Reverse a string without using built-in functions', 'Medium', 50, CURDATE(), 'python3',
'Write a function that reverses a string character by character without using built-in reverse functions.',
'"hello"', '"olleh"',
'["Option A: Use two pointers approach", "Option B: Use stack data structure", "Option C: Use recursion", "Option D: Convert to array and reverse"]',
'Option A', 'Two pointers approach is most efficient with O(1) space complexity.',
'def reverse_string(s):\n    # Your code here\n    pass',
'[{"input": "abc", "output": "cba"}, {"input": "hello", "output": "olleh"}]'),

('Prime Number Check', 'Determine if a number is prime efficiently', 'Hard', 100, CURDATE(), 'python3',
'Write an efficient function to check if a given number is prime.',
'17', 'true',
'["Option A: Check divisibility up to sqrt(n)", "Option B: Check all numbers from 2 to n-1", "Option C: Use Sieve of Eratosthenes", "Option D: Check only even numbers"]',
'Option A', 'Checking up to sqrt(n) is optimal for single number primality test.',
'def is_prime(n):\n    # Your code here\n    pass',
'[{"input": "17", "output": "true"}, {"input": "4", "output": "false"}]');
