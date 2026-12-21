<?php
declare(strict_types=1);

function bookingServices(): array
{
    return [
        [
            'id' => 'classic-cut',
            'name' => 'Classic Cut',
            'duration' => 30,
            'price' => 250,
            'description' => 'A tailored cut with clean edges and an easy-to-wear finish.',
        ],
        [
            'id' => 'skin-fade',
            'name' => 'Skin Fade',
            'duration' => 45,
            'price' => 300,
            'description' => 'A smooth blend, crisp outline, and careful finish.',
        ],
        [
            'id' => 'beard-trim',
            'name' => 'Beard Trim',
            'duration' => 20,
            'price' => 150,
            'description' => 'Even out the length and refine the shape around your beard.',
        ],
    ];
}

function bookingBarbers(): array
{
    return [
        ['id' => 'any', 'name' => 'Any available', 'initials' => 'A'],
        ['id' => 'barber-1', 'name' => 'Barber 1', 'initials' => '1'],
        ['id' => 'barber-2', 'name' => 'Barber 2', 'initials' => '2'],
        ['id' => 'barber-3', 'name' => 'Barber 3', 'initials' => '3'],
    ];
}

function bookingTimeSlots(): array
{
    return [
        '09:00', '09:30', '10:00', '10:30', '11:00', '11:30',
        '13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00',
    ];
}

function selectedBookingServices(array $serviceIds): ?array
{
    $servicesById = [];
    foreach (bookingServices() as $service) {
        $servicesById[$service['id']] = $service;
    }

    $selectedServices = [];
    foreach ($serviceIds as $serviceId) {
        if (!is_string($serviceId) || !isset($servicesById[$serviceId]) || isset($selectedServices[$serviceId])) {
            return null;
        }

        $selectedServices[$serviceId] = $servicesById[$serviceId];
    }

    return array_values($selectedServices);
}

function calculateBookingTotals(array $services): array
{
    return array_reduce(
        $services,
        static fn (array $totals, array $service): array => [
            'duration' => $totals['duration'] + $service['duration'],
            'price' => $totals['price'] + $service['price'],
        ],
        ['duration' => 0, 'price' => 0]
    );
}

function bookingTimeToMinutes(string $time): int
{
    [$hours, $minutes] = array_map('intval', explode(':', $time));

    return ($hours * 60) + $minutes;
}

function bookingIntervalsOverlap(string $firstStart, int $firstDuration, string $secondStart, int $secondDuration): bool
{
    $firstStartMinutes = bookingTimeToMinutes($firstStart);
    $secondStartMinutes = bookingTimeToMinutes($secondStart);

    return $firstStartMinutes < ($secondStartMinutes + $secondDuration)
        && ($firstStartMinutes + $firstDuration) > $secondStartMinutes;
}
