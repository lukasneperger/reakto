<?php
session_start();

// Uključi prikaz grešaka za razvoj (isključiti u produkciji)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Povezivanje s bazom podataka
$conn = mysqli_connect('localhost', 'root', '', 'reakto', 3306);

// Provjera veze
if (!$conn) {
    die("Povezivanje s bazom nije uspjelo: " . mysqli_connect_error());
}

// Funkcija za preusmjeravanje na drugu stranicu
function redirectTo($page) {
    header("Location: $page");
    exit();
}

// Funkcija za provjeru jačine lozinke
function isPasswordStrong($password) {
    return preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).{8,}$/', $password);
}

// Registracija korisnika
if (isset($_POST['RegisterButton'])) {
    $username = trim($_POST['username']);
    $userEmail = trim($_POST['email']);
    $password = $_POST['password'];
    $passwordRepeat = $_POST['passwordRepeat'] ?? '';

    // Provjera podudaranja lozinki
    if ($password !== $passwordRepeat) {
        redirectTo('index.html?form=register&error=passwordMismatch&username=' . urlencode($username) . '&email=' . urlencode($userEmail));
    }

    // Provjera jačine lozinke
    if (!isPasswordStrong($password)) {
        redirectTo('index.html?form=register&error=passwordWeak&username=' . urlencode($username) . '&email=' . urlencode($userEmail));
    }

    // Sanitizacija unosa
    $usernameSafe = mysqli_real_escape_string($conn, $username);
    $userEmailSafe = mysqli_real_escape_string($conn, $userEmail);

    // Provjera postoji li korisnik s istim korisničkim imenom
    $checkQuery = "SELECT * FROM users WHERE username = '$usernameSafe'";
    $checkResult = mysqli_query($conn, $checkQuery);

    if (mysqli_num_rows($checkResult) > 0) {
        redirectTo('index.html?form=register&error=usernameTaken&email=' . urlencode($userEmail));
    }

    // Registracija novog korisnika
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
    $queryRegister = "INSERT INTO users (username, email, password) VALUES ('$usernameSafe', '$userEmailSafe', '$hashedPassword')";

    if (mysqli_query($conn, $queryRegister)) {
        $lastInsertedID = mysqli_insert_id($conn);

        // Postavljanje session varijabli
        $_SESSION['username'] = $usernameSafe;
        $_SESSION['password'] = $password;
        $_SESSION['userID'] = $lastInsertedID;

        redirectTo('post.php');
    } else {
        die("Registracija nije uspjela: " . mysqli_error($conn));
    }
}

// Prijava korisnika
if (isset($_POST['LogInButton'])) {
    $username = trim($_POST['username']);
    $password = $_POST['password'];

    $usernameSafe = mysqli_real_escape_string($conn, $username);
    $query = "SELECT password, userID FROM users WHERE username = '$usernameSafe'";
    $result = mysqli_query($conn, $query);
    $row = mysqli_fetch_assoc($result);

    if ($row && password_verify($password, $row['password'])) {
        $_SESSION['username'] = $username;
        $_SESSION['password'] = $password;
        $_SESSION['userID'] = $row['userID'];
        redirectTo('post.php');
    } elseif ($row) {
        redirectTo('index.html?form=login&error=invalidPassword&username=' . urlencode($username));
    } else {
        redirectTo('index.html?form=login&error=invalidUsername');
    }
}

// Slanje teksta posta
if (isset($_POST['postIt'])) {
    if (!isset($_SESSION['username'])) {
        redirectTo('index.html?error=notLoggedIn');
    }

    $textPost = trim($_POST['textPost'] ?? '');

    if (empty($textPost)) {
        redirectTo('post.php?error=emptyPost');
    }

    $username = $_SESSION['username'];

    // Dohvati userID korisnika pomoću prepared statementa
    $stmt = mysqli_prepare($conn, "SELECT userID FROM users WHERE username = ?");
    mysqli_stmt_bind_param($stmt, "s", $username);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $userRow = mysqli_fetch_assoc($result);
    $userId = $userRow['userID'] ?? null;

    if (!$userId) {
        redirectTo('post.php?error=userNotFound');
    }

    // Sanitizacija sadržaja: dozvoljeni osnovni HTML tagovi
    $allowedTags = '<b><i><strong><em><u><a><p><ul><ol><li><br>';
    $cleanPost = strip_tags($textPost, $allowedTags);

    // Unos posta u bazu pomoću prepared statementa
    $stmt = mysqli_prepare($conn, "INSERT INTO posts (user_id, content) VALUES (?, ?)");
    mysqli_stmt_bind_param($stmt, "is", $userId, $cleanPost);

    if (mysqli_stmt_execute($stmt)) {
        redirectTo('post.php?success=postCreated');
    } else {
        redirectTo('post.php?error=postFailed');
    }
}

// Odjava korisnika
if (isset($_POST['logOutButton'])) {
    session_unset();
    session_destroy();
    redirectTo('index.html');
}
?>