<?php
declare(strict_types=1);

/**
 * SQLite storage for the chatbot (PDO, no MySQL server needed).
 *
 * Tables:
 *  - intents:  bot answers, editable from admin/index.php
 *  - settings: business details + AI options, editable from the admin panel
 *
 * On first run the tables are seeded from config.php + data/intents.php,
 * so the bot keeps working exactly as before until you edit something.
 */
final class ChatDatabase
{
    private PDO $pdo;

    public function __construct(string $path)
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $this->pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('PRAGMA journal_mode=WAL');
    }

    public function migrate(): void
    {
        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS intents (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                intent_id   TEXT NOT NULL UNIQUE,
                keywords    TEXT NOT NULL DEFAULT '[]',
                responses   TEXT NOT NULL DEFAULT '[]',
                suggestions TEXT NOT NULL DEFAULT '[]',
                enabled     INTEGER NOT NULL DEFAULT 1,
                sort_order  INTEGER NOT NULL DEFAULT 0,
                updated_at  TEXT NOT NULL DEFAULT (datetime('now'))
            );
            CREATE TABLE IF NOT EXISTS settings (
                key   TEXT PRIMARY KEY,
                value TEXT NOT NULL DEFAULT ''
            );
            CREATE TABLE IF NOT EXISTS leads (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                name         TEXT NOT NULL DEFAULT '',
                mobile       TEXT NOT NULL DEFAULT '',
                email        TEXT NOT NULL DEFAULT '',
                requirement  TEXT NOT NULL DEFAULT '',
                session_id   TEXT NOT NULL DEFAULT '',
                created_at   TEXT NOT NULL DEFAULT (datetime('now'))
            );
            CREATE TABLE IF NOT EXISTS chat_logs (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                session_id   TEXT NOT NULL DEFAULT '',
                user_message TEXT NOT NULL DEFAULT '',
                bot_reply    TEXT NOT NULL DEFAULT '',
                intent       TEXT NOT NULL DEFAULT '',
                created_at   TEXT NOT NULL DEFAULT (datetime('now'))
            );"
        );
    }

    /** Insert file-based intents/settings only when the tables are still empty. */
    public function seed(array $fileIntents, array $defaultSettings): void
    {
        $count = (int)$this->pdo->query('SELECT COUNT(*) FROM intents')->fetchColumn();
        if ($count === 0) {
            $stmt = $this->pdo->prepare(
                'INSERT INTO intents (intent_id, keywords, responses, suggestions, sort_order)
                 VALUES (:id, :kw, :resp, :sug, :sort)'
            );
            foreach (array_values($fileIntents) as $i => $intent) {
                $stmt->execute([
                    ':id'    => $intent['id'],
                    ':kw'    => json_encode($intent['keywords'] ?? []),
                    ':resp'  => json_encode($intent['responses'] ?? []),
                    ':sug'   => json_encode($intent['suggestions'] ?? []),
                    ':sort'  => $i,
                ]);
            }
        }
        $stmt = $this->pdo->prepare('INSERT OR IGNORE INTO settings (key, value) VALUES (:k, :v)');
        foreach ($defaultSettings as $key => $value) {
            $stmt->execute([':k' => $key, ':v' => (string)$value]);
        }
    }

    /** Remove all DB intents and re-seed from data/intents.php ("Reset to defaults"). */
    public function resetIntents(array $fileIntents): void
    {
        $this->pdo->exec('DELETE FROM intents');
        $this->seed($fileIntents, []);
    }

    /** @return array<int,array<string,mixed>> Enabled intents in chatbot format. */
    public function enabledIntents(): array
    {
        $rows = $this->pdo->query('SELECT * FROM intents WHERE enabled = 1 ORDER BY sort_order, id')->fetchAll();
        return array_map(fn ($r) => $this->rowToIntent($r), $rows);
    }

    /** @return array<int,array<string,mixed>> All intents (admin panel, incl. disabled). */
    public function allIntents(int $limit = 0, int $offset = 0): array
    {
        if ($limit > 0) {
            $stmt = $this->pdo->prepare('SELECT * FROM intents ORDER BY sort_order, id LIMIT :n OFFSET :o');
            $stmt->bindValue(':n', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':o', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll();
        } else {
            $rows = $this->pdo->query('SELECT * FROM intents ORDER BY sort_order, id')->fetchAll();
        }
        return array_map(fn ($r) => $this->rowToIntent($r, true), $rows);
    }

    public function intentCount(): int
    {
        return (int)$this->pdo->query('SELECT COUNT(*) FROM intents')->fetchColumn();
    }

    public function enabledIntentCount(): int
    {
        return (int)$this->pdo->query('SELECT COUNT(*) FROM intents WHERE enabled = 1')->fetchColumn();
    }

    public function findIntent(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM intents WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ? $this->rowToIntent($row, true) : null;
    }

    /** @param array{intent_id:string,keywords:array,responses:array,suggestions:array,enabled:bool} $data */
    public function saveIntent(?int $id, array $data): int
    {
        $params = [
            ':intent_id'   => $data['intent_id'],
            ':keywords'    => json_encode(array_values($data['keywords'])),
            ':responses'   => json_encode(array_values($data['responses'])),
            ':suggestions' => json_encode(array_values($data['suggestions'])),
            ':enabled'     => $data['enabled'] ? 1 : 0,
        ];
        if ($id) {
            $params[':id'] = $id;
            $this->pdo->prepare(
                "UPDATE intents SET intent_id=:intent_id, keywords=:keywords, responses=:responses,
                 suggestions=:suggestions, enabled=:enabled, updated_at=datetime('now') WHERE id=:id"
            )->execute($params);
            return $id;
        }
        $params[':sort_order'] = (int)$this->pdo->query('SELECT COALESCE(MAX(sort_order),0)+1 FROM intents')->fetchColumn();
        $this->pdo->prepare(
            'INSERT INTO intents (intent_id, keywords, responses, suggestions, enabled, sort_order)
             VALUES (:intent_id, :keywords, :responses, :suggestions, :enabled, :sort_order)'
        )->execute($params);
        return (int)$this->pdo->lastInsertId();
    }

    public function deleteIntent(int $id): void
    {
        $this->pdo->prepare('DELETE FROM intents WHERE id = :id')->execute([':id' => $id]);
    }

    /** @return array<string,string> */
    public function getSettings(): array
    {
        $out = [];
        foreach ($this->pdo->query('SELECT key, value FROM settings')->fetchAll() as $row) {
            $out[$row['key']] = $row['value'];
        }
        return $out;
    }

    public function setSettings(array $settings): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO settings (key, value) VALUES (:k, :v)
             ON CONFLICT(key) DO UPDATE SET value = excluded.value'
        );
        foreach ($settings as $key => $value) {
            $stmt->execute([':k' => $key, ':v' => (string)$value]);
        }
    }

    // ---- Leads (visitor name / mobile / email / requirement) ---------------

    public function saveLead(array $lead, string $sessionId = ''): void
    {
        $this->pdo->prepare(
            'INSERT INTO leads (name, mobile, email, requirement, session_id)
             VALUES (:name, :mobile, :email, :req, :sid)'
        )->execute([
            ':name'   => $lead['name'] ?? '',
            ':mobile' => $lead['mobile'] ?? '',
            ':email'  => $lead['email'] ?? '',
            ':req'    => $lead['requirement'] ?? '',
            ':sid'    => $sessionId,
        ]);
    }

    /** @return array<int,array<string,mixed>> Most recent first. */
    public function leads(int $limit = 100, int $offset = 0): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM leads ORDER BY id DESC LIMIT :n OFFSET :o');
        $stmt->bindValue(':n', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':o', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function leadCount(): int
    {
        return (int)$this->pdo->query('SELECT COUNT(*) FROM leads')->fetchColumn();
    }

    public function clearLeads(): void
    {
        $this->pdo->exec('DELETE FROM leads');
    }

    // ---- Chat history ------------------------------------------------------

    public function logChat(string $sessionId, string $userMessage, string $botReply, string $intent): void
    {
        $this->pdo->prepare(
            'INSERT INTO chat_logs (session_id, user_message, bot_reply, intent)
             VALUES (:sid, :msg, :reply, :intent)'
        )->execute([':sid' => $sessionId, ':msg' => $userMessage, ':reply' => $botReply, ':intent' => $intent]);
    }

    /** @return array<int,array<string,mixed>> Most recent first. */
    public function chatLogs(int $limit = 100, int $offset = 0): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM chat_logs ORDER BY id DESC LIMIT :n OFFSET :o');
        $stmt->bindValue(':n', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':o', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function chatLogCount(): int
    {
        return (int)$this->pdo->query('SELECT COUNT(*) FROM chat_logs')->fetchColumn();
    }

    public function clearChatLogs(): void
    {
        $this->pdo->exec('DELETE FROM chat_logs');
    }

    private function rowToIntent(array $row, bool $forAdmin = false): array
    {
        $intent = [
            'id'          => $row['intent_id'],
            'keywords'    => json_decode($row['keywords'], true) ?: [],
            'responses'   => json_decode($row['responses'], true) ?: [],
            'suggestions' => json_decode($row['suggestions'], true) ?: [],
        ];
        if ($forAdmin) {
            $intent['_db_id'] = (int)$row['id'];
            $intent['_enabled'] = (int)$row['enabled'] === 1;
        }
        return $intent;
    }
}
