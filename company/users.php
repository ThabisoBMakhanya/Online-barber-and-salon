<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/database.php';
require_once dirname(__DIR__) . '/lib/session.php';
startSecureSession();

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php?next=company%2Fusers.php');
    exit;
}

$csrfToken = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$users = [];
$pageError = '';
$pageMessage = '';
$isCompany = false;
$currentUserId = (int) $_SESSION['user_id'];

try {
    $pdo = getDatabaseConnection();
    ensureUserSchema($pdo);

    $accountStatement = $pdo->prepare('SELECT username, role FROM barber_users WHERE id = :user_id');
    $accountStatement->execute(['user_id' => $currentUserId]);
    $account = $accountStatement->fetch();

    if ($account === false) {
        session_unset();
        session_destroy();
        header('Location: ../login.php');
        exit;
    }

    $_SESSION['username'] = $account['username'];
    $_SESSION['role'] = $account['role'];
    $isCompany = $account['role'] === 'company';

    if (!$isCompany) {
        http_response_code(403);
        $pageError = 'This account does not have company access.';
    } else {
        // Handle role change (promote/demote)
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $actionInput = $_POST['action'] ?? '';
            $targetUserIdInput = $_POST['target_user_id'] ?? '';
            $csrfInput = $_POST['csrf_token'] ?? '';

            $csrfTokenFromRequest = is_string($csrfInput) ? $csrfInput : '';
            if ($sessionToken = (string) ($_SESSION['csrf_token'] ?? '')) {
                if ($sessionToken === '' || !hash_equals($sessionToken, $csrfTokenFromRequest)) {
                    $pageError = 'Invalid CSRF token.';
                } elseif (!in_array($actionInput, ['promote', 'demote'], true)) {
                    $pageError = 'That request could not be completed.';
                } elseif (!is_string($targetUserIdInput) || !preg_match('/\A\d+\z/', $targetUserIdInput)) {
                    $pageError = 'Invalid user selection.';
                } else {
                    $targetUserId = (int) $targetUserIdInput;
                    if ($targetUserId === $currentUserId) {
                        $pageError = 'You cannot change your own role.';
                    } else {
                        $newRole = $actionInput === 'promote' ? 'company' : 'customer';
                        $statement = $pdo->prepare(
                            'UPDATE barber_users SET role = :role WHERE id = :id AND id <> :current_id'
                        );
                        $statement->execute([
                            'role' => $newRole,
                            'id' => $targetUserId,
                            'current_id' => $currentUserId,
                        ]);
                        if ($statement->rowCount() === 0) {
                            $pageError = 'User not found or could not be updated.';
                        } else {
                            $pageMessage = 'User role updated.';
                            unset($_SESSION['csrf_token']);
                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        }
                    }
                }
            }
        }

        $listStatement = $pdo->query(
            'SELECT id, username, role, created_at
             FROM barber_users
             ORDER BY username ASC'
        );
        $users = $listStatement->fetchAll();
    }
} catch (PDOException $exception) {
    error_log('Company users database error: ' . $exception->getMessage());
    http_response_code(503);
    $pageError = 'Users are temporarily unavailable. Please try again shortly.';
} catch (RuntimeException $exception) {
    http_response_code(503);
    $pageError = $exception->getMessage();
}

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#080808">
    <title>Company users | Hair Studio Eswatini</title>
    <style>
        :root {
            color-scheme: dark;
            --ink: #fff;
            --muted: #bbb;
            --surface: #111;
            --surface-raised: #191919;
            --accent: #d4af37;
            --line: #383838;
            --page-width: 1120px;
        }
        * { box-sizing: border-box; }
        body {
            min-width: 320px;
            min-height: 100vh;
            margin: 0;
            background: #080808;
            color: var(--ink);
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }
        a { color: inherit; }
        .topbar { border-bottom: 1px solid var(--line); background: #0c0c0c; }
        .topbar-inner {
            width: min(var(--page-width), calc(100% - 2rem));
            min-height: 68px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }
        .brand { display: inline-flex; align-items: center; gap: .7rem; font-weight: 700; letter-spacing: .1em; text-decoration: none; text-transform: uppercase; }
        .brand-mark { display: grid; width: 2.4rem; height: 2.4rem; place-items: center; border: 1px solid var(--accent); border-radius: 50%; overflow: hidden; }
        .brand-mark img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .top-actions { display: flex; align-items: center; gap: 1rem; }
        .top-actions a { color: var(--muted); font-size: .86rem; text-decoration: none; }
        .top-actions a:hover { color: var(--accent); }
        .logout-form { margin: 0; }
        .logout-button {
            min-height: 44px;
            padding: .6rem .9rem;
            border: 1px solid var(--line);
            border-radius: .6rem;
            background: transparent;
            color: var(--ink);
            cursor: pointer;
            font: inherit;
        }
        .logout-button:hover { border-color: var(--accent); }
        :focus-visible { outline: 2px solid var(--accent); outline-offset: 3px; }
        main { width: min(var(--page-width), calc(100% - 2rem)); margin: 0 auto; padding: clamp(2.5rem, 6vw, 5rem) 0; }
        .eyebrow { color: var(--accent); font-size: .72rem; font-weight: 700; letter-spacing: .2em; text-transform: uppercase; }
        h1 { margin: .6rem 0 .4rem; font-family: Georgia, "Times New Roman", serif; font-size: clamp(2.4rem, 6vw, 4rem); font-weight: 400; line-height: 1.05; }
        .intro { max-width: 40rem; margin: 0; color: var(--muted); line-height: 1.65; }
        .nav-links { display: flex; gap: .75rem; margin: 1rem 0 2rem; flex-wrap: wrap; }
        .nav-links a {
            padding: .55rem .9rem;
            border: 1px solid var(--line);
            border-radius: .6rem;
            background: var(--surface);
            color: var(--muted);
            font-size: .86rem;
            text-decoration: none;
        }
        .nav-links a:hover { color: var(--accent); border-color: var(--accent); }
        .nav-links a.active { background: var(--accent); color: #080808; border-color: var(--accent); }
        .error { margin: 0 0 1.25rem; padding: .85rem 1rem; border: 1px solid #ffb6a7; border-radius: .65rem; background: #2a1715; color: #ffb6a7; font-size: .9rem; line-height: 1.5; }
        .message { margin: 0 0 1.25rem; padding: .85rem 1rem; border: 1px solid #315d43; border-radius: .65rem; background: #0e1b14; color: #a7e4ba; font-size: .9rem; line-height: 1.5; }
        .user-table { width: 100%; border-collapse: collapse; margin-top: 1.5rem; }
        .user-table th {
            text-align: left;
            padding: .8rem 1rem;
            border-bottom: 1px solid var(--line);
            color: #999;
            font-size: .75rem;
            font-weight: 700;
            letter-spacing: .1em;
            text-transform: uppercase;
        }
        .user-table td { padding: 1rem; border-bottom: 1px solid var(--line); font-size: .88rem; }
        .user-table tr:last-child td { border-bottom: none; }
        .role-badge {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            padding: .25rem .6rem;
            border: 1px solid #6d5824;
            border-radius: 999px;
            color: #f0d47a;
            font-size: .74rem;
            font-weight: 700;
            text-transform: capitalize;
        }
        .role-badge.company { border-color: #315d43; color: #a7e4ba; }
        .role-btn {
            min-height: 34px;
            padding: 0 .7rem;
            border: 1px solid var(--line);
            border-radius: .5rem;
            background: var(--surface);
            color: var(--ink);
            cursor: pointer;
            font: inherit;
            font-size: .8rem;
        }
        .role-btn:hover { border-color: var(--accent); color: var(--accent); }
        .role-btn:disabled { opacity: .5; cursor: not-allowed; }
        .self-note { color: #999; font-size: .78rem; }
        .empty-state { padding: 1.2rem; border: 1px solid var(--line); border-radius: .9rem; background: var(--surface); color: var(--muted); line-height: 1.6; }
        @media (max-width: 560px) {
            .topbar-inner { width: calc(100% - 1.5rem); min-height: 62px; }
            .brand { gap: .5rem; font-size: .75rem; }
            .brand-mark { width: 2.1rem; height: 2.1rem; }
            .top-actions { gap: .65rem; }
            .top-actions a { font-size: .76rem; }
            .logout-button { min-height: 42px; padding: .5rem .65rem; font-size: .78rem; }
            main { width: calc(100% - 1.5rem); padding-top: 2.5rem; }
        }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a class="brand" href="../index.php">
                <div class="brand-mark" aria-label="Hair Studio logo"><img src="../assets/hair-studio-logo.jpeg" alt=""></div>
                <span>Hair Studio · Company</span>
            </a>
            <div class="top-actions">
                <a href="../bookings.php">Bookings</a>
                <a href="../index.php">Salon site</a>
                <form class="logout-form" method="post" action="../index.php">
                    <input type="hidden" name="action" value="logout">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                    <button class="logout-button" type="submit">Log out</button>
                </form>
            </div>
        </div>
    </header>

    <main>
        <span class="eyebrow">Company dashboard</span>
        <h1>Users</h1>
        <p class="intro">Manage which accounts have company access to view guest bookings.</p>

        <nav class="nav-links">
            <a href="bookings.php">Bookings</a>
            <a href="users.php" class="active">Users</a>
        </nav>

        <?php if ($pageError !== ''): ?>
            <p class="error" role="alert"><?= $escape($pageError) ?></p>
        <?php endif; ?>
        <?php if ($pageMessage !== ''): ?>
            <p class="message"><?= $escape($pageMessage) ?></p>
        <?php endif; ?>

        <?php if (!$isCompany): ?>
            <p class="notice" role="alert"><?= $escape($pageError) ?></p>
        <?php elseif ($users === []): ?>
            <p class="empty-state">No users found.</p>
        <?php else: ?>
            <table class="user-table">
                <thead>
                    <tr>
                        <th>Username</th>
                        <th>Role</th>
                        <th>Joined</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <?php
                        $isSelf = $user['id'] === $currentUserId;
                        $canChange = !$isSelf;
                        $promote = $user['role'] !== 'company';
                        $actionLabel = $promote ? 'Make company' : 'Remove company';
                        $actionAction = $promote ? 'promote' : 'demote';
                        $joined = DateTimeImmutable::createFromFormat(
                            'Y-m-d H:i:s',
                            $user['created_at'],
                            new DateTimeZone('Africa/Mbabane')
                        );
                        ?>
                        <tr>
                            <td><?= $escape($user['username']) ?><?= $isSelf ? ' <span class="self-note">(you)</span>' : '' ?></td>
                            <td><span class="role-badge <?= $user['role'] ?>"><?= $escape($user['role']) ?></span></td>
                            <td><?= $joined === false ? $escape($user['created_at']) : $escape($joined->format('j F Y')) ?></td>
                            <td>
                                <?php if ($canChange): ?>
                                    <form method="post" action="" style="display:inline;" onsubmit="return confirm('<?= $escape($actionLabel) ?> this user?');">
                                        <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                        <input type="hidden" name="action" value="<?= $escape($actionAction) ?>">
                                        <input type="hidden" name="target_user_id" value="<?= (int) $user['id'] ?>">
                                        <button class="role-btn" type="submit"><?= $escape($actionLabel) ?></button>
                                    </form>
                                <?php else: ?>
                                    <span class="role-btn" disabled title="You cannot change your own role."><?= $escape($actionLabel) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
</body>
</html>
