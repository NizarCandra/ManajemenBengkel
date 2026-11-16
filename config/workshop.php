<?php

return [
    /*
     * One scheduled booking is accepted per hour, regardless of source. The
     * remaining mechanics stay available for walk-in and offline work.
     */
    'service_slot_capacity' => 1,

    // Service slots shown to customers. One slot represents one full hour.
    // The workshop pauses bookings at 12:00 (Dzuhur) and 15:00 (Ashar).
    'service_slots' => [
        '08:00', '09:00', '10:00', '11:00', '13:00', '14:00', '16:00',
    ],
];
