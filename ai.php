<?php
// Siguraduhing tawagin ito kung wala pa sa main file mo
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Kunin ang pangalan mula sa session. 
// Palitan ang 'user_name' kung iba ang key na ginamit mo sa login logic.
$user_full_name = isset($_SESSION['full_name']) ? $_SESSION['full_name'] : 'Guest';

// Hiwalayin ang pangalan base sa "space" at kunin ang unang element
$name_parts = explode(' ', trim($user_full_name));
$first_name = ucwords($name_parts[0]); 
?>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">

<style>
    .chat-bubble { max-width: 80%; padding: 12px; border-radius: 15px; font-size: 14px; margin-bottom: 10px; }
    .user-msg { background: #00473e; color: white; border-bottom-right-radius: 2px; align-self: flex-end; }
    .bot-msg { background: #f3f4f6; color: #1f2937; border-bottom-left-radius: 2px; align-self: flex-start; }
    #chat-box::-webkit-scrollbar { width: 4px; }
    #chat-box::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 10px; }
</style>

<div class="fixed bottom-5 right-5 w-80 md:w-96 z-50">
    <div id="ai-window" class="bg-white shadow-2xl rounded-2xl border border-gray-200 flex flex-col mb-2 hidden overflow-hidden transition-all duration-300">
        <div class="p-4 text-white font-bold flex justify-between items-center" style="background-color: #00473e;">
            <div class="flex items-center gap-2">
                <div class="w-2 h-2 bg-yellow-400 rounded-full animate-pulse"></div>
                <span>Capri EcoBOT</span>
            </div>
            <button onclick="toggleAI()" class="hover:rotate-90 transition-transform"><i class="fas fa-times"></i></button>
        </div>
        
        <div id="chat-box" class="h-96 overflow-y-auto p-4 flex flex-col bg-gray-50">
            <div class="chat-bubble bot-msg shadow-sm">
                Hello, <?php echo htmlspecialchars($first_name); ?>! I'm your Capri EcoBOT. How can I help you today?
            </div>
        </div>

        <div class="p-4 border-t bg-white flex gap-2">
            <input id="ai-input" type="text" class="flex-1 border border-gray-300 p-2 rounded-xl focus:ring-2 focus:ring-[#00473e] outline-none" placeholder="Ask me anything...">
            <button onclick="askAI()" class="text-white w-10 h-10 rounded-xl flex items-center justify-center transition-colors" style="background-color: #00473e; opacity: 0.9;" onmouseover="this.style.opacity='1'" onmouseout="this.style.opacity='0.9'">
                <i class="fas fa-paper-plane"></i>
            </button>
        </div>
    </div>

    <button onclick="toggleAI()" class="text-white w-14 h-14 rounded-full shadow-lg flex items-center justify-center hover:scale-110 transition-transform ml-auto" style="background-color: #00473e;">
        <i class="fas fa-leaf text-2xl"></i>
    </button>
</div>

<script>
    // 1. Pag-load ng chat history pagkabukas ng page
    document.addEventListener('DOMContentLoaded', () => {
    const savedChat = sessionStorage.getItem('ecoBotHistory'); // Ginamit ang sessionStorage
    if (savedChat) {
        document.getElementById('chat-box').innerHTML = savedChat;
        const box = document.getElementById('chat-box');
        box.scrollTop = box.scrollHeight;
    }
});

    function toggleAI() { 
        document.getElementById('ai-window').classList.toggle('hidden'); 
    }

    // Function para i-save ang current state ng chat box
    function saveChat() {
    const chatContent = document.getElementById('chat-box').innerHTML;
    sessionStorage.setItem('ecoBotHistory', chatContent); // Ginamit ang sessionStorage
}

    async function askAI() {
        const input = document.getElementById('ai-input');
        const box = document.getElementById('chat-box');
        const msg = input.value.trim();
        if (!msg) return;

        // Add user message and save
        box.innerHTML += `<div class="chat-bubble user-msg shadow-sm">${msg}</div>`;
        input.value = '';
        box.scrollTop = box.scrollHeight;
        saveChat(); // Save pagkatapos mag-type ng user

        const tempId = 'ai-load-' + Date.now();
        box.innerHTML += `<div id="${tempId}" class="chat-bubble bot-msg animate-pulse">Thinking...</div>`;
        box.scrollTop = box.scrollHeight;

        try {
            const response = await fetch('ai_logic.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'message=' + encodeURIComponent(msg)
            });
            const text = await response.text();

            document.getElementById(tempId).remove();
            box.innerHTML += `<div class="chat-bubble bot-msg shadow-sm">${text}</div>`;
            box.scrollTop = box.scrollHeight;
            
            saveChat(); // Save pagkatapos sumagot ng AI
        } catch (e) {
            document.getElementById(tempId).innerHTML = "Sorry, I can't connect right now.";
            saveChat();
        }
    }

    document.getElementById('ai-input').addEventListener('keypress', (e) => { 
        if(e.key === 'Enter') askAI(); 
    });

    // Option para i-clear ang chat (Optional: i-call ito kung gusto mo mag-reset)
    function clearChat() {
        localStorage.removeItem('ecoBotHistory');
        location.reload();
    }
</script>