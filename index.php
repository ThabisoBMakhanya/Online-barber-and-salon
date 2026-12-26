<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/session.php';
require_once __DIR__ . '/lib/database.php';
require_once __DIR__ . '/lib/booking_catalog.php';
startSecureSession();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'logout'
) {
    $csrfToken = (string) ($_POST['csrf_token'] ?? '');
    $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');

    if ($sessionToken === '' || !hash_equals($sessionToken, $csrfToken)) {
        http_response_code(400);
        exit('Your session expired. Please sign in again.');
    }

    session_unset();
    session_destroy();
    header('Location: login.php');
    exit;
}

$csrfToken = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$username = htmlspecialchars(
    (string) ($_SESSION['username'] ?? 'there'),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);

// Fetch upcoming appointments for the logged-in customer
$upcomingAppointments = [];
try {
    $pdo = getDatabaseConnection();
    ensureBookingSchema($pdo);
    $statement = $pdo->prepare(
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
         WHERE customer_name = :customer_name
           AND appointment_date >= CURRENT_DATE
           AND status <> 'cancelled'
         ORDER BY appointment_date ASC, appointment_time ASC
         LIMIT 5"
    );
    $statement->execute(['customer_name' => $username]);
    $upcomingAppointments = $statement->fetchAll();
} catch (PDOException | RuntimeException $exception) {
    error_log('Upcoming appointments fetch error: ' . $exception->getMessage());
}

$barbersById = [];
foreach (bookingBarbers() as $barber) {
    $barbersById[$barber['id']] = $barber;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#080808">
    <meta name="description" content="Hair Studio Eswatini — professional barbershop at Cooper Centre, Unit 30, Sozisa Road, Mbabane. Fade haircuts, plain cuts, black dye, hair treatments, dreadlocks planting, manicure + nail polish, kids' cuts and more since 2020.">
    <title>Hair Studio Eswatini | Barber &amp; Salon · Cooper Centre, Mbabane</title>
    <style>
        :root {
            color-scheme: dark;
            --ink: #ffffff;
            --muted: #c4c4c4;
            --surface: #111111;
            --accent: #d4af37;
            --line: #4a3b1a;
            --page-gutter: clamp(1rem, 7.62vw, 7.5rem);
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body {
            margin: 0;
            background: #080808;
            color: var(--ink);
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }
        a { color: inherit; }
        .shell { width: min(1120px, calc(100% - var(--page-gutter) - var(--page-gutter))); margin: 0 auto; }
        main .shell, footer .shell { margin-left: var(--page-gutter); margin-right: 0; }
        .navbar {
            position: sticky;
            z-index: 5;
            top: 0;
            border-bottom: 1px solid rgb(255 255 255 / 12%);
            background: rgb(0 0 0 / 94%);
            backdrop-filter: blur(14px);
        }
        .nav-inner { min-height: 64px; display: flex; align-items: center; justify-content: space-between; gap: 1.5rem; }
        .navbar .nav-inner { width: calc(100% - 3rem); max-width: none; }
        .nav-actions { display: flex; flex: 0 0 auto; align-items: center; gap: .5rem; }
        .nav-book-button {
            display: inline-flex;
            min-height: 44px;
            align-items: center;
            justify-content: center;
            padding: .6rem .85rem;
            border-radius: .5rem;
            background: var(--accent);
            color: #080808;
            font-size: .82rem;
            font-weight: 750;
            text-decoration: none;
            white-space: nowrap;
        }
        .nav-book-button:hover { background: #e5c65c; }
        .brand { display: flex; align-items: center; gap: .6rem; text-decoration: none; }
        .brand-logo {
            width: 2.5rem;
            height: 2.5rem;
            flex: 0 0 auto;
            border-radius: 50%;
            background: #000;
            object-fit: cover;
        }
        .brand-name { font-size: .8rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; white-space: nowrap; }
        .brand-suffix { display: inline; }
        .menu { position: relative; }
        .menu-button {
            display: flex;
            align-items: center;
            justify-content: center;
            min-width: 44px;
            min-height: 44px;
            padding: .55rem .7rem;
            border: 1px solid var(--line);
            border-radius: .5rem;
            color: var(--ink);
            cursor: pointer;
            font-size: .9rem;
            font-weight: 650;
            list-style: none;
        }
        .menu-button::-webkit-details-marker { display: none; }
        .menu-button:hover, .menu[open] .menu-button { border-color: var(--accent); color: var(--accent); }
        .menu-icon { display: grid; gap: 4px; }
        .menu-icon span { width: 16px; height: 2px; border-radius: 2px; background: currentColor; }
        .menu-dropdown {
            position: absolute;
            top: calc(100% + .6rem);
            right: 0;
            display: grid;
            width: min(250px, calc(100vw - 2rem));
            gap: .25rem;
            padding: .55rem;
            border: 1px solid var(--line);
            border-radius: .75rem;
            background: #111111;
            box-shadow: 0 12px 30px rgb(0 0 0 / 35%);
        }
        .menu-dropdown a {
            display: block;
            padding: .75rem .85rem;
            border-radius: .5rem;
            color: #f2f2f2;
            font-size: .9rem;
            text-decoration: none;
        }
        .menu-dropdown a:hover, .menu-dropdown a:focus-visible { background: #242424; color: var(--accent); }
        .menu-dropdown .book-link { background: var(--accent); color: #080808; font-weight: 700; }
        .menu-dropdown .book-link:hover { background: #e5c65c; color: #080808; }
        .menu-dropdown .logout-form { margin-top: .25rem; padding-top: .35rem; border-top: 1px solid var(--line); }
        .logout-button {
            width: 100%;
            padding: .65rem .85rem;
            border: 0;
            border-radius: .45rem;
            background: transparent;
            color: var(--ink);
            cursor: pointer;
            font: inherit;
            font-size: .85rem;
            text-align: left;
        }
        .logout-button:hover { border-color: var(--accent); color: var(--accent); }
        .hero {
            position: relative;
            isolation: isolate;
            overflow: hidden;
            min-height: min(704px, calc(100vh - 64px));
            display: grid;
            align-items: center;
            padding: 5rem 0;
            background:
                radial-gradient(ellipse at 75% 42%, rgb(212 175 55 / 12%), transparent 32%),
                linear-gradient(115deg, transparent 52%, rgb(0 0 0 / 50%));
        }
        .hero::before {
            position: absolute;
            z-index: 0;
            inset: 0;
            background: url("assets/hero-background.png") center / cover no-repeat;
            content: "";
            opacity: .5;
        }
        .hero-copy { position: relative; z-index: 1; max-width: 860px; }
        .eyebrow { color: var(--accent); font-size: .72rem; font-weight: 700; letter-spacing: .22em; text-transform: uppercase; }
        h1, h2 { font-family: Georgia, "Times New Roman", serif; font-weight: 400; }
        h1 { max-width: 14ch; margin: 1.1rem 0; font-size: clamp(3rem, 6.5vw, 6rem); line-height: .98; }
        .hero-copy p { max-width: 34rem; margin: 1.5rem 0 2rem; color: var(--muted); font-size: 1.05rem; line-height: 1.8; }
        .hero-contact { margin-top: 1.5rem; color: var(--muted); font-size: .88rem; line-height: 1.7; }
        .hero-contact a { color: var(--accent); text-decoration: none; }
        .hero-contact a:hover { text-decoration: underline; }
        .button-link { display: inline-flex; align-items: center; padding: .9rem 1.15rem; border-radius: .5rem; background: var(--accent); color: #080808; font-size: .9rem; font-weight: 750; text-decoration: none; }
        .button-link:hover { background: #e5c65c; }
        .welcome { margin-top: 2rem; color: var(--muted); font-size: .87rem; }
        .welcome strong { color: var(--ink); }
        .section { padding: 6rem 0; border-top: 1px solid rgb(255 255 255 / 12%); }
        .section h2 { margin: .8rem 0 1rem; font-size: clamp(2.4rem, 5vw, 4rem); }
        .section-intro { max-width: 38rem; color: var(--muted); line-height: 1.75; }
        .service-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem; margin-top: 2.5rem; }
        .service-card { min-height: 190px; padding: 1.5rem; border: 1px solid var(--line); border-radius: .75rem; background: var(--surface); }
        .service-number { color: var(--accent); font-family: Georgia, serif; font-size: 1.2rem; }
        .service-card h3 { margin: 1.2rem 0 .6rem; font-size: 1.05rem; }
        .service-card p { margin: 0; color: var(--muted); font-size: .88rem; line-height: 1.6; }
        .service-price { display: block; margin-top: .9rem; color: var(--accent); font-size: .8rem; font-weight: 700; letter-spacing: .04em; }
        .service-estimate { color: var(--muted); font-size: .68rem; font-weight: 650; letter-spacing: .08em; text-transform: uppercase; }
        .about-wrap, .appointment-wrap { display: grid; grid-template-columns: 1fr 1fr; align-items: center; gap: 3rem; }
        .about-panel { position: relative; min-height: 250px; overflow: hidden; border: 1px solid var(--line); border-radius: .75rem; background: var(--surface); }
        .about-panel img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; object-position: center 35%; }
        .appointment-card { padding: 2rem; border: 1px solid var(--line); border-radius: .75rem; background: var(--surface); }
        .appointment-card p { color: var(--muted); line-height: 1.75; }
        .contact-line { margin-top: 1.4rem; color: var(--accent); font-size: .9rem; }
        footer { padding: 1.5rem 0; border-top: 1px solid rgb(255 255 255 / 12%); color: var(--muted); font-size: .78rem; }
        @media (max-width: 900px) {
            .navbar .nav-inner { width: calc(100% - 2rem); }
            .service-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .about-wrap, .appointment-wrap { gap: 2rem; }
        }
        @media (max-width: 760px) {
            .nav-inner { min-height: 60px; gap: .75rem; padding: .5rem 0; }
            .brand-logo { width: 2.3rem; height: 2.3rem; }
            .brand-name { font-size: .72rem; }
            .nav-actions { gap: .35rem; }
            .nav-book-button { padding: .55rem .65rem; font-size: .75rem; }
            .hero { min-height: 570px; }
            .service-grid, .about-wrap, .appointment-wrap { grid-template-columns: 1fr; }
            .service-card { min-height: 155px; }
            .section { padding: 4.5rem 0; }
        }
        @media (max-width: 480px) {
            .brand-suffix { display: none; }
        }
        @media (max-width: 360px) {
            .brand-name { font-size: .68rem; letter-spacing: .08em; }
            .nav-book-button { padding: .5rem .55rem; font-size: .72rem; }
        }

        /* Upcoming appointments */
        .appointment-grid { display: grid; gap: 1rem; margin-top: 2rem; }
        .visit-card { padding: 1.5rem; border: 1px solid var(--line); border-radius: .75rem; background: var(--surface); }
        .apt-reference { grid-column: 1 / -1; font-size: .72rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--accent); margin-bottom: .5rem; border-bottom: 1px solid var(--line); padding-bottom: .5rem; }
        .apt-date { grid-column: 1 / -1; display: flex; gap: .5rem; align-items: baseline; margin-bottom: .75rem; }
        .apt-day { font-size: 1.1rem; font-weight: 700; color: var(--ink); }
        .apt-time { font-size: 1.1rem; color: var(--accent); font-weight: 700; }
        .apt-details { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: .75rem 1rem; }
        .apt-label { font-size: .68rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #888; }
        .apt-value { color: var(--ink); font-size: .92rem; }
        .apt-total { color: var(--accent); font-weight: 700; }
        .apt-status { font-size: .72rem; font-weight: 700; padding: .2rem .5rem; border-radius: .4rem; }
        .apt-status-pending { background: rgba(212, 175, 55, .1); color: var(--accent); border: 1px solid rgba(212, 175, 55, .2); }
        .apt-status-confirmed { background: rgba(49, 93, 67, .1); color: #a7e4ba; border: 1px solid rgba(49, 93, 67, .2); }
        .apt-status-cancelled { background: rgba(113, 64, 68, .1); color: #ffb7bd; border: 1px solid rgba(113, 64, 68, .2); }
        .apt-notes { grid-column: 1 / -1; margin-top: .5rem; padding-top: .5rem; border-top: 1px solid var(--line); }
        .apt-notes .apt-label { display: block; margin-bottom: .25rem; }

        /* Opening hours */
        .hours-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 1rem; margin-top: 2rem; }
        .hours-day { padding: 1rem; border: 1px solid var(--line); border-radius: .75rem; background: var(--surface); display: flex; flex-direction: column; gap: .25rem; }
        .hours-day span:first-child { font-size: .82rem; font-weight: 700; color: var(--muted); text-transform: uppercase; letter-spacing: .08em; }
        .hours-day span:last-child { font-size: 1rem; color: var(--ink); font-weight: 600; }
        .hours-note { margin-top: 1.25rem; color: #888; font-size: .78rem; line-height: 1.6; }

        /* Location */
        .location-wrap { display: grid; grid-template-columns: 1fr 320px; gap: 3rem; align-items: start; margin-top: 2rem; }
        .location-details { display: flex; flex-direction: column; gap: 1rem; }
        .location-item { display: flex; flex-direction: column; gap: .25rem; }
        .loc-label { font-size: .72rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #888; }
        .loc-value { color: var(--ink); font-size: .92rem; }
        .loc-value a { color: var(--accent); text-decoration: none; }
        .loc-value a:hover { text-decoration: underline; }
        .location-map { display: flex; flex-direction: column; gap: .75rem; }
        .map-placeholder { aspect-ratio: 4 / 3; border: 1px solid var(--line); border-radius: .75rem; background: var(--surface); display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .75rem; padding: 1.5rem; position: relative; text-align: center; text-decoration: none; }
        .map-placeholder:hover { border-color: var(--accent); }
        .map-pin { font-size: 3rem; line-height: 1; color: var(--accent); }
        .map-text { color: var(--muted); font-size: .92rem; }
        .map-link-hint { color: var(--accent); font-size: .72rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; }

        @media (max-width: 900px) {
            .location-wrap { grid-template-columns: 1fr; gap: 2rem; }
        }

        /* Footer */
        .footer-grid { display: grid; grid-template-columns: 1fr 2fr 1fr; gap: 2rem; margin-top: 2rem; padding-top: 2rem; border-top: 1px solid rgb(255 255 255 / 8%); }
        .footer-brand { display: flex; flex-direction: column; gap: .5rem; }
        .brand-mark { font-family: Georgia, serif; font-size: 1.5rem; color: var(--accent); border: 1px solid var(--accent); width: 3rem; height: 3rem; display: grid; place-items: center; border-radius: 50%; overflow: hidden; }
        .brand-mark img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .footer-name { font-size: 1.1rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; color: var(--ink); }
        .footer-info p { margin: .4rem 0; color: var(--muted); font-size: .85rem; line-height: 1.6; }
        .footer-info a { color: var(--accent); text-decoration: none; }
        .footer-info a:hover { text-decoration: underline; }
        .footer-note { font-size: .75rem; color: #888; line-height: 1.7; }
        .footer-note p { margin: .4rem 0; }

        @media (max-width: 768px) {
            .footer-grid { grid-template-columns: 1fr; gap: 1.5rem; text-align: center; }
        }
    </style>
</head>
<body>
    <header class="navbar">
        <div class="shell nav-inner">
            <a class="brand" href="#home" aria-label="Hair Studio Eswatini home">
                <img class="brand-logo" src="assets/hair-studio-logo.jpeg" alt="">
                <span class="brand-name">Hair Studio<span class="brand-suffix"> Eswatini</span></span>
            </a>
            <div class="nav-actions">
                <a class="nav-book-button" href="booking.php">Book Now</a>
                <details class="menu">
                    <summary class="menu-button" aria-label="Open site navigation">
                        <span class="menu-icon" aria-hidden="true"><span></span><span></span><span></span></span>
                    </summary>
                    <nav class="menu-dropdown" aria-label="Main navigation">
                        <a href="#home">Home</a>
                        <a href="#services">Services</a>
                        <a href="#about">About</a>
                        <a href="#hours">Hours</a>
                        <a href="#location">Location</a>
                        <?php if (($_SESSION['role'] ?? '') === 'company'): ?>
                            <a href="company/bookings.php">Company bookings</a>
                            <a href="company/availability.php">Availability</a>
                            <a href="company/users.php">Company users</a>
                        <?php endif; ?>
                        <a class="book-link" href="booking.php">Book Now</a>
                        <form class="logout-form" method="post" action="index.php">
                            <input type="hidden" name="action" value="logout">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                            <button class="logout-button" type="submit">Log out</button>
                        </form>
                    </nav>
                </details>
            </div>
        </div>
    </header>

    <main>
        <section class="hero" id="home">
            <div class="shell">
                <div class="hero-copy">
                    <span class="eyebrow">Cooper Centre, Mbabane &middot; Est. 2020</span>
                    <h1>Fresh cuts since 2020.</h1>
                    <p>Hair Studio Eswatini is a professional barbershop at Cooper Centre, Unit 30, on Sozisa Road in Mbabane. We're spreading the Fresh Hair Cut Culture across the Kingdom of Eswatini with fade haircuts, plain cuts, kids' cuts, black dye, hair treatments, dreadlocks planting and manicure + nail polish for every chair.</p>
                    <a class="button-link" href="booking.php">Find your chair <span aria-hidden="true">&nbsp;&rarr;</span></a>
                    <p class="hero-contact">Walk in or call <a href="tel:+26824106634">+268 2410 6634</a> &middot; Bookings <a href="tel:+26876350110">+268 7635 0110</a></p>
                </div>
            </div>
        </section>

        <section class="section" id="services">
            <div class="shell">
                <span class="eyebrow">What we do</span>
                <h2>Made for your style.</h2>
                <p class="section-intro">From a quick tidy-up to a full new look, Hair Studio Eswatini offers fade haircuts, plain cuts, kids' cuts, beard trims, black dye and other hair colours, hair treatments and enhancement, haircut + facial combos, wash &amp; massage, dreadlocks planting and care, and manicure + nail polish. Prices without a note are from the salon's published menu; items marked <strong>est.</strong> are rough estimates confirmed at booking. Ask about our groomsmen discount for your special day.</p>
                <div class="service-grid">
                    <?php foreach (bookingServices() as $index => $service): ?>
                        <article class="service-card">
                            <span class="service-number"><?= str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) ?></span>
                            <h3><?= htmlspecialchars($service['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h3>
                            <p><?= htmlspecialchars($service['description'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
                            <span class="service-price">E <?= number_format((int) $service['price']) ?><?php if (!empty($service['estimated'])): ?> <span class="service-estimate">est.</span><?php endif; ?> &middot; <?= (int) $service['duration'] ?> min</span>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="section" id="about">
            <div class="shell about-wrap">
                <div>
                    <span class="eyebrow">Our story</span>
                    <h2>The Fresh Hair Cut Culture.</h2>
                    <p class="section-intro">Serving nothing but the best haircuts since 2020, Hair Studio Eswatini is the kingdom's first professional barbershop and the originator of the Fresh Hair Cut Culture in Eswatini. From our studio at Cooper Centre, Unit 30, our team including barber Musa Mamba provides haircuts and colouring to locals and visitors alike. We've brought the full studio experience to events across the country, from the Made in Eswatini festival to MTN Bushfire, and we sell our own hair products in-store. Whether you're here for a regular tidy-up or a fresh change, pull up a chair and leave feeling sharp.</p>
                </div>
                <div class="about-panel">
                    <img src="assets/obi--sRVfY0f2d8-unsplash.png" alt="A barber cutting a client's hair">
                </div>
            </div>
        </section>

        <?php if ($upcomingAppointments !== []): ?>
            <section class="section" id="upcoming">
                <div class="shell">
                    <span class="eyebrow">Your upcoming visits</span>
                    <h2>Coming up soon.</h2>
                    <div class="appointment-grid" id="upcoming-list">
                        <?php foreach ($upcomingAppointments as $apt): ?>
                            <?php
                            $appointmentServiceIds = json_decode((string) $apt['service_ids'], true);
                            $appointmentServiceNames = [];
                            if (is_array($appointmentServiceIds)) {
                                foreach ($appointmentServiceIds as $serviceId) {
                                    if (is_string($serviceId)) {
                                        $appointmentServiceNames[] = bookingServiceName($serviceId);
                                    }
                                }
                            }
                            $appointmentServiceLabel = $appointmentServiceNames !== [] ? implode(', ', $appointmentServiceNames) : 'Service';
                            $appointmentBarberName = $barbersById[$apt['barber_id']]['name'] ?? $apt['barber_id'];
                            ?>
                            <article class="visit-card">
                                <div class="apt-reference">Reference: <?= htmlspecialchars($apt['reference'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div>
                                <div class="apt-date">
                                    <span class="apt-day"><?= htmlspecialchars(date('l, j F Y', strtotime($apt['appointment_date'])), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                                    <span class="apt-time"><?= htmlspecialchars($apt['appointment_time'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                                </div>
                                <div class="apt-details">
                                    <span class="apt-label">Services</span>
                                    <span class="apt-value"><?= htmlspecialchars($appointmentServiceLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                                    <span class="apt-label">Barber</span>
                                    <span class="apt-value"><?= htmlspecialchars((string) $appointmentBarberName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                                    <span class="apt-label">Duration</span>
                                    <span class="apt-value"><?= (int) $apt['duration_minutes'] ?> minutes</span>
                                    <span class="apt-label">Total</span>
                                    <span class="apt-value apt-total">E <?= number_format((int) $apt['total_amount']) ?></span>
                                    <span class="apt-label">Status</span>
                                    <span class="apt-status apt-status-<?= htmlspecialchars($apt['status'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><?= htmlspecialchars(ucfirst($apt['status']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                                </div>
                                <?php if ($apt['customer_notes'] !== ''): ?>
                                    <div class="apt-notes">
                                        <span class="apt-label">Notes</span>
                                        <span class="apt-value"><?= nl2br(htmlspecialchars($apt['customer_notes'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) ?></span>
                                    </div>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <section class="section" id="appointment">
            <div class="shell appointment-wrap">
                <div>
                    <span class="eyebrow">Appointments &amp; enquiries</span>
                    <h2>Let's get you in the chair.</h2>
                    <p class="section-intro">Walk in or book ahead. Call the studio on +268 2410 6634 or the booking line on +268 7635 0110, email us at hairstudioeswatini@gmail.com, or book online and our team will confirm your slot. Find us at Unit 30, Cooper Centre, Sozisa Road, Mbabane H100.</p>
                </div>
                <div class="appointment-card" id="contact">
                    <span class="eyebrow">Bookings &amp; contact</span>
                    <div class="location-details">
                        <div class="location-item">
                            <span class="loc-label">Studio line</span>
                            <span class="loc-value"><a href="tel:+26824106634">+268 2410 6634</a></span>
                        </div>
                        <div class="location-item">
                            <span class="loc-label">Bookings</span>
                            <span class="loc-value"><a href="tel:+26876350110">+268 7635 0110</a></span>
                        </div>
                        <div class="location-item">
                            <span class="loc-label">Email</span>
                            <span class="loc-value"><a href="mailto:hairstudioeswatini@gmail.com">hairstudioeswatini@gmail.com</a></span>
                        </div>
                        <div class="location-item">
                            <span class="loc-label">Follow us</span>
                            <span class="loc-value"><a href="https://www.instagram.com/hair_studio_eswatini/" target="_blank" rel="noopener">Instagram @hair_studio_eswatini</a> &middot; <a href="https://www.facebook.com/HairStudioEswatini/" target="_blank" rel="noopener">Facebook</a></span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="section" id="hours">
            <div class="shell">
                <span class="eyebrow">When we're open</span>
                <h2>Opening hours.</h2>
                <div class="hours-grid">
                    <div class="hours-day"><span>Monday</span><span>9:00 &ndash; 19:00</span></div>
                    <div class="hours-day"><span>Tuesday</span><span>9:00 &ndash; 19:00</span></div>
                    <div class="hours-day"><span>Wednesday</span><span>9:00 &ndash; 19:00</span></div>
                    <div class="hours-day"><span>Thursday</span><span>9:00 &ndash; 19:00</span></div>
                    <div class="hours-day"><span>Friday</span><span>9:00 &ndash; 19:00</span></div>
                    <div class="hours-day"><span>Saturday</span><span>9:00 &ndash; 19:00</span></div>
                    <div class="hours-day"><span>Sunday</span><span>9:00 &ndash; 18:00</span></div>
                </div>
                <p class="hours-note">Monday to Saturday 9:00&ndash;19:00, with a Sunday special from 9:00&ndash;18:00. Hours are shared on our official social pages &mdash; please call ahead on public holidays.</p>
            </div>
        </section>

        <section class="section" id="location">
            <div class="shell location-wrap">
                <div>
                    <span class="eyebrow">Find us</span>
                    <h2>Visit the studio.</h2>
                    <p class="section-intro">Hair Studio Eswatini is at Cooper Centre, Unit 30, on Sozisa Road in Mbabane &mdash; easy to reach from the town centre and surrounding offices. Call ahead if you need directions or want to check availability.</p>
                    <div class="location-details">
                        <div class="location-item">
                            <span class="loc-label">Address</span>
                            <span class="loc-value">Unit 30, Cooper Centre, Sozisa Road, Mbabane H100, Eswatini</span>
                        </div>
                        <div class="location-item">
                            <span class="loc-label">Phone</span>
                            <span class="loc-value"><a href="tel:+26824106634">+268 2410 6634</a> &middot; <a href="tel:+26876350110">+268 7635 0110</a></span>
                        </div>
                        <div class="location-item">
                            <span class="loc-label">Email</span>
                            <span class="loc-value"><a href="mailto:hairstudioeswatini@gmail.com">hairstudioeswatini@gmail.com</a></span>
                        </div>
                        <div class="location-item">
                            <span class="loc-label">Social</span>
                            <span class="loc-value"><a href="https://www.instagram.com/hair_studio_eswatini/" target="_blank" rel="noopener">Instagram</a> &middot; <a href="https://www.facebook.com/HairStudioEswatini/" target="_blank" rel="noopener">Facebook</a></span>
                        </div>
                    </div>
                </div>
                <div class="location-map">
                    <a class="map-placeholder" href="https://www.google.com/maps/search/?api=1&amp;query=Hair%20Studio%20Eswatini%2C%20Cooper%20Centre%2C%20Mbabane" target="_blank" rel="noopener" aria-label="Open Hair Studio Eswatini location in Google Maps">
                        <span class="map-pin" aria-hidden="true">&reg;</span>
                        <span class="map-text">Hair Studio Eswatini &middot; Cooper Centre, Unit 30<br>Sozisa Road, Mbabane H100</span>
                        <span class="map-link-hint">Open in Google Maps &rarr;</span>
                    </a>
                </div>
            </div>
        </section>
    </main>

    <footer>
        <div class="shell footer-grid">
            <div class="footer-brand">
                <div class="brand-mark" aria-label="Hair Studio Eswatini logo"><img src="assets/hair-studio-logo.jpeg" alt=""></div>
                <span class="footer-name">Hair Studio Eswatini</span>
            </div>
            <div class="footer-info">
                <p><strong>Unit 30, Cooper Centre, Sozisa Road, Mbabane H100, Eswatini</strong></p>
                <p><a href="tel:+26824106634">+268 2410 6634</a> &middot; <a href="tel:+26876350110">+268 7635 0110</a> &middot; <a href="mailto:hairstudioeswatini@gmail.com">hairstudioeswatini@gmail.com</a></p>
                <p>Mon&ndash;Sat 9:00&ndash;19:00 &middot; Sun 9:00&ndash;18:00</p>
                <p><a href="https://www.instagram.com/hair_studio_eswatini/" target="_blank" rel="noopener">Instagram</a> &middot; <a href="https://www.facebook.com/HairStudioEswatini/" target="_blank" rel="noopener">Facebook</a></p>
            </div>
            <div class="footer-note">
                <p>Spreading the Fresh Hair Cut Culture in the Kingdom of Eswatini since 2020.</p>
                <p>Business details sourced from Hair Studio Eswatini's official website, Facebook and Instagram pages.</p>
                <p>&copy; <?= date('Y') ?> Hair Studio Eswatini. All rights reserved.</p>
            </div>
        </div>
    </footer>
    <script>
        document.querySelector('.menu-dropdown').addEventListener('click', (event) => {
            if (event.target.closest('a')) {
                document.querySelector('.menu').open = false;
            }
        });
    </script>
</body>
</html>
