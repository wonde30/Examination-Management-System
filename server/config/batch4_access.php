<?php

return [
    'permissions' => [
        'delivery.view' => 'FR-16: view own assigned schedules and attempt receipts',
        'delivery.start' => 'FR-21: start or resume own eligible examination attempt',
        'delivery.respond' => 'FR-19: read own live paper, autosave and submit answers',
        'attempts.view' => 'FR-29: read scoped participation metadata without answers',
        'attempts.void' => 'FR-21: void an in-progress attempt with a recorded reason',
    ],
    'initial_grants' => [
        'student' => ['delivery.view', 'delivery.start', 'delivery.respond'],
        'system_administrator' => ['attempts.view', 'attempts.void'],
        'examination_officer' => ['attempts.view', 'attempts.void'],
        'department_head' => ['attempts.view'],
        'instructor' => ['attempts.view'],
        'academic_dean' => ['attempts.view'],
        'auditor_quality_assurance' => ['attempts.view'],
        'ict_support_officer' => [],
    ],
];
