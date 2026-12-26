<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/database.php';
require_once dirname(__DIR__) . '/lib/booking_catalog.php';
require_once dirname(__DIR__) . '/lib/session.php';
startSecureSession();

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php?next=company%2Fbookings.php');
    exit;
}

$csrfToken = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$bookings = [];
$pageError = '';
$isCompany = false;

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
        $bookingStatement = $pdo->query(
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
                status,
                created_at
             FROM barber_bookings
             ORDER BY (appointment_date < CURRENT_DATE), appointment_date ASC, appointment_time ASC, created_at ASC"
        );
        $bookings = $bookingStatement->fetchAll();
    }
} catch (PDOException $exception) {
    error_log('Company bookings database error: ' . $exception->getMessage());
    http_response_code(503);
    $pageError = 'Bookings are temporarily unavailable. Please try again shortly.';
} catch (RuntimeException $exception) {
    http_response_code(503);
    $pageError = $exception->getMessage();
}

$barberNames = array_column(bookingBarbers(), 'name', 'id');
$pendingCount = count(array_filter(
    $bookings,
    static fn (array $booking): bool => $booking['status'] === 'pending'
));
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#080808">
    <title>Company bookings | Hair Studio Eswatini</title>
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
        .overview { display: flex; flex-wrap: wrap; align-items: center; gap: .65rem 1rem; margin: 1.7rem 0 2rem; }
        .metric { padding: .8rem 1rem; border: 1px solid var(--line); border-radius: .8rem; background: var(--surface); color: var(--muted); font-size: .83rem; }
        .metric strong { margin-right: .25rem; color: var(--ink); font-size: 1.2rem; }
        .booking-list { display: grid; gap: .9rem; }
        .booking-card { padding: clamp(1rem, 3vw, 1.4rem); border: 1px solid var(--line); border-radius: 1rem; background: var(--surface); }
        .booking-heading { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: .75rem; padding-bottom: .85rem; border-bottom: 1px solid var(--line); }
        .booking-reference { margin: 0; font-size: .92rem; font-weight: 700; letter-spacing: .04em; }
        .booking-date { margin: .35rem 0 0; color: var(--accent); font-size: .9rem; }
        .status { padding: .35rem .65rem; border: 1px solid #6d5824; border-radius: 999px; color: #f0d47a; font-size: .74rem; font-weight: 700; text-transform: capitalize; }
        .status-confirmed { border-color: #315d43; color: #a7e4ba; }
        .status-cancelled { border-color: #714044; color: #ffb7bd; }
        .notification-badge {
            display: inline-block;
            min-width: 20px;
            height: 20px;
            padding: 0 .5rem;
            border-radius: 10px;
            background: var(--accent);
            color: #080808;
            font-size: .7rem;
            font-weight: 800;
            text-align: center;
            line-height: 1;
            margin-left: .4rem;
        }
        .booking-details { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .95rem 1.5rem; margin-top: 1rem; }
        .detail-label { display: block; margin-bottom: .25rem; color: #999; font-size: .7rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; }
        .detail-value { overflow-wrap: anywhere; color: var(--ink); font-size: .88rem; line-height: 1.5; }
        .detail-value a { text-decoration-color: #777; text-underline-offset: 3px; }
        .notes { grid-column: 1 / -1; padding-top: .85rem; border-top: 1px solid var(--line); }
        .empty-state, .notice { padding: 1.2rem; border: 1px solid var(--line); border-radius: .9rem; background: var(--surface); color: var(--muted); line-height: 1.6; }
        .notice { border-color: #6d5824; color: var(--ink); }
        @media (max-width: 560px) {
            .topbar-inner { width: calc(100% - 1.5rem); min-height: 62px; }
            .brand { gap: .5rem; font-size: .75rem; }
            .brand-mark { width: 2.1rem; height: 2.1rem; }
            .top-actions { gap: .65rem; }
            .top-actions a { font-size: .76rem; }
            .logout-button { min-height: 42px; padding: .5rem .65rem; font-size: .78rem; }
            main { width: calc(100% - 1.5rem); padding-top: 2.5rem; }
            .booking-details { grid-template-columns: 1fr; gap: .8rem; }
            .notes { grid-column: auto; }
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
                <a href="bookings.php">Bookings<?= $pendingCount > 0 ? '<span class="notification-badge">' . $pendingCount . '</span>' : '' ?></a>
                <a href="availability.php">Availability</a>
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
        <h1>Bookings</h1>
        <p class="intro">Guest appointments and contact details are available here for authorized company accounts.</p>

        <?php if ($pageError !== ''): ?>
            <p class="notice" role="alert"><?= $escape($pageError) ?></p>
        <?php elseif ($isCompany): ?>
            <div class="overview" aria-label="Booking totals">
                <div class="metric"><strong><?= count($bookings) ?></strong> total bookings</div>
                <div class="metric"><strong><?= $pendingCount ?></strong> awaiting review</div>
            </div>

            <?php if ($bookings === []): ?>
                <p class="empty-state">No bookings yet. New guest appointments will appear here after they are submitted.</p>
            <?php else: ?>
                <section class="booking-list" aria-label="Guest bookings">
                    <?php foreach ($bookings as $booking): ?>
                        <?php
                        $serviceIds = json_decode($booking['service_ids'], true);
                        $serviceNames = [];
                        if (is_array($serviceIds)) {
                            foreach ($serviceIds as $serviceId) {
                                if (is_string($serviceId)) {
                                    $serviceNames[] = bookingServiceName($serviceId);
                                }
                            }
                        }
                        if ($serviceNames === []) {
                            $serviceNames[] = 'Service details unavailable';
                        }

                        $attendeeStatement = $pdo->prepare(
                            'SELECT service_id, customer_name, customer_phone, customer_notes
                             FROM barber_booking_attendees
                             WHERE booking_id = :booking_id
                             ORDER BY id ASC'
                        );
                        $attendeeStatement->execute(['booking_id' => (int) $booking['id']]);
                        $attendees = $attendeeStatement->fetchAll();
                        $appointmentDate = DateTimeImmutable::createFromFormat(
                            '!Y-m-d',
                            $booking['appointment_date'],
                            new DateTimeZone('Africa/Mbabane')
                        );
                        $statusClass = match ($booking['status']) {
                            'confirmed' => ' status-confirmed',
                            'cancelled' => ' status-cancelled',
                            default => '',
                        };
                        ?>
                        <article class="booking-card">
                            <div class="booking-heading">
                                <div>
                                    <p class="booking-reference">Reference: <?= $escape($booking['reference']) ?></p>
                                    <p class="booking-date">
                                        <?= $appointmentDate === false ? $escape($booking['appointment_date']) : $escape($appointmentDate->format('l, j F Y')) ?>
                                        · <?= $escape($booking['appointment_time']) ?>
                                    </p>
                                </div>
                                <span class="status<?= $statusClass ?>"><?= $escape($booking['status']) ?></span>
                            </div>
                            <div class="booking-details">
                                <div class="attendees">
                                    <span class="detail-label">Attendees</span>
                                    <div class="detail-value">
                                        <?php foreach ($attendees as $attendee): ?>
                                            <div style="margin-bottom: .4rem;">
                                                <strong><?= $escape($attendee['customer_name']) ?></strong>
                                                <span style="color: var(--muted); font-size: .78rem;"> · <?= $escape($attendee['customer_phone']) ?></span>
                                                <br>
                                                <span style="color: var(--accent); font-size: .78rem;"><?= $escape(bookingServiceName($attendee['service_id'])) ?></span>
                                                <?php if ($attendee['customer_notes'] !== ''): ?>
                                                    <br>
                                                    <span style="color: var(--muted); font-size: .75rem;">Notes: <?= nl2br($escape($attendee['customer_notes']), false) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                        <?php if ($attendees === []): ?>
                                            <span style="color: var(--muted);"><?= $escape($booking['customer_name']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div>
                                    <span class="detail-label">Services</span>
                                    <div class="detail-value"><?= $escape(implode(', ', $serviceNames)) ?></div>
                                </div>
                                <div>
                                    <span class="detail-label">Barber</span>
                                    <div class="detail-value"><?= $escape($barberNames[$booking['barber_id']] ?? $booking['barber_id']) ?></div>
                                </div>
                                <div>
                                    <span class="detail-label">Duration</span>
                                    <div class="detail-value"><?= (int) $booking['duration_minutes'] ?> minutes</div>
                                </div>
                                <div>
                                    <span class="detail-label">Total</span>
                                    <div class="detail-value">E <?= number_format((int) $booking['total_amount']) ?></div>
                                </div>
                                <?php if ($booking['customer_notes'] !== ''): ?>
                                    <div class="notes">
                                        <span class="detail-label">Guest notes</span>
                                        <div class="detail-value"><?= nl2br($escape($booking['customer_notes']), false) ?></div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</body>
</html>
