<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demo Website — Chatbot Widget</title>
    <link rel="stylesheet" href="assets/css/widget.css">
    <style>
        body { font-family: system-ui, Arial, sans-serif; margin: 0; color: #1e293b; }
        header { background: #4f46e5; color: #fff; padding: 18px 24px; }
        main { max-width: 820px; margin: 0 auto; padding: 32px 24px; line-height: 1.7; }
        code { background: #eef2ff; padding: 2px 6px; border-radius: 6px; }
    </style>
</head>
<body>
<header><strong>Your Company</strong></header>
<main>
    <h1>Demo website</h1>
    <p>This is a plain webpage with the Core PHP chatbot embedded as a floating widget (bottom-right 💬).</p>
    <p>Click the chat button and try: <code>help</code>, <code>price</code>, <code>my name is Rahul</code>, <code>enquiry</code></p>
    <p>To embed the bot on any other page on this server, add these two lines before <code>&lt;/body&gt;</code>:</p>
    <pre>&lt;link rel="stylesheet" href="chatbot/assets/css/widget.css"&gt;
&lt;script src="chatbot/assets/js/widget.js" data-chatbot-src="chatbot/index.php" defer&gt;&lt;/script&gt;</pre>
</main>

<!-- Chatbot widget: loads index.php in a popup iframe -->
<script src="assets/js/widget.js" data-chatbot-src="index.php" defer></script>
</body>
</html>
