<?php
// PHP Includes for Chatbot
date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/config.php';

// Check if these constants are already defined to prevent errors
if (!defined('__app_id')) {
    define('__app_id', 'jhales-2cc71');
}
if (!defined('__firebase_config')) {
    define('__firebase_config', '{
        "apiKey": "AIzaSyCCNmrs0B2R59n5kvpXhnagyVXPtVOrOvw",
        "authDomain": "jhales-2cc71.firebaseapp.com",
        "projectId": "jhales-2cc71",
        "storageBucket": "jhales-2cc71.firebasestorage.app",
        "messagingSenderId": "1022364492388",
        "appId": "1:1022364492388:web:f9dbf996a718fbb6aa3571",
        "measurementId": "G-55ZD73QRZX"
    }');
}
if (!defined('__initial_auth_token')) {
    define('__initial_auth_token', 'null');
}

$appId = (null !== __app_id) ? __app_id : 'default-app-id';
$firebaseConfigArray = (null !== __firebase_config) ? json_decode(__firebase_config, true) : [];
$firebaseConfigJsonForJs = json_encode($firebaseConfigArray);
$initialAuthToken = (null !== __initial_auth_token) ? htmlspecialchars(__initial_auth_token, ENT_QUOTES, 'UTF-8') : 'null';
?>

<div class="chat-sidebar" id="chatbotSidebar">
    <div class="chat-header">
        <h2 class="text-lg font-semibold">Capri Bot</h2>
        <button class="close-btn" id="closeChatbotBtn">&times;</button>
    </div>
    <div class="chat-messages flex flex-col p-5 overflow-y-auto" id="chatMessages">
        <div id="initialGreeting" class="text-center text-gray-500 my-auto">
            Start a conversation! Type your message below.
        </div>
    </div>
    <form action="#" class="chat-input-form" id="chatForm">
        <input
            type="text"
            name="user_message"
            placeholder="Type your message..."
            class="chat-input"
            id="userMessageInput"
        />
        <label for="imageUpload" class="chat-upload-btn">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5 1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
            </svg>
        </label>
        <input type="file" id="imageUpload" name="image_file" accept="image/*" class="hidden" />
        <input type="hidden" name="image_data_base64" id="imageDataBase64" />
        <input type="hidden" name="image_filename" id="imageFilename" />
        <button type="submit" class="chat-send-btn"><i class="fa-solid fa-paper-plane"></i></button>
    </form>
    <button id="clearChatBtn" class="clear-chat-btn">Clear Chat</button>
</div>

<style>
    /* Chatbot-specific styles from chatbot.php */
    .chat-sidebar {
        width: 400px;
        height: 600px;
        position: fixed;
        bottom: 90px;
        right: 20px;
        background-color: white;
        box-shadow: 0 4px 10px rgba(0, 0, 0, 0.2);
        border-radius: 12px;
        transition: transform 0.3s ease-in-out, opacity 0.3s ease-in-out;
        z-index: 50;
        display: flex;
        flex-direction: column;
        transform: scale(0);
        transform-origin: bottom right;
        opacity: 0;
    }
    .chat-sidebar.open {
        transform: scale(1);
        opacity: 1;
    }

    /* --- New Responsive Styles for Chatbot Sidebar --- */
    @media (max-width: 768px) {
        .chat-sidebar {
            width: 95%; /* Adjust width for mobile */
            max-width: none;
            height: 90%; /* Adjust height for mobile */
            bottom: 20px;
            right: 2.5%;
            left: 2.5%; /* Center horizontally */
            transform-origin: center;
        }

        /* Adjust input form alignment and button size for mobile */
        .chat-input-form {
            padding: 10px; /* Consistent padding */
            gap: 8px; /* Slightly smaller gap */
        }
        .chat-input {
            padding: 8px 12px; /* Slightly larger padding for easier tapping */
            font-size: 0.95rem; /* Slightly larger text */
        }
        .chat-send-btn, .chat-upload-btn {
            padding: 8px; /* Make buttons square and easier to tap */
            width: 40px; /* Fixed width for icon buttons */
            height: 40px; /* Fixed height for icon buttons */
            flex-shrink: 0; /* Prevent buttons from shrinking */
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .chat-send-btn i, .chat-upload-btn svg {
            font-size: 1.1rem; /* Adjust icon size */
        }
    }

    .chat-header {
        background-color: #00473e; /* Consistent with your LGU theme */
        color: white;
        padding: 10px 20px;
        display: flex;
        align-items: center;
        gap: 10px;
        justify-content: space-between;
        border-top-left-radius: 12px;
        border-top-right-radius: 12px;
    }
    .chat-header h2 {
        font-size: 1.25rem;
        font-weight: 600;
    }
    .close-btn {
        background: none;
        border: none;
        color: white;
        font-size: 1.5rem;
        cursor: pointer;
    }
    .chat-messages {
        flex-grow: 1;
        padding: 20px;
        overflow-y: auto;
        border-bottom: 1px solid #e5e7eb;
        display: flex;
        flex-direction: column;
    }
    .message-bubble {
        max-width: 80%;
        padding: 10px 15px;
        border-radius: 20px;
        margin-bottom: 10px;
        word-wrap: break-word;
        position: relative;
        display: flex;
        flex-direction: column;
    }
    .user-message {
        background-color: #faae2b; /* LGU button color */
        color: #00473e; /* LGU headline color */
        align-self: flex-end;
        margin-left: auto;
        border-bottom-right-radius: 4px;
    }
    .bot-message {
        background-color: #f2f7f5; /* LGU background color */
        color: #475d5b; /* LGU paragraph color */
        align-self: flex-start;
        margin-right: auto;
        border-bottom-left-radius: 4px;
        display: flex;
        align-items: flex-start;
        gap: 8px;
    }
    .bot-profile-pic {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        background-color: #00473e;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        color: white;
        flex-shrink: 0;
        overflow: hidden;
    }
    .bot-profile-pic img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        border-radius: 50%;
    }
    .message-time {
        font-size: 0.65rem;
        color: rgba(0, 0, 0, 0.5);
        margin-top: 5px;
        align-self: flex-end;
    }
    .bot-message .message-time {
        color: #6b7280;
        align-self: flex-start;
    }
    .chat-input-form {
        padding: 10px;
        display: flex;
        gap: 10px;
        border-top: 1px solid #e5e7eb;
        align-items: center; /* Ensures vertical alignment of all items */
    }
    .chat-input {
        flex-grow: 1;
        padding: 8px 10px; /* Adjusted padding */
        border: 1px solid #d1d5db;
        border-radius: 8px;
        outline: none;
        transition: border-color 0.2s ease-in-out;
    }
    .chat-input:focus {
        border-color: #faae2b;
    }
    .chat-send-btn, .chat-upload-btn, .clear-chat-btn {
        color: white;
        border-radius: 8px;
        border: none;
        cursor: pointer;
        transition: background-color 0.2s ease-in-out;
    }
    .chat-send-btn {
        background-color: #00473e;
        padding: 10px 20px;
        flex-shrink: 0; /* Prevent shrinking */
    }
    .chat-send-btn:hover {
        background-color: #00332c;
    }
    .chat-upload-btn {
        background-color: #475d5b;
        padding: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0; /* Prevent shrinking */
    }
    .chat-upload-btn:hover {
        background-color: #3b4c4a;
    }
    .clear-chat-btn {
        background-color: #fa5246;
        padding: 8px 15px;
        font-size: 0.85rem;
        margin-top: 10px;
        align-self: center;
        width: 100%;
        border-bottom-left-radius: 12px;
        border-bottom-right-radius: 12px;
    }
    .clear-chat-btn:hover {
        background-color: #e23e32;
    }
    .loading-indicator {
    display: flex;
    justify-content: flex-start;
    align-items: center;
    padding: 5px 10px; /* Reduced padding for a smaller box */
    border-radius: 20px;
    margin-bottom: 10px;
    background-color: #f2f7f5;
    color: #475d5b;
    max-width: 150px; /* This sets the maximum width of the box */
    width: fit-content;
    border-bottom-left-radius: 4px;
    font-style: italic;
    font-size: 0.85rem; /* This makes the text inside smaller */
}
    .spinner {
        border: 4px solid rgba(0, 0, 0, 0.1);
        border-left-color: #faae2b;
        border-radius: 50%;
        width: 24px;
        height: 24px;
        animation: spin 1s linear infinite;
    }
    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }
    .fab-btn {
        position: fixed;
        bottom: 20px;
        right: 20px;
        background-color: #00473e;
        color: white;
        border-radius: 50%;
        width: 60px;
        height: 60px;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
        cursor: pointer;
        z-index: 60;
        transition: transform 0.2s ease-in-out;
    }
    .fab-btn:hover {
        transform: scale(1.1);
    }
</style>

<script type="module">
    import { initializeApp } from "https://www.gstatic.com/firebasejs/11.6.1/firebase-app.js";
    import { getAuth, signInAnonymously, signInWithCustomToken, onAuthStateChanged } from "https://www.gstatic.com/firebasejs/11.6.1/firebase-auth.js";
    import { getFirestore, collection, addDoc, query, orderBy, onSnapshot, deleteDoc, getDocs } from "https://www.gstatic.com/firebasejs/11.6.1/firebase-firestore.js";

    // PHP variables passed to JavaScript
    const firebaseConfig = JSON.parse('<?php echo $firebaseConfigJsonForJs; ?>');
    const initialAuthToken = '<?php echo $initialAuthToken; ?>';
    const appId = '<?php echo $appId; ?>';
    // Get the user's first name from PHP
    const userFirstName = '<?php echo $user_first_name; ?>';

    let db, auth, userId, unsubscribeSnapshot;
    const chatMessagesDiv = document.getElementById('chatMessages');
    const initialGreeting = document.getElementById('initialGreeting');
    const chatForm = document.getElementById('chatForm');
    const userMessageInput = document.getElementById('userMessageInput');
    const imageUpload = document.getElementById('imageUpload');
    const imageDataBase64 = document.getElementById('imageDataBase64');
    const imageFilenameInput = document.getElementById('imageFilename');
    const clearChatBtn = document.getElementById('clearChatBtn');
    const chatbotSidebar = document.getElementById('chatbotSidebar');
    const toggleChatbotBtn = document.getElementById('toggleChatbotBtn');
    const closeChatbotBtn = document.getElementById('closeChatbotBtn');


    function scrollToBottom() {
        chatMessagesDiv.scrollTop = chatMessagesDiv.scrollHeight;
    }

    const app = initializeApp(firebaseConfig);
    db = getFirestore(app);
    auth = getAuth(app);

    onAuthStateChanged(auth, async (user) => {
        if (user) {
            userId = user.uid;
            console.log("User signed in:", userId);
            listenForChatMessages();
        } else {
            if (initialAuthToken && initialAuthToken !== 'null') {
                try {
                    await signInWithCustomToken(auth, initialAuthToken);
                    console.log("Signed in with custom token.");
                } catch (error) {
                    console.error("Error signing in with custom token:", error);
                    try {
                        await signInAnonymously(auth);
                        console.log("Signed in anonymously (fallback).");
                    } catch (anonError) {
                        console.error("Error signing in anonymously:", anonError);
                    }
                }
            } else {
                try {
                    await signInAnonymously(auth);
                    console.log("Signed in anonymously.");
                } catch (error) {
                    console.error("Error signing in anonymously:", error);
                }
            }
        }
    });

    function listenForChatMessages() {
        if (!db || !userId) {
            console.warn("Firestore or User ID not ready for listening.");
            return;
        }

        if (unsubscribeSnapshot) {
            unsubscribeSnapshot();
        }

        const chatCollectionRef = collection(db, `artifacts/${appId}/users/${userId}/chats`);
        const q = query(chatCollectionRef, orderBy("timestamp"));

        unsubscribeSnapshot = onSnapshot(q, (snapshot) => {
            initialGreeting.classList.add('hidden');
            chatMessagesDiv.innerHTML = '';

            const messages = [];
            snapshot.forEach((doc) => {
                messages.push(doc.data());
            });

            if (messages.length === 0) {
                const greetingMessage = `Hello, ${userFirstName}! How can I help you today? You can ask me about electricity tips, how to manage energy and so on!.`;
                appendBotMessage(greetingMessage);
            } else {
                messages.forEach(msg => {
                    appendMessageToChat(msg);
                });
            }

            setTimeout(scrollToBottom, 100);
        }, (error) => {
            console.error("Error getting chat messages:", error);
            chatMessagesDiv.innerHTML = `<div class="text-center text-red-500">Error loading chat history: ${error.message}</div>`;
        });
    }

    function appendMessageToChat(message) {
        const messageBubble = document.createElement('div');
        messageBubble.classList.add('message-bubble', 'mb-10');

        let contentHTML = '';
        if (message.role === 'user_image') {
            contentHTML = `<img src="${message.content}" alt="User Image" class="max-w-full h-auto rounded-lg" style="max-height: 200px;">`;
        } else {
            let processedContent = message.content.replace(/\n/g, '<br>');
            processedContent = processedContent.replace(/\*\*([^\*]+)\*\*/g, '<strong>$1</strong>');
            processedContent = processedContent.replace(/\*([^\*]+)\*/g, '<em>$1</em>');
            contentHTML = `<p class="text-sm">${processedContent}</p>`;
        }

        const timeFormatted = message.timestamp ? new Date(message.timestamp.toDate()).toLocaleString('en-US', {
            month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: 'numeric', hour12: true
        }) : 'Time N/A';

        if (message.role === 'user' || message.role === 'user_image') {
            messageBubble.classList.add('user-message');
            messageBubble.innerHTML = `${contentHTML}<span class="message-time text-white text-opacity-70">${timeFormatted}</span>`;
        } else {
            messageBubble.classList.add('bot-message');
            messageBubble.innerHTML = `
                <div class="bot-profile-pic">
                    <img src="logo.jpg" alt="Bot Profile Picture" onerror="this.onerror=null; this.src='https://placehold.co/32x32/60a5fa/FFFFFF?text=🤖';">
                </div>
                <div class="message-content">
                    ${contentHTML}
                    <span class="message-time text-gray-500">${timeFormatted}</span>
                </div>
            `;
        }
        chatMessagesDiv.appendChild(messageBubble);
    }
    
    // Helper function to append a bot message
    function appendBotMessage(message) {
         const messageBubble = document.createElement('div');
        messageBubble.classList.add('message-bubble', 'bot-message', 'mb-10');
        let processedContent = message.replace(/\n/g, '<br>');
        processedContent = processedContent.replace(/\*\*([^\*]+)\*\*/g, '<strong>$1</strong>');
        processedContent = processedContent.replace(/\*([^\*]+)\*/g, '<em>$1</em>');
        const timeFormatted = new Date().toLocaleString('en-US', {
            month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: 'numeric', hour12: true
        });
         messageBubble.innerHTML = `
            <div class="bot-profile-pic">
                <img src="logo.jpg" alt="Bot Profile Picture" onerror="this.onerror=null; this.src='https://placehold.co/32x32/60a5fa/FFFFFF?text=🤖';">
            </div>
            <div class="message-content">
                <p class="text-sm">${processedContent}</p>
                <span class="message-time text-gray-500">${timeFormatted}</span>
            </div>
        `;
        chatMessagesDiv.appendChild(messageBubble);
        scrollToBottom();
    }


    chatForm.addEventListener('submit', async (event) => {
        event.preventDefault();

        const userMessage = userMessageInput.value.trim();
        const imageData = imageDataBase64.value;
        const imageFileName = imageFilenameInput.value;

        if (userMessage === '' && imageData === '') {
            return;
        }

        userMessageInput.disabled = true;
        imageUpload.disabled = true;
        chatForm.querySelector('button[type="submit"]').disabled = true;

        const timestamp = new Date();

        try {
            if (db && userId) {
                if (userMessage !== '') {
                    await addDoc(collection(db, `artifacts/${appId}/users/${userId}/chats`), {
                        role: 'user',
                        content: userMessage,
                        timestamp: timestamp
                    });
                }
                if (imageData !== '') {
                    await addDoc(collection(db, `artifacts/${appId}/users/${userId}/chats`), {
                        role: 'user_image',
                        content: imageData,
                        timestamp: timestamp
                    });
                }
            }

            // Immediately add a loading message to the chat
            const loadingBubble = document.createElement('div');
            loadingBubble.id = 'loadingMessage';
            loadingBubble.classList.add('message-bubble', 'bot-message', 'mb-10');
            loadingBubble.innerHTML = `
                <div class="bot-profile-pic">
                    <img src="logo.jpg" alt="Bot Profile Picture" onerror="this.onerror=null; this.src='https://placehold.co/32x32/60a5fa/FFFFFF?text=🤖';">
                </div>
                <div class="loading-indicator">
                    <div class="spinner"></div>
                    <p class="text-gray-500 ml-2">Capri Bot is thinking...</p>
                </div>
            `;
            chatMessagesDiv.appendChild(loadingBubble);
            scrollToBottom();

            // Add a 3-second delay before the bot responds
            setTimeout(async () => {
                let botResponse = '';
                const userMessageLower = userMessage.toLowerCase();

                if (imageData !== '' && imageFileName.toLowerCase() === 'logo.jpg') {
                    botResponse = "He is my handsome who creates me from IT department";
                }
                else if (imageData !== '' && imageFileName.toLowerCase() !== 'logo.jpg') {
                    const imageDescriptionPrompt = "Please describe this image in detail, identify its primary purpose, and if possible, its creator. If the creator is unknown or irrelevant, please simply describe the image and its purpose. Ensure your response is polite and informative.";

                    const proxyResponse = await fetch('gemini_api_proxy.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({
                            user_message: imageDescriptionPrompt,
                            image_data_base64: imageData
                        })
                    });

                    const proxyResult = await proxyResponse.json();

                    if (proxyResult.error) {
                        botResponse = `Error from AI: ${proxyResult.error}`;
                    } else if (proxyResult.gemini_response) {
                        botResponse = proxyResult.gemini_response;
                    } else {
                        botResponse = "Could not get a valid response from AI proxy for the image.";
                    }
                }
                else if (userMessage !== '') {
                    // Added a personalized response for 'hi' or 'hello'
                    if (userMessageLower.includes('hi') || userMessageLower.includes('hello') || userMessageLower.includes('good day')) {
                        botResponse = `Hello, ${userFirstName}! How can I help you today? You can ask me about electricity bills, energy-saving tips, and your house's energy audit.`;
                    }
                    // Pretrained response for electricity bill/reading
                    else if (userMessageLower.includes('electricity bill') || userMessageLower.includes('bill amount') || userMessageLower.includes('kwh') || userMessageLower.includes('meter reading')) {
                        botResponse = "You can submit your electricity meter reading and bill amount on the dashboard. Just remember that you can only update your reading once per month.";
                    }
                    // Pretrained response for energy audit
                    else if (userMessageLower.includes('energy audit') || userMessageLower.includes('house audit') || userMessageLower.includes('audit report')) {
                        botResponse = "You can fill out the energy audit form with details about your home and appliances. This will generate a report with an estimated monthly bill and personalized energy-saving tips. You can only submit a new audit form once every 30 days.";
                    }
                    // Pretrained response for energy-saving tips
                    else if (userMessageLower.includes('energy-saving tips') || userMessageLower.includes('save energy') || userMessageLower.includes('how to save electricity')) {
                        botResponse = "Here are a few tips to help you save energy:\n\n" +
                                      "* **Switch to LED bulbs:** These are more energy-efficient than older incandescent or CFL bulbs.\n" +
                                      "* **Unplug devices:** Even when turned off, many electronics still consume 'phantom' energy.\n" +
                                      "* **Use cold water for laundry:** This significantly reduces the energy needed to heat water.\n" +
                                      "* **Seal air leaks:** Check for drafts around windows and doors to improve insulation.\n" +
                                      "For more personalized tips, you can complete the energy audit form!";
                    }
                    else if (userMessageLower.includes('jhales santiago')) {
                        botResponse = "Oh, you're asking about my brilliant creator, Jhales Santiago! He is indeed my handsome creator from the IT department. What a pleasure to talk about him!";
                    }

                    else if (userMessageLower.includes('irwin') ||
                               userMessageLower.includes('princess') ||
                               userMessageLower.includes('wayne') ||
                               userMessageLower.includes('julian') ||
                               userMessageLower.includes('clyde') ||
                               userMessageLower.includes('alob') ||
                               userMessageLower.includes('alyza')) {
                        botResponse = "Irwin is the founder of the strict group where people can trade, buy and sell, wayne, princess, lawrence, khalil, alyzza, josiah, jhales, johan, clyde is admods!";
                    }
                    else if (userMessageLower.includes('how to be saved') ||
                               userMessageLower.includes('how to be saved from heaven') ||
                               userMessageLower.includes('paano maligtas ang kaluluwa') ||
                               userMessageLower.includes('maligtas')) {
                        botResponse = `To be saved, you can follow what is commonly known as "The Romans Road to Salvation":\n\n` +
                                      `1.  Acknowledge your sin: "For all have sinned, and come short of the glory of God;" (Romans 3:23 KJV)\n` +
                                      `2.  Understand the penalty for sin: "For the wages of sin is death; but the gift of God is eternal life through Jesus Christ our Lord." (Romans 6:23 KJV)\n` +
                                      `3.  Recognize God's love: "But God commendeth his love toward us, in that, while we were yet sinners, Christ died for us." (Romans 5:8 KJV)\n` +
                                      `4.  Confess and believe: "That if thou shalt confess with thy mouth the Lord Jesus, and shalt believe in thine heart that God hath raised him from the dead, thou shalt be saved. For with the heart man believeth unto righteousness; and with the mouth confession is made unto salvation." (Romans 10:9-10 KJV)\n` +
                                      `5.  Call upon the Lord: "For whosoever shall call upon the name of the Lord shall be saved." (Romans 10:13 KJV)\n\n` +
                                      `If you sincerely believe in your heart and confess with your mouth that Jesus is Lord, you can receive God's gift of eternal life.`;
                    }
                    else if (userMessageLower.includes('sofia') ||
                               userMessageLower.includes('sofia lorraine') ||
                               userMessageLower.includes('sofia bautista') ||
                               userMessageLower.includes('sofia lorraine signo')) {
                        botResponse = "aki of jhales";
                    }
                    else if (userMessageLower.includes('who is your creator') ||
                               userMessageLower.includes('who created you') ||
                               userMessageLower.includes('your creator')) {
                        botResponse = "Energy Efficiency Team";
                        
                    }
                    else if (userMessageLower.includes('sino bumuo sayo')) {
                        botResponse = "Jhales Santiago and Full Stack Web developer";
                    }
                    else if (userMessageLower.includes('about me') ||
                               userMessageLower.includes('tell me about yourself') ||
                               (userMessageLower.includes('who are you') && !userMessageLower.includes('creator'))) {
                        botResponse = "Hey, I'm Jhales Santiago — an entry-level full stack web developer who enjoys creating everything from simple static pages to dynamic, interactive web apps. I work on both the frontend and backend, and I'm always excited to learn new tools and grow as a developer. I am currently a 4th year college student at Bestlink College of the Philippines pursuing my degree in Information Technology. In my free time, I love working on personal projects or taking on freelance jobs to grow my experience and add something new to my portfolio.";
                    }

                    if (!botResponse) {
                         const proxyResponse = await fetch('gemini_api_proxy.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                            },
                            body: JSON.stringify({
                                user_message: userMessage,
                                image_data_base64: ''
                            })
                        });

                        const proxyResult = await proxyResponse.json();

                        if (proxyResult.error) {
                            botResponse = `Error from AI: ${proxyResult.error}`;
                        } else if (proxyResult.gemini_response) {
                            botResponse = proxyResult.gemini_response;
                        } else {
                            botResponse = "Could not get a valid response from AI proxy.";
                        }
                    }
                }

                if (botResponse) {
                    // Remove the loading message before adding the real response
                    const existingLoadingBubble = document.getElementById('loadingMessage');
                    if (existingLoadingBubble) {
                        existingLoadingBubble.remove();
                    }

                    if (db && userId) {
                        await addDoc(collection(db, `artifacts/${appId}/users/${userId}/chats`), {
                            role: 'bot',
                            content: botResponse,
                            timestamp: new Date()
                        });
                    }
                }

            }, 3000); // 3-second delay
        } catch (error) {
            console.error("Error during chat submission:", error);
            const existingLoadingBubble = document.getElementById('loadingMessage');
            if (existingLoadingBubble) {
                existingLoadingBubble.remove();
            }
            if (db && userId) {
                await addDoc(collection(db, `artifacts/${appId}/users/${userId}/chats`), {
                    role: 'bot',
                    content: `An error occurred: ${error.message || error}`,
                    timestamp: new Date()
                });
            }
        } finally {
            userMessageInput.disabled = false;
            imageUpload.disabled = false;
            chatForm.querySelector('button[type="submit"]').disabled = false;
            userMessageInput.value = '';
            imageDataBase64.value = '';
            imageFilenameInput.value = '';
            imageUpload.value = '';
        }
    });

    imageUpload.addEventListener('change', function(event) {
        const file = event.target.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                imageDataBase64.value = e.target.result;
                imageFilenameInput.value = file.name;
                userMessageInput.value = '';
            };
            reader.onerror = function(error) {
                console.error("Error reading file:", error);
                imageDataBase64.value = '';
                imageFilenameInput.value = '';
            };
            reader.readAsDataURL(file);
        } else {
            imageDataBase64.value = '';
            imageFilenameInput.value = '';
        }
    });

    clearChatBtn.addEventListener('click', async () => {
        if (!db || !userId) {
            console.warn("Firestore or User ID not ready for clearing chat.");
            return;
        }

        const confirmClear = true;

        if (confirmClear) {
            const loadingBubble = document.createElement('div');
            loadingBubble.id = 'loadingMessage';
            loadingBubble.classList.add('message-bubble', 'bot-message', 'mb-10');
            loadingBubble.innerHTML = `
                <div class="bot-profile-pic">
                    <img src="logo.jpg" alt="Bot Profile Picture" onerror="this.onerror=null; this.src='https://placehold.co/32x32/60a5fa/FFFFFF?text=🤖';">
                </div>
                <div class="loading-indicator">
                    <div class="spinner"></div>
                    <p class="text-gray-500 ml-2">Clearing chat...</p>
                </div>
            `;
            chatMessagesDiv.appendChild(loadingBubble);
            scrollToBottom();

            try {
                const chatCollectionRef = collection(db, `artifacts/${appId}/users/${userId}/chats`);
                const q = query(chatCollectionRef);
                const snapshot = await getDocs(q);

                const existingLoadingBubble = document.getElementById('loadingMessage');
                if (existingLoadingBubble) {
                    existingLoadingBubble.remove();
                }

                if (snapshot.empty) {
                    chatMessagesDiv.innerHTML = `<div class="text-center text-gray-500 my-auto">Chat cleared. Start a new conversation!</div>`;
                } else {
                    const deletePromises = [];
                    snapshot.forEach((doc) => {
                        deletePromises.push(deleteDoc(doc.ref));
                    });
                    await Promise.all(deletePromises);
                    chatMessagesDiv.innerHTML = `<div class="text-center text-gray-500 my-auto">Chat cleared. Start a new conversation!</div>`;
                }
            } catch (error) {
                console.error("Error clearing chat:", error);
                chatMessagesDiv.innerHTML = `<div class="text-center text-red-500">Error clearing chat: ${error.message}</div>`;
            } finally {
                setTimeout(scrollToBottom, 100);
            }
        }
    });

    // Toggle chatbot sidebar
    toggleChatbotBtn.addEventListener('click', () => {
        chatbotSidebar.classList.toggle('open');
    });

    closeChatbotBtn.addEventListener('click', () => {
        chatbotSidebar.classList.remove('open');
    });
</script>