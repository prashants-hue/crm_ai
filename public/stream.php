<?php
/**
 * stream.php — OpenAI SSE streaming proxy
 *
 * Place this file on your PHP server.
 * Set your API key via OPENAI_API_KEY environment variable.
 *
 * Usage: called by frontend via fetch()
 */

define('OPENAI_API_KEY', getenv('OPENAI_API_KEY') ?: '');
define('OPENAI_API_URL', 'https://api.openai.com/v1/chat/completions');
define('MODEL', 'gpt-4o');

// CORS (adjust origin in production)
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

if (OPENAI_API_KEY === '') {
    http_response_code(500);
    echo json_encode(['error' => 'OPENAI_API_KEY is not configured']);
    exit;
}

// Read and validate incoming request
$body = file_get_contents('php://input');
$payload = json_decode($body, true);

if (empty($payload['messages']) || !is_array($payload['messages'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing or invalid "messages" array']);
    exit;
}

// Build OpenAI request body
$openaiPayload = json_encode([
    'model' => $payload['model'] ?? MODEL,
    'messages' => $payload['messages'],
    'stream' => true,
    'max_tokens' => $payload['max_tokens'] ?? 1024,
    'temperature' => $payload['temperature'] ?? 0.7,
]);

// SSE headers
header('Content-Type: text/event-stream');
header('Cache-Control: no-cache');
header('X-Accel-Buffering: no'); // disable Nginx buffering
set_time_limit(0);
ob_implicit_flush(true);
if (ob_get_level()) {
    ob_end_flush();
}

// Open a streaming cURL request to OpenAI
$ch = curl_init(OPENAI_API_URL);

curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $openaiPayload,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . OPENAI_API_KEY,
    ],
    CURLOPT_RETURNTRANSFER => false, // stream directly
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_TIMEOUT => 120,

    // Write callback: called for every chunk cURL receives
    CURLOPT_WRITEFUNCTION => function ($ch, $data) {
        // OpenAI sends newline-delimited SSE lines.
        // Forward each non-empty line straight to the browser.
        $lines = explode("\n", $data);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            // Forward the raw SSE line (already in "data: {...}" format)
            echo $line . "\n\n";
            flush();

            // Stop reading after the [DONE] sentinel
            if ($line === 'data: [DONE]') {
                return 0; // returning 0 aborts cURL cleanly
            }
        }
        return strlen($data);
    },
]);

$result = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErrNo = curl_errno($ch);
$curlError = curl_error($ch);
curl_close($ch);

// Surface errors as SSE events so the client can handle them
// errno 23 (CURLE_WRITE_ERROR) is expected: we return 0 from the write
// callback to abort cURL after the [DONE] sentinel — not a real error.
if ($curlError && $curlErrNo !== 23) {
    echo 'data: ' . json_encode(['error' => $curlError]) . "\n\n";
    flush();
}

if ($httpCode && $httpCode >= 400) {
    echo 'data: ' . json_encode(['error' => "OpenAI returned HTTP {$httpCode}"]) . "\n\n";
    flush();
}

