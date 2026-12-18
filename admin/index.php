<?php
declare(strict_types=1);

/**
 * Chatbot admin panel — edit bot answers, business details and AI settings.
 * Changes are stored in SQLite (data/chatbot.sqlite) and take effect immediately.
 * Login: password from config.php 'admin_password_hash' (default: admin123).
 */

session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);

$config  = require dirname(__DIR__) . '/config.php';
$intents = require dirname(__DIR__) . '/data/intents.php';
require_once dirname(__DIR__) . '/src/Database.php';

function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
/**
 * Stored timestamps are UTC (SQLite datetime('now')); display them in the
 * configured timezone, e.g. "18 Dec 2026, 09:15 PM IST".
 */
function formatInTimezone(string $utc, string $tz): string
{
    try {
        $dt = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
        return $dt->setTimezone(new DateTimeZone($tz !== '' ? $tz : 'Asia/Kolkata'))->format('d M Y, h:i A T');
    } catch (Throwable $e) {
        return $utc;
    }
}
/** Build a URL for one paginated section, preserving the other sections' pages. */
function pageUrl(string $param, int $page, ?string $anchor = null): string
{
    $q = $_GET;
    unset($q['edit'], $q['ajax']);
    $q[$param] = $page;
    $url = 'index.php?' . http_build_query($q);
    // Jump back to the section after the page reload instead of landing at the top.
    return $anchor !== null && $anchor !== '' ? $url . '#' . $anchor : $url;
}

/** Prev / numbered pages / Next + "Showing X–Y of Z". Empty when only one page. */
function paginationHtml(string $param, int $page, int $totalPages, int $total, int $perPage): string
{
    if ($totalPages <= 1) {
        return '';
    }
    $from = $total === 0 ? 0 : ($page - 1) * $perPage + 1;
    $to   = min($total, $page * $perPage);
    $anchors = ['page_answers' => 'answers', 'page_chats' => 'chat-history', 'page_leads' => 'leads'];
    $anchor = $anchors[$param] ?? null;
    $html = '<nav class="pagination" aria-label="Pagination">';
    $html .= '<span class="info">Showing ' . $from . '–' . $to . ' of ' . $total . '</span>';
    $html .= $page > 1
        ? '<a href="' . h(pageUrl($param, $page - 1, $anchor)) . '">‹ Prev</a>'
        : '<span class="disabled">‹ Prev</span>';
    $pages = [1, $totalPages];
    for ($i = $page - 2; $i <= $page + 2; $i++) {
        if ($i >= 1 && $i <= $totalPages) $pages[] = $i;
    }
    $pages = array_values(array_unique($pages));
    sort($pages);
    $prev = 0;
    foreach ($pages as $p) {
        if ($prev && $p - $prev > 1) $html .= '<span class="disabled">…</span>';
        $html .= $p === $page
            ? '<span class="current">' . $p . '</span>'
            : '<a href="' . h(pageUrl($param, $p, $anchor)) . '">' . $p . '</a>';
        $prev = $p;
    }
    $html .= $page < $totalPages
        ? '<a href="' . h(pageUrl($param, $page + 1, $anchor)) . '">Next ›</a>'
        : '<span class="disabled">Next ›</span>';
    return $html . '</nav>';
}
function lines(string $text): array
{
    $out = [];
    foreach (preg_split('/\r\n|\r|\n|,/', $text) ?: [] as $line) {
        $line = trim($line);
        if ($line !== '') $out[] = $line;
    }
    return $out;
}
function csrf(): string { return $_SESSION['admin_csrf'] ??= bin2hex(random_bytes(32)); }
function checkCsrf(): void
{
    if (!hash_equals($_SESSION['admin_csrf'] ?? '', (string)($_POST['_token'] ?? ''))) {
        http_response_code(419);
        exit('Invalid CSRF token. <a href="index.php">Back</a>');
    }
}
function redirect(string $msg = ''): never
{
    if ($msg !== '') $_SESSION['flash'] = $msg;
    header('Location: index.php');
    exit;
}

try {
    $db = new ChatDatabase($config['database_path']);
    $db->migrate();
    $db->seed($intents, [
        'bot_name' => $config['bot_name'], 'company' => $config['company'],
        'bot_tagline' => $config['bot_tagline'] ?? '', 'welcome_message' => $config['welcome_message'] ?? '',
        'email' => $config['email'], 'phone' => $config['phone'],
        'address' => $config['address'], 'hours' => $config['hours'],
        'support_phone' => $config['support_phone'] ?? '', 'branch_phone' => $config['branch_phone'] ?? '',
        'whatsapp' => $config['whatsapp'] ?? '', 'branch_address' => $config['branch_address'] ?? '',
        'company_logo' => $config['company_logo'] ?? '',
        'theme_color' => $config['theme_color'] ?? '#4f46e5',
        'website' => $config['website'], 'timezone' => $config['timezone'],
        'ai_enabled' => $config['ai']['enabled'] ? '1' : '0',
        'ai_api_key' => $config['ai']['api_key'], 'ai_model' => $config['ai']['model'],
        'ai_base_url' => $config['ai']['base_url'], 'ai_system' => $config['ai']['system'],
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    exit('Database error: ' . h($e->getMessage()) . '<br>Check that pdo_sqlite is enabled and data/ is writable.');
}

// ---- Actions -------------------------------------------------------------
$action = $_POST['action'] ?? '';
if ($action === 'login') {
    checkCsrf();
    // Password changed in this panel (stored in DB settings) wins over config.php.
    $storedHash    = $db->getSettings()['admin_password_hash'] ?? '';
    $effectiveHash = $storedHash !== '' ? $storedHash : $config['admin_password_hash'];
    if (password_verify((string)($_POST['password'] ?? ''), $effectiveHash)) {
        $_SESSION['admin'] = true;
        redirect('Logged in.');
    }
    $_SESSION['error'] = 'Wrong password.';
    header('Location: index.php'); exit;
}
if ($action === 'logout') {
    checkCsrf();
    unset($_SESSION['admin']);
    redirect('Logged out.');
}

if (!empty($_SESSION['admin'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        checkCsrf();
        if ($action === 'save_intent') {
            $id = (int)($_POST['id'] ?? 0);
            $intentId = trim((string)($_POST['intent_id'] ?? ''));
            $responses = lines((string)($_POST['responses'] ?? ''));
            if ($intentId === '' || $responses === []) {
                $_SESSION['error'] = 'Intent ID and at least one response are required.';
                header('Location: index.php'); exit;
            }
            $db->saveIntent($id ?: null, [
                'intent_id'   => $intentId,
                'keywords'    => lines((string)($_POST['keywords'] ?? '')),
                'responses'   => $responses,
                'suggestions' => lines((string)($_POST['suggestions'] ?? '')),
                'enabled'     => !empty($_POST['enabled']),
            ]);
            redirect($id ? 'Answer updated — live now.' : 'Answer added — live now.');
        }
        if ($action === 'delete_intent') {
            $db->deleteIntent((int)($_POST['id'] ?? 0));
            redirect('Answer deleted.');
        }
        if ($action === 'reset_intents') {
            $db->resetIntents($intents);
            redirect('Answers reset to data/intents.php defaults.');
        }
        if ($action === 'change_password') {
            $storedHash    = $db->getSettings()['admin_password_hash'] ?? '';
            $effectiveHash = $storedHash !== '' ? $storedHash : $config['admin_password_hash'];
            $current = (string)($_POST['current_password'] ?? '');
            $new     = (string)($_POST['new_password'] ?? '');
            $confirm = (string)($_POST['confirm_password'] ?? '');
            if (!password_verify($current, $effectiveHash)) {
                $_SESSION['error'] = 'Current password is wrong.';
                header('Location: index.php'); exit;
            }
            if (strlen($new) < 8 || $new !== $confirm) {
                $_SESSION['error'] = 'New password must be 8+ characters and match its confirmation.';
                header('Location: index.php'); exit;
            }
            $db->setSettings(['admin_password_hash' => password_hash($new, PASSWORD_DEFAULT)]);
            redirect('Password updated. Use it next login.');
        }
        if ($action === 'clear_leads') {
            $db->clearLeads();
            redirect('Leads removed.');
        }
        if ($action === 'clear_chat_logs') {
            $db->clearChatLogs();
            redirect('Chat history removed.');
        }
        if ($action === 'save_theme_color') {
            $color = strtolower(trim((string)($_POST['theme_color'] ?? '')));
            if (!preg_match('/^#[0-9a-f]{6}$/', $color)) {
                $_SESSION['error'] = 'Invalid color — use a 6-digit hex like #4f46e5.';
                header('Location: index.php'); exit;
            }
            $db->setSettings(['theme_color' => $color]);
            redirect('Chat theme color updated — live now.');
        }
        if ($action === 'reset_theme_color') {
            $db->setSettings(['theme_color' => '#4f46e5']);
            redirect('Chat theme color reset to default indigo.');
        }
        if ($action === 'upload_logo') {
            $file = $_FILES['logo'] ?? null;
            if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                $_SESSION['error'] = 'No logo file received. Choose a PNG/JPG/WebP/GIF image.';
                header('Location: index.php'); exit;
            }
            if ($file['size'] > 2 * 1024 * 1024) {
                $_SESSION['error'] = 'Logo is too large (max 2 MB).';
                header('Location: index.php'); exit;
            }
            $info = @getimagesize($file['tmp_name']);
            $exts = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'];
            $mime = $info['mime'] ?? '';
            if ($info === false || !isset($exts[$mime])) {
                $_SESSION['error'] = 'Invalid image. Use PNG, JPG, WebP or GIF.';
                header('Location: index.php'); exit;
            }
            $dir = dirname(__DIR__) . '/assets/uploads';
            if (!is_dir($dir)) mkdir($dir, 0775, true);
            foreach (glob($dir . '/company-logo.*') ?: [] as $old) unlink($old);
            $name = 'company-logo.' . $exts[$mime];
            if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
                $_SESSION['error'] = 'Could not save the uploaded logo.';
                header('Location: index.php'); exit;
            }
            $db->setSettings(['company_logo' => 'assets/uploads/' . $name]);
            redirect('Logo uploaded — live on the chat page.');
        }
        if ($action === 'save_logo_url') {
            $url = trim((string)($_POST['logo_url'] ?? ''));
            if ($url === '' || (!preg_match('#^https?://#i', $url) && !preg_match('#^[a-z0-9/._-]+$#i', $url))) {
                $_SESSION['error'] = 'Enter a valid logo URL (https://…) or relative path.';
                header('Location: index.php'); exit;
            }
            $db->setSettings(['company_logo' => $url]);
            redirect('Logo URL saved — live on the chat page.');
        }
        if ($action === 'remove_logo') {
            // Always clean up any locally uploaded logo files, whatever the current setting is.
            $dir = dirname(__DIR__) . '/assets/uploads';
            foreach (glob($dir . '/company-logo.*') ?: [] as $old) unlink($old);
            $db->setSettings(['company_logo' => '']);
            redirect('Logo removed — chat shows the letter avatar again.');
        }
        if ($action === 'save_settings') {
            $settings = [];
            foreach (['bot_name', 'bot_tagline', 'welcome_message', 'company', 'email', 'phone', 'support_phone', 'branch_phone', 'whatsapp', 'address', 'branch_address', 'hours', 'website', 'timezone', 'ai_model', 'ai_base_url', 'ai_system'] as $k) {
                $settings[$k] = trim((string)($_POST[$k] ?? ''));
            }
            $settings['ai_enabled'] = !empty($_POST['ai_enabled']) ? '1' : '0';
            // Blank API key field = keep the existing key.
            $key = trim((string)($_POST['ai_api_key'] ?? ''));
            if ($key !== '') $settings['ai_api_key'] = $key;
            $db->setSettings($settings);
            redirect('Settings saved — live now.');
        }
    }
}

// ---- View data -------------------------------------------------------------
$loggedIn = !empty($_SESSION['admin']);
$flash = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);
$error = $_SESSION['error'] ?? ''; unset($_SESSION['error']);
$settings   = $loggedIn ? $db->getSettings() : [];
$editIntent = null;
if ($loggedIn && isset($_GET['edit'])) {
    $editIntent = $db->findIntent((int)$_GET['edit']);
}
$aiOn = ($settings['ai_enabled'] ?? '0') === '1' && ($settings['ai_api_key'] ?? '') !== '';

// ---- Pagination (All answers / Chat history / Leads) ----------------------
$perPageAnswers = 10;
$perPageChats   = 15;
$perPageLeads   = 10;
$totalAnswers   = $loggedIn ? $db->intentCount() : 0;
$enabledAnswers = $loggedIn ? $db->enabledIntentCount() : 0;
$totalChats     = $loggedIn ? $db->chatLogCount() : 0;
$totalLeads     = $loggedIn ? $db->leadCount() : 0;
$answersPages   = max(1, (int)ceil($totalAnswers / $perPageAnswers));
$chatPages      = max(1, (int)ceil($totalChats / $perPageChats));
$leadsPages     = max(1, (int)ceil($totalLeads / $perPageLeads));
$answersPage = $loggedIn ? min(max(1, (int)($_GET['page_answers'] ?? 1)), $answersPages) : 1;
$chatsPage   = $loggedIn ? min(max(1, (int)($_GET['page_chats'] ?? 1)), $chatPages) : 1;
$leadsPage   = $loggedIn ? min(max(1, (int)($_GET['page_leads'] ?? 1)), $leadsPages) : 1;

$allIntents = $loggedIn ? $db->allIntents($perPageAnswers, ($answersPage - 1) * $perPageAnswers) : [];
$chatLogs   = $loggedIn ? $db->chatLogs($perPageChats, ($chatsPage - 1) * $perPageChats) : [];
$leadsList  = $loggedIn ? $db->leads($perPageLeads, ($leadsPage - 1) * $perPageLeads) : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Chatbot Admin</title>
<style>
  :root{
    --bg:#f4f6fb; --card:#fff; --ink:#0f172a; --muted:#64748b; --line:#e5e9f2;
    --brand:#4f46e5; --brand2:#7c3aed; --brandSoft:#eef2ff;
    --ok:#16a34a; --okBg:#dcfce7; --bad:#dc2626; --badBg:#fee2e2;
    --radius:16px; --shadow:0 1px 3px rgba(15,23,42,.06),0 10px 30px -12px rgba(15,23,42,.12);
  }
  *{box-sizing:border-box}
  html{scroll-behavior:smooth}
  body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;margin:0;background:var(--bg);color:var(--ink);font-size:15px}
  a{color:var(--brand);text-decoration:none} a:hover{text-decoration:underline}
  code{background:var(--brandSoft);color:#3730a3;padding:2px 7px;border-radius:6px;font-size:.86em}

  /* ---------- Layout: sidebar + main ---------- */
  .layout{display:flex;min-height:100vh}
  .sidebar{
    width:262px;flex:0 0 262px;position:sticky;top:0;height:100vh;overflow-y:auto;
    background:linear-gradient(180deg,#131a2e 0%,#1b2340 55%,#241a4d 100%);
    color:#cbd5e1;padding:26px 18px;display:flex;flex-direction:column;gap:8px;
  }
  .brand{display:flex;align-items:center;gap:12px;padding:4px 8px 22px}
  .brand .logo{width:44px;height:44px;border-radius:13px;display:grid;place-items:center;font-size:23px;
    background:linear-gradient(135deg,var(--brand),var(--brand2));color:#fff;box-shadow:0 8px 18px -6px rgba(99,102,241,.7)}
  .brand strong{display:block;color:#fff;font-size:16px;line-height:1.2}
  .brand span{font-size:12px;color:#94a3b8}
  .nav-label{font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:#64748b;margin:16px 10px 6px}
  .nav a{display:flex;align-items:center;gap:10px;color:#cbd5e1;padding:10px 12px;border-radius:10px;font-size:14px;font-weight:500}
  .nav a:hover{background:rgba(255,255,255,.08);text-decoration:none;color:#fff}
  .nav a .ic{width:20px;text-align:center}
  .sidebar .spacer{flex:1}
  .logout-btn{width:100%;text-align:left;background:rgba(255,255,255,.06);color:#e2e8f0;border:1px solid rgba(255,255,255,.12)}
  .logout-btn:hover{background:rgba(220,38,38,.25)}
  .main{flex:1;min-width:0;padding:30px clamp(16px,3vw,38px) 48px}
  .main-inner{max-width:1040px;margin:0 auto}
  .page-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;margin-bottom:22px;flex-wrap:wrap}
  .page-head h1{margin:0;font-size:26px;letter-spacing:-.02em}
  .page-head p{margin:4px 0 0;color:var(--muted);font-size:14px}
  section.card{scroll-margin-top:22px}

  /* ---------- Cards & stats ---------- */
  .card{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:24px;margin-bottom:20px;box-shadow:var(--shadow)}
  .card h2{font-size:17px;margin:0 0 6px;display:flex;align-items:center;gap:10px;flex-wrap:wrap}
  .card .sub{color:var(--muted);font-size:13px;margin:0 0 14px}
  .stats{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:20px}
  .stat{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:18px 20px;box-shadow:var(--shadow)}
  .stat .n{font-size:28px;font-weight:800;letter-spacing:-.02em;line-height:1.1}
  .stat .l{color:var(--muted);font-size:13px;margin-top:5px;display:flex;align-items:center;gap:7px}
  .stat .bar{height:5px;border-radius:99px;background:var(--brandSoft);margin-top:12px;overflow:hidden}
  .stat .bar i{display:block;height:100%;background:linear-gradient(90deg,var(--brand),var(--brand2));border-radius:99px}

  /* ---------- Forms ---------- */
  label{display:block;font-size:13px;font-weight:600;margin:14px 0 6px;color:#334155}
  input,textarea{width:100%;padding:10px 13px;border:1.5px solid #dbe2ef;border-radius:10px;font-size:14px;font-family:inherit;background:#fbfcfe;transition:border-color .15s,box-shadow .15s}
  input:focus,textarea:focus{outline:none;border-color:var(--brand);background:#fff;box-shadow:0 0 0 4px rgba(79,70,229,.14)}
  input[type=checkbox]{accent-color:var(--brand)}
  textarea{min-height:76px;resize:vertical;line-height:1.55}
  .row{display:flex;gap:16px;flex-wrap:wrap}.row>div{flex:1;min-width:220px}
  button{background:linear-gradient(135deg,var(--brand),var(--brand2));color:#fff;border:0;border-radius:10px;padding:10px 18px;font-weight:600;font-size:14px;cursor:pointer;box-shadow:0 6px 14px -6px rgba(79,70,229,.55);transition:transform .1s,box-shadow .15s}
  button:hover{transform:translateY(-1px);box-shadow:0 9px 18px -6px rgba(79,70,229,.6)}
  button:active{transform:translateY(0)}
  button.secondary{background:#fff;color:#334155;border:1.5px solid #dbe2ef;box-shadow:none}
  button.secondary:hover{border-color:#a5b4fc;color:var(--brand)}
  button.danger{background:linear-gradient(135deg,#dc2626,#b91c1c);box-shadow:0 6px 14px -6px rgba(220,38,38,.5)}

  /* ---------- Tables & pills ---------- */
  .table-wrap{overflow-x:auto;margin:0 -24px;padding:0 24px}
  table{width:100%;border-collapse:collapse;font-size:14px;min-width:560px}
  th{font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);text-align:left;padding:10px 12px;border-bottom:2px solid var(--line)}
  td{padding:12px;border-bottom:1px solid var(--line);text-align:left;vertical-align:top}
  tbody tr:hover td{background:#f8faff}
  .pill{font-size:12px;font-weight:600;padding:3px 11px;border-radius:999px;background:var(--brandSoft);color:#3730a3;white-space:nowrap}
  .pill.off{background:#f1f5f9;color:var(--muted)}

  /* ---------- Pagination ---------- */
  .pagination{display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin-top:16px}
  .pagination a,.pagination span{padding:7px 12px;border:1.5px solid #dbe2ef;border-radius:9px;background:#fff;font-weight:600;font-size:13px;color:#334155}
  .pagination a:hover{border-color:#a5b4fc;color:var(--brand);text-decoration:none}
  .pagination .current{background:linear-gradient(135deg,var(--brand),var(--brand2));color:#fff;border-color:transparent}
  .pagination .disabled{opacity:.45}
  .pagination .info{border:0;background:none;color:var(--muted);font-weight:500;margin-right:6px}

  .ok{background:var(--okBg);color:#166534;padding:13px 17px;border-radius:12px;margin-bottom:18px;font-weight:500;border:1px solid #bbf7d0}
  .bad{background:var(--badBg);color:#991b1b;padding:13px 17px;border-radius:12px;margin-bottom:18px;font-weight:500;border:1px solid #fecaca}
  .muted{color:var(--muted);font-size:13px}

  /* ---------- Login ---------- */
  .login-wrap{min-height:100vh;display:grid;place-items:center;padding:20px;background:radial-gradient(900px 500px at 15% 0%,#e0e7ff,transparent),radial-gradient(800px 500px at 90% 100%,#ede9fe,transparent),var(--bg)}
  .login-card{width:min(400px,100%);background:var(--card);border:1px solid var(--line);border-radius:20px;padding:34px 30px;box-shadow:0 24px 60px -20px rgba(15,23,42,.25)}
  .login-card .logo{width:56px;height:56px;border-radius:16px;display:grid;place-items:center;font-size:28px;margin-bottom:16px;background:linear-gradient(135deg,var(--brand),var(--brand2));color:#fff}
  .login-card h1{font-size:21px;margin:0 0 4px}
  .login-card button{width:100%;margin-top:18px;padding:12px}

  @media (max-width:860px){
    .layout{flex-direction:column}
    .sidebar{width:auto;flex:none;height:auto;position:static;padding:16px}
    .brand{padding-bottom:10px}
    .nav{display:flex;flex-wrap:wrap;gap:6px}
    .nav a{padding:8px 11px}
    .sidebar .spacer{display:none}
    .main{padding:20px 14px 36px}
    .stats{grid-template-columns:repeat(2,1fr)}
  }
</style>
</head>
<body>
<?php if (!$loggedIn): ?>
<div class="login-wrap">
  <div style="width:min(400px,100%)">
    <?php if ($flash): ?><div class="ok"><?= h($flash) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="bad"><?= h($error) ?></div><?php endif; ?>
    <div class="login-card">
      <div class="logo">🤖</div>
      <h1>Chatbot Admin</h1>
      <p class="muted" style="margin:0 0 8px">Aspira Technology · sign in to manage your chatbot</p>
      <form method="post">
        <input type="hidden" name="_token" value="<?= h(csrf()) ?>">
        <input type="hidden" name="action" value="login">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" placeholder="Enter admin password" autofocus required>
        <button type="submit">Sign in →</button>
      </form>
    </div>
  </div>
</div>
<?php else: ?>
<div class="layout">
  <aside class="sidebar">
    <div class="brand">
      <div class="logo">🤖</div>
      <div><strong>Aspira Chatbot</strong><span>Admin Panel</span></div>
    </div>
    <div class="nav-label">Manage</div>
    <nav class="nav">
      <a href="#overview"><span class="ic">📊</span> Overview</a>
      <a href="#edit-answer"><span class="ic">✏️</span> Add / Edit Answer</a>
      <a href="#answers"><span class="ic">🗂️</span> All Answers</a>
      <a href="#chat-history"><span class="ic">💬</span> Chat History</a>
      <a href="#leads"><span class="ic">💼</span> Leads</a>
      <a href="#security"><span class="ic">🔑</span> Security</a>
      <a href="#settings"><span class="ic">⚙️</span> Settings &amp; AI</a>
    </nav>
    <div class="nav-label">Quick links</div>
    <nav class="nav">
      <a href="../index.php" target="_blank"><span class="ic">💬</span> View Chatbot</a>
      <a href="../example.php" target="_blank"><span class="ic">🌐</span> Widget Demo</a>
      <a href="https://www.aspiratechnology.in" target="_blank"><span class="ic">🏢</span> aspiratechnology.in</a>
    </nav>
    <div class="spacer"></div>
    <form method="post"><input type="hidden" name="_token" value="<?= h(csrf()) ?>">
      <input type="hidden" name="action" value="logout"><button class="logout-btn">⏻ Logout</button></form>
  </aside>

  <main class="main">
  <div class="main-inner">
    <div class="page-head">
      <div>
        <h1>Dashboard</h1>
        <p>Manage answers, chat history, business details, AI &amp; security.</p>
      </div>
      <span class="pill<?= $aiOn ? '' : ' off' ?>">AI fallback: <?= $aiOn ? 'ON · ' . h($settings['ai_model'] ?? '') : 'OFF' ?></span>
    </div>
    <?php if ($flash): ?><div class="ok"><?= h($flash) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="bad"><?= h($error) ?></div><?php endif; ?>

    <div class="stats" id="overview">
      <div class="stat"><div class="n"><?= $totalAnswers ?></div><div class="l">🗂️ Total answers</div></div>
      <div class="stat">
        <div class="n"><?= $enabledAnswers ?></div>
        <div class="l">✅ Enabled answers</div>
        <div class="bar"><i style="width:<?= $totalAnswers ? round(100 * $enabledAnswers / $totalAnswers) : 0 ?>%"></i></div>
      </div>
      <div class="stat"><div class="n"><?= $db->chatLogCount() ?></div><div class="l">💬 Chat messages logged</div></div>
      <div class="stat"><div class="n"><?= $aiOn ? 'ON' : 'OFF' ?></div><div class="l">🤖 AI fallback <?= $aiOn ? '· ' . h($settings['ai_model'] ?? '') : '' ?></div></div>
    </div>

<section class="card" id="edit-answer">
  <h2><?= $editIntent ? '✏️ Edit answer' : '✏️ Add / edit answer' ?></h2>
  <p class="sub">Keywords trigger the answer; responses are picked at random when several are given.</p>
  <form method="post">
    <input type="hidden" name="_token" value="<?= h(csrf()) ?>">
    <input type="hidden" name="action" value="save_intent">
    <input type="hidden" name="id" value="<?= h($editIntent['_db_id'] ?? 0) ?>">
    <div class="row">
      <div><label>Intent ID *</label>
        <input name="intent_id" required value="<?= h($editIntent['id'] ?? '') ?>" placeholder="e.g. price"></div>
      <div><label>Suggestions (one per line or comma)</label>
        <input name="suggestions" value="<?= h(implode(', ', $editIntent['suggestions'] ?? [])) ?>"></div>
    </div>
    <label>Keywords — one per line (visitor words that trigger this)</label>
    <textarea name="keywords" required><?= h(implode("\n", $editIntent['keywords'] ?? [])) ?></textarea>
    <label>Responses — one per line ({company} {email} {phone} {name} placeholders work)</label>
    <textarea name="responses" required><?= h(implode("\n", $editIntent['responses'] ?? [])) ?></textarea>
    <p><label style="display:inline"><input type="checkbox" name="enabled" value="1" style="width:auto"
      <?= ($editIntent['_enabled'] ?? true) ? 'checked' : '' ?>> Enabled</label></p>
    <button type="submit">Save answer</button>
    <?php if ($editIntent): ?> <a href="index.php">Cancel edit</a><?php endif; ?>
  </form>
</section>

<section class="card" id="answers">
  <h2>🗂️ All answers</h2>
  <div class="table-wrap"><table>
    <tr><th>Intent</th><th>Keywords</th><th>First response</th><th>Status</th><th></th></tr>
    <?php foreach ($allIntents as $i): ?>
    <tr>
      <td><code><?= h($i['id']) ?></code></td>
      <td class="muted"><?= h(implode(', ', $i['keywords'])) ?></td>
      <td><?= h($i['responses'][0] ?? '') ?></td>
      <td><span class="pill<?= $i['_enabled'] ? '' : ' off' ?>"><?= $i['_enabled'] ? 'enabled' : 'disabled' ?></span></td>
      <td style="white-space:nowrap">
        <a href="?edit=<?= (int)$i['_db_id'] ?>">Edit</a>
        <form method="post" style="display:inline" onsubmit="return confirm('Delete this answer?')">
          <input type="hidden" name="_token" value="<?= h(csrf()) ?>">
          <input type="hidden" name="action" value="delete_intent">
          <input type="hidden" name="id" value="<?= (int)$i['_db_id'] ?>">
          <button class="danger" style="padding:4px 10px">Delete</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
  </table></div>
  <?= paginationHtml('page_answers', $answersPage, $answersPages, $totalAnswers, $perPageAnswers) ?>
  <form method="post" style="margin-top:14px" onsubmit="return confirm('Reset ALL answers to data/intents.php defaults?')">
    <input type="hidden" name="_token" value="<?= h(csrf()) ?>">
    <input type="hidden" name="action" value="reset_intents">
    <button class="secondary">Reset answers to file defaults</button>
  </form>
</section>

<section class="card" id="chat-history">
  <h2>💬 Chat history <span class="pill"><?= count($chatLogs) ?> shown / <?= $db->chatLogCount() ?> total</span></h2>
  <p class="sub">Times displayed in your timezone: <code><?= h($settings['timezone'] ?? $config['timezone']) ?></code> (changeable in Settings &amp; AI).</p>
  <?php if ($chatLogs === []): ?>
    <p class="muted">No chat history recorded yet.</p>
  <?php else: ?>
  <div class="table-wrap"><table>
    <tr><th>Time</th><th>Visitor</th><th>Bot</th><th>Intent</th></tr>
    <?php foreach ($chatLogs as $log): ?>
    <tr>
      <td class="muted" style="white-space:nowrap"><?= h(formatInTimezone($log['created_at'], $settings['timezone'] ?? $config['timezone'])) ?></td>
      <td><?= h(mb_strimwidth($log['user_message'], 0, 90, '…')) ?></td>
      <td class="muted"><?= h(mb_strimwidth($log['bot_reply'], 0, 110, '…')) ?></td>
      <td><code><?= h($log['intent']) ?></code></td>
    </tr>
    <?php endforeach; ?>
  </table></div>
  <?php endif; ?>
  <?= paginationHtml('page_chats', $chatsPage, $chatPages, $totalChats, $perPageChats) ?>
  <form method="post" style="margin-top:14px" onsubmit="return confirm('Remove ALL chat history? This cannot be undone.')">
    <input type="hidden" name="_token" value="<?= h(csrf()) ?>">
    <input type="hidden" name="action" value="clear_chat_logs">
    <button class="danger">Remove all chat history</button>
  </form>
</section>

<section class="card" id="leads">
  <h2>💼 Leads <span class="pill"><?= $db->leadCount() ?> total</span></h2>
  <p class="sub">Visitors who completed the enquiry flow (name · mobile · email · requirement).</p>
  <?php if ($leadsList === []): ?>
    <p class="muted">No leads yet. When a visitor asks for an enquiry, the bot collects their details here.</p>
  <?php else: ?>
  <div class="table-wrap"><table>
    <tr><th>Time</th><th>Name</th><th>Mobile</th><th>Email</th><th>Requirement</th></tr>
    <?php foreach ($leadsList as $leadRow): ?>
    <tr>
      <td class="muted" style="white-space:nowrap"><?= h(formatInTimezone($leadRow['created_at'], $settings['timezone'] ?? $config['timezone'])) ?></td>
      <td><strong><?= h($leadRow['name']) ?></strong></td>
      <td style="white-space:nowrap"><?= h($leadRow['mobile']) ?></td>
      <td><?= h($leadRow['email'] !== '' ? $leadRow['email'] : '—') ?></td>
      <td><?= h($leadRow['requirement']) ?></td>
    </tr>
    <?php endforeach; ?>
  </table></div>
  <?php endif; ?>
  <?= paginationHtml('page_leads', $leadsPage, $leadsPages, $totalLeads, $perPageLeads) ?>
  <form method="post" style="margin-top:14px" onsubmit="return confirm('Remove ALL leads? This cannot be undone.')">
    <input type="hidden" name="_token" value="<?= h(csrf()) ?>">
    <input type="hidden" name="action" value="clear_leads">
    <button class="danger">Remove all leads</button>
  </form>
</section>

<section class="card" id="security">
  <h2>🔑 Change admin password</h2>
  <p class="muted">Stored securely (hashed) in the database and overrides <code>config.php</code>.</p>
  <form method="post">
    <input type="hidden" name="_token" value="<?= h(csrf()) ?>">
    <input type="hidden" name="action" value="change_password">
    <label>Current password</label>
    <input type="password" name="current_password" required autocomplete="current-password">
    <div class="row">
      <div><label>New password (8+ characters)</label>
        <input type="password" name="new_password" required minlength="8" autocomplete="new-password"></div>
      <div><label>Confirm new password</label>
        <input type="password" name="confirm_password" required autocomplete="new-password"></div>
    </div>
    <p><button type="submit">Update password</button></p>
  </form>
</section>

<section class="card" id="settings">
  <h2>⚙️ Business details &amp; AI</h2>
  <p class="sub">Changes go live immediately — no restart needed.</p>

  <h2 style="font-size:15px;margin-top:6px">🎨 Chat page theme color</h2>
  <?php
    $themeColor = trim((string)($settings['theme_color'] ?? '#4f46e5'));
    if (!preg_match('/^#[0-9a-f]{6}$/i', $themeColor)) $themeColor = '#4f46e5';
    $presets = ['#4f46e5' => 'Indigo', '#7c3aed' => 'Violet', '#2563eb' => 'Blue', '#0d9488' => 'Teal',
                '#059669' => 'Green', '#ea580c' => 'Orange', '#dc2626' => 'Red', '#db2777' => 'Pink', '#0f172a' => 'Dark'];
  ?>
  <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin:10px 0">
    <span style="width:42px;height:42px;border-radius:50%;background:<?= h($themeColor) ?>;border:2px solid #e5e9f2;display:inline-block" title="Current theme color"></span>
    <span class="muted">Current: <code><?= h($themeColor) ?></code></span>
    <span style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <?php foreach ($presets as $hex => $label): ?>
      <form method="post" style="display:inline">
        <input type="hidden" name="_token" value="<?= h(csrf()) ?>">
        <input type="hidden" name="action" value="save_theme_color">
        <input type="hidden" name="theme_color" value="<?= h($hex) ?>">
        <button type="submit" title="<?= h($label) ?> <?= h($hex) ?>" aria-label="<?= h($label) ?> theme"
          style="width:32px;height:32px;border-radius:50%;padding:0;background:<?= h($hex) ?>;border:<?= $hex === $themeColor ? '3px solid #0f172a' : '2px solid #e5e9f2' ?>;box-shadow:none"></button>
      </form>
      <?php endforeach; ?>
    </span>
  </div>
  <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
    <input type="hidden" name="_token" value="<?= h(csrf()) ?>">
    <input type="hidden" name="action" value="save_theme_color">
    <label style="margin:0">Custom color</label>
    <input type="color" name="theme_color" value="<?= h($themeColor) ?>" style="width:64px;height:40px;padding:2px;cursor:pointer">
    <button type="submit">Apply color</button>
    <button type="submit" class="secondary" formaction="index.php" name="action" value="reset_theme_color" formmethod="post">Reset to default</button>
  </form>
  <hr style="border:0;border-top:1px solid #e5e9f2;margin:22px 0 4px">

  <h2 style="font-size:15px;margin-top:6px">🖼️ Company logo (chat page header)</h2>
  <?php $logo = trim((string)($settings['company_logo'] ?? '')); ?>
  <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;margin:10px 0 4px">
    <?php if ($logo !== ''): ?>
      <img src="<?= h(preg_match('#^https?://#i', $logo) ? $logo : '../' . ltrim($logo, '/')) ?>" alt="Current company logo"
           style="height:58px;width:58px;object-fit:cover;border-radius:50%;border:2px solid #e5e9f2;background:#fff">
      <span class="muted">Current: <code><?= h($logo) ?></code></span>
    <?php else: ?>
      <span class="muted">No logo set — chat page shows a letter avatar.</span>
    <?php endif; ?>
  </div>
  <form method="post" enctype="multipart/form-data" style="margin-top:8px">
    <input type="hidden" name="_token" value="<?= h(csrf()) ?>">
    <input type="hidden" name="action" value="upload_logo">
    <label>Upload logo image (PNG/JPG/WebP/GIF, max 2 MB)</label>
    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
      <input type="file" name="logo" accept=".png,.jpg,.jpeg,.webp,.gif,image/png,image/jpeg,image/webp,image/gif" required style="flex:1;min-width:220px">
      <button type="submit">Upload logo</button>
    </div>
  </form>
  <form method="post" style="margin-top:12px">
    <input type="hidden" name="_token" value="<?= h(csrf()) ?>">
    <input type="hidden" name="action" value="save_logo_url">
    <label>…or use a logo URL</label>
    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
      <input type="url" name="logo_url" placeholder="https://aspiratechnology.in/assets/logo.png" style="flex:1;min-width:220px">
      <button type="submit" class="secondary">Save URL</button>
    </div>
  </form>
  <?php if ($logo !== ''): ?>
  <form method="post" style="margin-top:12px" onsubmit="return confirm('Remove the company logo?')">
    <input type="hidden" name="_token" value="<?= h(csrf()) ?>">
    <input type="hidden" name="action" value="remove_logo">
    <button type="submit" class="danger">Remove logo</button>
  </form>
  <?php endif; ?>
  <hr style="border:0;border-top:1px solid #e5e9f2;margin:22px 0 4px">

  <form method="post">
    <input type="hidden" name="_token" value="<?= h(csrf()) ?>">
    <input type="hidden" name="action" value="save_settings">
    <div class="row">
      <div><label>Bot name</label><input name="bot_name" value="<?= h($settings['bot_name'] ?? '') ?>"></div>
      <div><label>Company</label><input name="company" value="<?= h($settings['company'] ?? '') ?>"></div>
    </div>
    <div class="row">
      <div><label>Header tagline (shown under bot name, before “· online”)</label><input name="bot_tagline" value="<?= h($settings['bot_tagline'] ?? '') ?>" placeholder="e.g. Aspira Technology · Chennai"></div>
    </div>
    <label>Default welcome message (first bot bubble on chat open)</label>
    <textarea name="welcome_message"><?= h($settings['welcome_message'] ?? '') ?></textarea>
    <div class="row">
      <div><label>Email</label><input name="email" value="<?= h($settings['email'] ?? '') ?>"></div>
      <div><label>Phone</label><input name="phone" value="<?= h($settings['phone'] ?? '') ?>"></div>
    </div>
    <div class="row">
      <div><label>Support phone</label><input name="support_phone" value="<?= h($settings['support_phone'] ?? '') ?>"></div>
      <div><label>Branch phone</label><input name="branch_phone" value="<?= h($settings['branch_phone'] ?? '') ?>"></div>
    </div>
    <div class="row">
      <div><label>WhatsApp link</label><input name="whatsapp" value="<?= h($settings['whatsapp'] ?? '') ?>" placeholder="https://wa.me/91…"></div>
      <div><label>Working hours</label><input name="hours" value="<?= h($settings['hours'] ?? '') ?>"></div>
    </div>
    <label>Head office address</label><input name="address" value="<?= h($settings['address'] ?? '') ?>">
    <label>Branch office address</label><input name="branch_address" value="<?= h($settings['branch_address'] ?? '') ?>">
    <div class="row">
      <div><label>Website</label><input name="website" value="<?= h($settings['website'] ?? '') ?>"></div>
      <div><label>Timezone</label><input name="timezone" value="<?= h($settings['timezone'] ?? '') ?>" placeholder="Asia/Kolkata"></div>
    </div>
    <h2 style="margin-top:22px">AI fallback (optional)</h2>
    <p><label style="display:inline"><input type="checkbox" name="ai_enabled" value="1" style="width:auto"
      <?= $aiOn ? 'checked' : '' ?>> Enabled (needs API key)</label></p>
    <div class="row">
      <div><label>API key (leave blank to keep current<?= ($settings['ai_api_key'] ?? '') !== '' ? ' — saved ✓' : '' ?>)</label>
        <input type="password" name="ai_api_key" autocomplete="off" placeholder="sk-… / AIza…"></div>
      <div><label>Model</label><input name="ai_model" value="<?= h($settings['ai_model'] ?? 'gpt-4o-mini') ?>">
        <div class="muted">OpenAI: gpt-4o-mini · Gemini etc: set compatible base URL below</div></div>
    </div>
    <label>Base URL</label>
    <input name="ai_base_url" value="<?= h($settings['ai_base_url'] ?? 'https://api.openai.com/v1') ?>">
    <label>System prompt</label>
    <input name="ai_system" value="<?= h($settings['ai_system'] ?? '') ?>">
    <p><button type="submit">Save settings</button></p>
  </form>
</section>

<script>
/* AJAX pagination: swap only the clicked section, no full page reload. */
(function () {
    var sections = { page_answers: "answers", page_chats: "chat-history", page_leads: "leads" };

    function sectionIdFromUrl(href) {
        try {
            var u = new URL(href, location.href);
            for (var k in sections) if (u.searchParams.has(k)) return sections[k];
        } catch (e) { /* ignore */ }
        return null;
    }

    async function fetchSection(href, id) {
        var u = new URL(href, location.href);
        u.searchParams.set("ajax", "1");
        var res = await fetch(u.toString(), { headers: { "X-Requested-With": "XMLHttpRequest" } });
        if (!res.ok) return null;
        var doc = new DOMParser().parseFromString(await res.text(), "text/html");
        return doc.getElementById(id);
    }

    async function loadSection(href, push, forcedId) {
        // Prefer the section the user actually clicked inside — pagination URLs
        // also carry other sections' page params, so URL sniffing alone can
        // pick the wrong section.
        var id = forcedId || sectionIdFromUrl(href);
        var old = id && document.getElementById(id);
        if (!id || !old) return false;
        var fresh = await fetchSection(href, id);
        if (!fresh) return false;
        old.replaceWith(fresh);
        if (push) history.pushState({}, "", href);
        fresh.scrollIntoView({ behavior: "smooth", block: "start" });
        return true;
    }

    document.addEventListener("click", function (e) {
        var a = e.target.closest ? e.target.closest(".pagination a") : null;
        if (!a) return;
        e.preventDefault();
        var sec = a.closest("section.card");
        loadSection(a.getAttribute("href"), true, sec ? sec.id : null)
            .then(function (ok) { if (!ok) location.href = a.href; })
            .catch(function () { location.href = a.href; });
    });

    /* Back/forward: swap all three sections from the restored URL. */
    window.addEventListener("popstate", async function () {
        var any = false;
        for (var key in sections) {
            var id = sections[key];
            var old = document.getElementById(id);
            if (!old) continue;
            var fresh = await fetchSection(location.href, id).catch(function () { return null; });
            if (fresh) { old.replaceWith(fresh); any = true; }
        }
        if (!any) { location.reload(); return; }
        var target = location.hash && document.querySelector(location.hash);
        if (target) target.scrollIntoView({ behavior: "smooth", block: "start" });
    });
})();
</script>

  </div><!-- /.main-inner -->
  </main>
</div><!-- /.layout -->
<?php endif; ?>
</body>
</html>
