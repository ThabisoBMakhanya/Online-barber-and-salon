<?php
declare(strict_types=1);

$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'httponly' => true,
    'secure' => $isHttps,
    'samesite' => 'Lax',
]);
session_start();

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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#080808">
    <title>Hair Studio | Barber &amp; Salon</title>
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
        .brand-name { font-size: .8rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; }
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
        .service-card h3 { margin: 2rem 0 .6rem; font-size: 1.05rem; }
        .service-card p { margin: 0; color: var(--muted); font-size: .88rem; line-height: 1.6; }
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
        @media (max-width: 360px) {
            .brand-name { font-size: .68rem; letter-spacing: .08em; }
            .nav-book-button { padding: .5rem .55rem; font-size: .72rem; }
        }
    </style>
</head>
<body>
    <header class="navbar">
        <div class="shell nav-inner">
            <a class="brand" href="#home" aria-label="Hair Studio home">
                <img class="brand-logo" src="assets/hair-studio-logo.jpeg" alt="">
                <span class="brand-name">Hair Studio</span>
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
                        <a href="#contact">Contact</a>
                        <?php if (($_SESSION['role'] ?? '') === 'company'): ?>
                            <a href="company/bookings.php">Company bookings</a>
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
                    <span class="eyebrow">Good cuts. Good company.</span>
                    <h1>A little sharper. A lot more you.</h1>
                    <p>Welcome to Hair Studio, your neighbourhood place for classic cuts, clean fades, and beard care. Whether you want to maintain a familiar look or try something new, tell us about your preferences and daily routine. We'll talk through the shape and finish before getting started, so the result feels considered and easy to wear.</p>
                    <a class="button-link" href="booking.php">Find your chair <span aria-hidden="true">&nbsp;&rarr;</span></a>
                    <p class="welcome">Signed in as <strong><?= $username ?></strong></p>
                </div>
            </div>
        </section>

        <section class="section" id="services">
            <div class="shell">
                <span class="eyebrow">The essentials</span>
                <h2>Made for your style.</h2>
                <p class="section-intro">Whether you need a tidy-up or a full refresh, start with the look you want and we'll work through the details with you. Choose a classic cut, a fade, or a beard tidy, each finished with care and attention to your preferences. If you're unsure where to start, tell us what you'd like to change, how you usually style your hair, and we'll help you choose a service.</p>
                <div class="service-grid">
                    <article class="service-card">
                        <span class="service-number">01</span>
                        <h3>The classic cut</h3>
                        <p>Talk through the length and shape you want, including what you'd like to keep on top and at the sides. We'll tailor the cut, tidy the outline, and leave a finish that's easy to wear.</p>
                    </article>
                    <article class="service-card">
                        <span class="service-number">02</span>
                        <h3>Fade &amp; finish</h3>
                        <p>Discuss the level of blend, outline, and contrast you prefer. We shape the fade for a smooth transition, clean up the edges, and check the finish from every angle.</p>
                    </article>
                    <article class="service-card">
                        <span class="service-number">03</span>
                        <h3>Beard tidy</h3>
                        <p>Share the length and shape you prefer. We'll even out the beard, refine its outline, and tidy the edges so it works well with your haircut.</p>
                    </article>
                </div>
            </div>
        </section>

        <section class="section" id="about">
            <div class="shell about-wrap">
                <div>
                    <span class="eyebrow">A good place to land</span>
                    <h2>Good people.<br>Good grooming.</h2>
                    <p class="section-intro">Hair Studio is a neighbourhood space for people who want a thoughtful cut and a comfortable visit. A good result starts with listening: what you'd like to change, what you want to keep, and how you prefer to wear your hair or beard day to day. We'll talk through length, shape, and finish before we begin, then pay attention to the small details as the look comes together. Whether you're here for a regular tidy-up or a fresh change, the aim is for you to leave feeling comfortable and like yourself.</p>
                </div>
                <div class="about-panel">
                    <img src="assets/obi--sRVfY0f2d8-unsplash.png" alt="A barber cutting a client's hair">
                </div>
            </div>
        </section>

        <section class="section" id="appointment">
            <div class="shell appointment-wrap">
                <div>
                    <span class="eyebrow">Your next good cut</span>
                    <h2>Let's get you in the chair.</h2>
                    <p class="section-intro">When you're ready to visit, contact the salon directly. Let us know which service you're interested in, your preferred day and time, and any style notes or questions. The salon can check availability and confirm the details with you before you make the trip.</p>
                </div>
                <div class="appointment-card" id="contact">
                    <span class="eyebrow">Appointments &amp; enquiries</span>
                    <p>To help arrange your visit, include the service and time you prefer. If you have a style in mind, add a few notes about the length or finish. Confirm the appointment time with the salon before heading in.</p>
                    <div class="contact-line">We look forward to seeing you.</div>
                </div>
            </div>
        </section>
    </main>

    <footer>
        <div class="shell">Hair Studio <span aria-hidden="true">&middot;</span> Good cuts. Good company.</div>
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
