"use strict";

const messagesEl   = document.getElementById("messages");
const formEl       = document.getElementById("chatForm");
const inputEl      = document.getElementById("messageInput");
const sendBtn      = document.getElementById("sendBtn");
const tokenEl      = document.getElementById("csrfToken");
const suggestionsEl = document.getElementById("suggestions");

/**
 * Append text to an element, turning websites, emails and phone numbers into
 * real <a> links (https://…, mailto:…, tel:…). Built only with DOM nodes and
 * textContent — never innerHTML — so bot replies stay XSS-safe.
 */
function appendLinkedLinks(el, text) {
    const re = /(https?:\/\/[^\s<]+|www\.[^\s<]+|[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}|\+91[\s-]?\d{5}[\s-]?\d{5}|\b[6-9]\d{9}\b)/g;
    let last = 0;
    let m;
    while ((m = re.exec(text)) !== null) {
        let token = m[0];
        // Keep trailing sentence punctuation out of the link target.
        while (/[.,;:!?)\]]$/.test(token) && !token.endsWith(")")) {
            token = token.slice(0, -1);
        }
        if (m.index > last) el.appendChild(document.createTextNode(text.slice(last, m.index)));

        const a = document.createElement("a");
        a.className = "chat-link";
        if (token.startsWith("http://") || token.startsWith("https://")) {
            a.href = token;
            a.target = "_blank";
            a.rel = "noopener noreferrer";
        } else if (token.startsWith("www.")) {
            a.href = "https://" + token;
            a.target = "_blank";
            a.rel = "noopener noreferrer";
        } else if (token.includes("@")) {
            a.href = "mailto:" + token;
        } else {
            a.href = "tel:" + token.replace(/[^\d+]/g, "");
        }
        a.textContent = token;
        el.appendChild(a);
        last = m.index + token.length;
        re.lastIndex = last;
    }
    if (last < text.length) el.appendChild(document.createTextNode(text.slice(last)));
}

/** Add a bubble. Bot text is linkified; user text stays plain textContent (XSS-safe). */
function addBubble(text, who) {
    const row = document.createElement("div");
    row.className = "row " + who;
    const bubble = document.createElement("div");
    bubble.className = "bubble";
    if (who === "bot") {
        appendLinkedLinks(bubble, text);
    } else {
        bubble.textContent = text;
    }
    row.appendChild(bubble);
    messagesEl.appendChild(row);
    messagesEl.scrollTop = messagesEl.scrollHeight;
    return bubble;
}

function showSuggestions(list) {
    suggestionsEl.textContent = "";
    (list || []).forEach((text) => {
        const chip = document.createElement("button");
        chip.type = "button";
        chip.className = "chip";
        chip.textContent = text;
        chip.addEventListener("click", () => sendMessage(text));
        suggestionsEl.appendChild(chip);
    });
}

/** Speak a bot reply aloud (used when the visitor asked by voice). */
function speakReply(text) {
    if (!("speechSynthesis" in window)) return;
    const clean = text.replace(/[\u{1F000}-\u{1FAFF}\u2600-\u27BF]/gu, "").trim();
    if (!clean) return;
    speechSynthesis.cancel();
    const utter = new SpeechSynthesisUtterance(clean);
    utter.lang = "en-IN";
    utter.rate = 1;
    speechSynthesis.speak(utter);
}

async function sendMessage(text, viaVoice = false) {
    if ("speechSynthesis" in window) speechSynthesis.cancel();
    addBubble(text, "user");
    showSuggestions([]);
    const typing = addBubble("typing…", "bot");
    typing.classList.add("typing");
    sendBtn.disabled = true;

    try {
        const body = new FormData();
        body.append("message", text);
        body.append("_token", tokenEl.value);

        const res = await fetch("api/chat.php", { method: "POST", body });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.error || "Something went wrong.");
        typing.textContent = "";
        appendLinkedLinks(typing, data.reply);
        typing.classList.remove("typing");
        showSuggestions(data.suggestions);
        if (viaVoice) speakReply(data.reply);
    } catch (err) {
        typing.textContent = "⚠️ " + err.message;
        typing.classList.remove("typing");
    } finally {
        sendBtn.disabled = false;
        inputEl.focus();
    }
}

formEl.addEventListener("submit", (e) => {
    e.preventDefault();
    const text = inputEl.value.trim();
    if (!text) return;
    inputEl.value = "";
    sendMessage(text);
});

/* ---------------- Voice input (mic button) ----------------
   Click 🎤, speak (e.g. "service"), and the transcript is sent to the bot;
   the bot's reply is answered in chat and also spoken back aloud.
   Requires Chrome/Edge and a secure context (https or localhost). */
const micBtn = document.getElementById("micBtn");
const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
let recognition = null;
let listening = false;

function setMic(recording) {
    listening = recording;
    micBtn.classList.toggle("recording", recording);
    micBtn.title = recording ? "Listening… click to stop" : "Voice input — click and speak (e.g. “service”)";
    inputEl.placeholder = recording ? "Listening… speak now" : "Type a message…";
}

if (!SpeechRecognition) {
    micBtn.style.display = "none"; // browser has no voice recognition
} else {
    recognition = new SpeechRecognition();
    recognition.lang = "en-IN";
    recognition.interimResults = true;
    recognition.continuous = false;
    recognition.maxAlternatives = 1;

    let finalTranscript = "";
    recognition.onresult = (event) => {
        let interim = "";
        for (let i = event.resultIndex; i < event.results.length; i++) {
            const r = event.results[i];
            if (r.isFinal) finalTranscript += r[0].transcript;
            else interim += r[0].transcript;
        }
        inputEl.value = (finalTranscript + interim).trim();
    };
    recognition.onerror = (event) => {
        setMic(false);
        if (event.error === "not-allowed" || event.error === "service-not-allowed") {
            addBubble("🎤 Microphone permission is needed for voice input. Please allow mic access and try again.", "bot");
        } else if (event.error !== "aborted" && event.error !== "no-speech") {
            addBubble("🎤 Voice input error: " + event.error + ". Please type your message instead.", "bot");
        }
    };
    recognition.onend = () => {
        const text = finalTranscript.trim() || inputEl.value.trim();
        setMic(false);
        finalTranscript = "";
        if (text) {
            inputEl.value = "";
            sendMessage(text, true);
        }
        inputEl.focus();
    };

    micBtn.addEventListener("click", () => {
        if (listening) {
            recognition.stop();
            return;
        }
        finalTranscript = "";
        inputEl.value = "";
        try {
            recognition.start();
            setMic(true);
        } catch (e) { /* already started */ }
    });
}

/** Clear chat locally + on the server (name memory & history), then start fresh. */
async function clearChat() {
    if ("speechSynthesis" in window) speechSynthesis.cancel();
    messagesEl.textContent = "";
    try {
        const body = new FormData();
        body.append("_token", tokenEl.value);
        await fetch("api/clear.php", { method: "POST", body });
    } catch (e) { /* server clear is best-effort; local UI is already reset */ }
    greet();
}

function greet() {
    const botName = (document.body && document.body.dataset.botName) || "Chatbot";
    const welcome = (document.body && document.body.dataset.welcomeMessage) ||
        ("Hi! I'm " + botName + ", a chatbot built with Core PHP. Type 'help' to see what I can do.");
    addBubble(welcome, "bot");
    showSuggestions(["Help", "Services", "Price", "New enquiry"]);
}

document.getElementById("clearChatBtn")?.addEventListener("click", clearChat);

// Fresh chat next visit: tell the server to forget this conversation when
// the page is closed/hidden (index.php also resets on every new open).
window.addEventListener("pagehide", () => {
    const body = new FormData();
    body.append("_token", tokenEl.value);
    if (navigator.sendBeacon) navigator.sendBeacon("api/clear.php", body);
});

// Greeting on page load (no server round-trip needed).
greet();
inputEl.focus();
