<?php
// resident-fetch-notification.php
include 'db.php';

$query = "
    (SELECT 
        'Seminar' as type, 
        seminar_title as title, 
        created_at, 
        CONCAT('seminar-view.php?id=', seminar_id) as link,
        'fa-calendar-check' as icon,
        location as subtitle
     FROM seminars 
     WHERE is_archived = 0)
    
    UNION
    
    (SELECT 
        'Live Session' as type, 
        'Live Streaming Now' as title, 
        created_at, 
        CONCAT('live-stream.php?id=', id) as link,
        'fa-broadcast-tower' as icon,
        CONCAT('YouTube ID: ', youtube_id) as subtitle
     FROM live_sessions 
     WHERE status = 'active')
    
    UNION
    
    (SELECT 
        'New Challenge' as type, 
        title, 
        created_at, 
        CONCAT('challenge-details.php?id=', challenge_id) as link,
        'fa-trophy' as icon,
        CONCAT('Proof: ', proof_type) as subtitle
     FROM challenges 
     WHERE status = 'Published')
    
    UNION
    
    (SELECT 
        'Campaign' as type, 
        title, 
        created_at, 
        CONCAT('campaign-info.php?id=', id) as link,
        'fa-bullhorn' as icon,
        UPPER(type) as subtitle
     FROM campaigns 
     WHERE status = 'active')
    
    ORDER BY created_at DESC 
    LIMIT 15";

$result = mysqli_query($conn, $query);
$notifications = [];

while ($row = mysqli_fetch_assoc($result)) {
    // Format the date to be human-readable
    $row['formatted_date'] = date('M d, h:i A', strtotime($row['created_at']));
    $notifications[] = $row;
}

header('Content-Type: application/json');
echo json_encode($notifications);