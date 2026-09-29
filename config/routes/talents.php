<?php

declare(strict_types=1);

use App\Http\Controller\TalentController;

return [
    [
        'method' => 'GET',
        'path' => '/api/talents',
        'handler' => [
            TalentController::class,
            'index',
        ],
    ],
    /*
    [
        'method' => 'GET',
        'path' => '/api/talents/{id}',
        'handler' => [
            TalentController::class,
            'show',
        ],
    ],
    */
];
