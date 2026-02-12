<?php
session_start();
include 'db.php'; // Include your mysqli database connection file

// Fetch only active news articles from the database
// This ensures archived records stay hidden from the resident feed
$news_articles = [];
$sql = "SELECT * FROM news WHERE status = 'active' ORDER BY id DESC";
$result = $conn->query($sql);

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $news_articles[] = $row;
    }
}

/**
 * Truncates a string to a specified number of characters.
 * @param string $text The text to truncate.
 * @param int $limit The maximum number of characters.
 * @return string The truncated text with "..." appended if it was longer.
 */
function truncate_text($text, $limit = 150) {
    if (strlen($text) > $limit) {
        $text = substr($text, 0, $limit);
        $last_space = strrpos($text, ' ');
        if ($last_space !== false) {
            $text = substr($text, 0, $last_space);
        }
        return $text . '...';
    }
    return $text;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>News & Announcements</title>
    <link rel="icon" type="image/png" href="logo.jpg" />
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=Lora:wght@400&display=swap');
        
        .newspaper-font { font-family: 'Playfair Display', serif; }
        .article-font { font-family: 'Lora', serif; }
        
        .news-card {
            transition: transform 0.2s, box-shadow 0.2s;
            border: 1px solid #e5e7eb;
        }
        .news-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
        }
        .modal-overlay {
            background-color: rgba(0, 0, 0, 0.6);
            z-index: 50;
        }
        body { font-family: 'Inter', sans-serif; }
        .main-content { transition: margin-left 0.3s ease-in-out; }
    </style>
</head>
<body class="bg-gray-50 font-sans p-4">

    <?php include 'resident-sidebar.php'; ?>

    <div class="main-content flex-grow lg:p-6 lg:ml-72">
        <header class="md:hidden fixed top-0 left-0 right-0 bg-white shadow-lg p-4 flex justify-start items-center space-x-3 z-40">
            <button id="sidebar-toggle" class="text-lgu-headline text-2xl p-1 rounded-md hover:bg-lgu-highlight/20 transition">
                <i class="fa-solid fa-bars"></i>
            </button>
            <h1 class="text-lg font-bold text-lgu-headline">News Announcements</h1>
        </header>

        <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center mb-6 px-4 sm:px-0">
            <h1 class="text-3xl font-bold text-lgu-headline mb-4 sm:mb-0">News & Announcements</h1>
        </div>

        <hr class="border-t-2 border-gray-300 mb-8 mt-8">

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
            <?php if (empty($news_articles)): ?>
                <div class="col-span-full text-center py-12 bg-white rounded-xl shadow-md">
                    <i class="fa-solid fa-file-circle-exclamation text-4xl text-gray-400 mb-3"></i>
                    <p class="text-gray-600 article-font text-lg font-semibold">No news articles found at the moment.</p>
                </div>
            <?php else: ?>
                <?php foreach ($news_articles as $article): ?>
                    <div class="bg-white p-5 rounded-xl shadow-md news-card flex flex-col justify-between">
                        <div>
                            <?php if (!empty($article['image_url'])): ?>
                                <div class="mb-4 overflow-hidden rounded-md h-40">
                                    <img src="<?= htmlspecialchars($article['image_url']) ?>" alt="News Image" class="w-full h-full object-cover">
                                </div>
                            <?php endif; ?>
                            <h3 class="newspaper-font text-xl font-bold leading-snug mb-2 text-gray-900"><?= htmlspecialchars($article['title']) ?></h3>
                            <p class="article-font text-gray-600 text-sm">
                                <?= truncate_text(htmlspecialchars($article['description'])) ?>
                            </p>
                        </div>
                        <div class="mt-4 pt-3 border-t border-gray-100">
                            <button 
                                onclick="showArticleModal(
                                    '<?= addslashes(htmlspecialchars($article['title'])) ?>', 
                                    '<?= addslashes(nl2br(htmlspecialchars($article['description']))) ?>', 
                                    '<?= addslashes(htmlspecialchars($article['date_and_venue'])) ?>', 
                                    '<?= addslashes(htmlspecialchars($article['official_source_url'])) ?>',
                                    '<?= addslashes(htmlspecialchars($article['image_url'])) ?>'
                                )"
                                class="text-blue-600 hover:text-blue-800 font-semibold text-sm transition duration-150 ease-in-out"
                            >
                                View Full Details
                            </button>
                            <p class="text-xs text-gray-400 mt-2 italic">
                                <?= htmlspecialchars($article['date_and_venue']) ?>
                            </p>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <hr class="border-t border-gray-300 my-8">

    
    <div id="articleModal" class="fixed inset-0 hidden items-center justify-center p-4 modal-overlay">
        <div class="bg-white rounded-xl shadow-2xl max-w-4xl w-full max-h-[90vh] overflow-hidden transform transition-all duration-300 scale-95 opacity-0" id="modalContent">
            <div class="flex flex-col md:flex-row h-full">
                
                <div id="modalImageContainer" class="md:w-1/3 w-full bg-gray-100 hidden md:flex items-center justify-center overflow-hidden h-64 md:h-auto">
                    <img id="modalImage" src="" alt="News Image" class="w-full h-full object-cover rounded-tl-xl rounded-tr-xl md:rounded-tr-none md:rounded-bl-xl">
                </div>

                <div class="md:w-2/3 w-full p-6 max-h-[90vh] md:max-h-full overflow-y-auto article-font">
                    <h2 id="modalTitle" class="newspaper-font text-3xl font-bold mb-3 text-gray-900 leading-tight"></h2>
                    <p id="modalDateVenue" class="text-sm text-gray-500 italic mb-4 border-b pb-2"></p>
                    <div class="text-gray-700 leading-relaxed mb-6">
                        <p id="modalDescription"></p>
                    </div>
                    <div class="flex justify-between items-center pt-4 border-t">
                        <a id="modalSourceLink" href="#" target="_blank" class="text-blue-600 hover:underline font-medium text-sm hidden">Official Source <i class="fa-solid fa-up-right-from-square ml-1 text-xs"></i></a>
                        <button onclick="closeArticleModal()" class="ml-auto px-4 py-2 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300 transition duration-150 ease-in-out font-semibold">
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        const modal = document.getElementById('articleModal');
        const modalContent = document.getElementById('modalContent');

        function showArticleModal(title, description, dateVenue, sourceUrl, imageUrl) {
            document.getElementById('modalTitle').innerText = title;
            document.getElementById('modalDateVenue').innerText = 'Date & Venue: ' + dateVenue;
            document.getElementById('modalDescription').innerHTML = description;

            const sourceLink = document.getElementById('modalSourceLink');
            if (sourceUrl) {
                sourceLink.href = sourceUrl;
                sourceLink.classList.remove('hidden');
            } else {
                sourceLink.classList.add('hidden');
            }
            
            const imageContainer = document.getElementById('modalImageContainer');
            const image = document.getElementById('modalImage');
            
            if (imageUrl) {
                image.src = imageUrl;
                imageContainer.classList.remove('hidden');
                imageContainer.classList.add('flex');
            } else {
                imageContainer.classList.remove('flex');
                imageContainer.classList.add('hidden');
            }

            modal.classList.remove('hidden');
            modal.classList.add('flex');
            setTimeout(() => {
                modalContent.classList.remove('scale-95', 'opacity-0');
                modalContent.classList.add('scale-100', 'opacity-100');
            }, 10);
        }

        function closeArticleModal() {
            modalContent.classList.remove('scale-100', 'opacity-100');
            modalContent.classList.add('scale-95', 'opacity-0');
            setTimeout(() => {
                modal.classList.remove('flex');
                modal.classList.add('hidden');
            }, 300);
        }
        
        modal.addEventListener('click', (e) => {
            if (e.target === modal) closeArticleModal();
        });
    </script>
</body>
</html>