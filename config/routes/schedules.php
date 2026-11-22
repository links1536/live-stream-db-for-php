<?php

declare(strict_types=1);

use App\Http\Controller\ScheduleController;

return [
    [
        'method' => 'POST',
        'path' => '/api/schedules',
        'handler' => [
            ScheduleController::class,
            'index',
        ],
    ],
    [
        'method' => 'POST',
        'path' => '/api/agencies/{agencyId}/schedules',
        'handler' => [
            ScheduleController::class,
            'indexByAgencyId',
        ],
    ],
];
