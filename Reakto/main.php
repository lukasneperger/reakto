<?php
session_start(); 

// Povezivanje s bazom podataka
$conn = mysqli_connect(
    "localhost",
    "root",
    "",
    "reakto",
    3306,
    "/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock"
);

// Obrada reakcije na objavu
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['emoji'])) {

    $postID = (int) $_POST['postID'];
    $emoji = $_POST['emoji'];
    $userID = $_SESSION['userID'];

    // Provjera postoji li već reakcija korisnika na ovu objavu
    $searchQuery = "SELECT * FROM reactions WHERE postID = $postID AND userID = $userID";
    $result = mysqli_query($conn, $searchQuery);

    if (!$result) {

        echo "<p class='text-red-500 mt-4'>Neuspjelo spremanje reakcije: " . mysqli_error($conn) . "</p>";

    } elseif (mysqli_num_rows($result) === 0) {

        // Dodavanje nove reakcije
        if ($postID && $emoji) {

            $insertQuery = "INSERT INTO reactions (postID, userId, reaction) VALUES ('$postID', '$userID', '$emoji')";
            mysqli_query($conn, $insertQuery);

            notifyPostOwner($conn, $postID, $userID, 'reaction', $emoji);
        }

    } elseif (mysqli_num_rows($result) === 1) {

        // Ažuriranje postojeće reakcije
        while ($row = mysqli_fetch_assoc($result)) {

            $updateQuery = "UPDATE reactions SET reaction = '$emoji' WHERE postID = '$postID' AND userID = '$userID'";
            mysqli_query($conn, $updateQuery);

            notifyPostOwner($conn, $postID, $userID, 'reaction', $emoji);
        }

    } else {

        echo "<p class='text-red-500 mt-4'>Došlo je do pogreške: " . mysqli_error($conn) . "</p>";
    }
}

// Funkcija za slanje notifikacije vlasniku objave
function notifyPostOwner($conn, $postID, $senderID, $action, $emoji) {

    // Dohvaćanje vlasnika objave
    $ownerQuery = "SELECT user_id FROM posts WHERE id = $postID LIMIT 1";
    $ownerResult = mysqli_query($conn, $ownerQuery);

    if ($ownerRow = mysqli_fetch_assoc($ownerResult)) {

        $receiverID = $ownerRow['user_id'];

        // Sprječava slanje notifikacije samome sebi
        if ($receiverID == $senderID) return;

        $safeEmoji = mysqli_real_escape_string($conn, $emoji);

        // Provjera postoji li već notifikacija za ovu objavu
        $checkNotif = "
            SELECT notifID FROM notif_hub 
            WHERE notif_sender = $senderID 
              AND notif_reciever = $receiverID 
              AND action = 'reakted' 
              AND action_subject = '$postID'
              LIMIT 1
        ";
        $notifResult = mysqli_query($conn, $checkNotif);

        if ($notifRow = mysqli_fetch_assoc($notifResult)) {

            $notifID = $notifRow['notifID'];

            // Ažuriranje postojeće notifikacije
            $updateNotif = "
                UPDATE notif_hub 
                SET action_object = '$safeEmoji', created_at = NOW() 
                WHERE notifID = $notifID
            ";
            mysqli_query($conn, $updateNotif);

        } else {

            // Kreiranje nove notifikacije
            $insertNotif = "
                INSERT INTO notif_hub 
                (notif_sender, notif_reciever, action, action_object, action_subject, created_at)
                VALUES ($senderID, $receiverID, 'reakted', '$safeEmoji', '$postID', NOW())
            ";
            mysqli_query($conn, $insertNotif);
        }
    }
}
?>

<!DOCTYPE html>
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
    /* Stil za placeholder unutar Quill editora */
    .ql-editor.ql-blank::before {
      font-style: normal !important;
      color: #999;
      content: attr(data-placeholder);
    }

    /* Osigurava pravilno lomljenje teksta */
    #quillEditor .ql-editor {
      white-space: normal !important;
      word-break: break-word !important;
      overflow-wrap: break-word !important;
    }

    #quillEditor {
      width: 100%;
      max-width: 100%;
      box-sizing: border-box;
    }

    /* Podešavanje kursor pozicije */
    .ql-editor {
      padding: 7px;
      line-height: 1.5;
    }

    /* Skriva scroll bar */
    .hide-scrollbar::-webkit-scrollbar {
      display: none;
    }
    .hide-scrollbar {
      -ms-overflow-style: none;
      scrollbar-width: none;
    }
  </style>
</head>
<body class="flex flex-col items-center bg-white min-h-screen w-screen overflow-x-hidden max-w-full">
  <?php include "head.php"; ?>

  <div class="mt-36 flex flex-col items-center bg-white w-screen">
    <?php
    $currentUserId = $_SESSION["userID"];

    $query = "
      SELECT users.username, users.userID, posts.id AS postID, posts.content, posts.created_at, posts.user_id
      FROM posts
      INNER JOIN users ON posts.user_id = users.userID
      WHERE posts.user_id != $currentUserId
      ORDER BY posts.id DESC
    ";

    $result = mysqli_query($conn, $query);

    if (!$result) {
      echo "<p class='text-red-500 mt-4'>Query failed: " . mysqli_error($conn) . "</p>";
    } elseif (mysqli_num_rows($result) === 0) {
      echo "<p class='text-gray-500 mt-4'>No posts yet.</p>";
    } else {
      while ($row = mysqli_fetch_assoc($result)) {
        $username = htmlspecialchars($row["username"]);
        $allowedTags = "<b><i><strong><em><a><u><br><p><ul><ol><li>";
        $content = strip_tags($row["content"], $allowedTags);

        if ($row && isset($row["user_id"])) {
          $creatorID = htmlspecialchars($row["user_id"]);
          $_SESSION['creatorID'] = $creatorID;
        } else {
          $_SESSION['creatorID'] = null;
          echo "User not found.";
        }

        $dateCreated = date("d.m.Y", strtotime($row["created_at"]));

        echo <<<HTML
<div class="postWrapper w-5/6 mt-2 h-fit pt-4 flex flex-col justify-between">
  <div class="contentBox font-thin font-bold prose max-w-none text-m sm:text-[1.25rem] line-clamp-3">
    {$content}
  </div>
  <button class="toggleBtn font-black text-sm mt-2 ">more</button>
  <div class="flex flex-row w-full place-self-end items-center mt-4">
    <div class="w-full flex flex-row text-xs text-gray-500 font-light sm:text-sm justify-center items-center mb-2">
      by <a class="ml-2 font-bold text-black hover:text-blue-800 mr-2" href="profiles.php?user={$username}"> {$username}</a> {$dateCreated}
      <form method="POST" action="" class="flex ml-auto my-auto">
        <input type="hidden" name="postID" value="{$row['postID']}">
        <button type="submit" name="emoji" value="🍕"
          class="block px-2 text-lg sm:text-xl hover:scale-125 transition-transform linear duration-100">
          🍕
        </button>
        <button type="submit" name="emoji" value="🍎"
          class="block px-2 text-lg sm:text-xl hover:scale-125 transition-transform linear duration-100">
          🍎
        </button>
        <button type="submit" name="emoji" value="🎉"
          class="block px-2 text-lg sm:text-xl hover:scale-125 transition-transform linear duration-100">
          🎉
        </button>
        <button type="submit" name="emoji" value="🌈"
          class="block px-2 text-lg sm:text-xl hover:scale-125 transition-transform linear duration-100">
          🌈
        </button>
      </form>
    </div>
  </div>
</div>
<div class="w-5/6 h-px bg-black"></div>
HTML;
      }
    }
    ?>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function () {
      setupClampToggles();

      function setupClampToggles() {
        document.querySelectorAll('.postWrapper').forEach((wrapper) => {
          const contentBox = wrapper.querySelector('.contentBox');
          const toggleBtn = wrapper.querySelector('.toggleBtn');

          if (toggleBtn.dataset.listenerAttached === 'true') return;
          toggleBtn.dataset.listenerAttached = 'true';

          let expanded = false;

          if (contentBox.scrollHeight <= contentBox.clientHeight) {
            toggleBtn.style.display = 'none';
          } else {
            toggleBtn.style.display = 'inline';
          }

          toggleBtn.addEventListener('click', () => {
            expanded = !expanded;
            contentBox.classList.toggle('line-clamp-3');
            toggleBtn.textContent = expanded ? 'less' : 'more';
          });
        });
      }
    });
  </script>
</body>
</html>