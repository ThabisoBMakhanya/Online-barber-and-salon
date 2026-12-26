<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/database.php';
require_once __DIR__ . '/lib/booking_catalog.php';
require_once __DIR__ . '/lib/session.php';
startSecureSession();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$services = bookingServices();
$barbers = bookingBarbers();

$csrfToken = $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#080808">
    <title>Book Now | Hair Studio Eswatini</title>
    <style>
        :root {
            color-scheme: dark;
            --ink: #fff;
            --muted: #c4c4c4;
            --surface: #111;
            --surface-raised: #191919;
            --accent: #d4af37;
            --line: #4a3b1a;
            --success: #39c27a;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }
        * { box-sizing: border-box; }
        body { min-width: 320px; min-height: 100vh; margin: 0; background: #080808; color: var(--ink); }
        a { color: inherit; }
        button, input, textarea { font: inherit; }
        button { color: inherit; }
        :focus-visible { outline: 3px solid var(--accent); outline-offset: 3px; }
        [hidden] { display: none !important; }
        .booking-header {
            display: flex;
            width: min(480px, calc(100% - 2rem));
            min-height: 64px;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin: 0 auto;
            border-bottom: 1px solid rgb(255 255 255 / 12%);
        }
        .brand-link { display: inline-flex; min-width: 0; align-items: center; gap: .6rem; text-decoration: none; }
        .brand-logo { width: 2.5rem; height: 2.5rem; flex: 0 0 auto; border-radius: 50%; object-fit: cover; }
        .brand-name { font-size: .78rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase; white-space: nowrap; }
        .brand-suffix { display: inline; }
        .salon-link { min-height: 44px; display: inline-flex; align-items: center; color: var(--muted); font-size: .85rem; text-decoration: none; }
        .salon-link:hover { color: var(--accent); }
        .booking-main { width: min(480px, calc(100% - 2rem)); margin: 0 auto; padding: 1.5rem 0 3rem; }
        .page-intro { margin-bottom: 1.5rem; }
        .eyebrow { color: var(--accent); font-size: .7rem; font-weight: 750; letter-spacing: .18em; text-transform: uppercase; }
        h1, h2, h3, p { margin-top: 0; }
        h1, h2 { font-family: Georgia, "Times New Roman", serif; font-weight: 400; }
        h1 { margin: .55rem 0 .45rem; font-size: clamp(2rem, 8vw, 2.5rem); line-height: 1.05; }
        .page-intro p { margin-bottom: 0; color: var(--muted); font-size: .92rem; line-height: 1.6; }
        .page-intro .booking-contact { margin-top: .6rem; color: #888; font-size: .76rem; line-height: 1.6; }
        .booking-contact a { color: var(--accent); text-decoration: none; }
        .progress { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .25rem; margin: 1.5rem 0; padding: 0; list-style: none; }
        .progress-step { display: grid; justify-items: center; gap: .45rem; color: #858585; font-size: .68rem; text-align: center; }
        .progress-marker { display: grid; width: 28px; height: 28px; place-items: center; border: 1px solid #555; border-radius: 50%; background: #111; color: #aaa; font-size: .75rem; font-weight: 700; }
        .progress-step[aria-current="step"] { color: var(--ink); }
        .progress-step[aria-current="step"] .progress-marker,
        .progress-step.is-complete .progress-marker { border-color: var(--accent); background: var(--accent); color: #080808; }
        .progress-step.is-complete .progress-marker { font-size: 0; }
        .progress-step.is-complete .progress-marker::after { content: "\2713"; font-size: .8rem; }
        .step-panel { animation: step-in .2s ease-out; }
        @keyframes step-in { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }
        .step-heading { margin: .8rem 0 1rem; font-size: 1.8rem; line-height: 1.15; }
        .step-help { margin: -.35rem 0 1.1rem; color: var(--muted); font-size: .88rem; line-height: 1.55; }
        .back-link, .back-button { display: inline-flex; min-height: 44px; align-items: center; gap: .4rem; border: 0; background: none; color: var(--muted); cursor: pointer; font-size: .88rem; text-decoration: none; }
        .back-link:hover, .back-button:hover { color: var(--accent); }
        .service-list { display: grid; gap: .7rem; }
        .service-card {
            display: grid;
            width: 100%;
            min-height: 92px;
            grid-template-columns: 44px minmax(0, 1fr) 22px;
            align-items: center;
            gap: .8rem;
            padding: .9rem;
            border: 1px solid #333;
            border-radius: 1rem;
            background: var(--surface);
            cursor: pointer;
            text-align: left;
            transition: border-color .16s ease, background .16s ease, transform .16s ease;
        }
        .service-card:hover { border-color: #8d7525; transform: translateY(-1px); }
        .service-card[aria-pressed="true"] { border-color: var(--accent); background: #1d190d; }
        .service-icon { display: grid; width: 44px; height: 44px; place-items: center; border-radius: .8rem; background: #211d12; color: var(--accent); }
        .service-icon svg { width: 23px; height: 23px; }
        .service-copy { display: grid; min-width: 0; gap: .18rem; }
        .service-title { font-size: .98rem; font-weight: 700; }
        .service-meta { color: var(--accent); font-size: .8rem; font-weight: 650; }
        .service-description { margin-top: .2rem; color: var(--muted); font-size: .78rem; line-height: 1.45; }
        .selection-mark { display: grid; width: 20px; height: 20px; place-items: center; border: 1px solid #555; border-radius: 50%; color: transparent; font-size: .75rem; }
        .service-card[aria-pressed="true"] .selection-mark { border-color: var(--accent); background: var(--accent); color: #080808; }
        .demo-note { margin: .9rem 0 0; color: #a7a7a7; font-size: .74rem; line-height: 1.5; }
        .selection-status { min-height: 1.4rem; margin: .75rem 0 0; color: var(--muted); font-size: .82rem; }
        .primary-button {
            display: inline-flex;
            min-width: 44px;
            min-height: 48px;
            align-items: center;
            justify-content: center;
            gap: .5rem;
            padding: .75rem 1rem;
            border: 0;
            border-radius: .75rem;
            background: var(--accent);
            color: #080808;
            cursor: pointer;
            font-size: .9rem;
            font-weight: 750;
            text-decoration: none;
            transition: background .16s ease, transform .16s ease;
        }
        .primary-button:hover:not(:disabled) { background: #e5c65c; transform: translateY(-1px); }
        .primary-button:disabled { cursor: not-allowed; opacity: .42; }
        .step-actions { display: flex; align-items: center; justify-content: space-between; gap: .75rem; margin-top: 1.25rem; }
        .step-actions .primary-button { margin-left: auto; }
        fieldset { min-width: 0; margin: 1.2rem 0 1.4rem; padding: 0; border: 0; }
        legend, .group-label { margin-bottom: .65rem; font-size: .95rem; font-weight: 700; }
        .barber-options { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .55rem; }
        .barber-option {
            display: flex;
            min-height: 58px;
            align-items: center;
            gap: .65rem;
            padding: .55rem .65rem;
            border: 1px solid #333;
            border-radius: .8rem;
            background: var(--surface);
            cursor: pointer;
            font-size: .82rem;
            text-align: left;
        }
        .barber-option[aria-pressed="true"] { border-color: var(--accent); background: #1d190d; }
        .avatar { display: grid; width: 34px; height: 34px; flex: 0 0 auto; place-items: center; border-radius: 50%; background: #282317; color: var(--accent); font-size: .78rem; font-weight: 750; }
        .date-strip { display: flex; gap: .5rem; overflow-x: auto; padding: .25rem .1rem .75rem; scroll-snap-type: x mandatory; scrollbar-width: thin; scrollbar-color: #50421b transparent; }
        .date-option { display: grid; min-width: 62px; min-height: 76px; flex: 0 0 auto; align-content: center; justify-items: center; gap: .22rem; padding: .5rem .35rem; border: 1px solid #333; border-radius: .8rem; background: var(--surface); cursor: pointer; scroll-snap-align: start; }
        .date-option .weekday, .date-option .month { color: var(--muted); font-size: .68rem; }
        .date-option strong { font-size: 1rem; }
        .date-option.is-today .weekday { color: var(--accent); }
        .date-option[aria-pressed="true"] { border-color: var(--accent); background: #211d12; }
        .date-option[aria-pressed="true"] .month, .date-option[aria-pressed="true"] .weekday { color: var(--accent); }
        .slot-heading { display: flex; align-items: center; justify-content: space-between; gap: .5rem; margin: .4rem 0 .65rem; }
        .slot-heading .group-label { margin: 0; }
        .text-button { min-height: 44px; padding: .4rem .55rem; border: 1px solid var(--line); border-radius: .65rem; background: transparent; color: var(--accent); cursor: pointer; font-size: .76rem; font-weight: 700; }
        .text-button:hover:not(:disabled) { background: #211d12; }
        .text-button:disabled { cursor: wait; opacity: .55; }
        .slot-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem; }
        .time-slot { min-height: 46px; border: 1px solid #444; border-radius: .7rem; background: var(--surface); cursor: pointer; font-size: .83rem; }
        .time-slot:hover:not(:disabled) { border-color: var(--accent); }
        .time-slot[aria-pressed="true"] { border-color: var(--accent); background: var(--accent); color: #080808; font-weight: 750; }
        .time-slot:disabled { border-color: #292929; background: #171717; color: #626262; cursor: not-allowed; text-decoration: line-through; }
        .availability-status { min-height: 1.4rem; margin: .65rem 0 0; color: var(--muted); font-size: .8rem; }
        .availability-status.is-error, .form-error { color: #ffb6a7; }
        .booking-form { display: grid; gap: .9rem; }
        .field { display: grid; gap: .4rem; }
        .field label { font-size: .85rem; font-weight: 650; }
        .field input, .field textarea {
            width: 100%;
            min-height: 48px;
            padding: .75rem .85rem;
            border: 1px solid #414141;
            border-radius: .75rem;
            background: var(--surface);
            color: var(--ink);
        }
        .field textarea { min-height: 94px; resize: vertical; }
        .field input::placeholder, .field textarea::placeholder { color: #858585; }
        .field input:focus, .field textarea:focus { border-color: var(--accent); outline: none; box-shadow: 0 0 0 3px rgb(212 175 55 / 16%); }
        .attendee-list { display: grid; gap: .9rem; margin-top: 1rem; }
        .attendee-card { padding: 1rem; border: 1px solid #333; border-radius: 1rem; background: var(--surface-raised); }
        .attendee-card h4 { margin: 0 0 .8rem; font-size: 1rem; color: var(--ink); }
        .attendee-service { margin: 0 0 .8rem; color: var(--accent); font-size: .85rem; font-weight: 700; }
        .attendee-fields { display: grid; gap: .7rem; }
        .order-summary { margin: 1.2rem 0; padding: 1rem; border: 1px solid var(--line); border-radius: 1rem; background: var(--surface); }
        .order-summary h3 { margin: 0 0 .8rem; font-size: .95rem; }
        .summary-list { display: grid; gap: .65rem; margin: 0; }
        .summary-row { display: flex; justify-content: space-between; gap: .75rem; font-size: .82rem; }
        .summary-row dt { color: var(--muted); }
        .summary-row dd { margin: 0; text-align: right; }
        .summary-row.total { padding-top: .65rem; border-top: 1px solid #333; font-size: .95rem; font-weight: 750; }
        .summary-row.total dd { color: var(--accent); }
        .form-error { margin: .75rem 0 0; font-size: .84rem; line-height: 1.5; }
        .confirmation { padding: 1.1rem; border: 1px solid #315d43; border-radius: 1rem; background: #0e1b14; }
        .success-mark { display: grid; width: 56px; height: 56px; place-items: center; margin-bottom: .8rem; border-radius: 50%; background: var(--success); color: #06160d; font-size: 1.75rem; font-weight: 800; }
        .confirmation h2 { margin: 0 0 .35rem; font-size: 1.75rem; }
        .confirmation p { color: #d0e7d8; font-size: .88rem; line-height: 1.55; }
        .confirmation-reference { color: var(--accent) !important; font-weight: 750; }
        .confirmation-summary { display: grid; gap: .45rem; margin: 1rem 0; padding: .9rem; border: 1px solid #315d43; border-radius: .75rem; font-size: .82rem; }
        .confirmation-summary p { margin: 0; }
        .confirmation-actions { display: grid; gap: .65rem; margin-top: 1rem; }
        .calendar-button { width: 100%; }
        .sms-note, .demo-confirmation-note { margin: .75rem 0 0; font-size: .78rem !important; }
        .demo-confirmation-note { color: #ffd88a !important; }
        .booking-footer { width: min(480px, calc(100% - 2rem)); margin: 0 auto; padding: 1rem 0 2rem; border-top: 1px solid rgb(255 255 255 / 12%); color: #929292; font-size: .75rem; line-height: 1.5; }
        @media (max-width: 360px) {
            .booking-main { width: calc(100% - 1.5rem); }
            .booking-header, .booking-footer { width: calc(100% - 1.5rem); }
            .service-card { grid-template-columns: 38px minmax(0, 1fr) 20px; gap: .55rem; padding: .7rem; }
            .service-icon { width: 38px; height: 38px; }
            .barber-options { gap: .4rem; }
        }
        @media (max-width: 420px) {
            .brand-suffix { display: none; }
            .booking-header { gap: .5rem; }
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { scroll-behavior: auto !important; animation-duration: .01ms !important; transition-duration: .01ms !important; }
        }
    </style>
</head>
<body>
    <header class="booking-header">
        <a class="brand-link" href="index.php" aria-label="Hair Studio Eswatini home">
            <img class="brand-logo" src="assets/hair-studio-logo.jpeg" alt="">
            <span class="brand-name">Hair Studio<span class="brand-suffix"> Eswatini</span></span>
        </a>
        <a class="salon-link" href="index.php">Salon home</a>
    </header>

    <main class="booking-main" id="booking-app">
        <div class="page-intro">
            <span class="eyebrow">Your next good cut</span>
            <h1>Book your visit</h1>
            <p>Choose your services, find a time, and share your details. You can select more than one service.</p>
            <p class="booking-contact">Unit 30, Cooper Centre, Sozisa Road, Mbabane &middot; <a href="tel:+26824106634">+268 2410 6634</a> &middot; <a href="tel:+26876350110">+268 7635 0110</a></p>
        </div>

        <ol class="progress" aria-label="Booking progress">
            <li class="progress-step" data-progress-step="0" aria-current="step"><span class="progress-marker">1</span><span>Service</span></li>
            <li class="progress-step" data-progress-step="1"><span class="progress-marker">2</span><span>Attendees</span></li>
            <li class="progress-step" data-progress-step="2"><span class="progress-marker">3</span><span>Time</span></li>
            <li class="progress-step" data-progress-step="3"><span class="progress-marker">4</span><span>Done</span></li>
        </ol>

        <section class="step-panel" data-step-panel="0" aria-labelledby="services-heading">
            <a class="back-link" href="index.php"><span aria-hidden="true">&larr;</span> Back to salon</a>
            <h2 class="step-heading" id="services-heading" tabindex="-1">Choose services</h2>
            <p class="step-help">Select one or more services. The visit duration and total update as you choose.</p>
            <div class="service-list" id="service-list" aria-label="Available services">
                <?php foreach ($services as $service): ?>
                    <button class="service-card" type="button" data-service-id="<?= htmlspecialchars($service['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" aria-pressed="false">
                        <span class="service-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="6" cy="6" r="2.5"></circle>
                                <circle cx="6" cy="18" r="2.5"></circle>
                                <path d="m8 8 12 12M8 16 20 4M14.5 9.5l-3 3"></path>
                            </svg>
                        </span>
                        <span class="service-copy">
                            <span class="service-title"><?= htmlspecialchars($service['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                            <span class="service-meta"><?= (int) $service['duration'] ?> min &middot; E <?= number_format((int) $service['price']) ?><?= !empty($service['estimated']) ? ' est.' : '' ?></span>
                            <span class="service-description"><?= htmlspecialchars($service['description'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                        </span>
                        <span class="selection-mark" aria-hidden="true">&check;</span>
                    </button>
                <?php endforeach; ?>
            </div>
            <p class="demo-note">Prices shown in Swazi Lilangeni (E). Items marked est. are rough estimates. Final price and appointment time are confirmed by the salon.</p>
            <p class="selection-status" id="service-selection-status" role="status" aria-live="polite">Choose at least one service to continue.</p>
            <div class="step-actions">
                <span></span>
                <button class="primary-button" id="services-continue" type="button" disabled>Choose attendees <span aria-hidden="true">&rarr;</span></button>
            </div>
        </section>

        <section class="step-panel" data-step-panel="1" aria-labelledby="attendees-heading" hidden>
            <button class="back-button" type="button" data-back-step="0"><span aria-hidden="true">&larr;</span> Back to services</button>
            <h2 class="step-heading" id="attendees-heading" tabindex="-1">Add attendees</h2>
            <p class="step-help">Enter a name and phone number for each person. Each person gets one service.</p>
            <div id="attendee-list" class="attendee-list"></div>
            <p class="form-error" id="attendee-error" role="alert" hidden></p>
            <div class="step-actions">
                <button class="back-button" type="button" data-back-step="0"><span aria-hidden="true">&larr;</span> Back</button>
                <button class="primary-button" id="attendees-continue" type="button" disabled>Choose barber and time <span aria-hidden="true">&rarr;</span></button>
            </div>
        </section>

        <section class="step-panel" data-step-panel="2" aria-labelledby="time-heading" hidden>
            <button class="back-button" type="button" data-back-step="1"><span aria-hidden="true">&larr;</span> Back to attendees</button>
            <h2 class="step-heading" id="time-heading" tabindex="-1">Choose barber and time</h2>
            <p class="step-help">Select a barber or choose "Any available", then pick a date and open time.</p>

            <fieldset>
                <legend>Barber</legend>
                <div class="barber-options" id="barber-options">
                    <?php foreach ($barbers as $barber): ?>
                        <button class="barber-option" type="button" data-barber-id="<?= htmlspecialchars($barber['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" aria-pressed="<?= $barber['id'] === 'any' ? 'true' : 'false' ?>">
                            <span class="avatar" aria-hidden="true"><?= htmlspecialchars($barber['initials'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                            <span><?= htmlspecialchars($barber['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <p class="demo-note">Barber names are placeholders until the salon's team is connected.</p>

            <fieldset>
                <legend>Choose a date</legend>
                <div class="date-strip" id="date-strip" role="group" aria-label="Available dates for the next 14 days"></div>
            </fieldset>

            <div class="slot-heading">
                <span class="group-label">Available times</span>
                <button class="text-button" id="next-available" type="button">Next available</button>
            </div>
            <div class="slot-grid" id="slot-grid" role="group" aria-label="Available time slots" aria-busy="false"></div>
            <p class="availability-status" id="availability-status" role="status" aria-live="polite">Choose a date to check available times.</p>
            <p class="demo-note" id="availability-demo-note" hidden>Sample opening hours are shown. Confirm the salon's current schedule before relying on these times.</p>

            <div class="order-summary" aria-labelledby="summary-heading">
                <h3 id="summary-heading">Your booking</h3>
                <dl class="summary-list">
                    <div class="summary-row"><dt>Services</dt><dd id="summary-services">-</dd></div>
                    <div class="summary-row"><dt>Barber</dt><dd id="summary-barber">-</dd></div>
                    <div class="summary-row"><dt>Date &amp; time</dt><dd id="summary-date-time">-</dd></div>
                    <div class="summary-row"><dt>Duration</dt><dd id="summary-duration">-</dd></div>
                    <div class="summary-row total"><dt>Total</dt><dd id="summary-total">-</dd></div>
                </dl>
            </div>

            <p class="form-error" id="booking-error" role="alert" hidden></p>

            <div class="step-actions">
                <button class="back-button" type="button" data-back-step="1"><span aria-hidden="true">&larr;</span> Back</button>
                <button class="primary-button" id="time-continue" type="button" disabled>Continue to confirmation <span aria-hidden="true">&rarr;</span></button>
            </div>
        </section>

        <section class="step-panel" data-step-panel="3" aria-labelledby="done-heading" hidden>
            <div class="confirmation">
                <div class="success-mark" aria-hidden="true">&check;</div>
                <span class="eyebrow">Booking request received</span>
                <h2 class="step-heading" id="done-heading" tabindex="-1">The salon has your request.</h2>
                <p class="confirmation-reference">Reference: <span id="confirmation-reference"></span></p>
                <div class="confirmation-summary" id="confirmation-summary"></div>
                <p class="sms-note" id="sms-note"></p>
                <p class="demo-confirmation-note" id="demo-confirmation-note" hidden></p>
                <div class="confirmation-actions">
                    <button class="primary-button calendar-button" id="add-to-calendar" type="button">Add to Calendar</button>
                    <a class="back-link" href="index.php">Back to salon</a>
                </div>
            </div>
        </section>
    </main>

    <footer class="booking-footer">
        Bookings are saved for company staff to review. Sample rates, barber names, and opening hours should be updated to match the salon. SMS reminders are not connected.
    </footer>

    <script>
        const SERVICES = <?= json_encode($services, $jsonFlags) ?>;
        const BARBERS = <?= json_encode($barbers, $jsonFlags) ?>;
        const CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
        const PHP_BUILTIN_SERVER = <?= json_encode(PHP_SAPI === 'cli-server') ?>;
        const currency = new Intl.NumberFormat('en-SZ', {
            style: 'currency',
            currency: 'SZL',
            maximumFractionDigits: 0,
        });
        const serviceById = new Map(SERVICES.map((service) => [service.id, service]));
        const barberById = new Map(BARBERS.map((barber) => [barber.id, barber]));
        const state = {
            step: 0,
            services: new Set(),
            attendees: [],
            barber: 'any',
            date: '',
            time: '',
            confirmed: null,
        };
        const panels = [...document.querySelectorAll('[data-step-panel]')];
        const progressSteps = [...document.querySelectorAll('[data-progress-step]')];
        const serviceCards = [...document.querySelectorAll('[data-service-id]')];
        const dateStrip = document.getElementById('date-strip');
        const slotGrid = document.getElementById('slot-grid');
        const availabilityStatus = document.getElementById('availability-status');
        const availabilityDemoNote = document.getElementById('availability-demo-note');
        const nextAvailableButton = document.getElementById('next-available');
        const attendeeList = document.getElementById('attendee-list');
        let availabilityController = null;
        let availabilityRequest = 0;
        let currentSlots = [];
        let dateOptions = [];

        function localDateKey(date) {
            const year = date.getFullYear();
            const month = String(date.getMonth() + 1).padStart(2, '0');
            const day = String(date.getDate()).padStart(2, '0');
            return `${year}-${month}-${day}`;
        }

        function createDateOptions() {
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            dateOptions = Array.from({ length: 14 }, (_, offset) => {
                const date = new Date(today);
                date.setDate(today.getDate() + offset);
                return { value: localDateKey(date), date, isToday: offset === 0 };
            });
            state.date = dateOptions[0].value;
        }

        function formatLongDate(dateValue) {
            const [year, month, day] = dateValue.split('-').map(Number);
            return new Intl.DateTimeFormat('en-SZ', {
                weekday: 'long',
                day: 'numeric',
                month: 'long',
                year: 'numeric',
            }).format(new Date(year, month - 1, day, 12));
        }

        function formatShortDate(dateValue) {
            const [year, month, day] = dateValue.split('-').map(Number);
            return new Intl.DateTimeFormat('en-SZ', {
                day: 'numeric',
                month: 'short',
            }).format(new Date(year, month - 1, day, 12));
        }

        function selectedServices() {
            return SERVICES.filter((service) => state.services.has(service.id));
        }

        function bookingTotals() {
            return selectedServices().reduce((totals, service) => ({
                duration: totals.duration + service.duration,
                price: totals.price + service.price,
            }), { duration: 0, price: 0 });
        }

        function updateServiceSelection() {
            const chosen = selectedServices();
            const totals = bookingTotals();

            for (const card of serviceCards) {
                card.setAttribute('aria-pressed', String(state.services.has(card.dataset.serviceId)));
            }

            const status = document.getElementById('service-selection-status');
            status.textContent = chosen.length
                ? `${chosen.length} service${chosen.length === 1 ? '' : 's'} selected · ${totals.duration} min · ${currency.format(totals.price)} total.`
                : 'Choose at least one service to continue.';
            document.getElementById('services-continue').disabled = chosen.length === 0;
            renderAttendees();
        }

        function serviceNameById(serviceId) {
            const service = SERVICES.find((s) => s.id === serviceId);
            return service ? service.name : serviceId;
        }

        function renderAttendees() {
            attendeeList.replaceChildren();
            state.attendees = [];

            const chosen = selectedServices();
            if (chosen.length === 0) return;

            for (const service of chosen) {
                const existing = state.attendees.find((a) => a.serviceId === service.id);
                const attendee = {
                    serviceId: service.id,
                    name: existing ? existing.name : '',
                    phone: existing ? existing.phone : '',
                    notes: existing ? existing.notes : '',
                };
                state.attendees.push(attendee);

                const card = document.createElement('div');
                card.className = 'attendee-card';

                const heading = document.createElement('h4');
                heading.textContent = `Attendee ${state.attendees.length}`;
                card.append(heading);

                const serviceLine = document.createElement('p');
                serviceLine.className = 'attendee-service';
                serviceLine.textContent = `Service: ${service.name} · ${service.duration} min · ${currency.format(service.price)}`;
                card.append(serviceLine);

                const fields = document.createElement('div');
                fields.className = 'attendee-fields';

                const nameField = document.createElement('div');
                nameField.className = 'field';
                const nameLabel = document.createElement('label');
                nameLabel.textContent = 'Name';
                const nameInput = document.createElement('input');
                nameInput.type = 'text';
                nameInput.name = `attendee-${attendee.serviceId}-name`;
                nameInput.autocomplete = 'name';
                nameInput.maxlength = '100';
                nameInput.value = attendee.name;
                nameInput.required = true;
                nameInput.placeholder = 'Full name';
                nameField.append(nameLabel, nameInput);

                const phoneField = document.createElement('div');
                phoneField.className = 'field';
                const phoneLabel = document.createElement('label');
                phoneLabel.textContent = 'Phone number';
                const phoneInput = document.createElement('input');
                phoneInput.type = 'tel';
                phoneInput.inputmode = 'tel';
                phoneInput.autocomplete = 'tel';
                phoneInput.name = `attendee-${attendee.serviceId}-phone`;
                phoneInput.maxlength = '20';
                phoneInput.pattern = '[\\d+\\(\\)\\. \\-]{7,20}';
                phoneInput.value = attendee.phone;
                phoneInput.required = true;
                phoneInput.placeholder = 'Include country code if needed';
                phoneField.append(phoneLabel, phoneInput);

                const notesField = document.createElement('div');
                notesField.className = 'field';
                const notesLabel = document.createElement('label');
                notesLabel.textContent = 'Notes (optional)';
                const notesInput = document.createElement('textarea');
                notesInput.name = `attendee-${attendee.serviceId}-notes`;
                notesInput.maxlength = '500';
                notesInput.value = attendee.notes;
                notesInput.placeholder = 'Style preference or anything the barber should know';
                notesField.append(notesLabel, notesInput);

                fields.append(nameField, phoneField, notesField);
                card.append(fields);

                nameInput.addEventListener('input', () => {
                    attendee.name = nameInput.value.trim();
                    updateAttendeeContinue();
                });
                phoneInput.addEventListener('input', () => {
                    attendee.phone = phoneInput.value.trim();
                    updateAttendeeContinue();
                });
                notesInput.addEventListener('input', () => {
                    attendee.notes = notesInput.value.trim();
                });

                attendeeList.append(card);
            }

            updateAttendeeContinue();
        }

        function updateAttendeeContinue() {
            const allValid = state.attendees.every((a) => a.name !== '' && a.phone !== '');
            document.getElementById('attendees-continue').disabled = !allValid;
        }

        function renderDateStrip() {
            dateStrip.replaceChildren();

            for (const option of dateOptions) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = `date-option${option.isToday ? ' is-today' : ''}`;
                button.dataset.date = option.value;
                button.setAttribute('aria-pressed', String(option.value === state.date));
                button.setAttribute('aria-label', formatLongDate(option.value));

                const weekday = document.createElement('span');
                weekday.className = 'weekday';
                weekday.textContent = option.isToday
                    ? 'Today'
                    : new Intl.DateTimeFormat('en-SZ', { weekday: 'short' }).format(option.date);

                const day = document.createElement('strong');
                day.textContent = String(option.date.getDate());

                const month = document.createElement('span');
                month.className = 'month';
                month.textContent = new Intl.DateTimeFormat('en-SZ', { month: 'short' }).format(option.date);

                button.append(weekday, day, month);
                dateStrip.append(button);
            }
        }

        function updateProgress() {
            for (const item of progressSteps) {
                const index = Number(item.dataset.progressStep);
                item.classList.toggle('is-complete', index < state.step);
                if (index === state.step) {
                    item.setAttribute('aria-current', 'step');
                } else {
                    item.removeAttribute('aria-current');
                }
            }
        }

        function showStep(step, shouldFocus = true) {
            state.step = step;
            panels.forEach((panel, index) => { panel.hidden = index !== step; });
            updateProgress();
            updateOrderSummary();

            if (shouldFocus) {
                const heading = panels[step].querySelector('h2');
                heading?.focus({ preventScroll: true });
                panels[step].scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        function cancelAvailability() {
            availabilityRequest += 1;
            availabilityController?.abort();
            availabilityController = null;
        }

        async function readApiResponse(response, label) {
            let payload;
            try {
                payload = await response.json();
            } catch {
                throw new Error(`${label} returned an invalid response. Please try again.`);
            }
            if (!response.ok) {
                throw new Error(payload.message || `${label} could not be completed. Please try again.`);
            }
            return payload;
        }

        async function fetchAvailability(date, signal) {
            const params = new URLSearchParams({
                barber: state.barber,
                date,
                services: [...state.services].join(','),
            });
            const options = { headers: { Accept: 'application/json', 'X-CSRF-Token': CSRF_TOKEN }, signal, credentials: 'include' };
            let response = await fetch(
                `${PHP_BUILTIN_SERVER ? '/api/availability.php' : '/api/availability'}?${params}`,
                options
            );

            if (!PHP_BUILTIN_SERVER && response.status === 404) {
                response = await fetch(`/api/availability.php?${params}`, options);
            }

            const payload = await readApiResponse(response, 'Availability');
            if (!Array.isArray(payload.slots)) {
                throw new Error('Availability returned an invalid list of times.');
            }
            return payload;
        }

        function updateTimeContinue() {
            document.getElementById('time-continue').disabled = !state.time;
        }

        function renderSlots(payload) {
            currentSlots = payload.slots;
            slotGrid.replaceChildren();
            slotGrid.setAttribute('aria-busy', 'false');
            availabilityDemoNote.hidden = payload.demo !== true;

            for (const slot of currentSlots) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'time-slot';
                button.textContent = slot.time;
                button.disabled = slot.available !== true;
                button.setAttribute('aria-pressed', String(slot.time === state.time));
                button.setAttribute('aria-label', `${slot.time}, ${slot.available === true ? 'available' : 'taken'}`);
                if (slot.available === true) {
                    button.addEventListener('click', () => {
                        state.time = slot.time;
                        renderSlots(payload);
                        availabilityStatus.textContent = `${slot.time} selected for ${formatShortDate(state.date)}.`;
                        updateTimeContinue();
                    });
                }
                slotGrid.append(button);
            }

            const openSlots = currentSlots.filter((slot) => slot.available === true);
            if (!openSlots.length) {
                availabilityStatus.textContent = 'No times are available on this date. Try another date or use Next available.';
            } else if (!state.time) {
                availabilityStatus.textContent = 'Select an available time.';
            }
            updateTimeContinue();
        }

        async function loadAvailability() {
            cancelAvailability();
            state.time = '';
            updateTimeContinue();
            slotGrid.replaceChildren();
            slotGrid.setAttribute('aria-busy', 'true');
            availabilityStatus.classList.remove('is-error');
            availabilityStatus.textContent = 'Loading available times...';
            availabilityDemoNote.hidden = true;

            const requestId = availabilityRequest;
            const controller = new AbortController();
            availabilityController = controller;

            try {
                const payload = await fetchAvailability(state.date, controller.signal);
                if (requestId !== availabilityRequest) return;
                renderSlots(payload);
            } catch (error) {
                if (error.name === 'AbortError' || requestId !== availabilityRequest) return;
                slotGrid.setAttribute('aria-busy', 'false');
                availabilityStatus.classList.add('is-error');
                availabilityStatus.textContent = error.message || 'Could not load times. Please try again.';
            } finally {
                if (requestId === availabilityRequest) {
                    availabilityController = null;
                }
            }
        }

        function renderOrderSummary() {
            const chosen = selectedServices();
            const totals = bookingTotals();
            const barber = barberById.get(state.barber);
            document.getElementById('summary-services').textContent = chosen.map((service) => service.name).join(', ') || '-';
            document.getElementById('summary-barber').textContent = barber ? barber.name : '-';
            document.getElementById('summary-date-time').textContent = state.date && state.time
                ? `${formatLongDate(state.date)} at ${state.time}`
                : '-';
            document.getElementById('summary-duration').textContent = totals.duration ? `${totals.duration} minutes` : '-';
            document.getElementById('summary-total').textContent = currency.format(totals.price);
        }

        function updateOrderSummary() {
            if (state.step >= 2) renderOrderSummary();
        }

        function selectDate(date) {
            if (state.date === date) return;
            state.date = date;
            state.time = '';
            renderDateStrip();
            loadAvailability();
            updateOrderSummary();
        }

        function setBarber(barberId) {
            if (state.barber === barberId) return;
            state.barber = barberId;
            state.time = '';
            document.querySelectorAll('[data-barber-id]').forEach((button) => {
                button.setAttribute('aria-pressed', String(button.dataset.barberId === state.barber));
            });
            loadAvailability();
            updateOrderSummary();
        }

        async function findNextAvailable() {
            cancelAvailability();
            const requestId = availabilityRequest;
            const controller = new AbortController();
            availabilityController = controller;
            const button = nextAvailableButton;
            button.disabled = true;
            slotGrid.replaceChildren();
            slotGrid.setAttribute('aria-busy', 'true');
            availabilityStatus.classList.remove('is-error');
            availabilityStatus.textContent = 'Searching the next 14 days...';

            const startIndex = Math.max(0, dateOptions.findIndex((option) => option.value === state.date));
            try {
                for (const option of dateOptions.slice(startIndex)) {
                    const payload = await fetchAvailability(option.value, controller.signal);
                    if (requestId !== availabilityRequest) return;
                    const firstOpenSlot = payload.slots.find((slot) => slot.available === true);
                    if (!firstOpenSlot) continue;

                    state.date = option.value;
                    state.time = firstOpenSlot.time;
                    renderDateStrip();
                    renderSlots(payload);
                    availabilityStatus.textContent = `Next available: ${formatLongDate(state.date)} at ${state.time}.`;
                    dateStrip.querySelector(`[data-date="${state.date}"]`)?.scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' });
                    updateTimeContinue();
                    updateOrderSummary();
                    return;
                }
                if (requestId === availabilityRequest) {
                    slotGrid.setAttribute('aria-busy', 'false');
                    availabilityStatus.textContent = 'No open times were found in the next 14 days. Contact the salon for help.';
                }
            } catch (error) {
                if (error.name === 'AbortError' || requestId !== availabilityRequest) return;
                slotGrid.setAttribute('aria-busy', 'false');
                availabilityStatus.classList.add('is-error');
                availabilityStatus.textContent = error.message || 'Could not search available times. Please try again.';
            } finally {
                if (requestId === availabilityRequest) {
                    availabilityController = null;
                    button.disabled = false;
                }
            }
        }

        function createReference() {
            const bytes = new Uint8Array(4);
            crypto.getRandomValues(bytes);
            return `HS-${Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('').toUpperCase()}`;
        }

        async function submitBooking() {
            if (!state.time) return;

            const errorMessage = document.getElementById('booking-error');
            const totals = bookingTotals();
            const barber = barberById.get(state.barber);

            // Build attendees from the rendered form inputs
            const attendees = state.attendees.map((attendee) => {
                const nameInput = document.querySelector(`input[name="attendee-${attendee.serviceId}-name"]`);
                const phoneInput = document.querySelector(`input[name="attendee-${attendee.serviceId}-phone"]`);
                const notesInput = document.querySelector(`textarea[name="attendee-${attendee.serviceId}-notes"]`);
                return {
                    service_id: attendee.serviceId,
                    customer_name: nameInput ? nameInput.value.trim() : attendee.name,
                    customer_phone: phoneInput ? phoneInput.value.trim() : attendee.phone,
                    customer_notes: notesInput ? notesInput.value.trim() : attendee.notes,
                };
            });

            if (attendees.some((a) => a.customer_name === '' || a.customer_phone === '')) {
                errorMessage.textContent = 'Please fill in name and phone for every attendee.';
                errorMessage.hidden = false;
                return false;
            }

            const payload = {
                services: selectedServices().map((service) => service.id),
                barber: state.barber,
                date: state.date,
                time: state.time,
                durationMinutes: totals.duration,
                total: totals.price,
                attendees,
            };

            errorMessage.hidden = true;

            try {
                const options = {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
                    body: JSON.stringify(payload),
                };
                let response = await fetch(
                    PHP_BUILTIN_SERVER ? '/api/bookings.php' : '/api/bookings',
                    { ...options, credentials: 'include' }
                );
                if (!PHP_BUILTIN_SERVER && response.status === 404) {
                    response = await fetch('/api/bookings.php', options);
                }
                const result = await readApiResponse(response, 'Booking');
                const booking = {
                    ...payload,
                    barber: typeof result.barber === 'string' ? result.barber : payload.barber,
                    barberName: typeof result.barberName === 'string' && result.barberName.trim()
                        ? result.barberName.trim()
                        : (barber ? barber.name : 'Any available'),
                    reference: typeof result.reference === 'string' && result.reference.trim()
                        ? result.reference.trim()
                        : createReference(),
                    demo: result.demo === true,
                    smsSent: result.smsSent === true,
                    attendeeCount: typeof result.attendee_count === 'number' ? result.attendee_count : attendees.length,
                };
                state.confirmed = booking;
                renderConfirmation(booking);
                showStep(3);
                return true;
            } catch (error) {
                errorMessage.textContent = error.message || 'Your booking could not be submitted. Please try again.';
                errorMessage.hidden = false;
                return false;
            }
        }

        function renderConfirmation(booking) {
            const chosen = selectedServices();
            const summary = document.getElementById('confirmation-summary');
            summary.replaceChildren();
            const attendees = booking.attendees || [];
            const details = [
                `Attendees: ${attendees.length}`,
                `Services: ${chosen.map((service) => service.name).join(', ')}`,
                `Barber: ${booking.barberName}`,
                `Date and time: ${formatLongDate(booking.date)} at ${booking.time}`,
                `Duration: ${booking.durationMinutes} minutes`,
                `Total: ${currency.format(booking.total)}`,
            ];
            for (const detail of details) {
                const line = document.createElement('p');
                line.textContent = detail;
                summary.append(line);
            }

            const attendeeLines = document.createElement('div');
            attendeeLines.style.marginTop = '.8rem';
            attendeeLines.style.fontSize = '.82rem';
            attendeeLines.style.lineHeight = '1.5';
            for (const attendee of attendees) {
                const line = document.createElement('p');
                line.textContent = `${attendee.customer_name} · ${attendee.customer_phone} · ${serviceNameById(attendee.service_id)}`;
                attendeeLines.append(line);
            }
            if (attendeeLines.children.length > 0) {
                summary.append(attendeeLines);
            }

            document.getElementById('confirmation-reference').textContent = booking.reference;
            const firstPhone = attendees.length > 0 ? attendees[0].customer_phone : '';
            document.getElementById('sms-note').textContent = booking.demo
                ? `SMS reminders are not connected in this demo. No message was sent.`
                : booking.smsSent
                    ? `An SMS reminder was sent to ${firstPhone}.`
                    : `Your request is saved. The salon can contact you to confirm the visit. SMS reminders are not connected yet.`;
            const demoNote = document.getElementById('demo-confirmation-note');
            demoNote.hidden = !booking.demo;
            demoNote.textContent = booking.demo
                ? 'Demo confirmation only: this booking was not saved to the salon schedule. Connect the booking API before accepting real appointments.'
                : '';
        }

        function icsEscape(value) {
            return String(value).replace(/\\/g, '\\\\').replace(/\n/g, '\\n').replace(/,/g, '\\,').replace(/;/g, '\\;');
        }

        function toCalendarDate(date) {
            return date.toISOString().replace(/[-:]/g, '').replace(/\.\d{3}Z$/, 'Z');
        }

        function downloadCalendarEvent() {
            if (!state.confirmed) {
                alert('No booking to add to calendar. Please complete your booking first.');
                return;
            }
            try {
                const booking = state.confirmed;
                const [year, month, day] = booking.date.split('-').map(Number);
                const [hour, minute] = booking.time.split(':').map(Number);
                const start = new Date(year, month - 1, day, hour, minute);
                const end = new Date(start.getTime() + booking.durationMinutes * 60_000);
                const title = `${selectedServices().map((service) => service.name).join(' + ')} at Hair Studio Eswatini`;
                const description = `Booking reference: ${booking.reference}\nBarber: ${booking.barberName}\nTotal: ${currency.format(booking.total)}`;
                const calendar = [
                    'BEGIN:VCALENDAR',
                    'VERSION:2.0',
                    'PRODID:-//Hair Studio//Booking//EN',
                    'CALSCALE:GREGORIAN',
                    'BEGIN:VEVENT',
                    `UID:${icsEscape(booking.reference)}@hair-studio`,
                    `DTSTAMP:${toCalendarDate(new Date())}`,
                    `DTSTART:${toCalendarDate(start)}`,
                    `DTEND:${toCalendarDate(end)}`,
                    `SUMMARY:${icsEscape(title)}`,
                    `DESCRIPTION:${icsEscape(description)}`,
                    'END:VEVENT',
                    'END:VCALENDAR',
                ].join('\r\n');
                const blob = new Blob([calendar], { type: 'text/calendar;charset=utf-8' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = `hair-studio-${booking.reference}.ics`;
                link.hidden = true;
                document.body.append(link);
                link.click();
                link.remove();
                window.setTimeout(() => URL.revokeObjectURL(url), 1000);
            } catch (error) {
                alert('Could not create calendar event. Please try again.');
                console.error(error);
            }
        }

        serviceCards.forEach((card) => {
            card.addEventListener('click', () => {
                const serviceId = card.dataset.serviceId;
                if (state.services.has(serviceId)) state.services.delete(serviceId);
                else state.services.add(serviceId);
                state.time = '';
                updateServiceSelection();
            });
        });

        document.getElementById('services-continue').addEventListener('click', () => {
            if (!state.services.size) return;
            renderAttendees();
            showStep(1);
        });

        document.getElementById('attendees-continue').addEventListener('click', () => {
            renderDateStrip();
            showStep(2);
            loadAvailability();
        });

        document.getElementById('barber-options').addEventListener('click', (event) => {
            const button = event.target.closest('[data-barber-id]');
            if (button) setBarber(button.dataset.barberId);
        });

        dateStrip.addEventListener('click', (event) => {
            const button = event.target.closest('[data-date]');
            if (button) selectDate(button.dataset.date);
        });

        nextAvailableButton.addEventListener('click', findNextAvailable);
        document.getElementById('time-continue').addEventListener('click', async () => {
            if (!state.time) return;
            await submitBooking();
        });
        document.querySelectorAll('[data-back-step]').forEach((button) => {
            button.addEventListener('click', () => showStep(Number(button.dataset.backStep)));
        });
        document.getElementById('add-to-calendar').addEventListener('click', downloadCalendarEvent);

        createDateOptions();
        updateServiceSelection();
        renderDateStrip();
    </script>
</body>
</html>
