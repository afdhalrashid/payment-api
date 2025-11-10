<?php

return [
    'api' => [
        'throttle:60,1',
        'bindings',
    ],
    
    'payment' => [
        'throttle:' . env('PAYMENT_RATE_LIMIT', 60) . ',1',
    ],
];
