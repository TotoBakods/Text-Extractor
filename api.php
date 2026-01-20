<?php
// Suppress PHP errors from corrupting JSON output
error_reporting(0);
ini_set('display_errors', 0);

// Enable CORS
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// Set JSON content type early
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Configuration
$LM_STUDIO_URL = "http://147.185.221.29:49551/v1/chat/completions";
$LM_STUDIO_MODELS_URL = "http://147.185.221.29:49551/v1/models";

// Helper request function
function make_request($url, $method = 'GET', $data = null)
{
    $ch = curl_init($url);
    if ($ch === false) {
        return ['code' => 0, 'body' => null, 'error' => 'Failed to initialize cURL'];
    }

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    }

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        return ['code' => 0, 'body' => null, 'error' => $error];
    }

    return ['code' => $httpCode, 'body' => json_decode($response, true)];
}

// Handle Upload
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_FILES['file'])) {
        http_response_code(400);
        echo json_encode(['error' => 'No file uploaded']);
        exit;
    }

    $file = $_FILES['file'];

    // Check for upload errors
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $uploadErrors = [
            UPLOAD_ERR_INI_SIZE => 'File exceeds upload_max_filesize',
            UPLOAD_ERR_FORM_SIZE => 'File exceeds MAX_FILE_SIZE',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temp folder',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
            UPLOAD_ERR_EXTENSION => 'Upload stopped by extension',
        ];
        $errorMsg = $uploadErrors[$file['error']] ?? 'Unknown upload error';
        http_response_code(400);
        echo json_encode(['error' => $errorMsg]);
        exit;
    }

    // Check if tmp_name exists and is readable
    if (!is_uploaded_file($file['tmp_name']) || !is_readable($file['tmp_name'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Cannot read uploaded file']);
        exit;
    }

    $version = $_POST['version'] ?? 'v1';

    // 1. Get Loaded Model
    $model_id = null;
    $models_res = make_request($LM_STUDIO_MODELS_URL);
    if ($models_res['code'] === 200 && !empty($models_res['body']['data'])) {
        $model_id = $models_res['body']['data'][0]['id'];
    }

    // Fallback
    if (!$model_id) {
        $model_id = ($version === 'v1') ? "zai-org/glm-4.6v-flash" : "qwen/qwen3-vl-8b";
    }

    // 2. Encode Image
    $image_data = file_get_contents($file['tmp_name']);
    $base64_image = base64_encode($image_data);
    $mime_type = $file['type'] ?: 'image/jpeg';

    // 3. Prepare Payload
    $payload = [
        "model" => $model_id,
        "messages" => [
            [
                "role" => "system",
                "content" => "You are a pure OCR text extraction engine. Output ONLY the raw text found in the image. Do not add any introductory phrases like 'Here is the text', 'Sure', or 'I have extracted'. Do not use markdown code blocks unless they are part of the original text. If there is no text, return an empty string. Do not explain what you are doing. Just output the text."
            ],
            [
                "role" => "user",
                "content" => [
                    [
                        "type" => "text",
                        "text" => "Extract the text from this image strictly. Output nothing else."
                    ],
                    [
                        "type" => "image_url",
                        "image_url" => [
                            "url" => "data:$mime_type;base64,$base64_image"
                        ]
                    ]
                ]
            ]
        ],
        "temperature" => 0.1,
        "max_tokens" => -1,
        "stream" => false
    ];

    // Increase execution time for large models
    set_time_limit(300);

    // 4. Send to LM Studio
    $ch = curl_init($LM_STUDIO_URL);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 300); // 5 minute timeout
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10); // 10 second connection timeout

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $curlErrno = curl_errno($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // Check for connection errors first
    if ($response === false || $curlErrno !== 0) {
        http_response_code(503);
        echo json_encode([
            'error' => 'Cannot connect to LM Studio',
            'details' => $curlError,
            'errno' => $curlErrno,
            'hint' => 'Check if LM Studio is running and accessible from this server at ' . $LM_STUDIO_URL
        ]);
        exit;
    }

    $result = ['code' => $httpCode, 'body' => json_decode($response, true)];

    if ($result['code'] === 200) {
        $text = $result['body']['choices'][0]['message']['content'] ?? '';
        echo json_encode(['text' => $text]);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'LM Studio Error', 'details' => $result['body'], 'httpCode' => $httpCode]);
    }
} else {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
}