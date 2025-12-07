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
$problemId = $input['problem_id'] ?? null;
$userId = $_SESSION['user_id'];

// Language configurations for execution
$languageConfigs = [
    'python3' => [
        'extension' => '.py',
        'compile_cmd' => null,
        'run_cmd' => 'python3 {file}',
        'timeout' => 10
    ],
    'java' => [
        'extension' => '.java',
        'compile_cmd' => 'javac {file}',
        'run_cmd' => 'java Main',
        'timeout' => 15
    ],
    'cpp17' => [
        'extension' => '.cpp',
        'compile_cmd' => 'g++ -std=c++17 -o {output} {file}',
        'run_cmd' => './{output}',
        'timeout' => 15
    ],
    'c' => [
        'extension' => '.c',
        'compile_cmd' => 'gcc -o {output} {file}',
        'run_cmd' => './{output}',
        'timeout' => 15
    ],
    'javascript' => [
        'extension' => '.js',
        'compile_cmd' => null,
        'run_cmd' => 'node {file}',
        'timeout' => 10
    ],
    'php' => [
        'extension' => '.php',
        'compile_cmd' => null,
        'run_cmd' => 'php {file}',
        'timeout' => 10
    ]
];

if (!isset($languageConfigs[$language])) {
    echo json_encode(['success' => false, 'error' => 'Unsupported language']);
    exit;
}

$config = $languageConfigs[$language];

try {
    // Create temporary directory for this execution
    $tempDir = sys_get_temp_dir() . '/codequest_' . uniqid();
    mkdir($tempDir, 0755, true);
    
    // Generate file names
    $fileName = 'code' . $config['extension'];
    $filePath = $tempDir . '/' . $fileName;
    $outputPath = $tempDir . '/output';
    
    // Write code to file
    file_put_contents($filePath, $code);
    
    $output = '';
    $error = '';
    $exitCode = 0;
    
    // Change to temp directory
    $oldCwd = getcwd();
    chdir($tempDir);
    
    try {
        // Compile if needed
        if ($config['compile_cmd']) {
            $compileCmd = str_replace(['{file}', '{output}'], [$fileName, 'output'], $config['compile_cmd']);
            $compileCmd .= ' 2>&1';
            
            exec($compileCmd, $compileOutput, $compileExitCode);
            
            if ($compileExitCode !== 0) {
                throw new Exception('Compilation failed: ' . implode("\n", $compileOutput));
            }
        }
        
        // Execute code
        $runCmd = str_replace(['{file}', '{output}'], [$fileName, 'output'], $config['run_cmd']);
        $runCmd .= ' 2>&1';
        
        // Add timeout
        $runCmd = "timeout {$config['timeout']} " . $runCmd;
        
        exec($runCmd, $runOutput, $exitCode);
        $output = implode("\n", $runOutput);
        
        if ($exitCode === 124) {
            throw new Exception('Code execution timed out');
        }
        
    } finally {
        // Restore working directory
        chdir($oldCwd);
    }
    
    // Clean up temporary files
    array_map('unlink', glob("$tempDir/*"));
    rmdir($tempDir);
    
    // Save submission to database

    
    // Get language ID
    $stmt = $conn->prepare("SELECT id FROM languages WHERE code = ?");
    $stmt->execute([$language]);
    $languageData = $stmt->fetch();
    $languageId = $languageData['id'] ?? null;
    
    // Determine status
    $status = ($exitCode === 0) ? 'success' : 'error';
    
    // Save code submission
    $stmt = $conn->prepare("
        INSERT INTO code_submissions (user_id, language_id, problem_id, code, output, status, created_at) 
        VALUES (?, ?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([$userId, $languageId, $problemId, $code, $output, $status]);
    
    // Update user progress if successful
    if ($status === 'success' && $languageId) {
        $stmt = $conn->prepare("
            INSERT INTO user_progress (user_id, language_id, total_submissions, successful_submissions) 
            VALUES (?, ?, 1, 1) 
            ON DUPLICATE KEY UPDATE 
                total_submissions = total_submissions + 1,
                successful_submissions = successful_submissions + 1,
                last_activity = NOW()
        ");
        $stmt->execute([$userId, $languageId]);
    } else if ($languageId) {
        $stmt = $conn->prepare("
            INSERT INTO user_progress (user_id, language_id, total_submissions, successful_submissions) 
            VALUES (?, ?, 1, 0) 
            ON DUPLICATE KEY UPDATE 
                total_submissions = total_submissions + 1,
                last_activity = NOW()
        ");
        $stmt->execute([$userId, $languageId]);
    }
    
    // Return result
    echo json_encode([
        'success' => true,
        'output' => $output,
        'status' => $status,
        'execution_time' => $config['timeout']
    ]);
    
} catch (Exception $e) {
    // Clean up on error
    if (isset($tempDir) && is_dir($tempDir)) {
        array_map('unlink', glob("$tempDir/*"));
        rmdir($tempDir);
    }
    
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
