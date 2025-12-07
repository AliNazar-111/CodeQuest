<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

session_start();
require_once '../config/database.php';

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
$userId = $_SESSION['user_id'];

try {

    
    // Get language ID
    $stmt = $conn->prepare("SELECT id FROM languages WHERE code = ?");
    $stmt->execute([$language]);
    $languageData = $stmt->fetch();
    $languageId = $languageData['id'] ?? null;
    
    if (!$languageId) {
        echo json_encode(['success' => false, 'error' => 'Invalid language']);
        exit;
    }
    
    // Save or update saved code
    $stmt = $conn->prepare("
        INSERT INTO saved_codes (user_id, language_id, code, updated_at) 
        VALUES (?, ?, ?, NOW()) 
        ON DUPLICATE KEY UPDATE 
            code = VALUES(code), 
            updated_at = NOW()
    ");
    $stmt->execute([$userId, $languageId, $code]);
    
    echo json_encode(['success' => true, 'message' => 'Code saved successfully']);
    
} catch (Exception $e) {
    error_log("Save code error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Failed to save code']);
}
?>
