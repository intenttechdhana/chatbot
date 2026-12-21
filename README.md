# Core PHP Chatbot

A chatbot built with **plain Core PHP 8.2+** — no framework, no Composer, no database.
It works out of the box with rule-based answers, and can optionally fall back to an
AI model (OpenAI-compatible API) when an API key is configured.

## Project structure

```
├── index.php            Chat page (UI loads here)
├── example.php          Demo website with the floating chat widget embedded
├── api/
│   └── bot.php          JSON endpoint: POST { message, _token } → { reply, intent, suggestions }
├── src/
│   └── Chatbot.php      Bot engine (name memory, lead capture, intents, AI fallback)
├── data/
│   └── intents.php      ⭐ Edit this file to teach the bot new answers
└── assets/
    ├── css/style.css
    ├── css/widget.css   Floating widget button/panel styles
    ├── js/widget.js     Embeddable widget (loads index.php in a popup iframe)
    └── js/bot.js        AJAX chat, typing indicator, quick-reply chips
```

## Admin panel (database-backed)

Open **http://localhost/chatbot/admin/** — login with password

- Answers are stored in SQLite (`data/chatbot.sqlite`, auto-created & seeded
  from `data/intents.php` on first run; direct web access blocked by
  `data/.htaccess`). Add/edit/delete/enable-disable answers — changes are live immediately.
- Business details (company, email, phone, address, hours, bot name, timezone)
  and AI settings are editable there too.
- "Reset answers to file defaults" restores everything from `data/intents.php`.
- **Change password** — in the panel.
- **Chat history** — every exchange is logged (`chat_logs` table). View the last
  100 in the panel, or click **Remove all chat history** to clear them.
- **Fresh chat on open** — opening/reloading the chat page forgets the visitor's
  name & context, a 🗑 Clear button does the same on demand, and a `pagehide`
  beacon clears the session when the page is closed.

## Embed on any website

Add before `</body>` on any page served from the same server:

```html
<link rel="stylesheet" href="chatbot/assets/css/widget.css">
<script src="chatbot/assets/js/widget.js" data-chatbot-src="chatbot/index.php" defer></script>
```

See `example.php` for a working demo.

## Run it

**Option A — PHP built-in server (any OS):**

```bash
php -S localhost:8000
```

Then open <http://localhost:8000>

**Option B — XAMPP:** copy this folder into `C:\xampp\htdocs\chatbot`, start Apache,
open <http://localhost/chatbot>

> On Windows with a broken `php.ini`, `php -n -S localhost:8000` runs PHP without the ini file.

## Try asking

| You type | Bot does |
|---|---|
| `help` | Lists everything it can do |
| `my name is Rahul` → `what is my name?` | Remembers your name for the session |
| `price`, `services`, `contact`, `where are you?` |
| `give me a quote` | Random pick from `data/intents.php` |
| `enquiry` | Lead flow: asks name → mobile → email → requirement |
| anything else | Friendly fallback (+ AI answer if a key is set) |

## Teach it new answers

Add an entry to `data/intents.php`

```php
[
    'id'       => 'refund',
    'keywords' => ['refund', 'return policy'],
    'responses' => ["We offer a 7-day refund. Email {email} to start."],
],
```

## Optional AI fallback

Set an environment variable; unknown questions are then sent to the AI, while known
FAQs (prices, contact, …) are still answered instantly by the rules above:

```bash
# Windows (PowerShell)
$env:OPENAI_API_KEY = "sk-..."
$env:OPENAI_MODEL = "gpt-4o-mini"        # optional
php -S localhost:8000
```

Works with any OpenAI-compatible endpoint via `OPENAI_BASE_URL`.

## Test the API directly

```bash
# 1) Get a session + CSRF token from the page, then POST with the same cookie jar
curl -c cookies.txt http://localhost:8000/ -o page.html
TOKEN=$(grep -o 'id="csrfToken" value="[^"]*"' page.html | sed 's/.*value="//;s/"//')
curl -b cookies.txt -d "message=hello&_token=$TOKEN" http://localhost:8000/api/bot.php
```

## Security notes built in

- CSRF token per session, `HttpOnly` + `SameSite=Lax` cookies
- Message length limit + per-session rate limit (30/min)
- All chat text rendered with `textContent` in JS (no XSS via bot/user text)
- Mobile/email inputs in the lead flow are validated before saving
