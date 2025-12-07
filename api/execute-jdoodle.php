<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

session_start();
require_once 'config.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

// Get request data
$input = json_decode(file_get_contents('php://input'), true);

if (!$input || !isset($input['code']) || !isset($input['language'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid request data']);
    exit;
}

$code = $input['code'];
$language = $input['language'];
$stdin = $input['input'] ?? '';
$userId = $_SESSION['user_id'];

// JDoodle API credentials
$clientId = 'YOUR_JDOODLE_CLIENT_ID';
$clientSecret = 'YOUR_JDOODLE_CLIENT_SECRET';

// Language mappings for JDoodle
$languageMap = [
    'python3' => 'python3',
    'java' => 'java',
    'cpp17' => 'cpp17',
    'c' => 'c',
    'javascript' => 'nodejs',
    'php' => 'php'
];

// Version index mappings for JDoodle (these are version indices, not version strings)
$versionMap = [
    'python3' => '4',
    'java' => '4',
    'cpp17' => '2',
    'c' => '5',
    'nodejs' => '4',
    'php' => '4'
];

if (!isset($languageMap[$language])) {
    echo json_encode(['success' => false, 'error' => 'Unsupported language']);
    exit;
}

$jdoodleLanguage = $languageMap[$language];
$jdoodleVersion = $versionMap[$language];

try {
    // Prepare JDoodle API request
    // $apiUrl = 'https://api.jdoodle.com/v1/execute';

    $requestData = [
        'clientId' => $clientId,
        'clientSecret' => $clientSecret,
        'script' => $code,
        'language' => $jdoodleLanguage,
        'versionIndex' => $jdoodleVersion,
        'stdin' => $stdin
    ];

    // Initialize cURL
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $apiUrl);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($requestData));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_USERAGENT, 'CodeQuest/1.0');

    // Execute request
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($curlError) {
        throw new Exception('Network Error: ' . $curlError);
    }

    if ($httpCode !== 200) {
        throw new Exception('API Error: HTTP ' . $httpCode . ' - ' . $response);
    }

    $result = json_decode($response, true);

    if (!$result) {
        throw new Exception('Invalid response from JDoodle API');
    }

    // Check for API errors
    if (isset($result['error'])) {
        throw new Exception('JDoodle API Error: ' . $result['error']);
    }

    // Save submission to database

    // Get language ID
    $stmt = $conn->prepare('SELECT id FROM languages WHERE code = ?');
    $stmt->execute([$language]);
    $languageData = $stmt->fetch();
    $languageId = $languageData['id'] ?? null;

    // Determine status based on JDoodle response
    $status = 'success';
    $hasError = false;

    if (isset($result['statusCode']) && $result['statusCode'] !== 200) {
        $status = 'error';
        $hasError = true;
    }

    if (isset($result['error']) && !empty(trim($result['error']))) {
        $hasError = true;
        if (strpos($result['error'], 'compilation') !== false ||
                strpos($result['error'], 'syntax') !== false) {
            $status = 'compilation_error';
        } else {
            $status = 'runtime_error';
        }
    }

    // Save code submission
    if ($languageId) {
        $stmt = $conn->prepare('
            INSERT INTO code_submissions (user_id, language_id, code, output, error_message, status, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ');
        $stmt->execute([
            $userId,
            $languageId,
            $code,
            $result['output'] ?? '',
            $result['error'] ?? '',
            $status
        ]);

        // Update user progress
        if (!$hasError) {
            $stmt = $conn->prepare('
                INSERT INTO user_progress (user_id, language_id, total_submissions, successful_submissions) 
                VALUES (?, ?, 1, 1) 
                ON DUPLICATE KEY UPDATE 
                    total_submissions = total_submissions + 1,
                    successful_submissions = successful_submissions + 1,
                    last_activity = NOW()
            ');
            $stmt->execute([$userId, $languageId]);
        } else {
            $stmt = $conn->prepare('
                INSERT INTO user_progress (user_id, language_id, total_submissions, successful_submissions) 
                VALUES (?, ?, 1, 0) 
                ON DUPLICATE KEY UPDATE 
                    total_submissions = total_submissions + 1,
                    last_activity = NOW()
            ');
            $stmt->execute([$userId, $languageId]);
        }
    }

    // Return formatted result
    echo json_encode([
        'success' => true,
        'output' => $result['output'] ?? '',
        'error' => $result['error'] ?? '',
        'statusCode' => $result['statusCode'] ?? 200,
        'memory' => $result['memory'] ?? null,
        'cpuTime' => $result['cpuTime'] ?? null,
        'language' => $jdoodleLanguage,
        'version' => $jdoodleVersion,
        'hasError' => $hasError
    ]);
} catch (Exception $e) {
    error_log('JDoodle API Error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
