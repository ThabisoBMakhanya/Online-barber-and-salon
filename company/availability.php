<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/database.php';
require_once dirname(__DIR__) . '/lib/booking_catalog.php';
require_once dirname(__DIR__) . '/lib/session.php';
startSecureSession();

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php?next=company%2Favailability.php');
    exit;
}

$csrfToken = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$allBarbers = array_filter(bookingBarbers(), static fn (array $b): bool => $b['id'] !== 'any');
$timeSlots = bookingTimeSlots();
$pageError = '';
$pageMessage = '';
$isCompany = false;
$selectedBarberIds = [];
$weekStart = null;
$weekEnd = null;
$bookingsByKey = [];
$weekBookings = [];
$weekStats = ['total' => 0, 'pending' => 0, 'confirmed' => 0, 'cancelled' => 0];

try {
    $pdo = getDatabaseConnection();
    ensureUserSchema($pdo);

    $accountStatement = $pdo->prepare('SELECT username, role FROM barber_users WHERE id = :user_id');
    $accountStatement->execute(['user_id' => (int) $_SESSION['user_id']]);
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
        ensureBookingSchema($pdo);
        ensureAttendeeSchema($pdo);

        // Week selection
        $weekInput = $_GET['week'] ?? '';
        if ($weekInput === '' || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $weekInput)) {
            $weekStart = new DateTimeImmutable('Monday this week', new DateTimeZone('Africa/Mbabane'));
        } else {
            $weekStart = DateTimeImmutable::createFromFormat('!Y-m-d', $weekInput, new DateTimeZone('Africa/Mbabane'));
            if ($weekStart === false || $weekStart->format('N') !== '1') {
                $weekStart = new DateTimeImmutable('Monday this week', new DateTimeZone('Africa/Mbabane'));
            }
        }
        $weekEnd = (clone $weekStart)->modify('+6 days');

        // Selected barbers filter (default: all selected)
        $rawSelected = $_GET['barbers'] ?? [];
        if (!is_array($rawSelected)) {
            $rawSelected = [$rawSelected];
        }
        $selectedBarberIds = array_values(array_filter($rawSelected, static fn ($v): bool => is_string($v) && $v !== ''));
        if ($selectedBarberIds === []) {
            $selectedBarberIds = array_column($allBarbers, 'id');
        }

        // Handle confirm / cancel actions
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $actionInput = $_POST['action'] ?? '';
            $bookingIdInput = $_POST['booking_id'] ?? '';
            $csrfInput = $_POST['csrf_token'] ?? '';

            if (!hash_equals((string) ($_SESSION['csrf_token'] ?? ''), (string) $csrfInput)) {
                $pageError = 'Invalid CSRF token.';
            } elseif (!in_array($actionInput, ['confirm', 'cancel'], true)) {
                $pageError = 'Invalid action.';
            } elseif (!is_string($bookingIdInput) || !preg_match('/\A\d+\z/', $bookingIdInput)) {
                $pageError = 'Invalid booking selection.';
            } else {
                $bookingId = (int) $bookingIdInput;
                $newStatus = $actionInput === 'confirm' ? 'confirmed' : 'cancelled';

                $checkStatement = $pdo->prepare('SELECT id, status FROM barber_bookings WHERE id = :id');
                $checkStatement->execute(['id' => $bookingId]);
                $existing = $checkStatement->fetch();

                if ($existing === false) {
                    $pageError = 'Booking not found.';
                } elseif ($existing['status'] !== 'pending') {
                    $pageError = 'Booking is already ' . $existing['status'] . '.';
                } else {
                    $updateStatement = $pdo->prepare('UPDATE barber_bookings SET status = :status WHERE id = :id');
                    $updateStatement->execute(['status' => $newStatus, 'id' => $bookingId]);
                    $pageMessage = 'Booking #' . $bookingId . ' ' . $newStatus . '.';
                    unset($_SESSION['csrf_token']);
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                }
            }
        }

        // Load bookings for the week
        $startDate = $weekStart->format('Y-m-d');
        $endDate = $weekEnd->format('Y-m-d');

        $bookingStatement = $pdo->prepare(
            "SELECT
                id,
                reference,
                service_ids::text AS service_ids,
                barber_id,
                appointment_date::text AS appointment_date,
                TO_CHAR(appointment_time, 'HH24:MI') AS appointment_time,
                duration_minutes,
                total_amount,
                customer_name,
                customer_phone,
                customer_notes,
                status
             FROM barber_bookings
             WHERE appointment_date BETWEEN :start_date AND :end_date
               AND status <> 'cancelled'
             ORDER BY appointment_date ASC, appointment_time ASC, created_at ASC"
        );
        $bookingStatement->execute(['start_date' => $startDate, 'end_date' => $endDate]);
        $weekBookings = $bookingStatement->fetchAll();

        // Calculate stats
        foreach ($weekBookings as $booking) {
            $weekStats[$booking['status']] = ($weekStats[$booking['status']] ?? 0) + 1;
        }

        $cancelledStatement = $pdo->prepare(
            "SELECT COUNT(*)
             FROM barber_bookings
             WHERE appointment_date BETWEEN :start_date AND :end_date
               AND status = 'cancelled'"
        );
        $cancelledStatement->execute(['start_date' => $startDate, 'end_date' => $endDate]);
        $weekStats['cancelled'] = (int) $cancelledStatement->fetchColumn();
        $weekStats['total'] = $weekStats['pending'] + $weekStats['confirmed'] + $weekStats['cancelled'];

        // Index bookings by barber_id|date|time
        foreach ($weekBookings as $booking) {
            $key = $booking['barber_id'] . '|' . $booking['appointment_date'] . '|' . $booking['appointment_time'];
            if (!isset($bookingsByKey[$key])) {
                $bookingsByKey[$key] = [];
            }
            $bookingsByKey[$key][] = $booking;
        }
    }
} catch (PDOException $exception) {
    error_log('Company availability database error: ' . $exception->getMessage());
    http_response_code(503);
    $pageError = 'Availability is temporarily unavailable. Please try again shortly.';
} catch (RuntimeException $exception) {
    http_response_code(503);
    $pageError = $exception->getMessage();
}

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$prevWeek = (clone $weekStart)->modify('-7 days')->format('Y-m-d');
$nextWeek = (clone $weekStart)->modify('+7 days')->format('Y-m-d');
$weekLabel = $weekStart->format('M j') . ' – ' . $weekEnd->format('M j, Y');

$barberNames = array_column(bookingBarbers(), 'name', 'id');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#080808">
    <title>Availability | Hair Studio Eswatini · Company</title>
    <style>
        :root {
            color-scheme: dark;
            --ink: #ffffff;
            --muted: #c4c4c4;
            --surface: #111111;
            --surface-raised: #191919;
            --accent: #d4af37;
            --line: #4a3b1a;
            --page-width: 1120px;
            --success: #315d43;
            --success-glow: #4a7c59;
            --danger: #714044;
            --danger-glow: #8c5458;
            --warning: #6d5824;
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
        .topbar { border-bottom: 1px solid rgb(255 255 255 / 8%); background: rgb(0 0 0 / 92%); backdrop-filter: blur(12px); position: sticky; top: 0; z-index: 100; }
        .topbar-inner {
            width: min(var(--page-width), calc(100% - 2rem));
            min-height: 64px;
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
        .top-actions a:hover { color: var(--ink); }
        .top-actions a.active { color: var(--accent); }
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
        .logout-button:hover { border-color: var(--accent); color: var(--accent); }
        :focus-visible { outline: 2px solid var(--accent); outline-offset: 3px; }
        main { width: min(var(--page-width), calc(100% - 2rem)); margin: 0 auto; padding: clamp(2rem, 5vw, 3rem) 0; }
        .eyebrow { color: var(--accent); font-size: .72rem; font-weight: 700; letter-spacing: .2em; text-transform: uppercase; margin: 0 0 .5rem; }
        h1 { margin: 0 0 .5rem; font-family: Georgia, "Times New Roman", serif; font-size: clamp(2.4rem, 6vw, 4rem); font-weight: 400; line-height: 1.05; }
        .intro { max-width: 44rem; margin: 0 0 1.5rem; color: var(--muted); line-height: 1.65; font-size: .92rem; }
        .nav-links { display: flex; gap: .75rem; margin: 0 0 1.75rem; flex-wrap: wrap; }
        .nav-links a {
            padding: .55rem .9rem;
            border: 1px solid var(--line);
            border-radius: .6rem;
            background: var(--surface);
            color: var(--muted);
            font-size: .86rem;
            text-decoration: none;
            transition: all .16s ease;
        }
        .nav-links a:hover { color: var(--ink); border-color: var(--accent); }
        .nav-links a.active { background: var(--accent); color: #080808; border-color: var(--accent); }
        .notification-badge {
            display: inline-block;
            min-width: 22px;
            height: 22px;
            padding: 0 .55rem;
            border-radius: 11px;
            background: var(--accent);
            color: #080808;
            font-size: .72rem;
            font-weight: 800;
            text-align: center;
            line-height: 1;
            margin-left: .4rem;
        }
        .error { margin: 0 0 1.25rem; padding: .85rem 1rem; border: 1px solid #ffb6a7; border-radius: .65rem; background: #2a1715; color: #ffb6a7; font-size: .9rem; line-height: 1.5; }
        .message { margin: 0 0 1.25rem; padding: .85rem 1rem; border: 1px solid var(--success); border-radius: .65rem; background: #0e1b14; color: #a7e4ba; font-size: .9rem; line-height: 1.5; }
        .stats-row { display: flex; gap: 1rem; margin-bottom: 1.75rem; flex-wrap: wrap; }
        .stat-card {
            flex: 1;
            min-width: 140px;
            padding: 1rem 1.25rem;
            border: 1px solid var(--line);
            border-radius: .9rem;
            background: var(--surface);
            display: flex;
            flex-direction: column;
            gap: .25rem;
        }
        .stat-card.total { border-color: var(--line); }
        .stat-card.pending { border-color: var(--warning); }
        .stat-card.confirmed { border-color: var(--success); }
        .stat-card.cancelled { border-color: var(--danger); }
        .stat-label { font-size: .72rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--muted); }
        .stat-value { font-family: Georgia, serif; font-size: 1.75rem; font-weight: 400; color: var(--ink); }
        .stat-card.pending .stat-value { color: #f0d47a; }
        .stat-card.confirmed .stat-value { color: #a7e4ba; }
        .stat-card.cancelled .stat-value { color: #ffb7bd; }
        .week-controls { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1rem; flex-wrap: wrap; }
        .week-label { font-size: 1.1rem; font-weight: 700; color: var(--ink); white-space: nowrap; font-family: Georgia, serif; }
        .week-nav { display: flex; gap: .5rem; }
        .week-nav button {
            min-height: 44px;
            padding: .6rem 1rem;
            border: 1px solid var(--line);
            border-radius: .6rem;
            background: var(--surface);
            color: var(--ink);
            cursor: pointer;
            font: inherit;
            font-size: .86rem;
        }
        .week-nav button:hover { border-color: var(--accent); color: var(--accent); }
        .barber-filters { display: flex; gap: .5rem; flex-wrap: wrap; margin-bottom: 1.5rem; }
        .barber-filter {
            display: inline-flex;
            align-items: center;
            gap: .4rem;
            padding: .45rem .8rem;
            border: 1px solid var(--line);
            border-radius: .6rem;
            background: var(--surface);
            color: var(--muted);
            font-size: .82rem;
            cursor: pointer;
            text-decoration: none;
            transition: all .16s ease;
        }
        .barber-filter input { margin: 0; accent-color: var(--accent); }
        .barber-filter:hover { border-color: var(--accent); color: var(--ink); }
        .barber-filter.active { border-color: var(--accent); color: var(--accent); background: #1d190d; }
        .availability-grid { width: 100%; border-collapse: separate; border-spacing: 0 0; margin-top: 1rem; font-size: .76rem; }
        .availability-grid th,
        .availability-grid td {
            border: 1px solid var(--line);
            padding: .4rem .25rem;
            text-align: center;
            vertical-align: middle;
        }
        .availability-grid th {
            background: var(--surface-raised);
            color: #999;
            font-size: .68rem;
            font-weight: 700;
            letter-spacing .1em;
            text-transform: uppercase;
            position: sticky;
            top: 0;
            z-index: 2;
            height: 44px;
        }
        .availability-grid th.time-col,
        .availability-grid td.time-col {
            position: sticky;
            left: 0;
            z-index: 3;
            background: var(--surface);
            border-right: 2px solid var(--line);
            font-weight: 700;
            color: var(--accent);
        }
        .availability-grid td { height: 64px; position: relative; }
        .slot-cell { position: relative; min-height: 100%; display: flex; flex-direction: column; gap: .2rem; padding: .25rem; }
        .slot-empty { background: #0f1711; border-color: #315d43; }
        .slot-empty:hover { background: #161f19; border-color: var(--success-glow); }
        .slot-pending { background: #1a1405; border-color: var(--warning); }
        .slot-pending:hover { background: #241e0a; border-color: #d4af37; }
        .slot-confirmed { background: #0d1712; border-color: var(--success); }
        .slot-confirmed:hover { background: #14241e; border-color: var(--success-glow); }
        .slot-cancelled { background: #1a0f10; border-color: var(--danger); opacity: .7; }
        .slot-cancelled:hover { border-color: var(--danger-glow); }
        .date-header { font-size: .62rem; color: #888; margin-bottom: .1rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; }
        .booking-card { background: inherit; border-radius: .5rem; padding: .35rem; display: flex; flex-direction: column; gap: .15rem; }
        .booking-card .booking-name { font-weight: 800; color: var(--ink); font-size: .78rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .booking-card .booking-service { color: var(--accent); font-size: .7rem; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .booking-card .booking-phone { color: #999; font-size: .64rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .booking-card .booking-ref { font-size: .62rem; color: #666; font-family: ui-monospace, SFMono-Regular, monospace; }
        .booking-card .booking-duration { font-size: .62rem; color: #666; font-family: ui-monospace, SFMono-Regular, monospace; }
        .booking-card .booking-total { font-size: .68rem; font-weight: 700; color: var(--accent); white-space: nowrap; }
        .booking-card .booking-notes { font-size: .62rem; color: #888; font-style: italic; max-height: 2.5em; overflow: hidden; text-overflow: ellipsis; }
        .status-badge { display: inline-block; padding: .08rem .45rem; border-radius: .35rem; font-size: .62rem; font-weight: 800; text-transform: uppercase; margin-top: .15rem; }
        .status-pending { background: rgba(109, 88, 36, .2); color: #f0d47a; border: 1px solid rgba(109, 88, 36, .4); }
        .status-confirmed { background: rgba(49, 93, 67, .2); color: #a7e4ba; border: 1px solid rgba(49, 93, 67, .4); }
        .status-cancelled { background: rgba(113, 64, 68, .2); color: #ffb7bd; border: 1px solid rgba(113, 64, 68, .4); }
        .slot-actions { margin-top: .25rem; display: flex; gap: .2rem; flex-wrap: wrap; justify-content: center; }
        .slot-actions button {
            padding: .18rem .4rem;
            border: 1px solid var(--line);
            border-radius: .35rem;
            background: transparent;
            color: var(--muted);
            cursor: pointer;
            font: inherit;
            font-size: .64rem;
            line-height: 1.2;
            transition: all .16s ease;
        }
        .slot-actions button.confirm { border-color: var(--success); color: #a7e4ba; }
        .slot-actions button.confirm:hover { background: var(--success); color: #06160d; }
        .slot-actions button.cancel { border-color: var(--danger); color: #ffb7bd; }
        .slot-actions button.cancel:hover { background: var(--danger); color: #060a0b; }
        .slot-actions button.book { border-color: var(--accent); color: var(--accent); }
        .slot-actions button.book:hover { background: var(--accent); color: #080808; }
        .empty-state { padding: 2.5rem 2rem; border: 1px solid var(--line); border-radius: 1rem; background: var(--surface); color: var(--muted); text-align: center; line-height: 1.7; }
        .empty-state strong { color: var(--ink); }
        .no-bookings { border-color: var(--line); }
        @media (max-width: 768px) {
            .topbar-inner { width: calc(100% - 1.5rem); }
            main { width: calc(100% - 1.5rem); padding-top: 2rem; }
            .stats-row { flex-direction: column; }
            .stat-card { min-width: auto; }
            .availability-grid { font-size: .65rem; }
            .availability-grid th,
            .availability-grid td { padding: .3rem .1rem; }
            .slot-actions button { padding: .12rem .3rem; font-size: .6rem; }
            .week-label { font-size: .95rem; text-align: center; }
            .week-nav { order: 3; width: 100%; justify-content: center; margin-top: .5rem; }
            .booking-card .booking-name { font-size: .72rem; }
            .booking-card .booking-service { font-size: .66rem; }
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
                <a href="bookings.php">Bookings<?= $weekStats['pending'] > 0 ? '<span class="notification-badge">' . $weekStats['pending'] . '</span>' : '' ?></a>
                <a href="availability.php" class="active">Availability</a>
                <a href="users.php">Users</a>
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
        <h1>Availability</h1>
        <p class="intro">View the week at a glance. Confirm pending bookings or cancel appointments directly from the grid.</p>

        <nav class="nav-links">
            <a href="bookings.php">All Bookings<?= $weekStats['pending'] > 0 ? '<span class="notification-badge">' . $weekStats['pending'] . '</span>' : '' ?></a>
            <a href="availability.php" class="active">Availability Grid</a>
            <a href="users.php">Users</a>
        </nav>

        <?php if ($pageError !== ''): ?>
            <p class="error" role="alert"><?= $escape($pageError) ?></p>
        <?php endif; ?>
        <?php if ($pageMessage !== ''): ?>
            <p class="message"><?= $escape($pageMessage) ?></p>
        <?php endif; ?>

        <?php if (!$isCompany): ?>
            <p class="empty-state">This account does not have company access.</p>
        <?php else: ?>
            <div class="stats-row">
                <div class="stat-card total">
                    <span class="stat-label">Bookings this week</span>
                    <span class="stat-value"><?= $weekStats['total'] ?></span>
                </div>
                <div class="stat-card pending">
                    <span class="stat-label">Awaiting review</span>
                    <span class="stat-value"><?= $weekStats['pending'] ?></span>
                </div>
                <div class="stat-card confirmed">
                    <span class="stat-label">Confirmed</span>
                    <span class="stat-value"><?= $weekStats['confirmed'] ?></span>
                </div>
                <div class="stat-card cancelled">
                    <span class="stat-label">Cancelled</span>
                    <span class="stat-value"><?= $weekStats['cancelled'] ?></span>
                </div>
            </div>

            <div class="week-controls">
                <div style="display:flex;align-items:center;gap:.75rem;">
                    <a href="?week=<?= $escape($prevWeek) ?>&<?= http_build_query(array_fill_keys($selectedBarberIds, '1')) ?>" style="text-decoration:none;">
                        <button type="button" style="border:none;background:none;color:var(--muted);cursor:pointer;font:inherit;">&larr; Prev week</button>
                    </a>
                    <span class="week-label"><?= $escape($weekLabel) ?></span>
                    <a href="?week=<?= $escape($nextWeek) ?>&<?= http_build_query(array_fill_keys($selectedBarberIds, '1')) ?>" style="text-decoration:none;">
                        <button type="button" style="border:none;background:none;color:var(--muted);cursor:pointer;font:inherit;">Next week &rarr;</button>
                    </a>
                </div>
            </div>

            <form method="get" action="availability.php">
                <input type="hidden" name="week" value="<?= $escape($weekStart->format('Y-m-d')) ?>">
                <div class="barber-filters">
                    <?php foreach ($allBarbers as $barber): ?>
                        <label class="barber-filter<?= in_array($barber['id'], $selectedBarberIds, true) ? ' active' : '' ?>">
                            <input type="checkbox" name="barbers[]" value="<?= $escape($barber['id']) ?>" <?= in_array($barber['id'], $selectedBarberIds, true) ? 'checked' : '' ?> onchange="this.form.submit()">
                            <?= $escape($barber['name']) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </form>

            <?php if ($selectedBarberIds === []): ?>
                <p class="empty-state">Select at least one barber to view availability.</p>
            <?php else: ?>
                <table class="availability-grid">
                    <thead>
                        <tr>
                            <th class="time-col">Time</th>
                            <?php foreach ($selectedBarberIds as $barberId): ?>
                                <th><?= $escape($barberNames[$barberId] ?? $barberId) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($timeSlots as $slotTime): ?>
                            <tr>
                                <td class="time-col"><?= $escape($slotTime) ?></td>
                                <?php foreach ($selectedBarberIds as $barberId): ?>
                                    <td>
                                        <?php
                                        $currentDay = (clone $weekStart);
                                        for ($dayOffset = 0; $dayOffset < 7; $dayOffset++):
                                            $dateKey = $currentDay->format('Y-m-d');
                                            $cellKey = $barberId . '|' . $dateKey . '|' . $slotTime;
                                            $cellBookings = $bookingsByKey[$cellKey] ?? [];
                                            ?>
                                            <div class="slot-cell slot-<?= $cellBookings === [] ? 'empty' : $cellBookings[0]['status'] ?>">
                                                <?php if ($cellBookings === []): ?>
                                                    <span class="date-header"><?= $escape($dateKey) ?></span>
                                                    <span class="booking-tag">Free</span>
                                                    <button class="slot-actions button book" type="button" onclick="location.href='../booking.php'">Book</button>
                                                <?php else: ?>
                                                    <?php foreach ($cellBookings as $booking): ?>
                                                        <?php
                                                        $bookingServiceIds = json_decode((string) $booking['service_ids'], true);
                                                        $bookingServiceNames = [];
                                                        if (is_array($bookingServiceIds)) {
                                                            foreach ($bookingServiceIds as $bookingServiceId) {
                                                                if (is_string($bookingServiceId)) {
                                                                    $bookingServiceNames[] = bookingServiceName($bookingServiceId);
                                                                }
                                                            }
                                                        }
                                                        ?>
                                                        <span class="date-header"><?= $escape($dateKey) ?></span>
                                                        <div class="booking-card">
                                                            <span class="booking-name"><?= $escape($booking['customer_name']) ?></span>
                                                            <span class="booking-service"><?= $escape($bookingServiceNames !== [] ? implode(', ', $bookingServiceNames) : 'Service') ?></span>
                                                            <span class="booking-phone"><?= $escape($booking['customer_phone']) ?></span>
                                                            <span class="booking-ref">Ref: <?= $escape($booking['reference']) ?></span>
                                                            <span class="booking-duration"><?= (int) $booking['duration_minutes'] ?> min</span>
                                                            <span class="booking-total">E <?= number_format((int) $booking['total_amount']) ?></span>
                                                            <?php if ($booking['customer_notes'] !== ''): ?>
                                                                <span class="booking-notes"><?= nl2br($escape($booking['customer_notes']), false) ?></span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <span class="status-badge status-<?= $escape($booking['status']) ?>"><?= $escape($booking['status']) ?></span>
                                                        <div class="slot-actions">
                                                            <?php if ($booking['status'] === 'pending'): ?>
                                                                <form method="post" action="" style="margin:0;display:inline;">
                                                                    <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                                                    <input type="hidden" name="action" value="confirm">
                                                                    <input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>">
                                                                    <button class="confirm" type="submit" onclick="return confirm('Confirm this booking?')">Confirm</button>
                                                                </form>
                                                            <?php endif; ?>
                                                            <form method="post" action="" style="margin:0;display:inline;">
                                                                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                                                                <input type="hidden" name="action" value="cancel">
                                                                <input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>">
                                                                <button class="cancel" type="submit" onclick="return confirm('Cancel this booking?')">Cancel</button>
                                                            </form>
                                                        </div>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </div>
                                            <?php
                                            $currentDay = $currentDay->modify('+1 day');
                                        endfor;
                                        ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <?php if ($weekBookings === []): ?>
                    <p class="empty-state no-bookings">No bookings for this week. New guest appointments will appear here after they are submitted.</p>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>
