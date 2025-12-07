<?php

// Set timezone for consistent date/time operations
date_default_timezone_set('Asia/Karachi');

// Gemini API configuration - Replace with your actual API key
// This should ideally come from a config file or environment variables
$geminiApiKey = 'YOUR_GEMINI_API_KEY';  // Replace with your actual Gemini API key
$geminiApiUrl = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent';

function getPointsForDifficulty($difficulty)
{
    switch (strtolower($difficulty)) {
        case 'easy':
            return 25;
        case 'medium':
            return 50;
        case 'hard':
            return 100;
        default:
            return 25;
    }
}

function generateChallengePrompt($difficulty, $language)
{
    $langName = $language['name'];
    $langCode = $language['code'];

    $difficultyDescriptions = [
        'Easy' => 'basic programming concepts like variables, loops, and simple algorithms',
        'Medium' => 'intermediate concepts like data structures, string manipulation, and algorithm optimization',
        'Hard' => 'advanced algorithms, complex data structures, and optimization problems'
    ];

    $description = $difficultyDescriptions[$difficulty] ?? $difficultyDescriptions['Easy'];

    return "Generate a \{$difficulty\} level coding challenge for \{$langName\} programming language. 
The challenge should test \{$description\}.

Please provide the response in the following JSON format:
\{
    \"title\": \"Challenge Title (max 50 characters)\",
    \"description\": \"Brief description of what the challenge tests (max 100 characters)\",
    \"problem_statement\": \"Detailed problem description with clear requirements and constraints\",
    \"sample_input\": \"Example input data\",
    \"sample_output\": \"Expected output for the sample input\",
    \"starter_code\": \"Basic code template in \{$langName\} to get started\",
    \"options\": [
        \"Option A: First approach description\",
        \"Option B: Second approach description\", 
        \"Option C: Third approach description\",
        \"Option D: Fourth approach description\"
    ],
    \"correct_answer\": \"Options with approach exact same description\",
    \"explanation\": \"Detailed explanation of why this approach is correct and most efficient\",
    \"test_cases\": [
        \{\"input\": \"test input 1\", \"output\": \"expected output 1\"\},
        \{\"input\": \"test input 2\", \"output\": \"expected output 2\"\},
        \{\"input\": \"test input 3\", \"output\": \"expected output 3\"\}
    ]
\}

Requirements:
- Make the challenge appropriate for \{$difficulty\} level
- Use \{$langName\} syntax in starter code
- Provide realistic test cases (at least 3)
- Make sure the problem is solvable and well-defined
- Include edge cases in test cases
- Ensure 'options' array has exactly 4 elements.
- Ensure 'correct_answer' is one of the exact strings from the 'options' array.
- Ensure 'test_cases' array has at least 3 elements, each with 'input' and 'output' keys.";
}

function parseChallengeResponse($response)
{
    // Try to extract JSON from the response
    $jsonStart = strpos($response, '\{');
    $jsonEnd = strrpos($response, '\}');

    if ($jsonStart !== false && $jsonEnd !== false) {
        $jsonString = substr($response, $jsonStart, $jsonEnd - $jsonStart + 1);
        $data = json_decode($jsonString, true);

        if ($data &&
                isset($data['title'], $data['description'], $data['problem_statement'],
                    $data['sample_input'], $data['sample_output'], $data['starter_code'],
                    $data['options'], $data['correct_answer'], $data['explanation'], $data['test_cases']) &&
                is_array($data['options']) &&
                count($data['options']) === 4 &&
                in_array($data['correct_answer'], $data['options']) &&
                is_array($data['test_cases']) &&
                count($data['test_cases']) >= 3) {
            return $data;
        }
    }

    error_log('Failed to parse Gemini response or validation failed: ' . $response);
    throw new Exception('Failed to parse Gemini response or generated challenge is invalid. Please try again.');
}

function generateChallengeWithGemini($language, $difficulty, $apiKey, $apiUrl)
{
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
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);  // 30 second timeout

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200) {
        error_log('Gemini API request failed with HTTP code: ' . $httpCode . ' Response: ' . $response);
        throw new Exception('Gemini API request failed with status ' . $httpCode);
    }

    $geminiResponse = json_decode($response, true);

    if (!isset($geminiResponse['candidates'][0]['content']['parts'][0]['text'])) {
        error_log('Invalid Gemini API response structure: ' . json_encode($geminiResponse));
        throw new Exception('Invalid Gemini API response structure. Could not extract challenge text.');
    }

    $challengeText = $geminiResponse['candidates'][0]['content']['parts'][0]['text'];
    return parseChallengeResponse($challengeText);
}

function generateDailyChallenges($conn, $userId, $geminiApiKey, $geminiApiUrl)
{
    $today = date('Y-m-d');

    // Get all available languages
    $stmt = $conn->prepare('SELECT * FROM languages WHERE is_active = 1 ORDER BY name');
    $stmt->execute();
    $languages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($languages)) {
        error_log('No programming languages found in database. Cannot generate challenges.');
        return false;
    }

    // Check if challenges for today already exist
    $stmt = $conn->prepare('
        SELECT COUNT(*) as challenge_count 
        FROM daily_challenges   
        WHERE challenge_date = ? AND is_active = 1
    ');
    $stmt->execute([$today]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    $existingChallengesCount = $result['challenge_count'];

    if ($existingChallengesCount >= 3) {
        // Challenges already exist, no need to generate
        return true;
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
    $selectedPairs = array_slice($languageDifficultyPairs, 0, 3);  // Select 3 unique pairs

    $generatedCount = 0;
    foreach ($selectedPairs as $pair) {
        $language = $pair['language'];
        $difficulty = $pair['difficulty'];

        try {
            $challenge = generateChallengeWithGemini($language, $difficulty, $geminiApiKey, $geminiApiUrl);

            if ($challenge) {
                $stmt = $conn->prepare('
                    INSERT INTO daily_challenges 
                    (title, description, difficulty, points, challenge_date, language_code, 
                     problem_statement, sample_input, sample_output, multiple_choice_options, 
                     correct_answer, explanation, starter_code, test_cases) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ');

                $points = getPointsForDifficulty($difficulty);

                $stmt->execute([
                    $challenge['title'],
                    $challenge['description'],
                    $difficulty,
                    $points,
                    $today,  // Use $today for challenge_date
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
                $generatedCount++;
            } else {
                error_log("Gemini returned no challenge for {$language['name']} - {$difficulty}");
            }
        } catch (Exception $e) {
            error_log("Error generating challenge with Gemini for {$language['name']} - {$difficulty}: " . $e->getMessage());
        }
    }
    return $generatedCount > 0;  // Return true if at least one challenge was generated
}
?>
