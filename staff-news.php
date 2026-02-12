<?php
session_start();
include 'db.php';

// Check if a user is logged in and is an staff
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'staff') {
    header('Location: login.php');
    exit();
}

$message = '';
$error = false;
$upload_dir = 'uploads/news/';

// Ensure the upload directory exists
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// --- HANDLE FORM SUBMISSIONS (CREATE, UPDATE, DELETE) ---

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // --- CREATE NEWS ---
    if (isset($_POST['add_news'])) {
        $title = htmlspecialchars($_POST['title']);
        $date_and_venue = htmlspecialchars($_POST['date_and_venue']);
        $description = htmlspecialchars($_POST['description']);
        $official_source_url = htmlspecialchars($_POST['official_source_url']);
        $image_url = null;

        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $file_info = pathinfo($_FILES['image']['name']);
            $file_extension = strtolower($file_info['extension']);
            $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];

            if (in_array($file_extension, $allowed_extensions)) {
                $safe_filename = uniqid() . '.' . $file_extension;
                $target_file = $upload_dir . $safe_filename;
                if (move_uploaded_file($_FILES['image']['tmp_name'], $target_file)) {
                    $image_url = $target_file;
                } else {
                    $message = "Error: Failed to upload image.";
                    $error = true;
                }
            } else {
                $message = "Error: Invalid image file type. Only JPG, PNG, GIF are allowed.";
                $error = true;
            }
        }

        if (!$error) {
            $stmt = $conn->prepare("INSERT INTO news (title, date_and_venue, description, official_source_url, image_url) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssss", $title, $date_and_venue, $description, $official_source_url, $image_url);
            if ($stmt->execute()) {
                $_SESSION['message'] = "News article successfully added!";
                $_SESSION['error'] = false;
            } else {
                $_SESSION['message'] = "Database error: " . $conn->error;
                $_SESSION['error'] = true;
            }
            $stmt->close();
            header("Location: staff-news.php");
            exit();
        }
    }

    // --- UPDATE NEWS ---
    if (isset($_POST['update_news'])) {
        $news_id = htmlspecialchars($_POST['news_id']);
        $title = htmlspecialchars($_POST['title']);
        $date_and_venue = htmlspecialchars($_POST['date_and_venue']);
        $description = htmlspecialchars($_POST['description']);
        $official_source_url = htmlspecialchars($_POST['official_source_url']);
        $existing_image_url = htmlspecialchars($_POST['existing_image_url']);
        $image_url = $existing_image_url;

        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
             // New image was uploaded, process it
            $file_info = pathinfo($_FILES['image']['name']);
            $file_extension = strtolower($file_info['extension']);
            $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];

            if (in_array($file_extension, $allowed_extensions)) {
                $safe_filename = uniqid() . '.' . $file_extension;
                $target_file = $upload_dir . $safe_filename;
                if (move_uploaded_file($_FILES['image']['tmp_name'], $target_file)) {
                    // Delete old image if it exists
                    if ($existing_image_url && file_exists($existing_image_url)) {
                        unlink($existing_image_url);
                    }
                    $image_url = $target_file;
                }
            }
        }

        $stmt = $conn->prepare("UPDATE news SET title=?, date_and_venue=?, description=?, official_source_url=?, image_url=? WHERE id=?");
        $stmt->bind_param("sssssi", $title, $date_and_venue, $description, $official_source_url, $image_url, $news_id);
        if ($stmt->execute()) {
            $_SESSION['message'] = "News article successfully updated!";
            $_SESSION['error'] = false;
        } else {
            $_SESSION['message'] = "Database error: " . $conn->error;
            $_SESSION['error'] = true;
        }
        $stmt->close();
        header("Location: staff-news.php");
        exit();
    }

    // --- DELETE NEWS ---
    if (isset($_POST['delete_news'])) {
        $news_id = htmlspecialchars($_POST['news_id']);

        // First, get the image path to delete the file
        $stmt_get = $conn->prepare("SELECT image_url FROM news WHERE id = ?");
        $stmt_get->bind_param("i", $news_id);
        $stmt_get->execute();
        $result = $stmt_get->get_result();
        $news_item = $result->fetch_assoc();
        $stmt_get->close();

        $stmt_del = $conn->prepare("DELETE FROM news WHERE id = ?");
        $stmt_del->bind_param("i", $news_id);
        if ($stmt_del->execute()) {
            // If delete was successful, remove the image file
            if ($news_item && !empty($news_item['image_url']) && file_exists($news_item['image_url'])) {
                unlink($news_item['image_url']);
            }
            $_SESSION['message'] = "News article successfully deleted.";
            $_SESSION['error'] = false;
        } else {
            $_SESSION['message'] = "Database error: " . $conn->error;
            $_SESSION['error'] = true;
        }
        $stmt_del->close();
        header("Location: staff-news.php");
        exit();
    }
}

// Retrieve session message if it exists
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $error = $_SESSION['error'];
    unset($_SESSION['message']);
    unset($_SESSION['error']);
}

// Fetch all news articles to display
$news_articles = [];
$result = $conn->query("SELECT * FROM news ORDER BY id DESC");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $news_articles[] = $row;
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage News</title>
    <link rel="icon" type="image/png" href="logo.jpg" />
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-100 font-sans">
    <?php include 'staff-sidebar.php'; ?>

    <div class="lg:ml-64 pt-20 p-4 md:pt-8 md:p-8">
        <header class="md:hidden fixed top-0 left-0 right-0 bg-white shadow-lg p-4 flex justify-start items-center space-x-3 z-40" id="mobile-header">
                <button id="sidebar-toggle" class="text-lgu-headline text-2xl p-1 rounded-md hover:bg-lgu-highlight/20 transition">
                    <i class="fa-solid fa-bars"></i>
                </button>
                <h1 class="text-lg font-bold text-lgu-headline">Manage News</h1>
            </header>

            <header class="mb-6 hidden lg:block flex items-center space-x-3 border-b pb-4"> 
                <h1 class="text-3xl font-bold text-lgu-headline">Manage News</h1>
            </header>

        <button onclick="openModal('addNewsModal')" class="px-4 py-2 bg-indigo-600 text-white font-medium rounded-md shadow-sm hover:bg-indigo-700">
                <i class="fas fa-plus mr-2"></i> Add News
            </button>
            
        <?php if ($message): ?>
            <div class="p-4 mb-6 text-center rounded-lg <?php echo $error ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700'; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="bg-white rounded-xl shadow-lg p-6 mt-4">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Image</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Title</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date & Venue</th>
                            <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <?php if (empty($news_articles)): ?>
                            <tr>
                                <td colspan="4" class="px-6 py-12 text-center text-gray-500">No news articles found.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($news_articles as $article): ?>
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <img src="<?php echo htmlspecialchars($article['image_url'] ?: 'placeholder.png'); ?>" alt="News Image" class="w-16 h-10 object-cover rounded-md">
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="text-sm font-medium text-gray-900 w-64 truncate"><?php echo htmlspecialchars($article['title']); ?></div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="text-sm text-gray-600"><?php echo htmlspecialchars($article['date_and_venue']); ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                        <button onclick='openEditModal(<?php echo json_encode($article); ?>)' class="text-green-600 hover:text-green-900">Edit</button>
                                        <form action="staff-news.php" method="POST" class="inline-block ml-4" onsubmit="return confirm('Are you sure you want to delete this article?');">
                                            <input type="hidden" name="news_id" value="<?php echo $article['id']; ?>">
                                            <button type="submit" name="delete_news" class="text-red-600 hover:text-red-900">Delete</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div id="addNewsModal" class="fixed inset-0 bg-gray-900 bg-opacity-75 flex items-center justify-center p-4 hidden z-50">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-2xl transform transition-all" onclick="event.stopPropagation()">
            <form action="staff-news.php" method="POST" enctype="multipart/form-data">
                <div class="p-6">
                    <div class="flex justify-between items-center border-b pb-3 mb-4">
                        <h3 class="text-xl font-bold text-gray-800">Add New Article</h3>
                        <button type="button" onclick="closeModal('addNewsModal')" class="text-gray-400 hover:text-gray-700">&times;</button>
                    </div>
                    <div class="space-y-4">
                        <div>
                            <label for="title" class="block text-sm font-medium text-gray-700">Title</label>
                            <input type="text" name="title" required class="mt-1 block w-full p-2 border border-gray-300 rounded-md">
                        </div>
                        <div>
                            <label for="date_and_venue" class="block text-sm font-medium text-gray-700">Date & Venue</label>
                            <input type="text" name="date_and_venue" required class="mt-1 block w-full p-2 border border-gray-300 rounded-md">
                        </div>
                        <div>
                            <label for="description" class="block text-sm font-medium text-gray-700">Description</label>
                            <textarea name="description" rows="4" required class="mt-1 block w-full p-2 border border-gray-300 rounded-md"></textarea>
                        </div>
                        <div>
                            <label for="official_source_url" class="block text-sm font-medium text-gray-700">Official Source URL (Optional)</label>
                            <input type="url" name="official_source_url" class="mt-1 block w-full p-2 border border-gray-300 rounded-md">
                        </div>
                        <div>
                            <label for="image" class="block text-sm font-medium text-gray-700">Image</label>
                            <input type="file" name="image" accept="image/*" class="mt-1 block w-full text-sm">
                        </div>
                    </div>
                </div>
                <div class="bg-gray-50 px-6 py-3 flex justify-end">
                    <button type="button" onclick="closeModal('addNewsModal')" class="mr-2 px-4 py-2 bg-gray-200 text-gray-700 rounded-md hover:bg-gray-300">Cancel</button>
                    <button type="submit" name="add_news" class="px-4 py-2 bg-indigo-600 text-white rounded-md hover:bg-indigo-700">Add Article</button>
                </div>
            </form>
        </div>
    </div>

    <div id="editNewsModal" class="fixed inset-0 bg-gray-900 bg-opacity-75 flex items-center justify-center p-4 hidden z-50">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-2xl transform transition-all" onclick="event.stopPropagation()">
            <form action="staff-news.php" method="POST" enctype="multipart/form-data">
                <input type="hidden" name="news_id" id="edit_news_id">
                <input type="hidden" name="existing_image_url" id="edit_existing_image_url">
                <div class="p-6">
                    <div class="flex justify-between items-center border-b pb-3 mb-4">
                        <h3 class="text-xl font-bold text-gray-800">Edit Article</h3>
                        <button type="button" onclick="closeModal('editNewsModal')" class="text-gray-400 hover:text-gray-700">&times;</button>
                    </div>
                    <div class="space-y-4">
                        <div>
                            <label for="edit_title" class="block text-sm font-medium text-gray-700">Title</label>
                            <input type="text" name="title" id="edit_title" required class="mt-1 block w-full p-2 border border-gray-300 rounded-md">
                        </div>
                        <div>
                            <label for="edit_date_and_venue" class="block text-sm font-medium text-gray-700">Date & Venue</label>
                            <input type="text" name="date_and_venue" id="edit_date_and_venue" required class="mt-1 block w-full p-2 border border-gray-300 rounded-md">
                        </div>
                        <div>
                            <label for="edit_description" class="block text-sm font-medium text-gray-700">Description</label>
                            <textarea name="description" id="edit_description" rows="4" required class="mt-1 block w-full p-2 border border-gray-300 rounded-md"></textarea>
                        </div>
                        <div>
                            <label for="edit_official_source_url" class="block text-sm font-medium text-gray-700">Official Source URL</label>
                            <input type="url" name="official_source_url" id="edit_official_source_url" class="mt-1 block w-full p-2 border border-gray-300 rounded-md">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Current Image</label>
                            <img id="edit_image_preview" src="" class="mt-1 w-24 h-16 object-cover rounded-md border">
                            <label for="image" class="block text-sm font-medium text-gray-700 mt-2">Upload New Image (Optional)</label>
                            <input type="file" name="image" accept="image/*" class="mt-1 block w-full text-sm">
                            <p class="text-xs text-gray-500">Uploading a new image will replace the current one.</p>
                        </div>
                    </div>
                </div>
                <div class="bg-gray-50 px-6 py-3 flex justify-end">
                    <button type="button" onclick="closeModal('editNewsModal')" class="mr-2 px-4 py-2 bg-gray-200 text-gray-700 rounded-md hover:bg-gray-300">Cancel</button>
                    <button type="submit" name="update_news" class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openModal(modalId) {
            document.getElementById(modalId).classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
            document.body.style.overflow = '';
        }
        
        function openEditModal(article) {
            document.getElementById('edit_news_id').value = article.id;
            document.getElementById('edit_title').value = article.title;
            document.getElementById('edit_date_and_venue').value = article.date_and_venue;
            document.getElementById('edit_description').value = article.description;
            document.getElementById('edit_official_source_url').value = article.official_source_url;
            document.getElementById('edit_existing_image_url').value = article.image_url;
            document.getElementById('edit_image_preview').src = article.image_url || 'placeholder.png';
            openModal('editNewsModal');
        }

        // Close modal on escape key
        document.addEventListener('keydown', function (event) {
            if (event.key === "Escape") {
                closeModal('addNewsModal');
                closeModal('editNewsModal');
            }
        });

        document.addEventListener('DOMContentLoaded', () => {
        const sidebarToggle = document.getElementById('sidebar-toggle');
        const sidebar = document.getElementById('admin-sidebar'); // Check this ID, it was 'admin-sidebar' in the image
        const overlay = document.getElementById('sidebar-overlay');

        // Function to open the sidebar
        const openSidebar = () => {
            // Assuming '-translate-x-full' hides the sidebar off-screen to the left
            sidebar.classList.remove('-translate-x-full');
            // 'hidden' is likely a utility class (like from Tailwind CSS) that sets display: none
            overlay.classList.remove('hidden');
            // Prevents background scrolling when the sidebar is open
            document.body.style.overflow = 'hidden';
        };

        // Function to close the sidebar
        const closeSidebar = () => {
            sidebar.classList.add('-translate-x-full');
            overlay.classList.add('hidden');
            document.body.style.overflow = ''; // Resets scrolling
        };

        if (sidebarToggle && sidebar && overlay) {
            // 1. Toggle button handler: Opens and closes the sidebar
            sidebarToggle.addEventListener('click', () => {
                // Check if the sidebar is currently open (i.e., if it does NOT have the hidden class)
                if (sidebar.classList.contains('-translate-x-full')) {
                    openSidebar();
                } else {
                    closeSidebar();
                }
            });

            // 2. Overlay click handler: Closes the sidebar when clicking outside of it
            overlay.addEventListener('click', closeSidebar);
            
            // OPTIONAL: Add a way to close it with the Escape key
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !sidebar.classList.contains('-translate-x-full')) {
                    closeSidebar();
                }
            });
        }
    });

    </script>
</body>
</html>