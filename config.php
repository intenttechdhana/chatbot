<?php
/**
 * Chatbot configuration.
 * Copy values from environment variables when deploying, or edit here.
 */
return [
    'bot_name'       => getenv('BOT_NAME') ?: 'Aspira Assistant',
    'bot_tagline'    => 'Aspira Technology · Chennai',
    'welcome_message' => "Hi! I'm Aspira Assistant, a chatbot built with Core PHP. Type 'help' to see what I can do.",
    'timezone'       => getenv('BOT_TIMEZONE') ?: 'Asia/Kolkata',
    // Business info from https://aspiratechnology.in (checked Dec 2026).
    // NOTE: the website does not publish working hours — do not invent them;
    // the bot directs visitors to call / WhatsApp / email instead.
    'company'        => 'Aspira Technology',
    'email'          => 'info@aspiratechnology.in',
    'phone'          => '+91-9677077990',
    'support_phone'  => '+91-9677082990',
    'branch_phone'   => '+91-9944950038',
    'whatsapp'       => 'https://wa.me/919677744794',
    'address'        => 'No:31, 2nd Floor, Thiruneermalai Main Road, Nagelkani, Chromepet, Chennai - 600 044',
    'branch_address' => 'Rajam Complex, No 7, 2nd Floor, Rahman Nagar Main Road, Thanjavur - 613 004 (Landmark: Near Keso Cafe)',
    'hours'          => 'Please call, WhatsApp or email to confirm',
    'website'        => 'https://www.aspiratechnology.in',
    'company_logo'   => '', // '' = letter avatar; set via admin panel (upload or URL)
    'theme_color'    => '#4f46e5', // chat page brand color; set via admin panel

    // Optional AI fallback (OpenAI-compatible API).
    // Without a key the bot runs fully on its built-in rules — no cost.
    'ai' => [
        'enabled'  => (bool)(getenv('OPENAI_API_KEY')),
        'api_key'  => getenv('OPENAI_API_KEY') ?: '',
        'model'    => getenv('OPENAI_MODEL') ?: 'gpt-4o-mini',
        'base_url' => rtrim(getenv('OPENAI_BASE_URL') ?: 'https://api.openai.com/v1', '/'),
        'system'   => 'You are a helpful website assistant. Answer briefly and politely.',
    ],

    // Admin panel (admin/index.php). Default password: admin123 — CHANGE IT:
    //   php -r "echo password_hash('your-new-password', PASSWORD_DEFAULT);"
    // then replace the hash below (or set CHATBOT_ADMIN_PASSWORD_HASH env var).
    'admin_password_hash' => getenv('CHATBOT_ADMIN_PASSWORD_HASH')
        ?: '$2y$10$.hbeWVk9el.luc9kVyeuJ.Op3TD/V8SvaisAhDebWwXHU5jX3.SbG', // admin123

    // SQLite database (created automatically on first run, seeded from this
    // file + data/intents.php). Afterwards edit answers in the admin panel.
    'database_path' => __DIR__ . '/data/chatbot.sqlite',

    'limits' => [
        'max_message_length' => 1000,
        'requests_per_minute' => 30,
    ],
];
