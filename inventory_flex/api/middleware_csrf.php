<?php
// api/middleware_csrf.php
// Must be included AFTER session_start() in your protected endpoints
if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'OPTIONS') {
    $headers = apache_request_headers();
    $token = $headers['x-csrf-token'] ?? $headers['X-CSRF-Token'] ?? '';
    
    if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        echo json_encode(["error" => "Security verification failed (CSRF). Refresh the page."]);
        exit;
    }
}
?>