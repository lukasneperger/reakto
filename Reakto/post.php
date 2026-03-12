<?php
session_start();

// Povezivanje s bazom podataka
$conn = mysqli_connect(
    'localhost', 'root', '', 'reakto', 3306,
    '/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock'
);

if (!$conn) {
    echo "<p class='text-red-500 mt-4'>Greška: Neuspjelo povezivanje s bazom podataka.</p>";
    exit;
}
?>
<html lang="en" class="scroll-smooth overflow-x-hidden w-screen">
<head>
    <meta charset="UTF-8" />
    <title>Reakto</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
    <!-- TailwindCSS -->
    <script src="https://cdn.tailwindcss.com"></script>

    <!-- Quill Editor -->
    <link href="https://cdn.quilljs.com/1.3.6/quill.bubble.css" rel="stylesheet">
    <script src="https://cdn.quilljs.com/1.3.6/quill.js"></script>

    <link rel="icon" type="image/svg+xml" href="./srcs/r-placeholder.png">
    <link rel="icon" type="image/png" sizes="32x32" href="./srcs/r-placeholder.png">
    <link rel="icon" type="image/png" sizes="16x16" href="./srcs/r-placeholder.png">

    <style>
        /* Quill editor i placeholder stilovi */
        .ql-editor.ql-blank::before { font-style: normal !important; color: #999; content: attr(data-placeholder); }
        #quillEditor .ql-editor { white-space: normal !important; word-break: break-word !important; overflow-wrap: break-word !important; line-height: 1.5; }
        #quillEditor { width: 100%; max-width: 100%; box-sizing: border-box; height: 100%; display: flex; flex-direction: column; }
        #quillEditor .ql-container { height: 100%; }

        /* Sakrivanje scrollbar-a */
        .hide-scrollbar::-webkit-scrollbar { display: none; }
        .hide-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
    </style>

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    screens: { 'max-xs': { 'raw': '(max-width: 420px)' } }
                }
            }
        }
    </script>
</head>

<body class="flex flex-col items-center bg-white min-h-screen w-screen overflow-x-hidden max-w-full">
    <?php include "head.php" ?>

    <div class="flex flex-col items-center w-5/6 mt-52 sm:mt-40 sm:mx-7">
        <!-- Container za unos posta -->
        <div id="dropZone" class="relative w-full bg-gray-100 pt-4 sm:pt-6 px-4 rounded-xl flex flex-col items-center gap-4 sm:flex-row sm:items-stretch sm:px-6 sm:rounded-xl sm:h-48">

            <form action="phpHandler.php" method="POST" onsubmit="return syncEditor();" class="flex gap-4 w-full flex-row xl:justify-center xl:items-center">

                <!-- Quill editor -->
                <div id="quillEditor" class="w-full h-full border rounded-xl bg-white"></div>

                <!-- Hidden textarea za HTML sadržaj -->
                <textarea name="textPost" id="textPost" hidden></textarea>

                <!-- Submit button -->
                <div class="flex flex-col items-center justify-evenly gap-2">
                    <button type="submit" name="postIt" class="p-2 rounded-full hover:scale-105 transition-transform prostor">
                        <svg width="36px" height="36px" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" color="#000000" stroke-width="1.5">
                            <g clip-path="url(#clip0_4086_8473)">
                                <path fill-rule="evenodd" clip-rule="evenodd" d="M1.84647 7.15123C1.54566 7.21608 1.31498 7.45811 1.26464 7.7617C1.2143 8.06528 1.35452 8.36881 1.6183 8.52729L8.13474 12.4421L14.3544 8.08705C14.6938 7.84947 15.1614 7.93193 15.399 8.27123C15.6366 8.61054 15.5541 9.0782 15.2148 9.31578L8.99537 13.6707L10.4455 21.1339C10.5042 21.436 10.7415 21.6715 11.044 21.7281C11.3465 21.7846 11.6528 21.6506 11.8166 21.3901L22.7919 3.93893C22.9526 3.68349 22.9445 3.35665 22.7714 3.10947C22.5983 2.86228 22.294 2.7429 21.999 2.80649L1.84647 7.15123Z" fill="#000000"></path>
                            </g>
                            <defs><clipPath id="clip0_4086_8473"><rect width="24" height="24" fill="white"></rect></clipPath></defs>
                        </svg>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php
    // Funkcija za dohvat broja reakcija po emoji
    function getEmojiCounts($conn, $postID) {
        $emojiCounts = ['🍕' => 0, '🍎' => 0, '🎉' => 0, '🌈' => 0];
        $query = "SELECT reaction FROM reactions WHERE postID = $postID";
        $result = mysqli_query($conn, $query);
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $reaction = $row['reaction'];
                if (array_key_exists($reaction, $emojiCounts)) $emojiCounts[$reaction]++;
            }
        }
        return $emojiCounts;
    }

    // Dohvat i prikaz postova
    if (!isset($_SESSION['userID'])) { echo "<p class='text-red-500 mt-4'>Error: User not logged in.</p>"; exit; }
    $userID = intval($_SESSION['userID']);
    $query = "
        SELECT posts.id, users.username, posts.content, posts.created_at
        FROM posts
        INNER JOIN users ON posts.user_id = users.userID
        WHERE posts.user_id = $userID
        GROUP BY posts.id
        ORDER BY posts.id DESC
    ";
    $result = mysqli_query($conn, $query);

    if ($result && mysqli_num_rows($result) > 0) {
        while ($row = mysqli_fetch_assoc($result)) {
            $username = htmlspecialchars($row['username']);
            $content = strip_tags($row['content'], '<b><i><strong><em><a><u><br><p><ul><ol><li>');
            $dateCreated = date('d.m.Y', strtotime($row['created_at']));
            $counts = getEmojiCounts($conn, $row['id']);

            echo "<div class='postWrapper w-5/6 mt-2 h-fit pt-4 flex flex-col justify-between'>
                    <div class='contentBox font-thin font-bold prose max-w-none text-m sm:text-[1.25rem] line-clamp-3'>$content</div>
                    <button class='toggleBtn font-black text-sm mt-2'>more</button>
                    <div class='flex flex-row w-full place-self-end items-center mt-6'>
                        <div class='text-xs text-gray-500 font-light sm:text-sm'>$dateCreated</div>";
            foreach ($counts as $emoji => $count) echo "<p class='ml-2 text-xs font-light text-gray-500 sm:text-sm'>$emoji $count</p>";
            echo "</div></div><div class='w-5/6 h-px bg-black mt-2'></div>";
        }
    } else {
        echo "<p class='text-gray-500 mt-4'>No posts yet.</p>";
    }
    ?>

    <script>
        let quill;
        document.addEventListener('DOMContentLoaded', function () {
            quill = new Quill('#quillEditor', {
                theme: 'bubble',
                placeholder: '<?php echo $_SESSION['username']; ?> enter your thoughts!!!'
            });
        });

        function syncEditor() {
            const html = quill.root.innerHTML.trim();
            if (html === '<p><br></p>' || html === '') { alert("Post cannot be empty!"); return false; }
            document.getElementById('textPost').value = html;
            return true;
        }

        // Toggle "more/less" za postove
        document.addEventListener('DOMContentLoaded', function() {
            setupClampToggles();
            function setupClampToggles() {
                document.querySelectorAll('.postWrapper').forEach((wrapper) => {
                    const contentBox = wrapper.querySelector('.contentBox');
                    const toggleBtn = wrapper.querySelector('.toggleBtn');
                    if (toggleBtn.dataset.listenerAttached === 'true') return;
                    toggleBtn.dataset.listenerAttached = 'true';
                    let expanded = false;
                    if (contentBox.scrollHeight <= contentBox.clientHeight) toggleBtn.style.display = 'none';
                    toggleBtn.addEventListener('click', () => {
                        expanded = !expanded;
                        contentBox.classList.toggle('line-clamp-3');
                        toggleBtn.textContent = expanded ? 'less' : 'more';
                    });
                });
            }

            // Pomicanje submit gumba ovisno o visini editora
            window.addEventListener('resize', checkEditorHeight);
            window.addEventListener('input', checkEditorHeight);
            function checkEditorHeight() {
                const editor = document.getElementById('quillEditor');
                const button = document.querySelector('.prostor');
                if (editor.offsetHeight > 200) button.classList.add('mt-auto'); 
                else button.classList.remove('mt-auto');
            }
            checkEditorHeight();
        });
    </script>
</body>
</html>