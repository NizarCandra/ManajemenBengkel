<?php

return [
    // Two bookings can share the same service start time.
    'service_slot_capacity' => 2,

    // Service start times are two hours apart, excluding Dzuhur and Ashar breaks.
    'service_slots' => [
        '08:00', '10:00', '13:00', '16:00',
    ],
];
