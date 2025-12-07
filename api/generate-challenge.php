<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET');
header('Access-Control-Allow-Headers: Content-Type');

session_start();
require_once '../config/database.php';

// Set timezone for consistent date/time operations
date_default_timezone_set('Asia/Karachi');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// Gemini API configuration - Replace with your actual API key
$geminiApiKey = 'YOUR_GEMINI_API_KEY'; // Replace with your actual Gemini API key
$geminiApiUrl = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent';

try {
    $conn = Database::getInstance()->getConnection();
    $userId = $_SESSION['user_id'];
    $today = date('Y-m-d');

    // Get all available languages
    $stmt = $conn->prepare("SELECT * FROM languages WHERE is_active = 1 ORDER BY name");
    $stmt->execute();
    $languages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($languages)) {
        throw new Exception('No programming languages found in database. Please add languages to proceed.');
    }

    // Check if challenges for today already exist
    $stmt = $conn->prepare("
        SELECT COUNT(*) as challenge_count 
        FROM daily_challenges   
        WHERE challenge_date = ? AND is_active = 1
    ");
    $stmt->execute([$today]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    $existingChallengesCount = $result['challenge_count'];

    if ($existingChallengesCount >= 3) {
        // Load and return existing challenges with completion status
        $stmt = $conn->prepare("
            SELECT dc.*, 
                   CASE WHEN ucc.id IS NOT NULL THEN 1 ELSE 0 END as completed,
                   COALESCE(ucc.is_correct, 0) as is_correct,
                   COALESCE(ucc.points_earned, 0) as points_earned,
                   ucc.selected_answer as user_selected_answer
            FROM daily_challenges dc
            LEFT JOIN user_challenge_completions ucc ON dc.id = ucc.challenge_id AND ucc.user_id = ? AND DATE(ucc.completed_at) = ?
            WHERE dc.challenge_date = ? AND dc.is_active = 1
            ORDER BY dc.language_code, dc.difficulty
        ");
        $stmt->execute([$userId, $today, $today]);
        $challenges = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'challenges' => $challenges,
            'generated' => false,
            'message' => 'Loaded existing challenges for today'
        ]);
        exit;
    }

    // No challenges yet — generate 3 random ones
    $difficulties = ['Easy', 'Medium', 'Hard'];
    $languageDifficultyPairs = [];

    foreach ($languages as $language) {
        foreach ($difficulties as $difficulty) {
            $languageDifficultyPairs[] = [
                'language' => $language,
                'difficulty' => $difficulty
            ];
        }
    }

    shuffle($languageDifficultyPairs);
    $selectedPairs = array_slice($languageDifficultyPairs, 0, 3); // Select 3 unique pairs

    $generatedChallenges = [];

    foreach ($selectedPairs as $pair) {
        $language = $pair['language'];
        $difficulty = $pair['difficulty'];

        try {
            $challenge = generateChallengeWithGemini($language, $difficulty, $geminiApiKey, $geminiApiUrl);

            if ($challenge) {
                $stmt = $conn->prepare("
                    INSERT INTO daily_challenges 
                    (title, description, difficulty, points, challenge_date, language_code, 
                     problem_statement, sample_input, sample_output, multiple_choice_options, 
                     correct_answer, explanation, starter_code, test_cases) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $points = getPointsForDifficulty($difficulty);

                $stmt->execute([
                    $challenge['title'],
                    $challenge['description'],
                    $difficulty,
                    $points,
                    $today, // Use $today for challenge_date
                    $language['code'],
                    $challenge['problem_statement'],
                    $challenge['sample_input'],
                    $challenge['sample_output'],
                    json_encode($challenge['options']),
                    $challenge['correct_answer'],
                    $challenge['explanation'],
                    $challenge['starter_code'],
                    json_encode($challenge['test_cases'])
                ]);

                $challenge['id'] = $conn->lastInsertId();
                $challenge['completed'] = 0; // Newly generated challenges are not completed
                $challenge['is_correct'] = 0;
                $challenge['points_earned'] = 0;
                $challenge['language_name'] = $language['name'];
                $generatedChallenges[] = $challenge;
            } else {
                error_log("Gemini returned no challenge for {$language['name']} - {$difficulty}");
                // Continue to next pair, don't throw error yet to try generating other challenges
            }
        } catch (Exception $e) {
            error_log("Error generating challenge with Gemini for {$language['name']} - {$difficulty}: " . $e->getMessage());
            // Continue to next pair, don't throw error yet
        }
    }

    if (empty($generatedChallenges)) {
        throw new Exception('Failed to generate any challenges with Gemini AI. Please try again later.');
    }

    echo json_encode([
        'success' => true,
        'challenges' => $generatedChallenges,
        'generated' => true,
        'message' => 'Generated ' . count($generatedChallenges) . ' random challenges for today'
    ]);

} catch (Exception $e) {
    error_log("Error in generate-challenge.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}


function generateChallengeWithGemini($language, $difficulty, $apiKey, $apiUrl) {
    $prompt = generateChallengePrompt($difficulty, $language);
    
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
            'maxOutputTokens' => 2048
        ]
    ];
    
    // Make request to Gemini API
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $apiUrl . '?key=' . $apiKey);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($geminiData));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30); // 30 second timeout
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode !== 200) {
        error_log("Gemini API request failed with HTTP code: " . $httpCode . " Response: " . $response);
        throw new Exception('Gemini API request failed with status ' . $httpCode);
    }
    
    $geminiResponse = json_decode($response, true);
    
    if (!isset($geminiResponse['candidates'][0]['content']['parts'][0]['text'])) {
        error_log("Invalid Gemini API response structure: " . json_encode($geminiResponse));
        throw new Exception('Invalid Gemini API response structure. Could not extract challenge text.');
    }
    
    $challengeText = $geminiResponse['candidates'][0]['content']['parts'][0]['text'];
    return parseChallengeResponse($challengeText);
}

function generateChallengePrompt($difficulty, $language) {
    $langName = $language['name'];
    $langCode = $language['code'];
    
    $difficultyDescriptions = [
        'Easy' => 'basic programming concepts like variables, loops, and simple algorithms',
        'Medium' => 'intermediate concepts like data structures, string manipulation, and algorithm optimization',
        'Hard' => 'advanced algorithms, complex data structures, and optimization problems'
    ];
    
    $description = $difficultyDescriptions[$difficulty] ?? $difficultyDescriptions['Easy'];
    
    return "Generate a {$difficulty} level coding challenge for {$langName} programming language. 
The challenge should test {$description}.

Please provide the response in the following JSON format:
{
    \"title\": \"Challenge Title (max 50 characters)\",
    \"description\": \"Brief description of what the challenge tests (max 100 characters)\",
    \"problem_statement\": \"Detailed problem description with clear requirements and constraints\",
    \"sample_input\": \"Example input data\",
    \"sample_output\": \"Expected output for the sample input\",
    \"starter_code\": \"Basic code template in {$langName} to get started\",
    \"options\": [
        \"Option A: First approach description\",
        \"Option B: Second approach description\", 
        \"Option C: Third approach description\",
        \"Option D: Fourth approach description\"
    ],
    \"correct_answer\": \"Options with approach exact same description\",
    \"explanation\": \"Detailed explanation of why this approach is correct and most efficient\",
    \"test_cases\": [
        {\"input\": \"test input 1\", \"output\": \"expected output 1\"},
        {\"input\": \"test input 2\", \"output\": \"expected output 2\"},
        {\"input\": \"test input 3\", \"output\": \"expected output 3\"}
    ]
}

Requirements:
- Make the challenge appropriate for {$difficulty} level
- Use {$langName} syntax in starter code
- Provide realistic test cases (at least 3)
- Make sure the problem is solvable and well-defined
- Include edge cases in test cases
- Ensure 'options' array has exactly 4 elements.
- Ensure 'correct_answer' is one of the exact strings from the 'options' array.
- Ensure 'test_cases' array has at least 3 elements, each with 'input' and 'output' keys.";
}

function parseChallengeResponse($response) {
    // Try to extract JSON from the response
    $jsonStart = strpos($response, '{');
    $jsonEnd = strrpos($response, '}');
    
    if ($jsonStart !== false && $jsonEnd !== false) {
        $jsonString = substr($response, $jsonStart, $jsonEnd - $jsonStart + 1);
        $data = json_decode($jsonString, true);
        
        if ($data && 
            isset($data['title'], $data['description'], $data['problem_statement'], 
                  $data['sample_input'], $data['sample_output'], $data['starter_code'],
                  $data['options'], $data['correct_answer'], $data['explanation'], $data['test_cases']) &&
            is_array($data['options']) && count($data['options']) === 4 &&
            in_array($data['correct_answer'], $data['options']) &&
            is_array($data['test_cases']) && count($data['test_cases']) >= 3
        ) {
            return $data;
        }
    }
    
    error_log("Failed to parse Gemini response or validation failed: " . $response);
    throw new Exception('Failed to parse Gemini response or generated challenge is invalid. Please try again.');
}

function getPointsForDifficulty($difficulty) {
    switch (strtolower($difficulty)) {
        case 'easy': return 25;
        case 'medium': return 50;
        case 'hard': return 100;
        default: return 25;
    }
}
?>
