<?php

declare(strict_types=1);

use App\Http\Controller\ScheduleController;

return [
    [
        'method' => 'GET',
        'path' => '/api/schedules',
        'handler' => [
            ScheduleController::class,
            'index',
        ],
    ],
    [
        'method' => 'GET',
        'path' => '/api/agencies/{agencyId}/schedules',
        'handler' => [
            ScheduleController::class,
            'indexByAgencyId',
        ],
    ],
];
