<?php
// admin-notifications.php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'staff') {
    header("Location: login.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activity Stream | Real-time Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
</head>
<body class="bg-slate-50 min-h-screen">
    <main class="max-w-5xl mx-auto py-12 px-6">
        
        <div class="flex items-center justify-between mb-10 bg-white p-8 rounded-[2rem] border border-slate-100 shadow-sm">
            <div>
                <h1 class="text-3xl font-black text-slate-900 tracking-tight uppercase flex items-center gap-3 italic">
                    Activity Stream
                    <span class="flex h-3 w-3 relative">
                      <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                      <span class="relative inline-flex rounded-full h-3 w-3 bg-emerald-500"></span>
                    </span>
                </h1>
                <p class="text-slate-500 font-medium">Monitoring participants, billing, and system updates.</p>
            </div>
            <a href="staff-dashboard.php" class="text-xs font-black text-slate-700 bg-slate-50 border border-slate-200 px-6 py-3 rounded-2xl hover:bg-emerald-600 hover:text-white transition-all duration-300 uppercase tracking-widest">
                <i class="fa-solid fa-house mr-1"></i> Dashboard
            </a>
        </div>

        <div class="bg-white rounded-[2.5rem] shadow-xl shadow-slate-200/50 border border-slate-100 overflow-hidden">
            <div id="activity-feed" class="divide-y divide-slate-50">
                <div class="py-32 text-center text-slate-400 font-bold">
                    <i class="fa-solid fa-sync fa-spin text-4xl text-emerald-500 mb-4"></i>
                    <p class="uppercase tracking-widest text-xs">Loading Live Data...</p>
                </div>
            </div>
        </div>
    </main>

    <script>
 function loadActivity() {
            $.ajax({
                url: 'staff-fetch-notification.php',
                type: 'GET',
                dataType: 'json',
                success: function(data) {
                    let html = '';
                    if (data.length > 0) {
                        data.forEach(function(row) {
                            let avatar = '';
                            
                            // Check if it's a Campaign to handle the Newspaper icon
                            if (row.type === 'New Campaign') {
                                // Default campaign icon
                                let campaignIcon = 'fa-megaphone'; 
                                
                                // Change to newspaper if it's news or article
                                if (row.subtitle.includes('NEWS') || row.subtitle.includes('ARTICLE')) {
                                    campaignIcon = 'fa-newspaper';
                                } else if (row.subtitle.includes('VIDEO')) {
                                    campaignIcon = 'fa-video';
                                }

                                avatar = `<div class="h-16 w-16 rounded-[1.5rem] bg-blue-100 text-blue-500 flex items-center justify-center border-2 border-white shadow-sm">
                                            <i class="fa-solid ${campaignIcon} text-2xl"></i>
                                          </div>`;
                            } 
                            // Standard logic for items with profile pictures
                            else if (row.profile_pic_url) {
                                avatar = `<img src="${row.profile_pic_url}" class="h-16 w-16 rounded-[1.5rem] object-cover shadow-inner border-2 border-white bg-slate-100">`;
                            } 
                            // Default logic for other types without pictures
                            else {
                                let bg = (['Live Session', 'Pending Challenge'].includes(row.type)) ? 'bg-orange-100 text-orange-500' : 'bg-emerald-100 text-emerald-500';
                                let icon = (row.type === 'Live Session') ? 'fa-broadcast-tower' : 'fa-user';
                                avatar = `<div class="h-16 w-16 rounded-[1.5rem] ${bg} flex items-center justify-center border-2 border-white shadow-sm"><i class="fa-solid ${icon} text-2xl"></i></div>`;
                            }

                            // Alert Styling
                            let badgeClass = "bg-slate-100 text-slate-500";
                            let iconColor = "text-emerald-500";
                            
                            if (row.type.includes('Pending') || row.type === 'Challenge Participant') { 
                                badgeClass = "bg-orange-500 text-white animate-pulse shadow-md"; 
                                iconColor = "text-orange-500";
                            } else if (row.type.includes('Correction')) {
                                iconColor = "text-indigo-500";
                                badgeClass = "bg-indigo-50 text-indigo-600";
                            } else if (row.type === 'Challenge Approved') {
                                iconColor = "text-yellow-500";
                            } else if (row.type === 'New Campaign') {
                                iconColor = "text-blue-500";
                                badgeClass = "bg-blue-500 text-white shadow-sm";
                            }

                            let chatBox = row.type === 'Live Chat' ? `<div class="mt-3 p-4 bg-emerald-50 border-l-4 border-emerald-400 rounded-r-2xl shadow-sm"><p class="text-sm text-emerald-900 italic font-medium">"${row.chat_msg}"</p></div>` : '';

                            html += `
                            <div class="p-8 flex items-start justify-between hover:bg-slate-50 transition-all duration-300 group">
                                <div class="flex items-start gap-6">
                                    <div class="relative flex-shrink-0">
                                        ${avatar}
                                        <div class="absolute -bottom-1 -right-1 h-8 w-8 rounded-full bg-white flex items-center justify-center shadow-md border border-slate-50">
                                            <i class="fa-solid ${row.icon} text-[12px] ${iconColor}"></i>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-3 mb-1">
                                            <span class="font-black text-slate-900 text-lg">${row.primary_name}</span> 
                                            <span class="uppercase text-[10px] font-black px-3 py-1 rounded-full tracking-wider ${badgeClass}">${row.type}</span>
                                        </div>
                                        <p class="text-[11px] font-bold text-slate-400 uppercase tracking-[0.1em]">
                                            ${row.subtitle}
                                        </p>
                                        ${chatBox}
                                        <div class="mt-4 flex items-center gap-3">
                                            <span class="text-[11px] text-slate-400 font-bold bg-slate-100 px-3 py-1 rounded-lg">
                                                <i class="fa-regular fa-clock mr-1"></i>${row.formatted_date}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <a href="${row.link}" class="h-14 w-14 rounded-2xl bg-white text-slate-200 group-hover:bg-emerald-600 group-hover:text-white transition-all duration-300 flex items-center justify-center border border-slate-100 shadow-sm group-hover:rotate-12">
                                    <i class="fa-solid fa-chevron-right text-lg"></i>
                                </a>
                            </div>`;
                        });
                    } else {
                        html = '<div class="py-32 text-center text-slate-400"><p class="font-bold uppercase tracking-widest text-xs">No activity records found</p></div>';
                    }
                    $('#activity-feed').html(html);
                }
            });
        }

        $(document).ready(function() {
            loadActivity();
            setInterval(loadActivity, 3000); 
        });
    </script>
</body>
</html>