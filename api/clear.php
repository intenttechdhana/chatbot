<?php
declare(strict_types=1);

/**
 * Clear the visitor's chat session: remembered name, conversation context
 * and rate-limit counters. Called by the "Clear chat" button and via
 * navigator.sendBeacon on pagehide, so reopening the site starts fresh.
 * POST /api/clear.php { "_token": "<csrf token>" }
 */

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_lifetime' => 0, // session cookie: discarded when the browser closes
]);

header('Content-Type: application/json; charset=utf-8');

$token = $_POST['_token'] ?? '';
if (!is_string($token) || $token === '' || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
    http_response_code(419);
    echo json_encode(['error' => 'Invalid CSRF token.']);
    exit;
}

unset($_SESSION['memory'], $_SESSION['history'], $_SESSION['hits']);

echo json_encode(['ok' => true, 'message' => 'Chat cleared. Fresh start!']);
