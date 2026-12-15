<?php

/**
 * Shared destination/route data for the public site (home, destinations, pricing).
 * Ambasa Liner runs one corridor, both directions — kept in sync with the fare
 * set on scheduled trips in /admin/bookings.
 */
return [
    [
        'slug' => 'nairobi-moyale',
        'from' => 'Nairobi', 'to' => 'Moyale', 'duration' => '13h 00m', 'price' => 2500,
        'description' => 'Our overnight corridor run to the Kenya–Ethiopia border, departing daily at 7:00pm from Nairobi.',
    ],
    [
        'slug' => 'moyale-nairobi',
        'from' => 'Moyale', 'to' => 'Nairobi', 'duration' => '13h 00m', 'price' => 2500,
        'description' => 'The return leg from Moyale back to Nairobi, departing daily at 7:00pm.',
    ],
];
