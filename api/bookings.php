<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/database.php';
require_once dirname(__DIR__) . '/lib/booking_catalog.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_THROW_ON_ERROR);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(405, ['message' => 'Use POST to submit a booking.']);
}

try {
    $payload = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException) {
    respond(400, ['message' => 'The booking request must contain valid JSON.']);
}

if (!is_array($payload)) {
    respond(400, ['message' => 'The booking request must contain valid JSON.']);
}

$customer = $payload['customer'] ?? null;
$name = is_array($customer) && is_string($customer['name'] ?? null) ? trim($customer['name']) : '';
$phone = is_array($customer) && is_string($customer['phone'] ?? null) ? trim($customer['phone']) : '';
$notes = is_array($customer) && is_string($customer['notes'] ?? null) ? trim($customer['notes']) : '';
$serviceIds = $payload['services'] ?? null;
$barberInput = $payload['barber'] ?? null;
$dateInput = $payload['date'] ?? null;
$timeInput = $payload['time'] ?? null;
$barbers = bookingBarbers();
$barberIds = array_column(array_slice($barbers, 1), 'id');
$selectedServices = is_array($serviceIds) && array_is_list($serviceIds)
    ? selectedBookingServices($serviceIds)
    : null;

if (
    $name === ''
    || preg_match('/\A[^\p{C}\r\n]{1,120}\z/u', $name) !== 1
    || !preg_match('/\A[0-9+(). \-]{7,20}\z/', $phone)
    || preg_match('/\A[\s\S]{0,500}\z/u', $notes) !== 1
    || $selectedServices === null
    || $selectedServices === []
    || !is_string($barberInput)
    || ($barberInput !== 'any' && !in_array($barberInput, $barberIds, true))
    || !is_string($dateInput)
    || !is_string($timeInput)
) {
    respond(400, ['message' => 'Enter valid booking details and choose at least one service.']);
}

if (!in_array($timeInput, bookingTimeSlots(), true)) {
    respond(400, ['message' => 'Choose a valid appointment time.']);
}

$timezone = new DateTimeZone('Africa/Mbabane');
$date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateInput, $timezone);
if ($date === false || $date->format('Y-m-d') !== $dateInput) {
    respond(400, ['message' => 'Choose a valid appointment date.']);
}

$today = new DateTimeImmutable('today', $timezone);
if ($date < $today || $date > $today->modify('+13 days')) {
    respond(400, ['message' => 'Choose a date within the next 14 days.']);
}

$currentTime = new DateTimeImmutable('now', $timezone);
if ($dateInput === $today->format('Y-m-d') && $timeInput <= $currentTime->format('H:i')) {
    respond(409, ['message' => 'That time has already passed. Choose another appointment time.']);
}

$totals = calculateBookingTotals($selectedServices);
$selectedServiceIds = array_column($selectedServices, 'id');
$candidateBarbers = $barberInput === 'any' ? $barberIds : [$barberInput];
$pdo = null;

try {
    $pdo = getDatabaseConnection();
    ensureBookingSchema($pdo);
    $pdo->beginTransaction();

    $lockStatement = $pdo->prepare('SELECT pg_advisory_xact_lock(hashtext(:appointment_date))');
    $lockStatement->execute(['appointment_date' => $dateInput]);

    $existingStatement = $pdo->prepare(
        "SELECT barber_id, TO_CHAR(appointment_time, 'HH24:MI') AS appointment_time, duration_minutes
         FROM barber_bookings
         WHERE appointment_date = :appointment_date
           AND status <> 'cancelled'"
    );
    $existingStatement->execute(['appointment_date' => $dateInput]);
    $existingAppointments = $existingStatement->fetchAll();

    $assignedBarber = null;
    foreach ($candidateBarbers as $candidateBarber) {
        $hasConflict = false;
        foreach ($existingAppointments as $appointment) {
            if (
                $appointment['barber_id'] === $candidateBarber
                && bookingIntervalsOverlap(
                    $timeInput,
                    $totals['duration'],
                    $appointment['appointment_time'],
                    (int) $appointment['duration_minutes']
                )
            ) {
                $hasConflict = true;
                break;
            }
        }

        if (!$hasConflict) {
            $assignedBarber = $candidateBarber;
            break;
        }
    }

    if ($assignedBarber === null) {
        $pdo->rollBack();
        respond(409, ['message' => 'That time is no longer available. Choose another appointment time.']);
    }

    $reference = 'HS-' . strtoupper(bin2hex(random_bytes(6)));
    $insertStatement = $pdo->prepare(
        'INSERT INTO barber_bookings (
            reference,
            service_ids,
            barber_id,
            appointment_date,
            appointment_time,
            duration_minutes,
            total_amount,
            customer_name,
            customer_phone,
            customer_notes
        ) VALUES (
            :reference,
            CAST(:service_ids AS JSONB),
            :barber_id,
            :appointment_date,
            :appointment_time,
            :duration_minutes,
            :total_amount,
            :customer_name,
            :customer_phone,
            :customer_notes
        )'
    );
    $insertStatement->execute([
        'reference' => $reference,
        'service_ids' => json_encode($selectedServiceIds, JSON_THROW_ON_ERROR),
        'barber_id' => $assignedBarber,
        'appointment_date' => $dateInput,
        'appointment_time' => $timeInput,
        'duration_minutes' => $totals['duration'],
        'total_amount' => $totals['price'],
        'customer_name' => $name,
        'customer_phone' => $phone,
        'customer_notes' => $notes,
    ]);

    $pdo->commit();
} catch (PDOException $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Booking API database error: ' . $exception->getMessage());
    respond(503, ['message' => 'The booking could not be saved right now. Please try again shortly.']);
} catch (RuntimeException $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    respond(503, ['message' => $exception->getMessage()]);
}

$barberNames = array_column($barbers, 'name', 'id');
respond(201, [
    'demo' => false,
    'reference' => $reference,
    'barber' => $assignedBarber,
    'barberName' => $barberNames[$assignedBarber],
    'smsSent' => false,
    'status' => 'pending',
]);
