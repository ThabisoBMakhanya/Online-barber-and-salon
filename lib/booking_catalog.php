<?php
declare(strict_types=1);

function bookingServices(): array
{
    return [
        [
            'id' => 'plain-cut',
            'name' => 'Plain Cut',
            'duration' => 30,
            'price' => 40,
            'description' => 'A clean, straightforward haircut with neat edges and a tidy finish.',
        ],
        [
            'id' => 'fade-haircut',
            'name' => 'Fade Haircut',
            'duration' => 45,
            'price' => 50,
            'description' => 'Our signature fade: a smooth blend, crisp outline and careful finish.',
        ],
        [
            'id' => 'kids-haircut',
            'name' => 'Kids Haircut',
            'duration' => 30,
            'price' => 30,
            'estimated' => true,
            'description' => 'Fresh, neat haircuts for kids. Estimated price; confirmed at booking.',
        ],
        [
            'id' => 'beard-trim',
            'name' => 'Beard Trim',
            'duration' => 20,
            'price' => 30,
            'estimated' => true,
            'description' => 'Shape and tidy your beard with clean lines and a sharp finish. Estimated price; confirmed at booking.',
        ],
        [
            'id' => 'black-dye',
            'name' => 'Black Dye',
            'duration' => 60,
            'price' => 100,
            'description' => 'Full black hair dye for an even, rich, long-lasting colour.',
        ],
        [
            'id' => 'hair-colour',
            'name' => 'Hair Colour / Dye',
            'duration' => 60,
            'price' => 120,
            'estimated' => true,
            'description' => 'Permanent colour in other shades beyond black. Estimated from E120; final quote depends on hair length and density.',
        ],
        [
            'id' => 'hair-enhancement',
            'name' => 'Hair Enhancement',
            'duration' => 45,
            'price' => 100,
            'estimated' => true,
            'description' => 'Treatments and styling to enhance texture, volume and shine. Estimated price; confirmed at booking.',
        ],
        [
            'id' => 'hair-treatment',
            'name' => 'Hair Treatment',
            'duration' => 45,
            'price' => 50,
            'description' => 'A conditioning hair treatment to refresh and nourish your hair.',
        ],
        [
            'id' => 'haircut-facial-combo',
            'name' => 'Haircut + Facial Combo',
            'duration' => 75,
            'price' => 130,
            'estimated' => true,
            'description' => 'Our new combo: a fresh haircut paired with a deep-cleansing facial. Estimated price; confirmed at booking.',
        ],
        [
            'id' => 'wash-massage',
            'name' => 'Wash & Massage',
            'duration' => 30,
            'price' => 50,
            'estimated' => true,
            'description' => 'A relaxing hair wash and scalp massage. Estimated price; confirmed at booking.',
        ],
        [
            'id' => 'dreadlocks-planting',
            'name' => 'Dreadlocks Planting',
            'duration' => 90,
            'price' => 250,
            'description' => 'Full dreadlocks planting and installation, neatly sectioned and finished.',
        ],
        [
            'id' => 'dreadlocks-care',
            'name' => 'Dreadlocks Care & Retouch',
            'duration' => 60,
            'price' => 120,
            'estimated' => true,
            'description' => 'Wash, care and retouch for existing dreadlocks. Estimated price; confirmed at booking.',
        ],
        [
            'id' => 'manicure-nail-polish',
            'name' => 'Manicure + Nail Polish',
            'duration' => 45,
            'price' => 120,
            'description' => 'A full manicure finished with nail polish for neat, polished hands.',
        ],
    ];
}

function bookingServiceName(string $serviceId): string
{
    static $names = null;
    if ($names === null) {
        $names = array_column(bookingServices(), 'name', 'id') + [
            // Names used by earlier versions of the catalog, kept for existing bookings.
            'classic-cut' => 'Classic Cut',
            'skin-fade' => 'Skin Fade',
            'beard-trim' => 'Beard Trim',
            'bald' => 'Bald Shave',
            'high-top-fade' => 'High Top Fade',
            'taper-cut' => 'Taper Cut',
            'line-up' => 'Line Up',
            'twist-out' => 'Twist Out',
            'box-braids' => 'Box Braids',
            'cornrows' => 'Cornrows',
            'kids-haircut' => 'Kids Haircut',
            'haircut-facial-combo' => 'Haircut + Facial Combo',
            'hair-colour' => 'Hair Colour / Dye',
            'hair-enhancement' => 'Hair Enhancement',
            'wash-massage' => 'Wash & Massage',
            'dreadlocks-care' => 'Dreadlocks Care',
        ];
    }

    return $names[$serviceId] ?? ucwords(str_replace(['-', '_'], ' ', $serviceId));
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
