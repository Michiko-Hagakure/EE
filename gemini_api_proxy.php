<?php
// gemini_api_proxy.php - Backend proxy for Gemini API calls
// This file receives requests from JavaScript, calls Gemini, and returns JSON.

// IMPORTANT: Include your config file that contains your API key.
// This path assumes 'config.php' is in the SAME directory as this file.
require_once __DIR__ . '/config.php';

// Set content type to JSON for the response
header('Content-Type: application/json');

// Allow cross-origin requests (CORS) - important for local development
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS"); // Added GET for broader compatibility, though POST is primary
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Handle OPTIONS preflight request (for CORS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Check if the request method is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['error' => 'Invalid request method. Only POST is allowed.']);
    exit();
}

// Check if the API key is defined
if (!defined('OPENAI_API_KEY') || empty(OPENAI_API_KEY)) {
    echo json_encode(['error' => 'Google Gemini API key is not defined or is empty in config.php.']);
    exit();
}

// Get the raw POST data
$input = file_get_contents('php://input');
$data = json_decode($input, true);

// Extract user message and optional image data
$userMessage = $data['user_message'] ?? '';
$imageDataBase64 = $data['image_data_base64'] ?? ''; // Corrected variable name

// Prepare parts for the Gemini API request
$contents = [];

// Add image part if available
if (!empty($imageDataBase64)) { // Corrected variable name
    // Determine mimeType for the image. Assuming PNG for simplicity or could be detected.
    // For robust production use, you'd want to detect the actual mime type.
    // Extract base64 data part after the comma (e.g., "data:image/png;base64,")
    if (strpos($imageDataBase64, 'data:') === 0) { // Corrected variable name
        list($header, $base64DataOnly) = explode(',', $imageDataBase64, 2); // Corrected variable name
        $mimeType = explode(';', $header)[0];
        $mimeType = explode(':', $mimeType)[1];

        $contents[] = [
            'inlineData' => [
                'mimeType' => $mimeType,
                'data' => $base64DataOnly
            ]
        ];
    } else {
        error_log("Invalid image data format received by proxy: " . substr($imageDataBase64, 0, 50) . "..."); // Corrected variable name
        // You might want to return an error to the client here, or just skip the image part
    }
}

// Add text part if available
if (!empty($userMessage)) {
    // Ensure 'text' part is structured correctly without an extra 'type' field
    $contents[] = ['text' => $userMessage];
}

// If no text or image was provided, return an error
if (empty($contents)) { // Check $contents array instead of individual messages
    echo json_encode(['error' => 'No message or image provided.']);
    exit();
}

// Define the Gemini API URL
$apiKey = OPENAI_API_KEY; // Use the key from config.php
$apiUrl = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=" . $apiKey;

// Construct the full payload for the Gemini API
$geminiPayload = [
    'contents' => [
        [
            'role' => 'user',
            'parts' => $contents // This is now correctly structured for Gemini
        ]
    ]
];

// Initialize cURL session
$ch = curl_init($apiUrl);

// Set cURL options
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true); // Return the response as a string
curl_setopt($ch, CURLOPT_POST, true); // Set as POST request
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($geminiPayload)); // Set JSON payload
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Accept: application/json'
]);

// Execute cURL request
$response = curl_exec($ch);

// Check for cURL errors
if (curl_errno($ch)) {
    echo json_encode(['error' => 'cURL Error: ' . curl_error($ch)]);
    curl_close($ch);
    exit();
}

// Close cURL session
curl_close($ch);

// Decode the API response
$geminiResponse = json_decode($response, true);

// Check for errors in Gemini's response
if (isset($geminiResponse['error'])) {
    // If Gemini API returns an error, pass it back to the client
    echo json_encode(['error' => $geminiResponse['error']['message'] ?? 'Unknown API error.', 'details' => $geminiResponse]);
} elseif (isset($geminiResponse['candidates'][0]['content']['parts'][0]['text'])) {
    $generatedText = $geminiResponse['candidates'][0]['content']['parts'][0]['text'];

    // --- FIX: Remove Markdown asterisks from the generated text ---
    // This regex replaces **bold** and *italic* formatting.
    $generatedText = preg_replace('/\*\*([^\*]+)\*\*/', '$1', $generatedText); // Remove **bold**
    $generatedText = preg_replace('/\*([^\*]+)\*/', '$1', $generatedText);   // Remove *italic*
    // -----------------------------------------------------------

    echo json_encode(['gemini_response' => $generatedText]);
} else {
    // Handle unexpected response structure
    echo json_encode(['error' => 'Could not get a valid response from Gemini API. Unexpected response structure.', 'full_response' => $geminiResponse]);
}
?>
