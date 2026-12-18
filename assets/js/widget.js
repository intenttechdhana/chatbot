"use strict";
/**
 * Embeddable chatbot widget.
 * Usage on any page (same server):
 *   <link rel="stylesheet" href="chatbot/assets/css/widget.css">
 *   <script src="chatbot/assets/js/widget.js" data-chatbot-src="chatbot/index.php" defer></script>
 * The chat itself runs in an iframe pointing at index.php, so the host
 * page never touches the bot code, sessions or CSRF handling.
 */
(function () {
    const script = document.currentScript;
    const src = (script && script.dataset.chatbotSrc) || "index.php";

    const btn = document.createElement("button");
    btn.id = "chatbot-widget-btn";
    btn.type = "button";
    btn.title = "Chat with us";
    btn.setAttribute("aria-label", "Open chat");
    btn.textContent = "💬";

    const panel = document.createElement("div");
    panel.id = "chatbot-widget-panel";
    const iframe = document.createElement("iframe");
    iframe.title = "Chatbot";
    iframe.src = src; // loaded lazily on first open
    iframe.dataset.loaded = "";
    panel.appendChild(iframe);

    btn.addEventListener("click", () => {
        panel.classList.toggle("open");
        if (panel.classList.contains("open") && iframe.dataset.loaded === "") {
            iframe.dataset.loaded = "1";
            iframe.src = src;
        }
    });

    document.addEventListener("DOMContentLoaded", () => {
        document.body.appendChild(btn);
        document.body.appendChild(panel);
    });
})();
