<?php
declare(strict_types=1);

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_lifetime' => 0, // discarded by the browser on close => fresh chat next visit
]);

// Fresh chat on every open/reload: forget remembered name + conversation.
unset($_SESSION['memory'], $_SESSION['history']);
$_SESSION['csrf'] = bin2hex(random_bytes(32));

$config = require __DIR__ . '/config.php';

// Bot name / company logo may have been changed in the admin panel (SQLite settings).
$companyLogo = '';
$themeColor  = '#4f46e5';
$welcomeMessage = $config['welcome_message'] ?? "Hi! I'm Aspira Assistant, a chatbot built with Core PHP. Type 'help' to see what I can do.";
try {
    require_once __DIR__ . '/src/Database.php';
    $db = new ChatDatabase($config['database_path']);
    $db->migrate();
    $saved = $db->getSettings();
    if (($saved['bot_name'] ?? '') !== '') {
        $config['bot_name'] = $saved['bot_name'];
    }
    if (($saved['bot_tagline'] ?? '') !== '') {
        $config['bot_tagline'] = $saved['bot_tagline'];
    }
    if (($saved['welcome_message'] ?? '') !== '') {
        $welcomeMessage = $saved['welcome_message'];
    }
    $companyLogo = trim($saved['company_logo'] ?? '');
    $themeColor  = trim($saved['theme_color'] ?? '');
    if (!preg_match('/^#[0-9a-f]{6}$/i', $themeColor)) {
        $themeColor = '#4f46e5';
    }
} catch (Throwable $e) {
    // Fall back to config.php values / letter avatar.
}
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

$botName = htmlspecialchars($config['bot_name'], ENT_QUOTES, 'UTF-8');
$tagline = htmlspecialchars($config['bot_tagline'], ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $botName ?> — Chatbot</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body data-bot-name="<?= $botName ?>" data-welcome-message="<?= htmlspecialchars($welcomeMessage, ENT_QUOTES, 'UTF-8') ?>" style="--chat-brand: <?= htmlspecialchars($themeColor, ENT_QUOTES, 'UTF-8') ?>">
<main class="chat-shell">
    <header class="chat-header">
        <?php if ($companyLogo !== ''): ?>
            <img class="avatar-img" src="<?= htmlspecialchars($companyLogo, ENT_QUOTES, 'UTF-8') ?>" alt="Company logo">
        <?php else: ?>
            <div class="avatar" aria-hidden="true"><?= strtoupper(substr($botName, 0, 1)) ?></div>
        <?php endif; ?>
        <div>
            <h1><?= $botName ?></h1>
            <p><span class="dot"></span> <?= $tagline ?> · online</p>
        </div>
        <button type="button" id="clearChatBtn" class="clear-btn" title="Clear chat and start fresh">🗑 Clear</button>
    </header>

    <section id="messages" class="messages" aria-live="polite"></section>

    <div id="suggestions" class="suggestions"></div>

    <form id="chatForm" class="chat-form" autocomplete="off">
        <input type="hidden" id="csrfToken" value="<?= htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') ?>">
        <input id="messageInput" type="text" placeholder="Type a message…" maxlength="1000" aria-label="Message">
        <button type="button" id="micBtn" class="mic-btn" title="Voice input — click and speak (e.g. “service”)" aria-label="Voice input">🎤</button>
        <button type="submit" id="sendBtn">Send</button>
    </form>
</main>

<script src="assets/js/chat.js" defer></script>
</body>
</html>
