<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

session_start();

require_once '../config/database.php';

date_default_timezone_set('Asia/Karachi');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

// Gemini API configuration
$geminiApiKey = 'YOUR_GEMINI_API_KEY';
$geminiApiUrl = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent';

if (!$geminiApiKey) {
    error_log('GEMINI_API_KEY environment variable is not set.');
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server configuration error: Gemini API key missing.']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method == 'OPTIONS') {
    http_response_code(200);
    exit();
}

if ($method == 'POST') {
    $data = json_decode(file_get_contents('php://input'));
    $topic_id = isset($data->topic_id) ? intval($data->topic_id) : 0;
    $num_questions = isset($data->num_questions) ? intval($data->num_questions) : 5;

    if ($topic_id <= 0 || $num_questions <= 0) {
        echo json_encode(['message' => 'Invalid topic_id or num_questions.']);
        exit();
    }

    $conn = db_connect();
    if (!$conn) {
        echo json_encode(['message' => 'Database connection failed.']);
        exit();
    }

    $sql = 'SELECT q.id, q.question_text, q.options,
                   CAST(MAX(CASE WHEN dqo.is_correct = 1 THEN dqo.option_order END) AS UNSIGNED) as correct_answer_index_from_db
            FROM questions q
            LEFT JOIN default_question_options dqo ON q.id = dqo.question_id
            WHERE q.topic_id = ?
            GROUP BY q.id
            ORDER BY RAND()
            LIMIT ?';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $topic_id, $num_questions);
    $stmt->execute();
    $result = $stmt->get_result();
    $existingQuestions = $result->fetch_all(MYSQLI_ASSOC);

    $formattedQuestions = [];
    foreach ($existingQuestions as $question) {
        $options = explode('|||', $question['options']);
        $cleanedOptions = array_map('trim', $options);
        $cleanedOptions = array_filter($cleanedOptions, fn($v) => $v !== '');

        $formattedQuestions[] = [
            'id' => (int) $question['id'],
            'question_text' => $question['question_text'],
            'options' => $cleanedOptions,
            'correct_answer' => (int) $question['correct_answer_index_from_db'],
        ];
    }

    $conn->close();
    echo json_encode($formattedQuestions);
    exit();
} else {
    // ✅ FIX: Wrap logic in try-catch block
    try {
        $conn = Database::getInstance()->getConnection();
        $userId = $_SESSION['user_id'];
        $today = date('Y-m-d');

        $stmt = $conn->prepare('
            SELECT uqa.*, JSON_LENGTH(uqa.answers) as answer_count
            FROM user_quiz_attempts uqa 
            WHERE uqa.user_id = ? AND DATE(uqa.completed_at) = ?
            ORDER BY uqa.completed_at DESC 
            LIMIT 1
        ');
        $stmt->execute([$userId, $today]);
        $existingAttempt = $stmt->fetch();

        if ($existingAttempt && $existingAttempt['answer_count'] > 0) {
            echo json_encode([
                'success' => true,
                'quiz_completed' => true,
                'results' => [
                    'score' => $existingAttempt['score'],
                    'total_questions' => $existingAttempt['total_questions'],
                    'correct_answers' => $existingAttempt['correct_answers'],
                    'time_taken' => $existingAttempt['time_taken'],
                    'completed_at' => $existingAttempt['completed_at']
                ],
                'message' => "You have already completed today's quiz!"
            ]);
            exit;
        }

        $conn->exec('SET SESSION group_concat_max_len = 10240;');
        $stmt = $conn->prepare("
            SELECT dq.*, l.name as language_name,
                   GROUP_CONCAT(dqo.option_text ORDER BY dqo.option_order SEPARATOR '|||') as options,
                   MAX(CASE WHEN dqo.is_correct = 1 THEN dqo.option_order END) as correct_answer_index_from_db
            FROM daily_quizzes dq
            JOIN languages l ON dq.language_id = l.id
            JOIN daily_quiz_options dqo ON dq.id = dqo.question_id
            WHERE dq.quiz_date = ?
            GROUP BY dq.id
            ORDER BY dq.question_order
            LIMIT 10
        ");
        $stmt->execute([$today]);
        $existingQuestions = $stmt->fetchAll();

        if (count($existingQuestions) === 10) {
            $formattedQuestions = [];
            foreach ($existingQuestions as $question) {
                $options = explode('|||', $question['options']);
                $cleanedOptions = array_filter(array_map('trim', $options), fn($v) => $v !== '');

                $formattedQuestions[] = [
                    'id' => $question['id'],
                    'question_text' => $question['question_text'],
                    'question_type' => $question['question_type'],
                    'code_snippet' => $question['code_snippet'],
                    'options' => array_values($cleanedOptions),
                    'correct_answer' => (int) $question['correct_answer_index_from_db'],
                    'explanation' => $question['explanation'],
                    'points' => $question['points'],
                    'difficulty' => $question['difficulty'],
                    'language_id' => $question['language_id'],
                    'language_name' => $question['language_name'],
                    'question_order' => $question['question_order']
                ];
            }
            echo json_encode([
                'success' => true,
                'quiz' => $formattedQuestions,
                'generated' => false,
                'message' => 'Loaded existing daily quiz with 10 questions'
            ]);
            exit;
        }

        $stmt = $conn->prepare('SELECT * FROM languages WHERE is_active = 1 ORDER BY name');
        $stmt->execute();
        $languages = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($languages)) {
            throw new Exception('No programming languages found');
        }

        $dailyQuestions = [];
        $questionCount = 10;
        $maxAttempts = 50;
        $attempts = 0;
        $usedQuestionHashes = [];

        while (count($dailyQuestions) < $questionCount && $attempts < $maxAttempts) {
            $attempts++;
            $randomLanguage = $languages[array_rand($languages)];

            try {
                $question = generateQuestionWithGemini($randomLanguage, count($dailyQuestions) + 1, $geminiApiKey, $geminiApiUrl);
                $questionHash = md5(trim($question['question_text']) . trim((string) $question['code_snippet']));

                if (!in_array($questionHash, $usedQuestionHashes)) {
                    $question['language_id'] = $randomLanguage['id'];
                    $question['language_name'] = $randomLanguage['name'];
                    $question['question_order'] = count($dailyQuestions) + 1;
                    $dailyQuestions[] = $question;
                    $usedQuestionHashes[] = $questionHash;
                }
            } catch (Exception $e) {
                error_log('Error generating question: ' . $e->getMessage());
                continue;
            }
        }

        if (count($dailyQuestions) < 10) {
            throw new Exception('Only ' . count($dailyQuestions) . ' questions were generated. Try again.');
        }

        foreach ($dailyQuestions as $index => $question) {
            if (!isset($question['options']) || count($question['options']) !== 4) {
                throw new Exception('Invalid option count in question ' . ($index + 1));
            }
            if (!is_int($question['correct_answer']) || $question['correct_answer'] < 0 || $question['correct_answer'] > 3) {
                throw new Exception('Invalid correct answer index in question ' . ($index + 1));
            }
        }

        saveQuestionsToDatabase($conn, $dailyQuestions, $today, $userId);

        echo json_encode([
            'success' => true,
            'quiz' => $dailyQuestions,
            'generated' => true,
            'message' => 'Generated new daily quiz with 10 unique questions'
        ]);
        exit;
    } catch (Exception $e) {
        error_log('Error in generate-quiz.php: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ]);
        exit;
    }
}

function generateQuestionWithGemini($language, $questionNumber, $apiKey, $apiUrl)
{
    $difficulties = ['easy', 'medium', 'hard'];
    $difficulty = $difficulties[array_rand($difficulties)];

    $prompt = "Generate a {$difficulty} level programming quiz question for {$language['name']} programming language.
Please provide the response in the following JSON format:
{
    \"question_text\": \"Clear and concise question (max 150 characters)\",
    \"question_type\": \"multiple_choice\",
    \"code_snippet\": \"Code example if needed (can be null, use proper {$language['name']} syntax)\",
    \"options\": [
        \"Option A text (must not be empty)\",
        \"Option B text (must not be empty)\", 
        \"Option C text (must not be empty)\",
        \"Option D text (must not be empty)\"
    ],
    \"correct_answer\": 0,
    \"explanation\": \"Brief explanation of why this answer is correct (max 200 characters)\",
    \"points\": 10,
    \"difficulty\": \"{$difficulty}\"
}
Requirements:
- Make sure the question is unique and tests practical knowledge of {$language['name']} programming.
- All 4 options must contain meaningful text and not be empty.
- 'correct_answer' must be an integer (0-3) corresponding to the index of the correct option.";

    $geminiData = [
        'contents' => [
            [
                'parts' => [
                    ['text' => $prompt]
                ]
            ]
        ],
        'generationConfig' => [
            'temperature' => 0.7,
            'topK' => 40,
            'topP' => 0.95,
            'maxOutputTokens' => 1024
        ]
    ];

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $apiUrl . '?key=' . $apiKey);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($geminiData));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);  // Ensure SSL verification is on
    curl_setopt($ch, CURLOPT_USERAGENT, 'CodeQuest/1.0');  // Add a user agent

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($curlError) {
        error_log('Gemini API cURL Error: ' . $curlError);
        throw new Exception('Gemini API network error: ' . $curlError);
    }

    if ($httpCode !== 200) {
        error_log('Gemini API request failed with HTTP code: ' . $httpCode . ' Response: ' . $response);
        throw new Exception('Gemini API request failed with status ' . $httpCode . '. Response: ' . substr($response, 0, 200));
    }

    $geminiResponse = json_decode($response, true);

    if (!isset($geminiResponse['candidates'][0]['content']['parts'][0]['text'])) {
        error_log('Invalid Gemini API response structure: ' . json_encode($geminiResponse));
        throw new Exception('Invalid Gemini API response structure. Could not extract question text.');
    }

    return parseQuestionResponse($geminiResponse['candidates'][0]['content']['parts'][0]['text']);
}

function parseQuestionResponse($response)
{
    // Find JSON in the response
    $jsonStart = strpos($response, '{');
    $jsonEnd = strrpos($response, '}');

    if ($jsonStart !== false && $jsonEnd !== false) {
        $jsonString = substr($response, $jsonStart, $jsonEnd - $jsonStart + 1);
        $data = json_decode($jsonString, true);

        if ($data === null && json_last_error() !== JSON_ERROR_NONE) {
            error_log('JSON decoding error in parseQuestionResponse: ' . json_last_error_msg() . ' Raw JSON: ' . $jsonString);
            throw new Exception('Failed to decode JSON from Gemini response.');
        }

        if ($data &&
                isset($data['question_text'], $data['options'], $data['correct_answer'], $data['explanation'], $data['points'], $data['difficulty']) &&
                is_array($data['options']) &&
                count($data['options']) === 4) {
            // Validate that all options are non-empty
            foreach ($data['options'] as $index => $option) {
                if (trim($option) === '') {
                    error_log('Gemini generated empty option for question: ' . $data['question_text'] . ' at index ' . $index);
                    throw new Exception('Gemini generated an empty option. Please try again.');
                }
            }
            // Validate correct_answer index
            if (!is_int($data['correct_answer']) || $data['correct_answer'] < 0 || $data['correct_answer'] > 3) {
                error_log('Invalid correct_answer index from Gemini: ' . ($data['correct_answer'] ?? 'null') . ' for question: ' . $data['question_text']);
                throw new Exception('Gemini generated an invalid correct answer index. Please try again.');
            }

            return $data;
        }
    }

    error_log('Failed to parse Gemini response or invalid question format. Response: ' . $response);
    throw new Exception('Failed to parse Gemini response or invalid question format. Please try again.');
}

function saveQuestionsToDatabase($conn, $questions, $today, $userId)
{
    $conn->beginTransaction();

    try {
        // Clear existing questions for today
        $stmt = $conn->prepare('DELETE FROM daily_quiz_options WHERE question_id IN (SELECT id FROM daily_quizzes WHERE quiz_date = ?)');
        $stmt->execute([$today]);

        $stmt = $conn->prepare('DELETE FROM daily_quizzes WHERE quiz_date = ?');
        $stmt->execute([$today]);

        foreach ($questions as $question) {
            // Insert question
            $stmt = $conn->prepare('
                INSERT INTO daily_quizzes 
                (userid, quiz_date, language_id, question_order, question_text, question_type, 
                 code_snippet, explanation, points, difficulty) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([
                $userId,
                $today,
                $question['language_id'],
                $question['question_order'],
                $question['question_text'],
                $question['question_type'],
                $question['code_snippet'],
                $question['explanation'],
                $question['points'],
                $question['difficulty']
            ]);
            $questionId = $conn->lastInsertId();

            // Insert options
            foreach ($question['options'] as $index => $option) {
                $stmt = $conn->prepare('
                    INSERT INTO daily_quiz_options 
                    (question_id, option_text, is_correct, option_order) 
                    VALUES (?, ?, ?, ?)
                ');
                $stmt->execute([
                    $questionId,
                    $option,
                    ($index === $question['correct_answer']) ? 1 : 0,
                    $index
                ]);
            }
        }

        $conn->commit();
    } catch (Exception $e) {
        $conn->rollBack();
        error_log('Database transaction failed in saveQuestionsToDatabase: ' . $e->getMessage());
        throw $e;
    }
}
?>
