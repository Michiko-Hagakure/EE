<?php
session_start();
include 'db.php'; 

// Check admin role
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

// --- ARCHIVE ACTION ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['confirm_archive'])) {
    $id = intval($_POST['archive_id']);
    $conn->query("UPDATE news SET status = 'archived' WHERE id = $id");
    header("Location: admin-news.php");
    exit();
}

// --- RESTORE ACTION ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['confirm_restore'])) {
    $id = intval($_POST['restore_id']);
    $conn->query("UPDATE news SET status = 'active' WHERE id = $id");
    header("Location: admin-news.php");
    exit();
}

// Fetch Active and Archived
$active_news = $conn->query("SELECT * FROM news WHERE status = 'active' ORDER BY id DESC");
$archived_news = $conn->query("SELECT * FROM news WHERE status = 'archived' ORDER BY id DESC");

function truncate_text($text, $limit = 120) {
    if (strlen($text) > $limit) {
        return substr($text, 0, $limit) . '...';
    }
    return $text;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - News & Announcements</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=Lora:wght@400&family=Inter:wght@400;600;700&display=swap');
        
        body { font-family: 'Inter', sans-serif; background-color: #f9fafb; }
        .newspaper-font { font-family: 'Playfair Display', serif; }
        .article-font { font-family: 'Lora', serif; }
        .text-lgu-headline { color: #064e3b; } 
        .bg-lgu-dark { background-color: #064e3b; }
        
        .news-card {
            transition: transform 0.2s, box-shadow 0.2s;
            border: 1px solid #e5e7eb;
            cursor: pointer;
        }
        .news-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1);
        }

        /* Resident-style Modal Overlay */
        .modal-overlay {
            background-color: rgba(0, 0, 0, 0.6);
            z-index: 50;
        }
    </style>
</head>
<body class="p-4">

    <?php include 'admin-sidebar.php'; ?>

    <div class="main-content flex-grow lg:p-10 lg:ml-64">
        
        <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center mb-2">
            <h1 class="text-4xl font-bold text-lgu-headline newspaper-font">News & Announcements</h1>
            <button onclick="openModal('createModal')" class="bg-lgu-dark hover:bg-[#043d2e] text-white font-bold py-2 px-6 rounded-lg transition shadow-md flex items-center">
                <i class="fa-solid fa-plus mr-2"></i> Add News or Announcement
            </button>
        </div>
        <div class="w-full border-b-2 border-gray-200 mt-6 mb-8"></div>

        <h2 class="text-sm font-black text-gray-400 uppercase tracking-widest mb-6 flex items-center">
            <span class="w-2 h-2 bg-green-500 rounded-full mr-2"></span> Capri Feed
        </h2>
        
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
            <?php while($article = $active_news->fetch_assoc()): ?>
                <div class="bg-white p-5 rounded-xl shadow-md news-card flex flex-col justify-between relative group" 
                     onclick="showArticleModal('<?= addslashes(htmlspecialchars($article['title'])) ?>', '<?= addslashes(nl2br(htmlspecialchars($article['description']))) ?>', '<?= addslashes(htmlspecialchars($article['date_and_venue'])) ?>', '<?= addslashes(htmlspecialchars($article['official_source_url'])) ?>', '<?= addslashes(htmlspecialchars($article['image_url'])) ?>')">
                    
                    <div class="absolute top-2 right-2 opacity-0 group-hover:opacity-100 transition z-10">
                         <button onclick="event.stopPropagation(); triggerArchive(<?= $article['id'] ?>)" class="bg-orange-100 text-orange-600 w-8 h-8 flex items-center justify-center rounded-full hover:bg-orange-600 hover:text-white">
                            <i class="fa-solid fa-box-archive text-xs"></i>
                         </button>
                    </div>

                    <div>
                        <?php if (!empty($article['image_url'])): ?>
                            <div class="mb-4 overflow-hidden rounded-md h-40">
                                <img src="<?= htmlspecialchars($article['image_url']) ?>" class="w-full h-full object-cover">
                            </div>
                        <?php endif; ?>
                        <h3 class="newspaper-font text-xl font-bold leading-snug mb-2 text-gray-900"><?= htmlspecialchars($article['title']) ?></h3>
                        <p class="article-font text-gray-600 text-sm"><?= truncate_text(htmlspecialchars($article['description'])) ?></p>
                    </div>
                    <div class="mt-4 pt-3 border-t border-gray-100 italic text-xs text-gray-400">
                        <i class="fa-regular fa-calendar mr-1"></i> <?= htmlspecialchars($article['date_and_venue']) ?>
                    </div>
                </div>
            <?php endwhile; ?>
        </div>

        <div class="mt-20 bg-gray-100 p-8 rounded-2xl border-2 border-dashed border-gray-300">
             <h2 class="text-xl font-bold text-gray-500 mb-6 flex items-center">
                <i class="fa-solid fa-clock-rotate-left mr-2"></i> Archived
            </h2>
            <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 border-b border-gray-200 text-gray-400 uppercase text-xs">
                        <tr>
                            <th class="px-6 py-4">Article Title</th>
                            <th class="px-6 py-4 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php while($row = $archived_news->fetch_assoc()): ?>
                            <tr class="hover:bg-gray-50 transition">
                                <td class="px-6 py-4 font-semibold text-gray-700 article-font"><?= htmlspecialchars($row['title']) ?></td>
                                <td class="px-6 py-4 text-right">
                                    <button onclick="triggerRestore(<?= $row['id'] ?>)" class="text-blue-600 hover:text-blue-800 font-bold">Restore</button>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div id="articleModal" class="fixed inset-0 hidden items-center justify-center p-4 modal-overlay">
        <div class="bg-white rounded-xl shadow-2xl max-w-4xl w-full max-h-[90vh] overflow-hidden transform transition-all duration-300 scale-95 opacity-0" id="modalContent">
            <div class="flex flex-col md:flex-row h-full">
                <div id="modalImageContainer" class="md:w-1/3 w-full bg-gray-100 hidden md:flex items-center justify-center overflow-hidden h-64 md:h-auto">
                    <img id="modalImage" src="" class="w-full h-full object-cover rounded-tl-xl rounded-tr-xl md:rounded-tr-none md:rounded-bl-xl">
                </div>
                <div class="md:w-2/3 w-full p-6 max-h-[90vh] md:max-h-full overflow-y-auto article-font">
                    <h2 id="modalTitle" class="newspaper-font text-3xl font-bold mb-3 text-gray-900 leading-tight"></h2>
                    <p id="modalDateVenue" class="text-sm text-gray-500 italic mb-4 border-b pb-2"></p>
                    <div class="text-gray-700 leading-relaxed mb-6">
                        <p id="modalDescription"></p>
                    </div>
                    <div class="flex justify-between items-center pt-4 border-t">
                        <a id="modalSourceLink" href="#" target="_blank" class="text-blue-600 hover:underline font-medium text-sm hidden">
                            Official Source <i class="fa-solid fa-up-right-from-square ml-1 text-xs"></i>
                        </a>
                        <button onclick="closeArticleModal()" class="ml-auto px-4 py-2 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300 transition duration-150 ease-in-out font-semibold">
                            Close
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="archiveModal" class="fixed inset-0 hidden items-center justify-center p-4 modal-overlay">
        <div class="bg-white rounded-2xl shadow-2xl max-w-sm w-full p-8 text-center">
            <div class="w-16 h-16 bg-orange-50 text-orange-600 rounded-full flex items-center justify-center mx-auto mb-4">
                <i class="fa-solid fa-box-archive text-2xl"></i>
            </div>
            <h3 class="text-xl font-bold mb-2">Archive Article?</h3>
            <p class="text-gray-500 text-sm mb-8">This will hide the news from residents but keep it in records.</p>
            <form action="" method="POST" class="flex flex-col gap-2">
                <input type="hidden" name="archive_id" id="archive_id_input">
                <button type="submit" name="confirm_archive" class="w-full py-3 bg-orange-500 text-white rounded-xl font-bold hover:bg-orange-600 transition">Yes, Archive</button>
                <button type="button" onclick="closeSimpleModal('archiveModal')" class="w-full py-3 text-gray-400 font-bold">Cancel</button>
            </form>
        </div>
    </div>

    <div id="restoreModal" class="fixed inset-0 hidden items-center justify-center p-4 modal-overlay">
        <div class="bg-white rounded-2xl shadow-2xl max-w-sm w-full p-8 text-center">
            <div class="w-16 h-16 bg-blue-50 text-blue-600 rounded-full flex items-center justify-center mx-auto mb-4">
                <i class="fa-regular fa-eye text-2xl"></i>
            </div>
            <h3 class="text-xl font-bold mb-2">Restore?</h3>
            <p class="text-gray-500 text-sm mb-8">This article will be visible to residents again.</p>
            <form action="" method="POST" class="flex flex-col gap-2">
                <input type="hidden" name="restore_id" id="restore_id_input">
                <button type="submit" name="confirm_restore" class="w-full py-3 bg-blue-600 text-white rounded-xl font-bold hover:bg-blue-700 transition">Confirm Restore</button>
                <button type="button" onclick="closeSimpleModal('restoreModal')" class="w-full py-3 text-gray-400 font-bold">Cancel</button>
            </form>
        </div>
    </div>

    <div id="createModal" class="fixed inset-0 hidden items-center justify-center p-4 modal-overlay">
        <div class="bg-white rounded-xl shadow-2xl max-w-lg w-full p-8 relative">
            <button onclick="closeSimpleModal('createModal')" class="absolute top-4 right-4 text-gray-400 hover:text-gray-600"><i class="fa-solid fa-xmark text-xl"></i></button>
            <h2 class="text-2xl font-bold mb-6 text-lgu-headline newspaper-font">Create New Post</h2>
            <form action="" method="POST" class="space-y-4 article-font">
                <input type="text" name="title" required placeholder="Headline Title" class="w-full p-3 bg-gray-50 border border-gray-200 rounded-lg outline-none">
                <textarea name="description" rows="4" required placeholder="Full Content" class="w-full p-3 bg-gray-50 border border-gray-200 rounded-lg outline-none"></textarea>
                <input type="text" name="date_and_venue" placeholder="Date & Venue" class="w-full p-3 bg-gray-50 border border-gray-200 rounded-lg outline-none">
                <input type="text" name="image_url" placeholder="Image URL" class="w-full p-3 bg-gray-50 border border-gray-200 rounded-lg outline-none">
                <input type="url" name="official_source_url" placeholder="Official Source Link" class="w-full p-3 bg-gray-50 border border-gray-200 rounded-lg outline-none">
                <button type="submit" name="add_news" class="w-full bg-lgu-dark text-white font-bold py-3 rounded-lg shadow-md mt-4">Publish Announcement</button>
            </form>
        </div>
    </div>

    <script>
        const articleModal = document.getElementById('articleModal');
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

            articleModal.classList.remove('hidden');
            articleModal.classList.add('flex');
            setTimeout(() => {
                modalContent.classList.remove('scale-95', 'opacity-0');
                modalContent.classList.add('scale-100', 'opacity-100');
            }, 10);
        }

        function closeArticleModal() {
            modalContent.classList.remove('scale-100', 'opacity-100');
            modalContent.classList.add('scale-95', 'opacity-0');
            setTimeout(() => {
                articleModal.classList.remove('flex');
                articleModal.classList.add('hidden');
            }, 300);
        }

        // Generic modal handlers for non-animated modals
        function openModal(id) {
            document.getElementById(id).classList.replace('hidden', 'flex');
        }
        function closeSimpleModal(id) {
            document.getElementById(id).classList.replace('flex', 'hidden');
        }

        function triggerArchive(id) {
            document.getElementById('archive_id_input').value = id;
            openModal('archiveModal');
        }
        function triggerRestore(id) {
            document.getElementById('restore_id_input').value = id;
            openModal('restoreModal');
        }

        // Background click close
        window.onclick = function(e) {
            if (e.target.classList.contains('modal-overlay')) {
                if (e.target.id === 'articleModal') closeArticleModal();
                else closeSimpleModal(e.target.id);
            }
        };
    </script>
</body>
</html>