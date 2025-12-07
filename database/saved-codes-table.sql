-- Saved codes table for storing user's saved code snippets
CREATE TABLE IF NOT EXISTS saved_codes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    language_id INT NOT NULL,
    code TEXT NOT NULL,
    title VARCHAR(255) DEFAULT 'Untitled',
    description TEXT,
    is_public BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_language (user_id, language_id),
    INDEX idx_user_public (user_id, is_public),
    INDEX idx_language (language_id),
    INDEX idx_updated_at (updated_at)
);

-- Insert some sample saved codes for demonstration
INSERT IGNORE INTO saved_codes (user_id, language_id, code, title, description, is_public) VALUES
(1, 1, 'print("Hello from saved code!")\nprint("This is a sample saved Python code")', 'Sample Python Code', 'A simple Python hello world example', TRUE),
(1, 2, 'public class HelloWorld {\n    public static void main(String[] args) {\n        System.out.println("Hello from saved Java code!");\n    }\n}', 'Sample Java Code', 'A simple Java hello world example', TRUE);
