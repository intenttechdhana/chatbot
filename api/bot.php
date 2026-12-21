<?php
declare(strict_types=1);

/**
 * Chat API endpoint.
 * POST /api/bot.php   { "message": "hello", "_token": "<csrf token>" }
 * (named bot.php, not chat.php: some free hosts block URLs containing "chat")
 * Returns: { "reply": "...", "intent": "greeting", "suggestions": [...] }
 */

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
]);

header('Content-Type: application/json; charset=utf-8');

function fail(int $status, string $error): never
{
    http_response_code($status);
    echo json_encode(['error' => $error]);
    exit;
}

$config  = require dirname(__DIR__) . '/config.php';
$intents = require dirname(__DIR__) . '/data/intents.php';

// Prefer DB-stored answers/settings (admin panel) when SQLite is available.
// Any failure (e.g. CLI without pdo_sqlite) falls back to the file config.
try {
    require_once dirname(__DIR__) . '/src/Database.php';
    $defaults = [
        'bot_name' => $config['bot_name'], 'company' => $config['company'],
        'bot_tagline' => $config['bot_tagline'] ?? '', 'welcome_message' => $config['welcome_message'] ?? '',
        'email' => $config['email'], 'phone' => $config['phone'],
        'address' => $config['address'], 'hours' => $config['hours'],
        'support_phone' => $config['support_phone'] ?? '', 'branch_phone' => $config['branch_phone'] ?? '',
        'whatsapp' => $config['whatsapp'] ?? '', 'branch_address' => $config['branch_address'] ?? '',
        'website' => $config['website'], 'timezone' => $config['timezone'],
        'ai_enabled' => $config['ai']['enabled'] ? '1' : '0',
        'ai_api_key' => $config['ai']['api_key'], 'ai_model' => $config['ai']['model'],
        'ai_base_url' => $config['ai']['base_url'], 'ai_system' => $config['ai']['system'],
    ];
    $db = new ChatDatabase($config['database_path']);
    $db->migrate();
    $db->seed($intents, $defaults);

    $dbIntents = $db->enabledIntents();
    if ($dbIntents !== []) {
        $intents = $dbIntents;
    }
    foreach ($db->getSettings() as $key => $value) {
        if ($key === 'ai_api_key' || $value === '') {
            continue; // never overwrite a configured key with a blank setting
        }
        if (in_array($key, ['bot_name', 'bot_tagline', 'welcome_message', 'company', 'email', 'phone', 'support_phone', 'branch_phone', 'whatsapp', 'address', 'branch_address', 'hours', 'website', 'timezone'], true)) {
            $config[$key] = $value;
        }
    }
    $s = $db->getSettings();
    if (array_key_exists('ai_api_key', $s) && $s['ai_api_key'] !== '') {
        $config['ai']['api_key'] = $s['ai_api_key'];
    }
    $config['ai']['enabled'] = ($s['ai_enabled'] ?? '0') === '1' && ($config['ai']['api_key'] ?? '') !== '';
    foreach (['ai_model' => 'model', 'ai_base_url' => 'base_url', 'ai_system' => 'system'] as $sk => $ck) {
        if (($s[$sk] ?? '') !== '') {
            $config['ai'][$ck] = $s[$sk];
        }
    }
} catch (Throwable $e) {
    error_log('Chatbot DB fallback: ' . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail(405, 'Method not allowed. Use POST.');
}

// CSRF token (issued by index.php, stored in the session).
$token = $_POST['_token'] ?? '';
if (!is_string($token) || $token === '' || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
    fail(419, 'Invalid or missing CSRF token. Reload the page.');
}

// Simple rate limit: N requests per minute per session.
$now = time();
$hits = array_filter($_SESSION['hits'] ?? [], fn ($t) => $t > $now - 60);
$hits[] = $now;
$_SESSION['hits'] = $hits;
if (count($hits) > (int)$config['limits']['requests_per_minute']) {
    fail(429, 'Too many messages — please wait a moment.');
}

$message = trim((string)($_POST['message'] ?? ''));
$maxLen  = (int)$config['limits']['max_message_length'];
if ($message === '') {
    fail(422, 'Message is empty.');
}
if (strlen($message) > $maxLen) {
    fail(422, "Message is too long (max {$maxLen} characters).");
}

require_once dirname(__DIR__) . '/src/Chatbot.php';

$_SESSION['memory']  ??= [];
$_SESSION['history'] ??= [];

$bot    = new Chatbot($config, $intents, $_SESSION['memory'], $_SESSION['history']);
$result = $bot->reply($message);

// Log the exchange for the admin chat-history view (best effort).
try {
    if (isset($db)) {
        $db->logChat(session_id(), $message, $result['reply'], $result['intent']);
    }
} catch (Throwable $e) {
    // Logging must never break the chat reply.
}

// Save a completed lead (name/mobile/email/requirement) to the database.
try {
    if (isset($db) && !empty($result['lead'])) {
        $db->saveLead($result['lead'], session_id());
    }
} catch (Throwable $e) {
    error_log('Lead save failed: ' . $e->getMessage());
}

// Persist memory + short history (used as context for the optional AI fallback).
$_SESSION['memory']    = $bot->memory;
$_SESSION['history'][] = ['role' => 'user',      'content' => $message];
$_SESSION['history'][] = ['role' => 'assistant', 'content' => $result['reply']];
$_SESSION['history']   = array_slice($_SESSION['history'], -12);

echo json_encode($result + ['bot_name' => $config['bot_name']]);
