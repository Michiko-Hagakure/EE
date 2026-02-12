<?php
// resident-notification.php
include 'db.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Latest Updates | Resident Feed</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
</head>
<body class="bg-slate-50 min-h-screen">
    <main class="max-w-4xl mx-auto py-12 px-6">
        
        <div class="flex items-center justify-between mb-10 bg-white p-8 rounded-[2rem] border border-slate-100 shadow-sm">
            <div>
                <h1 class="text-3xl font-black text-slate-900 tracking-tight uppercase flex items-center gap-3 italic">
                    Updates
                    <span class="flex h-3 w-3 relative">
                      <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-blue-400 opacity-75"></span>
                      <span class="relative inline-flex rounded-full h-3 w-3 bg-blue-500"></span>
                    </span>
                </h1>
                <p class="text-slate-500 font-medium">Real-time alerts for seminars, lives, and challenges.</p>
            </div>
            <a href="index.php" class="text-xs font-black text-slate-700 bg-slate-50 border border-slate-200 px-6 py-3 rounded-2xl hover:bg-blue-600 hover:text-white transition-all duration-300 uppercase tracking-widest">
                <i class="fa-solid fa-arrow-left mr-1"></i> Back
            </a>
        </div>

        <div class="bg-white rounded-[2.5rem] shadow-xl shadow-slate-200/50 border border-slate-100 overflow-hidden">
            <div id="notification-feed" class="divide-y divide-slate-50">
                <div class="py-32 text-center text-slate-400 font-bold">
                    <i class="fa-solid fa-circle-notch fa-spin text-4xl text-blue-500 mb-4"></i>
                    <p class="uppercase tracking-widest text-xs">Checking for updates...</p>
                </div>
            </div>
        </div>
    </main>

    <script>
        function loadNotifications() {
            $.ajax({
                url: 'resident-fetch-notification.php',
                type: 'GET',
                dataType: 'json',
                success: function(data) {
                    let html = '';
                    if (data.length > 0) {
                        data.forEach(function(row) {
                            // Assign colors based on category
                            let theme = {
                                color: 'text-blue-500',
                                bg: 'bg-blue-100',
                                badge: 'bg-blue-500'
                            };

                            if (row.type === 'Seminar') {
                                theme = { color: 'text-emerald-500', bg: 'bg-emerald-100', badge: 'bg-emerald-500' };
                            } else if (row.type === 'Live Session') {
                                theme = { color: 'text-red-500', bg: 'bg-red-100', badge: 'bg-red-500' };
                            } else if (row.type === 'New Challenge') {
                                theme = { color: 'text-orange-500', bg: 'bg-orange-100', badge: 'bg-orange-500' };
                            }

                            html += `
                            <div class="p-8 flex items-start justify-between hover:bg-slate-50 transition-all duration-300 group">
                                <div class="flex items-start gap-6">
                                    <div class="relative flex-shrink-0">
                                        <div class="h-16 w-16 rounded-[1.5rem] ${theme.bg} ${theme.color} flex items-center justify-center border-2 border-white shadow-sm">
                                            <i class="fa-solid ${row.icon} text-2xl"></i>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-3 mb-1">
                                            <span class="font-black text-slate-900 text-lg">${row.title}</span> 
                                            <span class="uppercase text-[10px] font-black px-3 py-1 rounded-full tracking-wider text-white ${theme.badge} shadow-sm">${row.type}</span>
                                        </div>
                                        <p class="text-[11px] font-bold text-slate-400 uppercase tracking-[0.1em]">
                                            ${row.subtitle}
                                        </p>
                                        <div class="mt-4 flex items-center gap-3">
                                            <span class="text-[11px] text-slate-400 font-bold bg-slate-100 px-3 py-1 rounded-lg">
                                                <i class="fa-regular fa-clock mr-1"></i>${row.formatted_date}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <a href="${row.link}" class="h-14 w-14 rounded-2xl bg-white text-slate-200 group-hover:bg-slate-900 group-hover:text-white transition-all duration-300 flex items-center justify-center border border-slate-100 shadow-sm group-hover:rotate-12">
                                    <i class="fa-solid fa-arrow-right text-lg"></i>
                                </a>
                            </div>`;
                        });
                    } else {
                        html = '<div class="py-32 text-center text-slate-400"><p class="font-bold uppercase tracking-widest text-xs">No notifications yet</p></div>';
                    }
                    $('#notification-feed').html(html);
                },
                error: function() {
                    $('#notification-feed').html('<div class="p-8 text-center text-red-400">Connection error...</div>');
                }
            });
        }

        $(document).ready(function() {
            loadNotifications();
            // Refreshes every 3 seconds to match admin experience
            setInterval(loadNotifications, 3000); 
        });
    </script>
</body>
</html>