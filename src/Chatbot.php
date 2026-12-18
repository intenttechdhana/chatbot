<?php
declare(strict_types=1);

/**
 * Core PHP chatbot engine.
 *
 * Order of answering:
 *  1. Remember the visitor's name / recall it
 *  2. Lead capture flow (name → mobile → email → requirement)
 *  3. Rule-based intents from data/intents.php (keyword scoring)
 *  4. Optional AI fallback (OpenAI-compatible API) when a key is configured
 *  5. Friendly fallback answer with suggestions
 *
 * No framework, database or Composer package required.
 */
final class Chatbot
{
    /** @var array<string,mixed> */
    private array $config;
    /** @var array<int,array<string,mixed>> */
    private array $intents;
    /** @var array<string,mixed> Visitor memory, persisted in the PHP session by the caller. */
    public array $memory = [];
    /** @var array<int,array{role:string,content:string}> */
    private array $history = [];

    public function __construct(array $config, array $intents, array $memory = [], array $history = [])
    {
        $this->config  = $config;
        $this->intents = $intents;
        $this->memory  = $memory;
        $this->history = $history;
        if (!empty($config['timezone']) && function_exists('date_default_timezone_set')) {
            @date_default_timezone_set($config['timezone']);
        }
    }

    /**
     * @return array{reply:string,intent:string,suggestions:array<int,string>}
     */
    public function reply(string $raw): array
    {
        $message = trim($raw);
        $norm    = $this->normalize($message);

        // 0) Lead capture flow (name → mobile → email → requirement), if active.
        if (!empty($this->memory['lead']['step'])) {
            return $this->handleLeadStep($message, $norm);
        }
        // Start the flow on enquiry-type messages.
        foreach (['enquiry', 'enquire', 'inquiry', 'get a quote', 'start a project', 'new project', 'hire you', 'callback', 'call me back', 'contact me', 'i want a website', 'need a website', 'want a website', 'i need an app', 'want an app'] as $trigger) {
            if (str_contains($norm, $trigger)) {
                $this->memory['lead'] = ['step' => 'name', 'name' => '', 'mobile' => '', 'email' => '', 'requirement' => ''];
                return $this->answer(
                    "Great! I'll quickly note your details so our team can help you better.\nFirst, may I know your name?",
                    'lead_start',
                    ['Cancel']
                );
            }
        }

        // 1) Name memory: "my name is Rahul" / "call me Rahul" / "I am Rahul"
        if (preg_match('/\b(?:my name is|call me|i am|im)\s+([a-z][a-z\s]{0,24})$/', $norm, $m)) {
            $name = ucfirst(trim($m[1]));
            $this->memory['name'] = $name;
            return $this->answer("Nice to meet you, {$name}! How can I help you?", 'remember_name', ['Help', 'Services']);
        }
        if (str_contains($norm, 'what is my name') || str_contains($norm, 'my name')) {
            $name = $this->memory['name'] ?? null;
            return $this->answer(
                $name ? "Your name is {$name}." : "You haven't told me your name yet. Try: my name is Rahul",
                'recall_name',
                ['Help']
            );
        }

        // 1b) Area-specific page links, e.g. "web development in Adyar"
        if (($area = $this->areaReply($norm)) !== null) {
            return $area;
        }

        // 2) Rule-based intents (best keyword score wins)
        $match = $this->matchIntent($norm);
        if ($match !== null) {
            return $this->answer($this->fill($this->pick($match['responses'])), $match['id'], $match['suggestions'] ?? []);
        }

        // 3) Optional AI fallback
        if (($this->config['ai']['enabled'] ?? false) && ($ai = $this->askAI($message)) !== null) {
            return $this->answer($ai, 'ai', []);
        }

        // 4) Fallback
        return $this->answer(
            "I didn't quite understand that. I can help with services, prices, contact details and more. Try asking for 'help'.",
            'fallback',
            ['Help', 'Services', 'Price', 'Contact']
        );
    }

    private function answer(string $reply, string $intent, array $suggestions = [], ?array $lead = null): array
    {
        $name = $this->memory['name'] ?? '';
        $reply = str_replace('{name}', $name ? " {$name}" : '', $this->fill($reply));
        $out = ['reply' => $reply, 'intent' => $intent, 'suggestions' => array_values($suggestions)];
        if ($lead !== null) {
            $out['lead'] = $lead;
        }
        return $out;
    }

    /** One step of the lead-capture flow. State lives in memory['lead']. */
    private function handleLeadStep(string $message, string $norm): array
    {
        $lead = $this->memory['lead'];

        if (in_array($norm, ['cancel', 'stop', 'never mind', 'nevermind', 'quit'], true)) {
            unset($this->memory['lead']);
            return $this->answer("No problem — enquiry cancelled. How else can I help?", 'lead_cancelled', ['Help', 'Services']);
        }

        switch ($lead['step']) {
            case 'name':
                $name = $this->cleanName($message);
                if ($name === '') {
                    return $this->answer("Please type your name (e.g. Rahul Sharma), or type 'cancel' to stop.", 'lead_ask_name', []);
                }
                $lead['name'] = $name;
                $this->memory['name'] = $name;
                $lead['step'] = 'mobile';
                $this->memory['lead'] = $lead;
                return $this->answer("Thanks, {$name}! 📱 What is your mobile number?", 'lead_ask_mobile', []);

            case 'mobile':
                $digits = preg_replace('/[^\d]/', '', $message) ?? '';
                if (!preg_match('/^(?:91|0)?([6-9]\d{9})$/', $digits, $m)) {
                    return $this->answer("That doesn't look like a valid mobile number. Please enter a 10-digit mobile number (e.g. 9876543210).", 'lead_ask_mobile', []);
                }
                $lead['mobile'] = '+91-' . $m[1];
                $lead['step'] = 'email';
                $this->memory['lead'] = $lead;
                return $this->answer("Got it! ✉️ What is your email address? (type 'skip' if you prefer not to share)", 'lead_ask_email', ['Skip']);

            case 'email':
                if (in_array($norm, ['skip', 'no', 'not now', '-'], true)) {
                    $lead['email'] = '';
                } elseif (filter_var($message, FILTER_VALIDATE_EMAIL) === false) {
                    return $this->answer("That email doesn't look valid. Please enter a correct email (e.g. name@gmail.com), or type 'skip'.", 'lead_ask_email', ['Skip']);
                } else {
                    $lead['email'] = $message;
                }
                $lead['step'] = 'requirement';
                $this->memory['lead'] = $lead;
                return $this->answer("Almost done! 📝 Please briefly describe your requirement (e.g. 'I need a website for my hotel with online booking').", 'lead_ask_requirement', []);

            case 'requirement':
                $lead['requirement'] = $message !== '' ? $message : '—';
                unset($this->memory['lead']);
                $summary = "Thank you, {$lead['name']}! ✅ Your details are saved:\n"
                    . "📱 Mobile: {$lead['mobile']}\n"
                    . "✉️ Email: " . ($lead['email'] !== '' ? $lead['email'] : 'Not provided') . "\n"
                    . "📝 Requirement: {$lead['requirement']}\n"
                    . "Our {company} team will contact you shortly. For immediate help, WhatsApp us: {whatsapp}";
                return $this->answer($summary, 'lead_complete', ['Services', 'WhatsApp'], [
                    'name' => $lead['name'], 'mobile' => $lead['mobile'],
                    'email' => $lead['email'], 'requirement' => $lead['requirement'],
                ]);
        }
        unset($this->memory['lead']);
        return $this->answer("Something went wrong with the enquiry. Please try again.", 'lead_cancelled', ['Help']);
    }

    /** Accept "Rahul Sharma", "my name is Rahul" etc. Returns '' when unusable. */
    private function cleanName(string $message): string
    {
        $name = trim(preg_replace('/^(my name is|call me|i am|im|myself)\s+/i', '', $message) ?? $message);
        $name = preg_replace('/[^\p{L}\s.\-]/u', '', $name) ?? '';
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        $len = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
        if ($len < 2 || $len > 60 || !preg_match('/\p{L}/u', $name)) {
            return '';
        }
        return ucwords(strtolower($name));
    }

    private function fill(string $text): string
    {
        $map = [];
        foreach (['bot_name', 'company', 'email', 'phone', 'support_phone', 'branch_phone', 'whatsapp', 'address', 'branch_address', 'hours', 'website'] as $key) {
            if (isset($this->config[$key])) {
                $map['{' . $key . '}'] = (string)$this->config[$key];
            }
        }
        return strtr($text, $map);
    }

    /** Lowest-risk normalisation without mbstring/curl extensions. */
    private function normalize(string $text): string
    {
        $text = strtolower(trim($text));
        $text = preg_replace('/[^\p{L}\p{N}\s\*\/\+\-\.\%\(\)\?]/u', ' ', $text) ?? $text;
        return trim(preg_replace('/\s+/', ' ', $text) ?? $text);
    }

    private function pick(array $options): string
    {
        return (string)$options[array_rand($options)];
    }

    /**
     * Area-wise service pages from aspiratechnology.in/sitemap.xml, e.g.
     * "digital marketing in Thiruvanmiyur" →
     * {website}/digital-marketing-company-in-thiruvanmiyur
     */
    private function areaReply(string $norm): ?array
    {
        $services = 'mobile app development|app development|digital marketing|web development|website development|web design|website design|website|seo';
        $service = $area = null;
        if (preg_match('/\b(' . $services . ')\b.*\bin ([a-z][a-z\s-]{1,30})$/', $norm, $m)) {
            $service = $m[1];
            $area = trim($m[2]);
        } elseif (preg_match('/^([a-z][a-z\s-]{1,30}?)\s+(' . $services . ')\b/', $norm, $m)) {
            $area = trim($m[1]);
            $service = $m[2];
        } else {
            return null;
        }

        $area = trim(preg_replace('/\s+(city|area)$/', '', $area) ?? $area);
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $area) ?? '', '-');
        $label = $slug === 'omr' ? 'OMR' : ucwords(str_replace('-', ' ', $slug));
        $site = rtrim((string)($this->config['website'] ?? ''), '/');
        $isMobile = str_contains($service, 'app');
        $isMarketing = str_contains($service, 'marketing') || $service === 'seo';

        $webAreas = 'chennai,adyar,alwarpet,annanagar,arumbakkam,avadi,ayyanavaram,egmore,gerugambakkam,guindy,hasthinapuram,iyappanthangal,kilkattalai,kodambakkam,kolathur,kottivakkam,kumbakonam,madhavaram,maduravoyal,mambalam,manapparai,medavakkam,nandanam,omr,pallavaram,pammal,perambur,perumbakkam,perungudi,porur,purasawalkam,saidapet,selaiyur,sholinganalur,tambaram,tambaram-sanatorium,taramani,thirumullaivoyal,thiruvanmiyur,tirusulam,triplicane,vadapalani,vandalur,velachery,virugambakkam,vyasarpadi';
        $marketingAreas = $webAreas . ',thanjavur';

        if ($isMobile) {
            if ($slug === 'chennai') {
                return $this->answer("Yes! We are a mobile app development company in Chennai:\n🌐 {$site}/best-mobile-app-development-company-in-chennai", 'area_page', ['Mobile app development', 'Contact']);
            }
            return $this->answer("We build mobile apps for clients in {$label} and across India. See our main mobile app page:\n🌐 {$site}/best-mobile-app-development-company-in-chennai", 'area_page', ['Mobile app development', 'Contact']);
        }

        $list = $isMarketing ? $marketingAreas : $webAreas;
        if (!in_array($slug, explode(',', $list), true)) {
            return $this->answer(
                "We serve businesses across Chennai (Adyar, Anna Nagar, Velachery, Porur, Tambaram, OMR, Vadapalani & more) and Thanjavur. Please tell me your exact area name — e.g. “web development in Adyar” — and I'll share the direct page link.",
                'area_pages',
                ['Services', 'Contact']
            );
        }
        $path = $isMarketing
            ? 'digital-marketing-company-in-' . $slug
            : 'best-web-development-company-in-' . $slug;
        $what = $isMarketing ? 'digital marketing' : 'web development';
        return $this->answer(
            "Yes! We provide {$what} services in {$label}:\n🌐 {$site}/{$path}",
            'area_page',
            ['Price', 'Contact']
        );
    }

    /** Score intents by keyword hits (longer phrases weigh more). */
    private function matchIntent(string $norm): ?array
    {
        $best = null;
        $bestScore = 0;
        $padded = " {$norm} ";
        foreach ($this->intents as $intent) {
            $score = 0;
            foreach ($intent['keywords'] as $keyword) {
                $keyword = strtolower($keyword);
                if (str_contains($norm, $keyword)) {
                    // Whole-word hits count double for short keywords like "hi".
                    $score += strlen($keyword) + (str_contains($padded, " {$keyword} ") ? strlen($keyword) : 0);
                }
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $intent;
            }
        }
        return $best;
    }

    /** OpenAI-compatible chat completion. Returns null on any failure. */
    private function askAI(string $message): ?string
    {
        $ai = $this->config['ai'];
        $messages = [['role' => 'system', 'content' => $ai['system']]];
        foreach (array_slice($this->history, -6) as $turn) {
            $messages[] = $turn;
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        $payload = json_encode([
            'model'    => $ai['model'],
            'messages' => $messages,
            'max_tokens' => 300,
        ]);

        $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $ai['api_key']];
        if (function_exists('curl_init')) {
            $ch = curl_init($ai['base_url'] . '/chat/completions');
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 20,
            ]);
            $body = curl_exec($ch);
            curl_close($ch);
        } else {
            $body = @file_get_contents($ai['base_url'] . '/chat/completions', false, stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => implode("\r\n", $headers),
                    'content' => $payload,
                    'timeout' => 20,
                    'ignore_errors' => true,
                ],
            ]));
        }
        if ($body === false || $body === '') {
            return null;
        }
        $data = json_decode($body, true);
        $text = $data['choices'][0]['message']['content'] ?? null;
        return is_string($text) && trim($text) !== '' ? trim($text) : null;
    }
}
