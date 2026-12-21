<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/database.php';

$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'httponly' => true,
    'secure' => $isHttps,
    'samesite' => 'Lax',
]);
session_start();

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$mode = ($_GET['mode'] ?? '') === 'signup' ? 'signup' : 'login';
$error = '';
$username = '';
$csrfToken = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $actionInput = $_POST['action'] ?? '';
    $action = is_string($actionInput) ? $actionInput : '';
    $mode = $action === 'signup' ? 'signup' : 'login';
    $usernameInput = $_POST['username'] ?? '';
    $passwordInput = $_POST['password'] ?? '';
    $csrfInput = $_POST['csrf_token'] ?? '';
    $confirmationInput = $_POST['password_confirmation'] ?? '';
    $username = is_string($usernameInput) ? strtolower(trim($usernameInput)) : '';
    $password = is_string($passwordInput) ? $passwordInput : '';
    $csrfTokenFromRequest = is_string($csrfInput) ? $csrfInput : '';
    $passwordConfirmation = is_string($confirmationInput) ? $confirmationInput : '';

    if (!hash_equals($csrfToken, $csrfTokenFromRequest)) {
        $error = 'Your session expired. Please try again.';
    } elseif (!in_array($action, ['login', 'signup'], true)) {
        $error = 'That request could not be completed.';
    } elseif (!preg_match('/\A[a-z0-9_.-]{3,32}\z/', $username)) {
        $error = 'Use a username with 3-32 letters, numbers, dots, dashes, or underscores.';
    } elseif (strlen($password) > 72) {
        $error = 'Passwords must be no more than 72 bytes.';
    } elseif ($action === 'signup' && strlen($password) < 12) {
        $error = 'Choose a password with at least 12 characters.';
    } elseif (
        $action === 'signup'
        && !hash_equals($password, $passwordConfirmation)
    ) {
        $error = 'The passwords do not match.';
    } elseif ($password === '') {
        $error = 'Enter your password.';
    } else {
        $userRole = 'customer';
        try {
            $pdo = getDatabaseConnection();
            ensureUserSchema($pdo);

            if ($action === 'signup') {
                try {
                    $statement = $pdo->prepare(
                        'INSERT INTO barber_users (username, password_hash)
                         VALUES (:username, :password_hash)
                         RETURNING id'
                    );
                    $statement->execute([
                        'username' => $username,
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    ]);
                    $userId = $statement->fetchColumn();
                } catch (PDOException $exception) {
                    if ($exception->getCode() === '23505') {
                        $error = 'That username is already taken.';
                    } else {
                        throw $exception;
                    }
                }
            } else {
                $statement = $pdo->prepare(
                    'SELECT id, password_hash, role
                     FROM barber_users
                     WHERE username = :username'
                );
                $statement->execute(['username' => $username]);
                $user = $statement->fetch();

                if ($user !== false && password_verify($password, $user['password_hash'])) {
                    $userId = $user['id'];
                    $userRole = $user['role'];
                } else {
                    $error = 'Username or password is incorrect.';
                }
            }

            if (isset($userId)) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $userId;
                $_SESSION['username'] = $username;
                $_SESSION['role'] = $userRole;
                unset($_SESSION['csrf_token']);
                header('Location: index.php');
                exit;
            }
        } catch (PDOException $exception) {
            error_log('PostgreSQL login error: ' . $exception->getMessage());
            $error = 'Could not connect to PostgreSQL. Check your database settings and ensure PHP has the PDO PostgreSQL driver enabled.';
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }
    }

    $csrfToken = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#080808">
    <title><?= $mode === 'signup' ? 'Create account' : 'Welcome back' ?> | Hair Studio</title>
    <style>
        :root {
            color-scheme: dark;
            --ink: #ffffff;
            --muted: #c4c4c4;
            --surface: #111111;
            --surface-raised: #1d1d1d;
            --accent: #d4af37;
            --line: #4a3b1a;
        }
        * { box-sizing: border-box; }
        body {
            min-height: 100vh;
            margin: 0;
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(340px, 0.9fr);
            background: #080808;
            color: var(--ink);
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }
        a { color: inherit; }
        .story {
            position: relative;
            min-height: 100vh;
            padding: clamp(2rem, 6vw, 5rem);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            overflow: hidden;
            background:
                radial-gradient(ellipse at 75% 35%, rgb(212 175 55 / 12%), transparent 36%),
                linear-gradient(145deg, #202020, #080808 70%);
        }
        .story::before {
            position: absolute;
            inset: 0;
            background: url("assets/oriol-pascual-pzl6s-FJ72I-unsplash.jpg") center / cover no-repeat;
            content: "";
            opacity: .5;
        }
        .story > * { position: relative; z-index: 1; }
        .brand { display: flex; align-items: center; gap: .75rem; }
        .brand-logo {
            width: 3.25rem;
            height: 3.25rem;
            flex: 0 0 auto;
            border-radius: 50%;
            background: #000;
            object-fit: cover;
        }
        .brand-name { font-size: .96rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; }
        .story-copy { position: relative; z-index: 1; max-width: 34rem; margin: auto 0; padding: 4rem 0; }
        .eyebrow { color: var(--accent); font-size: .72rem; font-weight: 700; letter-spacing: .22em; text-transform: uppercase; }
        h1 { max-width: 10ch; margin: 1rem 0; font-family: Georgia, "Times New Roman", serif; font-size: clamp(3rem, 6vw, 5.8rem); font-weight: 400; line-height: .98; }
        .story-copy p { max-width: 27rem; color: var(--muted); font-size: 1rem; line-height: 1.75; }
        .story-note { color: var(--muted); font-size: .8rem; }
        .panel { display: grid; place-items: center; padding: 2rem; background: #0b0b0b; }
        .auth-card { width: min(100%, 27rem); }
        .mobile-brand { display: none; }
        .auth-card h2 { margin: 0 0 .55rem; font-family: Georgia, "Times New Roman", serif; font-size: 2.45rem; font-weight: 400; }
        .subtitle { margin: 0 0 2rem; color: var(--muted); line-height: 1.6; }
        .switcher { display: grid; grid-template-columns: 1fr 1fr; gap: .35rem; margin-bottom: 1.75rem; padding: .3rem; border: 1px solid var(--line); border-radius: .75rem; }
        .switcher a { padding: .75rem; border-radius: .5rem; color: var(--muted); text-align: center; text-decoration: none; font-size: .9rem; }
        .switcher a[aria-current="page"] { background: var(--surface-raised); color: var(--ink); }
        .error { margin: 0 0 1.25rem; padding: .85rem 1rem; border: 1px solid var(--accent); border-radius: .65rem; background: #17130a; color: var(--ink); font-size: .9rem; line-height: 1.5; }
        label { display: block; margin: 1.1rem 0 .5rem; font-size: .87rem; font-weight: 600; }
        input {
            width: 100%;
            padding: .9rem 1rem;
            border: 1px solid var(--line);
            border-radius: .65rem;
            outline: none;
            background: var(--surface);
            color: var(--ink);
            font: inherit;
        }
        input:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgb(212 175 55 / 18%); }
        button {
            width: 100%;
            margin-top: 1.5rem;
            padding: .95rem 1.2rem;
            border: 0;
            border-radius: .65rem;
            background: var(--accent);
            color: #080808;
            cursor: pointer;
            font: inherit;
            font-weight: 750;
        }
        button:hover { background: #e5c65c; }
        .fine-print { margin-top: 1.25rem; color: var(--muted); font-size: .78rem; line-height: 1.55; }
        @media (max-width: 900px) {
            body { grid-template-columns: 1fr; }
            .story { display: none; }
            .panel { min-height: 100vh; padding: 1.5rem; }
            .mobile-brand { display: flex; margin-bottom: 2.5rem; }
        }
        @media (max-width: 420px) {
            .panel { padding: 1.25rem 1rem; }
            .mobile-brand { margin-bottom: 2rem; }
            .auth-card h2 { font-size: 2rem; }
        }
    </style>
</head>
<body>
    <aside class="story" aria-label="Hair Studio salon">
        <div class="brand">
            <img class="brand-logo" src="assets/hair-studio-logo.jpeg" alt="">
            <span class="brand-name">Hair Studio</span>
        </div>
        <div class="story-copy">
            <span class="eyebrow">Good cuts. Good company.</span>
            <h1>Your chair is waiting.</h1>
            <p>A considered cut, a clean finish, and a little time to yourself. Welcome to your neighbourhood grooming spot.</p>
        </div>
        <div class="story-note">A fresh take on the neighbourhood barber.</div>
    </aside>

    <main class="panel">
        <section class="auth-card" aria-labelledby="form-title">
            <div class="brand mobile-brand">
                <img class="brand-logo" src="assets/hair-studio-logo.jpeg" alt="">
                <span class="brand-name">Hair Studio</span>
            </div>
            <h2 id="form-title"><?= $mode === 'signup' ? 'Join the club.' : 'Welcome back.' ?></h2>
            <p class="subtitle"><?= $mode === 'signup' ? 'Create an account to get started.' : 'Sign in to pick up where you left off.' ?></p>
            <nav class="switcher" aria-label="Account options">
                <a href="login.php" <?= $mode === 'login' ? 'aria-current="page"' : '' ?>>Sign in</a>
                <a href="login.php?mode=signup" <?= $mode === 'signup' ? 'aria-current="page"' : '' ?>>Create account</a>
            </nav>

            <?php if ($error !== ''): ?>
                <p class="error" role="alert"><?= escape($error) ?></p>
            <?php endif; ?>

            <form method="post" action="login.php<?= $mode === 'signup' ? '?mode=signup' : '' ?>">
                <input type="hidden" name="csrf_token" value="<?= escape($csrfToken) ?>">
                <input type="hidden" name="action" value="<?= escape($mode) ?>">
                <label for="username">Username</label>
                <input
                    id="username"
                    name="username"
                    type="text"
                    value="<?= escape($username) ?>"
                    minlength="3"
                    maxlength="32"
                    pattern="[A-Za-z0-9_.\-]{3,32}"
                    autocomplete="username"
                    required
                >
                <label for="password">Password</label>
                <input
                    id="password"
                    name="password"
                    type="password"
                    maxlength="72"
                    minlength="<?= $mode === 'signup' ? '12' : '1' ?>"
                    autocomplete="<?= $mode === 'signup' ? 'new-password' : 'current-password' ?>"
                    required
                >
                <?php if ($mode === 'signup'): ?>
                    <label for="password_confirmation">Confirm password</label>
                    <input
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        maxlength="72"
                        minlength="12"
                        autocomplete="new-password"
                        required
                    >
                <?php endif; ?>
                <button type="submit"><?= $mode === 'signup' ? 'Create account' : 'Sign in' ?></button>
            </form>
            <?php if ($mode === 'signup'): ?>
                <p class="fine-print">By creating an account, you agree to our <a href="#">Terms of Service</a> and <a href="#">Privacy Policy</a>.</p> 
            <?php endif; ?>
            
        </section>
    </main>
</body>
</html>
