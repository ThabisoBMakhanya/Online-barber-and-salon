<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/database.php';
require_once dirname(__DIR__) . '/lib/booking_catalog.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once dirname(__DIR__) . '/lib/session.php';
startSecureSession();
requireAuth();
requireCsrf();

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_THROW_ON_ERROR);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    respond(405, ['message' => 'Use GET to request available times.']);
}

$barberInput = $_GET['barber'] ?? 'any';
$dateInput = $_GET['date'] ?? '';
$servicesInput = $_GET['services'] ?? '';
$barber = is_string($barberInput) && $barberInput !== '' ? $barberInput : 'any';
$dateValue = is_string($dateInput) ? $dateInput : '';
$serviceIds = is_string($servicesInput) && $servicesInput !== ''
    ? explode(',', $servicesInput)
    : [];
$barbers = bookingBarbers();
$barberIds = array_column(array_slice($barbers, 1), 'id');
$selectedServices = selectedBookingServices($serviceIds);

if ($barber !== 'any' && !in_array($barber, $barberIds, true)) {
    respond(400, ['message' => 'Choose a valid barber.']);
}

if ($selectedServices === null || $selectedServices === []) {
    respond(400, ['message' => 'Choose at least one valid service.']);
}

$timezone = new DateTimeZone('Africa/Mbabane');
$date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateValue, $timezone);
if ($date === false || $date->format('Y-m-d') !== $dateValue) {
    respond(400, ['message' => 'Choose a valid date.']);
}

$today = new DateTimeImmutable('today', $timezone);
if ($date < $today || $date > $today->modify('+13 days')) {
    respond(400, ['message' => 'Choose a date within the next 14 days.']);
}

try {
    $pdo = getDatabaseConnection();
    ensureBookingSchema($pdo);
    ensureAttendeeSchema($pdo);

    $statement = $pdo->prepare(
        "SELECT barber_id, TO_CHAR(appointment_time, 'HH24:MI') AS appointment_time, duration_minutes
         FROM barber_bookings
         WHERE appointment_date = :appointment_date
           AND status <> 'cancelled'"
    );
    $statement->execute(['appointment_date' => $dateValue]);
    $bookedAppointments = $statement->fetchAll();
} catch (PDOException | RuntimeException $exception) {
    error_log('Availability API database error: ' . $exception->getMessage());
    respond(503, ['message' => 'Availability is temporarily unavailable. Please try again shortly.']);
}

$duration = calculateBookingTotals($selectedServices)['duration'];
$candidateBarbers = $barber === 'any' ? $barberIds : [$barber];
$currentTime = new DateTimeImmutable('now', $timezone);
$slots = [];

foreach (bookingTimeSlots() as $time) {
    $available = $dateValue !== $today->format('Y-m-d') || $time > $currentTime->format('H:i');

    if ($available) {
        $available = false;
        foreach ($candidateBarbers as $candidateBarber) {
            $hasConflict = false;
            foreach ($bookedAppointments as $appointment) {
                if (
                    $appointment['barber_id'] === $candidateBarber
                    && bookingIntervalsOverlap(
                        $time,
                        $duration,
                        $appointment['appointment_time'],
                        (int) $appointment['duration_minutes']
                    )
                ) {
                    $hasConflict = true;
                    break;
                }
            }

            if (!$hasConflict) {
                $available = true;
                break;
            }
        }
    }

    $slots[] = ['time' => $time, 'available' => $available];
}

respond(200, ['demo' => false, 'slots' => $slots]);
