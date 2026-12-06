<?php

/**
 * Shared destination/route data for the public site.
 * Will move to the database once bookings go live; kept here for now so
 * the home, destinations and pricing pages all read from one place.
 */
return [
    [
        'slug' => 'nairobi-marsabit',
        'from' => 'Nairobi', 'to' => 'Marsabit', 'duration' => '9h 30m', 'price' => 18,
        'description' => 'Our flagship overnight route north out of Nairobi, with a rest stop in Isiolo.',
    ],
    [
        'slug' => 'nairobi-moyale',
        'from' => 'Nairobi', 'to' => 'Moyale', 'duration' => '13h 00m', 'price' => 24,
        'description' => 'The full corridor run to the Kenya–Ethiopia border, departing daily at dusk.',
    ],
    [
        'slug' => 'nairobi-isiolo',
        'from' => 'Nairobi', 'to' => 'Isiolo', 'duration' => '5h 15m', 'price' => 10,
        'description' => 'A fast daytime hop to Isiolo, popular with travellers continuing north.',
    ],
    [
        'slug' => 'isiolo-marsabit',
        'from' => 'Isiolo', 'to' => 'Marsabit', 'duration' => '4h 45m', 'price' => 12,
        'description' => 'Connects through the Merille plains, with a short break at Laisamis.',
    ],
    [
        'slug' => 'marsabit-laisamis',
        'from' => 'Marsabit', 'to' => 'Laisamis', 'duration' => '1h 40m', 'price' => 6,
        'description' => 'A short local leg linking Marsabit town to the Laisamis trading centre.',
    ],
    [
        'slug' => 'marsabit-north-horr',
        'from' => 'Marsabit', 'to' => 'North Horr', 'duration' => '3h 20m', 'price' => 9,
        'description' => 'Our route into Chalbi, serving the North Horr community twice weekly.',
    ],
    [
        'slug' => 'nairobi-nanyuki',
        'from' => 'Nairobi', 'to' => 'Nanyuki', 'duration' => '3h 30m', 'price' => 8,
        'description' => 'A short, scenic ride past Mt. Kenya, with several daily departures.',
    ],
    [
        'slug' => 'isiolo-moyale',
        'from' => 'Isiolo', 'to' => 'Moyale', 'duration' => '8h 10m', 'price' => 16,
        'description' => 'The northern half of the corridor, for passengers joining mid-route.',
    ],
    [
        'slug' => 'marsabit-moyale',
        'from' => 'Marsabit', 'to' => 'Moyale', 'duration' => '3h 40m', 'price' => 11,
        'description' => 'The final leg to the border, usually taken as a same-day connection.',
    ],
];
