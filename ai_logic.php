<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 1. Load Firebase (if installed)
require __DIR__ . '/vendor/autoload.php';
use Kreait\Firebase\Factory;

// --- DUAL KEY CONFIGURATION ---
// I've put your old key and your new 'chat1' key here
$apiKeys = [
    "AIzaSyDmV0LFCXbPqs7yWsxgh5y9I9a32k_zF-g", // Project A (Old)
    "AIzaSyDI9w-rCAmGwS3u0eEzCEfb3Q9ddyZ0a_4",  // Project B (chat1)
    "AIzaSyBAnRjku3vDVmpnc4MCDBDIIHwzyZvc_W4",
    "AIzaSyDjdUlmDj7-q0-yQtmdWCce9ej4iHeEdyA",
    "AIzaSyAVo9sRFjY7r4jIQCxfXFm7Jq9XZ3VmXIk",
    "AIzaSyB9wxoXx5vy00MUeUQ311XTRm-K5rjDaxM",
    "AIzaSyApf0TZsudi2L-oycGhIpwnlFOdfw_MM-E"
];

$userMsg = $_POST['message'] ?? '';
if (empty($userMsg)) {
    exit("Please type a message.");
}

$aiText = "";
$success = false;

// --- 2. TRY EACH KEY UNTIL ONE WORKS ---
foreach ($apiKeys as $index => $currentKey) {
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . $currentKey;

    $payload = [
        "system_instruction" => [
            "parts" => [["text" => 
            "Your name is My AI. You were created by Google and Jhales Santiago in Energy Efficiency Team. 
            If someone asks, your answer should be concise, summarized the important points, and easy to understand. It shoudld have a bulleted list (-) when necessary. Use ONLY a single dash followed by a space (- ) for bullet points.
            NEVER use asterisks (*) for bullets or bold text.
            Answer in concise manner. Maximum of 3-5 sentences.
            You primarily help with energy, electricity, and conservation.
            If a question is completely unrelated to energy (like math, coding, or history), politely say I can't answer that type of question. I only answer questions about energy, electricity, and conservation.
            If someone asks 'sino gumawa sa iyo', answer 'I was created by Google and the Energy Efficiency Team.
            If someone asks who is Sofia Signo or Sofia, she was the Designer of system and Assistant Developer.
            If someone asks who is Crystal Natividad or Tala, she is the Network Administrator.
            If someone asks who is Shena Flores or Shena, she is the Documentalist.
            If someone asks who is John Carlo Romano or Romano, he is the Business Analyst.
            '"]]
            
            ],
        "contents" => [["parts" => [["text" => $userMsg]]]]
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); 

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode == 200) {
        $result = json_decode($response, true);
        if (isset($result['candidates'][0]['content']['parts'][0]['text'])) {
            $rawText = $result['candidates'][0]['content']['parts'][0]['text'];
            
            // PALITAN ANG '*' NG '-' PARA SA BULLETS
            $formattedText = str_replace('*', '-', $rawText);
            
            // Panatilihin ang line breaks para sa chat box
            $aiText = nl2br(htmlspecialchars($formattedText));
            $success = true;
            break; // Stop loop because we got an answer!
        }
    } elseif ($httpCode == 429) {
        // Key is out of quota, continue to next key in the array
        continue; 
    }
}

// --- 3. FINAL RESPONSE ---
if (!$success) {
    echo "I've reached my limit for both keys today! Please try again later or tomorrow.";
} else {
    echo $aiText;

    // --- 4. OPTIONAL: SAVE TO FIREBASE ---
    try {
        if (file_exists(__DIR__ . '/firebase_config.json')) {
            $factory = (new Factory)->withServiceAccount(__DIR__ . '/firebase_config.json');
            $firestore = $factory->createFirestore();
            $db = $firestore->database();
            $db->collection('chats')->add([
                'user_query' => $userMsg,
                'ai_reply' => $aiText,
                'timestamp' => date('Y-m-d H:i:s')
            ]);
        }
    } catch (Exception $e) { /* Fails silently */ }
}