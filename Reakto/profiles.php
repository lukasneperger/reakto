<?php
session_start();

// Povezivanje s bazom
$conn = new mysqli(
    "localhost", "root", "", "reakto", 3306,
    "/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock"
);

if ($conn->connect_error) {
    die("<p class='text-red-500 mt-4'>Database connection failed: {$conn->connect_error}</p>");
}

// Ako nije postavljen korisnik u GET parametru, izlazimo
if (!isset($_GET['user'])) {
    die("<p class='text-red-500'>No user specified.</p>");
}

$profileUsername = htmlspecialchars($_GET['user']);
$_SESSION['usersUsername'] = $profileUsername;
$loggedInId = intval($_SESSION['userID'] ?? 0);

// Ne dopuštamo neulogiranom korisniku da pristupi
if (!$loggedInId) {
    die("<p class='text-red-500'>User not logged in.</p>");
}

// Dohvat ID-a korisnika čiji je profil
$stmtUser = $conn->prepare("SELECT userID FROM users WHERE username = ?");
$stmtUser->bind_param("s", $profileUsername);
$stmtUser->execute();
$resultUser = $stmtUser->get_result();

if ($resultUser->num_rows === 0) {
    die("<p class='text-red-500'>User not found.</p>");
}

$profileUserId = $resultUser->fetch_assoc()['userID'];

// Sprječavanje samoprijateljstva
$isSelf = $loggedInId === $profileUserId;

// Obrada POST zahtjeva za dodavanje/prihvaćanje prijatelja
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isSelf) {
    if (isset($_POST['add_friend'])) {
        $stmtAdd = $conn->prepare("INSERT INTO friends (idFriendSender, idFriendReceiver, isAccepted, friended) VALUES (?, ?, 0, NULL)");
        $stmtAdd->bind_param("ii", $loggedInId, $profileUserId);
        $stmtAdd->execute();

        $stmtNotif = $conn->prepare("INSERT INTO notif_hub (notif_reciever, notif_sender, action, action_object, action_subject, created_at) VALUES (?, ?, 'friend', 0, 0, NOW())");
        $stmtNotif->bind_param("ii", $profileUserId, $loggedInId);
        $stmtNotif->execute();

        header("Location: profiles.php?user=" . urlencode($profileUsername));
        exit();
    }

    if (isset($_POST['accept_friend'])) {
        $stmtAccept = $conn->prepare("UPDATE friends SET isAccepted = 1, friended = NOW() WHERE idFriendSender = ? AND idFriendReceiver = ? AND isAccepted = 0");
        $stmtAccept->bind_param("ii", $profileUserId, $loggedInId);
        $stmtAccept->execute();

        header("Location: profiles.php?user=" . urlencode($profileUsername));
        exit();
    }
}

// Provjera statusa prijateljstva
$stmtFriend = $conn->prepare("
    SELECT * FROM friends 
    WHERE (idFriendSender = ? AND idFriendReceiver = ?) 
       OR (idFriendSender = ? AND idFriendReceiver = ?)
    LIMIT 1
");
$stmtFriend->bind_param("iiii", $loggedInId, $profileUserId, $profileUserId, $loggedInId);
$stmtFriend->execute();
$friendStatus = $stmtFriend->get_result()->fetch_assoc();
?>
<html lang="en" class="scroll-smooth overflow-x-hidden w-screen">
<head>
<meta charset="UTF-8" />
<title>Reakto</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<script src="https://cdn.tailwindcss.com"></script>
<link href="https://cdn.quilljs.com/1.3.6/quill.bubble.css" rel="stylesheet">
<script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>
<link rel="icon" type="image/svg+xml" href="./srcs/r-placeholder.png">
  <link rel="icon" type="image/png" sizes="32x32" href="./srcs/r-placeholder.png">
  <link rel="icon" type="image/png" sizes="16x16" href="./srcs/r-placeholder.png">
<style>
.ql-editor.ql-blank::before { font-style: normal !important; color: #999; content: attr(data-placeholder); }
#quillEditor .ql-editor { white-space: normal !important; word-break: break-word !important; overflow-wrap: break-word !important; line-height: 1.5; padding: 7px; }
.hide-scrollbar::-webkit-scrollbar { display: none; }
.hide-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
</style>
</head>
<body class="flex flex-col items-center bg-white min-h-screen w-screen overflow-x-hidden max-w-full">
<?php include "head.php"; ?>

<div class="mt-48 h-68 w-5/6 flex flex-row">
    <div class="w-36 h-36 bg-blue-500 rounded-full z-1"></div>
    <div class="flex flex-col ml-8">
        <h1 class="text-3xl font-bold"><?php echo $profileUsername; ?></h1>

        <?php
        if ($isSelf) {
            echo "<p class='text-gray-500'>This is your profile.</p>";
        } else {
            if ($friendStatus) {
                if ($friendStatus['isAccepted']) {
                    echo "<span class='text-sm font-bold text-green-600'>Friends</span>";
                } elseif ($friendStatus['idFriendSender'] == $loggedInId) {
                    echo "<span class='text-sm font-bold text-yellow-600'>Pending</span>";
                } else {
                    echo '<form method="POST"><button type="submit" name="accept_friend" class="text-sm font-bold text-black hover:text-blue-800">Accept Friendship</button></form>';
                }
            } else {
                echo '<form method="POST"><button type="submit" name="add_friend" class="text-sm font-bold text-black hover:text-blue-800">Add Friend</button></form>';
            }
        }
        ?>
    </div>
</div>

<?php
// Funkcija za brojenje emoji reakcija
function getEmojiCounts($conn, $postID) {
    $emojiCounts = ['🍕'=>0,'🍎'=>0,'🎉'=>0,'🌈'=>0];
    $stmt = $conn->prepare("SELECT reaction FROM reactions WHERE postID=?");
    $stmt->bind_param("i",$postID);
    $stmt->execute();
    $result = $stmt->get_result();
    while($row = $result->fetch_assoc()) {
        if(array_key_exists($row['reaction'],$emojiCounts)) $emojiCounts[$row['reaction']]++;
    }
    return $emojiCounts;
}

// Dohvat postova korisnika
$stmtPosts = $conn->prepare("
    SELECT posts.id, posts.content, posts.created_at
    FROM posts
    INNER JOIN users ON posts.user_id = users.userID
    WHERE users.username = ?
    ORDER BY posts.id DESC
");
$stmtPosts->bind_param("s",$profileUsername);
$stmtPosts->execute();
$resultPosts = $stmtPosts->get_result();

if($resultPosts->num_rows===0){
    echo "<p class='text-gray-500 mt-4'>No posts yet.</p>";
} else {
    while($row=$resultPosts->fetch_assoc()){
        $content = strip_tags($row['content'], '<b><i><strong><em><a><u><br><p><ul><ol><li>');
        $dateCreated = date('d.m.Y',strtotime($row['created_at']));
        $counts = getEmojiCounts($conn,$row['id']);

        echo "<div class='postWrapper w-5/6 mt-2 h-fit pt-4 flex flex-col justify-between'>
                <div class='contentBox font-thin font-bold prose max-w-none text-m sm:text-[1.25rem] line-clamp-3'>{$content}</div>
                <button class='toggleBtn font-black text-sm mt-2'>more</button>
                <div class='flex flex-row w-full place-self-end items-center mt-6'>
                    <div class='text-xs text-gray-500 font-light sm:text-sm'>{$dateCreated}</div>";
        foreach($counts as $emoji=>$count) echo "<p class='ml-2 text-xs font-light text-gray-500 sm:text-sm'>$emoji $count</p>";
        echo "</div></div><div class='w-5/6 h-px bg-black mt-2'></div>";
    }
}
?>

<script>
function setupClampToggles(){
    document.querySelectorAll('.postWrapper').forEach(wrapper=>{
        const contentBox=wrapper.querySelector('.contentBox');
        const toggleBtn=wrapper.querySelector('.toggleBtn');
        if(toggleBtn.dataset.listenerAttached==='true') return;
        toggleBtn.dataset.listenerAttached='true';
        let expanded=false;
        if(contentBox.scrollHeight<=contentBox.clientHeight) toggleBtn.style.display='none';
        toggleBtn.addEventListener('click',()=>{
            expanded=!expanded;
            contentBox.classList.toggle('line-clamp-3');
            toggleBtn.textContent=expanded?'less':'more';
        });
    });
}
setupClampToggles();
</script>

</body>
</html>