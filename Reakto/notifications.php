<?php
session_start();

// Provjera je li korisnik prijavljen
if (!isset($_SESSION['userID'])) {
    http_response_code(401);
    echo json_encode(["error" => "User not authenticated"]);
    exit;
}

$userId = $_SESSION['userID'];

// Povezivanje s bazom podataka
$conn = mysqli_connect(
    "localhost",
    "root",
    "",
    "reakto",
    3306,
    "/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock"
);

if (!$conn) {
    http_response_code(500);
    echo json_encode(["error" => "Database connection failed"]);
    exit;
}

// Dohvat notifikacija
if (isset($_GET['check_notifications'])) {
    header('Content-Type: application/json');

    $query = "
        SELECT 
            nh.notif_sender,
            LOWER(TRIM(nh.action)) AS action,
            nh.action_subject,
            MAX(nh.created_at) AS latest_time,
            u.username
        FROM notif_hub nh
        LEFT JOIN users u ON nh.notif_sender = u.userID
        WHERE nh.notif_reciever = ?
        GROUP BY nh.notif_sender, action, nh.action_subject
        ORDER BY latest_time DESC
        LIMIT 10
    ";

    if ($stmt = $conn->prepare($query)) {
        $stmt->bind_param("i", $userId);

        if ($stmt->execute()) {
            $result = $stmt->get_result();
            $notifications = [];

            while ($row = $result->fetch_assoc()) {
                $notifSender = $row['username'];
                $action = $row['action'];
                $subjectId = $row['action_subject'];

                $message = "
                    <span class='font-bold text-blue-600'>{$notifSender}</span>
                    <span class='text-gray-800'>{$action}</span> on your post!
                    <a href='/post.php?id={$subjectId}' class='ml-2 px-2 py-1 text-xs bg-blue-500 text-white rounded hover:bg-blue-600 transition'>View</a>
                ";

                $notifications[] = [
                    'notif_sender' => $notifSender,
                    'action' => $action,
                    'action_subject' => $subjectId,
                    'created_at' => $row['latest_time'],
                    'message' => trim($message)
                ];
            }

            // Grupiranje notifikacija po korisniku i akciji
            $groupedNotifications = [];
            foreach ($notifications as $notification) {
                $key = $notification['notif_sender'] . '-' . $notification['action'];
                if (!isset($groupedNotifications[$key])) {
                    $groupedNotifications[$key] = [
                        'notif_sender' => $notification['notif_sender'],
                        'action' => $notification['action'],
                        'reactions' => [$notification['message']],
                        'subject_ids' => [$notification['action_subject']]
                    ];
                } else {
                    $groupedNotifications[$key]['reactions'][] = $notification['message'];
                    $groupedNotifications[$key]['subject_ids'][] = $notification['action_subject'];
                }
            }

            // Formatiranje finalnih notifikacija
            $finalNotifications = [];
            foreach ($groupedNotifications as $groupedNotif) {
                $username = $groupedNotif['notif_sender'];
                $action = $groupedNotif['action'];
                $subjectIds = $groupedNotif['subject_ids'];
                $message = '';

                if ($action === 'friend') {
                    $message = "
                        <span class='font-bold text-green-600'>{$username}</span>
                        <span class='text-gray-800'>sent you a friend request</span>!
                        <a href='profiles.php?user={$username}' class='ml-2 px-2 py-1 text-xs bg-green-500 text-white rounded hover:bg-green-600 transition'>View Profile</a>
                    ";
                } elseif ($action === 'reakted') {
                    if (count($subjectIds) === 1) {
                        $message = "
                            <span class='font-bold text-blue-600'>{$username}</span>
                            <span class='text-gray-800'>reakted</span> on your post!
                            <a href='post.php?id={$subjectIds[0]}' class='ml-2 px-2 py-1 text-xs bg-blue-500 text-white rounded hover:bg-blue-600 transition'>View</a>
                        ";
                    } else {
                        $message = "
                            <span class='font-bold text-blue-600'>{$username}</span>
                            <span class='text-gray-800'>reakted on " . count($subjectIds) . " posts</span>!
                            <a href='post.php?id=" . htmlspecialchars($subjectIds[0]) . "' class='ml-2 px-2 py-1 text-xs bg-blue-500 text-white rounded hover:bg-blue-600 transition'>View</a>
                        ";
                    }
                } else {
                    $message = "
                        <span class='font-bold text-gray-700'>{$username}</span>
                        <span class='text-gray-800'>{$action}</span>!
                    ";
                }

                $finalNotifications[] = [
                    'notif_sender' => $username,
                    'action' => $action,
                    'message' => $message
                ];
            }

            echo json_encode($finalNotifications);
        } else {
            http_response_code(500);
            echo json_encode(["error" => "Query execution failed"]);
        }

        $stmt->close();
    } else {
        http_response_code(500);
        echo json_encode(["error" => "Failed to prepare the statement"]);
    }

    exit;
}

// Brisanje svih notifikacija
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clear_notifications'])) {
    $query = "DELETE FROM notif_hub WHERE action != 'followed' AND notif_reciever = ?";

    if ($stmt = $conn->prepare($query)) {
        $stmt->bind_param("i", $userId);

        if ($stmt->execute()) {
            echo json_encode(["success" => true]);
        } else {
            http_response_code(500);
            echo json_encode(["error" => "Failed to clear notifications"]);
        }

        $stmt->close();
    } else {
        http_response_code(500);
        echo json_encode(["error" => "Failed to prepare the statement"]);
    }

    exit;
}
?>

<!DOCTYPE html>
<html lang="en" class="scroll-smooth overflow-x-hidden w-screen">
<head>
    <meta charset="UTF-8">
    <title>Reakto</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdn.quilljs.com/1.3.6/quill.bubble.css" rel="stylesheet">
    <script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>
    <link rel="icon" type="image/svg+xml" href="./srcs/r-placeholder.png">
    <link rel="icon" type="image/png" sizes="32x32" href="./srcs/r-placeholder.png">
    <link rel="icon" type="image/png" sizes="16x16" href="./srcs/r-placeholder.png">
    <style>
        .ql-editor.ql-blank::before {
            font-style: normal !important;
            color: #999;
            content: attr(data-placeholder);
        }
        #quillEditor .ql-editor { white-space: normal !important; word-break: break-word !important; overflow-wrap: break-word !important; }
        #quillEditor { width: 100%; max-width: 100%; box-sizing: border-box; }
        .ql-editor { padding: 7px; line-height: 1.5; }
        .hide-scrollbar::-webkit-scrollbar { display: none; }
        .hide-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
</head>
<body class="flex flex-col items-center bg-white min-h-screen w-screen overflow-x-hidden max-w-full">
<?php include "head.php"; ?>

<div class="mt-36 flex flex-col items-center bg-white w-screen">
    <button id="clearAllButton" class="font-black text-sm mt-4 w-5/6 text-right">Clear All</button>
    <div id="notificationContainer" class="w-5/6 p-4">
        <div class="text-sm text-gray-500">Loading...</div>
    </div>
</div>

<script>
// Dohvat notifikacija
function fetchNotifications() {
    fetch('?check_notifications=1')
        .then(res => res.json())
        .then(data => {
            const container = document.getElementById('notificationContainer');
            container.innerHTML = '';

            if (data.length === 0) {
                container.innerHTML = '<div class="text-sm text-gray-500">No new notifications</div>';
            } else {
                data.forEach(notification => {
                    const item = document.createElement('div');
                    item.className = "text-sm p-2 border-b border-black mb-6";
                    item.innerHTML = notification.message;
                    container.appendChild(item);
                });
            }
        })
        .catch(err => console.error("Error fetching notifications:", err));
}

// Automatsko osvježavanje svakih 5 sekundi
fetchNotifications();
setInterval(fetchNotifications, 5000);

// Brisanje svih notifikacija
document.getElementById('clearAllButton').addEventListener('click', function() {
    fetch('?clear_notifications=1', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'clear_notifications=1',
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            document.getElementById('notificationContainer').innerHTML = '<div class="text-sm text-gray-500">No new notifications</div>';
        } else {
            alert('Error clearing notifications');
        }
    })
    .catch(err => console.error('Error clearing notifications:', err));
});
</script>
</body>
</html>