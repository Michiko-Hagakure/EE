<?php
// fetch-notifications.php
include 'db.php';
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    exit();
}

$query = "
    /* 1. PENDING CHALLENGES FROM STAFF */
    (SELECT 
        'Pending Challenge' as type, 
        CONCAT(s.first_name, ' ', s.last_name) as primary_name, 
        s.profile_picture_attachment as profile_pic, 
        c.created_at, 
        'admin-challenges.php' as link, 
        'fa-file-signature' as icon,
        CONCAT('New challenge for review: ', c.title) as subtitle,
        NULL as chat_msg 
     FROM challenges c 
     JOIN users s ON c.created_by = s.user_id 
     WHERE c.status = 'Pending')

    UNION
    /* 2. PUBLISHED CHALLENGES BY STAFF */
    (SELECT 
        'Challenge Published' as type, 
        CONCAT(s.first_name, ' ', s.last_name) as primary_name, 
        s.profile_picture_attachment as profile_pic, 
        c.created_at, 
        'admin-challenges.php' as link, 
        'fa-bullhorn' as icon,
        CONCAT('Staff published: ', c.title) as subtitle,
        NULL as chat_msg 
     FROM challenges c 
     JOIN users s ON c.created_by = s.user_id 
     WHERE c.status = 'Published')

    UNION
    /* NEW: CAMPAIGNS (Videos, Posters, News, Articles) */
    (SELECT 
        'New Campaign' as type, 
        'System Campaign' as primary_name, 
        NULL as profile_pic, 
        cam.created_at, 
        'admin-campaigns.php' as link, 
        'fa-megaphone' as icon,
        CONCAT(UPPER(cam.type), ': ', cam.title) as subtitle,
        NULL as chat_msg 
     FROM campaigns cam 
     WHERE cam.status = 'active')

    UNION
    /* 3. CHALLENGE PARTICIPANTS (PENDING SUBMISSIONS) */
    (SELECT 
        'Challenge Participant' as type, 
        CONCAT(u.first_name, ' ', u.last_name) as primary_name, 
        u.profile_picture_attachment as profile_pic, 
        cs.submitted_at as created_at, 
        'admin-challenges.php' as link, 
        'fa-user-pen' as icon,
        CONCAT('Area: ', u.area, ' | Submitted proof for review') as subtitle,
        NULL as chat_msg 
     FROM challenge_submissions cs 
     JOIN users u ON cs.user_id = u.user_id 
     WHERE cs.status = 'Pending')

    UNION
    /* 4. ELECTRICITY READINGS */
    (SELECT 
        'Electricity Reading' as type, 
        CONCAT(u.first_name, ' ', u.last_name) as primary_name, 
        u.profile_picture_attachment as profile_pic, 
        r.created_at, 
        'admin-electricity-overview.php' as link, 
        'fa-bolt' as icon,
        IF(r.recorded_by_staff_id IS NULL, 'Uploaded by Resident', CONCAT('Encoded by Staff: ', st.first_name, ' ', st.last_name)) as subtitle,
        NULL as chat_msg 
     FROM user_electricity_readings r 
     JOIN users u ON r.user_id = u.user_id 
     LEFT JOIN users st ON r.recorded_by_staff_id = st.user_id)
    
    UNION
    /* 5. APPROVED RESIDENTS */
    (SELECT 'User Approved' as type, CONCAT(first_name, ' ', last_name) as primary_name, profile_picture_attachment as profile_pic, created_at, 'manage-resident.php?status_filter=approved' as link, 'fa-user-check' as icon, 'Account officially approved' as subtitle, NULL as chat_msg FROM users WHERE user_role = 'resident' AND status = 'approved')
    
    UNION
    /* 6. CHALLENGE SUBMISSIONS - APPROVED */
    (SELECT 'Challenge Approved' as type, CONCAT(u.first_name, ' ', u.last_name) as primary_name, u.profile_picture_attachment as profile_pic, cs.submitted_at as created_at, 'admin-challenges.php' as link, 'fa-trophy' as icon, CONCAT('Passed: ', ch.title) as subtitle, NULL as chat_msg FROM challenge_submissions cs JOIN users u ON cs.user_id = u.user_id JOIN challenges ch ON cs.challenge_id = ch.challenge_id WHERE cs.status = 'Approved')
    
    UNION
    /* 7. LIVE CHAT ACTIVITY */
    (SELECT 'Live Chat' as type, CONCAT(u.first_name, ' ', u.last_name) as primary_name, u.profile_picture_attachment as profile_pic, lc.created_at, 'admin-live-stream.php' as link, 'fa-comments' as icon, 'Sent a message in live' as subtitle, lc.message as chat_msg FROM live_chat lc JOIN users u ON lc.user_id = u.user_id)

    UNION
    /* 8. LIVE SESSIONS */
    (SELECT 
        'Live Session' as type, 
        'System Broadcast' as primary_name, 
        NULL as profile_pic, 
        ls.created_at, 
        'admin-live-stream.php' as link, 
        'fa-video' as icon, 
        (SELECT CONCAT('BC', DATE_FORMAT(ls.created_at, '%y'), LPAD(COUNT(ls2.id), 3, '0')) 
         FROM live_sessions ls2 
         WHERE YEAR(ls2.created_at) = YEAR(ls.created_at) AND ls2.id <= ls.id) as subtitle,
        NULL as chat_msg 
     FROM live_sessions ls)

    UNION
    /* 9. PENDING BILL CORRECTION */
    (SELECT 'Pending Bill Correction' as type, CONCAT(u.first_name, ' ', u.last_name) as primary_name, u.profile_picture_attachment as profile_pic, cr.requested_at as created_at, 'admin-correction-requests.php' as link, 'fa-circle-exclamation' as icon, 'Requesting KWH/Bill change' as subtitle, NULL as chat_msg FROM correction_requests cr JOIN users u ON cr.user_id = u.user_id WHERE cr.status = 'pending')

    UNION
    /* 10. PENDING INFO CORRECTION */
    (SELECT 'Pending Info Correction' as type, CONCAT(u.first_name, ' ', u.last_name) as primary_name, u.profile_picture_attachment as profile_pic, cd.created_at as created_at, 'admin-correction-details.php' as link, 'fa-user-gear' as icon, 'Requesting profile update' as subtitle, NULL as chat_msg FROM correction_details cd JOIN users u ON cd.user_id = u.user_id WHERE cd.status = 'pending')

    ORDER BY created_at DESC LIMIT 50";

$result = $conn->query($query);
$notifications = [];

if ($result) {
    while($row = $result->fetch_assoc()) {
        $row['profile_pic_url'] = (!empty($row['profile_pic']) && file_exists('uploads/' . $row['profile_pic'])) ? 'uploads/' . $row['profile_pic'] : null;
        $row['formatted_date'] = date('M d, Y • h:i A', strtotime($row['created_at']));
        $notifications[] = $row;
    }
}

header('Content-Type: application/json');
echo json_encode($notifications);
?>