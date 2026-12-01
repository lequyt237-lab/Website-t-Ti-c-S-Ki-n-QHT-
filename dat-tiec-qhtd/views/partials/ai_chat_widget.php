<!-- ═══ FLOATING AI CHAT WIDGET - QHT BANQUET ═══ -->
<style>
    .qht-ai-launcher {
        position: fixed;
        right: 24px;
        bottom: 24px;
        z-index: 1040;
        display: inline-flex;
        align-items: center;
        gap: 10px;
        background: linear-gradient(135deg, var(--forest, #2C4A35) 0%, var(--forest-dk, #1A3024) 100%);
        color: #fff;
        border: 1.5px solid rgba(212, 168, 67, 0.45);
        border-radius: 999px;
        padding: 12px 18px 12px 14px;
        box-shadow: 0 10px 28px rgba(26, 48, 36, 0.35);
        cursor: pointer;
        transition: all 0.25s ease;
        font-family: 'DM Sans', sans-serif;
    }
    .qht-ai-launcher:hover {
        transform: translateY(-3px);
        box-shadow: 0 14px 32px rgba(26, 48, 36, 0.45);
        border-color: var(--amber, #D4A843);
    }
    .qht-ai-launcher .ai-orb {
        width: 34px;
        height: 34px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--amber, #D4A843), var(--terra, #C4603C));
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
        color: #fff;
        position: relative;
        flex-shrink: 0;
    }
    .qht-ai-launcher .ai-orb::after {
        content: '';
        position: absolute;
        inset: -3px;
        border-radius: 50%;
        border: 1.5px solid rgba(239, 201, 106, 0.55);
        animation: qhtPulseRing 2.2s infinite;
    }
    .qht-ai-launcher .ai-label-wrap {
        text-align: left;
        line-height: 1.2;
    }
    .qht-ai-launcher .ai-title {
        font-size: 0.85rem;
        font-weight: 600;
        color: #fff;
        display: block;
    }
    .qht-ai-launcher .ai-sub {
        font-size: 0.7rem;
        color: var(--amber-lt, #EFC96A);
        display: block;
    }

    @keyframes qhtPulseRing {
        0% { transform: scale(0.95); opacity: 0.85; }
        70% { transform: scale(1.22); opacity: 0; }
        100% { transform: scale(1.22); opacity: 0; }
    }

    .qht-ai-window {
        position: fixed;
        right: 24px;
        bottom: 92px;
        width: 390px;
        max-width: calc(100vw - 24px);
        height: 550px;
        max-height: calc(100vh - 115px);
        background: #fff;
        border-radius: 18px;
        box-shadow: 0 20px 50px rgba(26, 48, 36, 0.25);
        border: 1px solid var(--stone, #E8E0D6);
        z-index: 1040;
        display: none;
        flex-direction: column;
        overflow: hidden;
        font-family: 'DM Sans', sans-serif;
        transform-origin: bottom right;
    }
    .qht-ai-window.open {
        display: flex;
        animation: qhtChatPop 0.22s ease-out;
    }
    @keyframes qhtChatPop {
        from { opacity: 0; transform: scale(0.92) translateY(12px); }
        to   { opacity: 1; transform: scale(1) translateY(0); }
    }

    .qht-ai-header {
        background: linear-gradient(135deg, var(--forest-dk, #1A3024) 0%, var(--forest, #2C4A35) 100%);
        color: #fff;
        padding: 14px 16px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        border-bottom: 1px solid rgba(212, 168, 67, 0.25);
        flex-shrink: 0;
    }
    .qht-ai-header-info {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .qht-ai-avatar {
        width: 38px;
        height: 38px;
        border-radius: 50%;
        background: linear-gradient(135deg, var(--amber, #D4A843), var(--terra, #C4603C));
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: 1.15rem;
        box-shadow: 0 2px 8px rgba(0,0,0,0.2);
    }
    .qht-ai-status {
        font-size: 0.72rem;
        color: rgba(255,255,255,0.78);
        display: flex;
        align-items: center;
        gap: 5px;
    }
    .qht-ai-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #4ade80;
        display: inline-block;
    }
    .qht-ai-head-actions {
        display: flex;
        align-items: center;
        gap: 4px;
    }
    .qht-ai-icon-btn {
        background: rgba(255,255,255,0.1);
        border: none;
        color: rgba(255,255,255,0.85);
        width: 30px;
        height: 30px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: background 0.2s, color 0.2s;
    }
    .qht-ai-icon-btn:hover {
        background: rgba(255,255,255,0.22);
        color: #fff;
    }

    .qht-ai-messages {
        flex: 1;
        padding: 14px;
        overflow-y: auto;
        background: var(--cream, #FDF8F2);
        display: flex;
        flex-direction: column;
        gap: 12px;
    }
    .qht-ai-messages::-webkit-scrollbar { width: 5px; }
    .qht-ai-messages::-webkit-scrollbar-thumb {
        background: rgba(44, 74, 53, 0.2);
        border-radius: 99px;
    }

    .qht-msg-row {
        display: flex;
        gap: 8px;
        max-width: 100%;
    }
    .qht-msg-row.user {
        justify-content: flex-end;
    }
    .qht-msg-row.assistant {
        justify-content: flex-start;
        align-items: flex-start;
    }
    .qht-msg-mini-avatar {
        width: 26px;
        height: 26px;
        border-radius: 50%;
        background: var(--forest, #2C4A35);
        color: var(--amber-lt, #EFC96A);
        font-size: 0.78rem;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        margin-top: 2px;
    }
    .qht-msg-content-wrap {
        max-width: 84%;
        display: flex;
        flex-direction: column;
        gap: 6px;
    }
    .qht-msg-bubble {
        padding: 10px 13px;
        border-radius: 14px;
        font-size: 0.855rem;
        line-height: 1.5;
        word-break: break-word;
    }
    .qht-msg-row.user .qht-msg-bubble {
        background: var(--forest, #2C4A35);
        color: #fff;
        border-bottom-right-radius: 4px;
        box-shadow: 0 2px 8px rgba(44, 74, 53, 0.18);
    }
    .qht-msg-row.assistant .qht-msg-bubble {
        background: #fff;
        color: var(--charcoal, #2A2420);
        border: 1px solid var(--stone, #E8E0D6);
        border-top-left-radius: 4px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
    }
    .qht-msg-time {
        font-size: 0.66rem;
        color: var(--muted, #857870);
        padding: 0 4px;
    }
    .qht-msg-row.user .qht-msg-time {
        text-align: right;
    }

    .qht-ai-cards {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }
    .qht-ai-card {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        background: #fff;
        border: 1px solid rgba(44, 74, 53, 0.22);
        border-left: 3px solid var(--terra, #C4603C);
        border-radius: 10px;
        padding: 8px 10px;
        text-decoration: none;
        transition: all 0.2s ease;
    }
    .qht-ai-card:hover {
        background: #fffaf3;
        border-color: var(--terra, #C4603C);
        transform: translateX(2px);
    }
    .qht-ai-card-title {
        font-size: 0.8rem;
        font-weight: 600;
        color: var(--forest-dk, #1A3024);
        line-height: 1.3;
    }
    .qht-ai-card-sub {
        font-size: 0.7rem;
        color: var(--muted, #857870);
        margin-top: 2px;
    }
    .qht-ai-card-btn {
        background: var(--terra, #C4603C);
        color: #fff;
        font-size: 0.7rem;
        font-weight: 600;
        padding: 5px 9px;
        border-radius: 6px;
        white-space: nowrap;
        flex-shrink: 0;
    }

    .qht-ai-suggestions {
        padding: 8px 12px;
        background: #fff;
        border-top: 1px solid var(--stone, #E8E0D6);
        display: flex;
        gap: 6px;
        overflow-x: auto;
        flex-shrink: 0;
    }
    .qht-ai-suggestions::-webkit-scrollbar { height: 3px; }
    .qht-ai-suggestions::-webkit-scrollbar-thumb {
        background: rgba(44, 74, 53, 0.2);
        border-radius: 99px;
    }
    .qht-sug-chip {
        background: var(--cream-dk, #F4EDE2);
        color: var(--forest-dk, #1A3024);
        border: 1px solid var(--stone, #E8E0D6);
        border-radius: 999px;
        padding: 5px 11px;
        font-size: 0.74rem;
        font-weight: 500;
        white-space: nowrap;
        cursor: pointer;
        transition: all 0.2s;
    }
    .qht-sug-chip:hover {
        background: var(--forest, #2C4A35);
        color: #fff;
        border-color: var(--forest, #2C4A35);
    }

    .qht-ai-input-bar {
        padding: 10px 12px;
        background: #fff;
        border-top: 1px solid var(--stone, #E8E0D6);
        display: flex;
        align-items: center;
        gap: 8px;
        flex-shrink: 0;
    }
    .qht-ai-input {
        flex: 1;
        border: 1px solid var(--stone, #E8E0D6);
        background: var(--cream, #FDF8F2);
        border-radius: 999px;
        padding: 9px 14px;
        font-size: 0.85rem;
        outline: none;
        transition: border-color 0.2s;
    }
    .qht-ai-input:focus {
        border-color: var(--forest, #2C4A35);
        background: #fff;
    }
    .qht-ai-send-btn {
        width: 38px;
        height: 38px;
        border-radius: 50%;
        background: var(--forest, #2C4A35);
        color: #fff;
        border: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: background 0.2s, transform 0.15s;
        flex-shrink: 0;
    }
    .qht-ai-send-btn:hover:not(:disabled) {
        background: var(--terra, #C4603C);
        transform: scale(1.05);
    }
    .qht-ai-send-btn:disabled {
        opacity: 0.55;
        cursor: not-allowed;
    }

    .qht-typing-dots span {
        display: inline-block;
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: var(--forest, #2C4A35);
        margin: 0 2px;
        animation: qhtTyping 1.2s infinite ease-in-out;
    }
    .qht-typing-dots span:nth-child(2) { animation-delay: 0.18s; }
    .qht-typing-dots span:nth-child(3) { animation-delay: 0.36s; }
    @keyframes qhtTyping {
        0%, 80%, 100% { transform: scale(0.6); opacity: 0.4; }
        40% { transform: scale(1); opacity: 1; }
    }

    @media (max-width: 576px) {
        .qht-ai-launcher { right: 14px; bottom: 14px; padding: 10px 14px 10px 10px; }
        .qht-ai-window { right: 12px; bottom: 76px; width: calc(100vw - 24px); height: 72vh; }
    }
</style>

<!-- Nút mở Chat AI -->
<button type="button" class="qht-ai-launcher" id="qhtAiLauncher" aria-label="Mở Trợ lý AI QHT Banquet">
    <span class="ai-orb"><i class="bi bi-stars"></i></span>
    <span class="ai-label-wrap">
        <span class="ai-title">Trợ lý AI QHT</span>
        <span class="ai-sub">Tư vấn tiệc 24/7</span>
    </span>
</button>

<!-- Cửa sổ Chat AI -->
<div class="qht-ai-window" id="qhtAiWindow" role="dialog" aria-label="Trợ lý AI QHT Banquet">
    <div class="qht-ai-header">
        <div class="qht-ai-header-info">
            <div class="qht-ai-avatar"><i class="bi bi-stars"></i></div>
            <div>
                <div class="fw-semibold" style="font-size: 0.92rem; line-height: 1.2;">Trợ Lý AI QHT Banquet</div>
                <div class="qht-ai-status">
                    <span class="qht-ai-dot"></span>
                    <span id="qhtAiStatusText">Sẵn sàng tư vấn đặt tiệc</span>
                </div>
            </div>
        </div>
        <div class="qht-ai-head-actions">
            <button type="button" class="qht-ai-icon-btn" id="qhtAiClearBtn" title="Cuộc trò chuyện mới">
                <i class="bi bi-arrow-clockwise"></i>
            </button>
            <button type="button" class="qht-ai-icon-btn" id="qhtAiCloseBtn" title="Thu gọn">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
    </div>

    <div class="qht-ai-messages" id="qhtAiMessages"></div>

    <div class="qht-ai-suggestions" id="qhtAiSuggestions"></div>

    <form class="qht-ai-input-bar" id="qhtAiForm">
        <input type="text" class="qht-ai-input" id="qhtAiInput"
               placeholder="Hỏi về set tiệc, món ăn, phòng VIP..."
               autocomplete="off" maxlength="800">
        <button type="submit" class="qht-ai-send-btn" id="qhtAiSendBtn" aria-label="Gửi tin nhắn">
            <i class="bi bi-send-fill" style="font-size: 0.85rem;"></i>
        </button>
    </form>
</div>

<script>
(function() {
    const BASE = <?= json_encode(BASE_URL, JSON_UNESCAPED_SLASHES) ?>;
    const launcher   = document.getElementById('qhtAiLauncher');
    const win        = document.getElementById('qhtAiWindow');
    const closeBtn   = document.getElementById('qhtAiCloseBtn');
    const clearBtn   = document.getElementById('qhtAiClearBtn');
    const messagesEl = document.getElementById('qhtAiMessages');
    const sugEl      = document.getElementById('qhtAiSuggestions');
    const form       = document.getElementById('qhtAiForm');
    const input      = document.getElementById('qhtAiInput');
    const sendBtn    = document.getElementById('qhtAiSendBtn');

    let isLoaded = false;
    let isSending = false;

    const DEFAULT_GREETING = {
        role: 'assistant',
        text: 'Xin chào! Tôi là **Trợ lý AI QHT Banquet**.\n\nTôi có thể giúp bạn tư vấn **Set Tiệc theo số khách & ngân sách**, tra cứu **Thực Đơn**, kiểm tra **Bàn / Phòng VIP trống**, và giải đáp chính sách **đặt cọc 30%**. Bạn cần hỗ trợ gì hôm nay ạ?',
        cards: [],
        time: ''
    };

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatAiText(raw) {
        let html = escapeHtml(raw);
        // **bold**
        html = html.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
        // *italic*
        html = html.replace(/\*(.+?)\*/g, '<em>$1</em>');
        // Newlines
        html = html.replace(/\n/g, '<br>');
        return html;
    }

    function scrollToBottom() {
        messagesEl.scrollTop = messagesEl.scrollHeight;
    }

    function appendMessage(msg) {
        const row = document.createElement('div');
        row.className = 'qht-msg-row ' + (msg.role === 'user' ? 'user' : 'assistant');

        if (msg.role !== 'user') {
            const av = document.createElement('div');
            av.className = 'qht-msg-mini-avatar';
            av.innerHTML = '<i class="bi bi-stars"></i>';
            row.appendChild(av);
        }

        const wrap = document.createElement('div');
        wrap.className = 'qht-msg-content-wrap';

        const bubble = document.createElement('div');
        bubble.className = 'qht-msg-bubble';
        bubble.innerHTML = msg.role === 'user'
            ? escapeHtml(msg.text).replace(/\n/g, '<br>')
            : formatAiText(msg.text);
        wrap.appendChild(bubble);

        if (Array.isArray(msg.cards) && msg.cards.length > 0) {
            const cardsBox = document.createElement('div');
            cardsBox.className = 'qht-ai-cards';
            msg.cards.forEach(c => {
                const a = document.createElement('a');
                a.className = 'qht-ai-card';
                a.href = c.url || '#';
                a.innerHTML =
                    '<div>' +
                        '<div class="qht-ai-card-title">' + escapeHtml(c.title) + '</div>' +
                        (c.subtitle ? '<div class="qht-ai-card-sub">' + escapeHtml(c.subtitle) + '</div>' : '') +
                    '</div>' +
                    '<span class="qht-ai-card-btn">' + escapeHtml(c.btn || 'Xem') + '</span>';
                cardsBox.appendChild(a);
            });
            wrap.appendChild(cardsBox);
        }

        if (msg.time) {
            const tm = document.createElement('div');
            tm.className = 'qht-msg-time';
            tm.textContent = msg.time;
            wrap.appendChild(tm);
        }

        row.appendChild(wrap);
        messagesEl.appendChild(row);
        scrollToBottom();
    }

    function renderSuggestions(list) {
        sugEl.innerHTML = '';
        if (!Array.isArray(list) || list.length === 0) {
            sugEl.style.display = 'none';
            return;
        }
        sugEl.style.display = 'flex';
        list.forEach(text => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'qht-sug-chip';
            btn.textContent = text;
            btn.addEventListener('click', () => {
                if (!isSending) {
                    sendMessage(text);
                }
            });
            sugEl.appendChild(btn);
        });
    }

    function showTyping() {
        const row = document.createElement('div');
        row.className = 'qht-msg-row assistant';
        row.id = 'qhtTypingRow';
        row.innerHTML =
            '<div class="qht-msg-mini-avatar"><i class="bi bi-stars"></i></div>' +
            '<div class="qht-msg-content-wrap">' +
                '<div class="qht-msg-bubble"><span class="qht-typing-dots"><span></span><span></span><span></span></span></div>' +
            '</div>';
        messagesEl.appendChild(row);
        scrollToBottom();
    }

    function removeTyping() {
        const el = document.getElementById('qhtTypingRow');
        if (el) el.remove();
    }

    async function loadHistory() {
        if (isLoaded) return;
        isLoaded = true;
        try {
            const res = await fetch(BASE + '?action=api-ai-chat-history');
            const data = await res.json();
            messagesEl.innerHTML = '';
            if (data.success && Array.isArray(data.messages) && data.messages.length > 0) {
                data.messages.forEach(appendMessage);
            } else {
                appendMessage(DEFAULT_GREETING);
            }
            renderSuggestions(data.suggestions || []);
        } catch (err) {
            messagesEl.innerHTML = '';
            appendMessage(DEFAULT_GREETING);
        }
    }

    async function sendMessage(text) {
        const clean = String(text || '').trim();
        if (!clean || isSending) return;

        isSending = true;
        sendBtn.disabled = true;
        input.value = '';

        const now = new Date();
        const timeStr = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');
        appendMessage({ role: 'user', text: clean, time: timeStr });
        showTyping();

        try {
            const res = await fetch(BASE + '?action=api-ai-chat', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ message: clean })
            });
            const data = await res.json();
            removeTyping();

            if (data.success) {
                appendMessage({
                    role: 'assistant',
                    text: data.reply,
                    cards: data.cards || [],
                    time: data.time || timeStr
                });
                if (Array.isArray(data.suggestions)) {
                    renderSuggestions(data.suggestions);
                }
            } else {
                appendMessage({
                    role: 'assistant',
                    text: data.message || 'Xin lỗi, đã có sự cố nhỏ. Bạn vui lòng thử lại sau nhé!',
                    time: timeStr
                });
            }
        } catch (err) {
            removeTyping();
            appendMessage({
                role: 'assistant',
                text: 'Không thể kết nối đến trợ lý lúc này. Vui lòng kiểm tra mạng và thử lại nhé!',
                time: timeStr
            });
        } finally {
            isSending = false;
            sendBtn.disabled = false;
            input.focus();
        }
    }

    function openChat() {
        win.classList.add('open');
        sessionStorage.setItem('qht_ai_chat_open', '1');
        loadHistory();
        setTimeout(() => input.focus(), 120);
    }

    function closeChat() {
        win.classList.remove('open');
        sessionStorage.setItem('qht_ai_chat_open', '0');
    }

    launcher.addEventListener('click', () => {
        if (win.classList.contains('open')) {
            closeChat();
        } else {
            openChat();
        }
    });

    closeBtn.addEventListener('click', closeChat);

    clearBtn.addEventListener('click', async () => {
        if (isSending) return;
        try {
            const res = await fetch(BASE + '?action=api-ai-chat-clear', { method: 'POST' });
            const data = await res.json();
            messagesEl.innerHTML = '';
            appendMessage(DEFAULT_GREETING);
            renderSuggestions(data.suggestions || []);
            input.focus();
        } catch (e) {}
    });

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        sendMessage(input.value);
    });

    // Giữ trạng thái mở nếu người dùng vừa mở trước khi chuyển trang
    if (sessionStorage.getItem('qht_ai_chat_open') === '1') {
        openChat();
    }
})();
</script>
