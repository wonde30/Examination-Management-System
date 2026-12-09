<?php

return [
    'permissions' => [
        'dashboard.view' => 'FR-35: view widgets allowed by underlying scoped capabilities',
        'notifications.view' => 'FR-30: read own in-app notifications and announcements',
        'announcements.manage' => 'FR-30: manage global or scoped announcement audiences',
        'reports.view' => 'FR-28: read scoped schedule, participation and paper history reports',
        'reports.answers' => 'FR-28: read scoped submitted-answer reports',
        'reports.results' => 'FR-28: read scoped published result reports',
        'reports.export' => 'FR-36: export authorized reports as CSV, XLSX or PDF',
        'backups.view' => 'FR-34: read protected backup/restore metadata',
        'backups.manage' => 'FR-34: trusted CLI backup and isolated empty-schema restore',
    ],
    'initial_grants' => [
        'system_administrator' => ['dashboard.view', 'notifications.view', 'announcements.manage', 'reports.view', 'reports.answers', 'reports.results', 'reports.export', 'backups.view', 'backups.manage'],
        'examination_officer' => ['dashboard.view', 'notifications.view', 'announcements.manage', 'reports.view', 'reports.answers', 'reports.results', 'reports.export'],
        'department_head' => ['dashboard.view', 'notifications.view', 'announcements.manage', 'reports.view', 'reports.results', 'reports.export'],
        'instructor' => ['dashboard.view', 'notifications.view', 'announcements.manage', 'reports.view', 'reports.answers', 'reports.results', 'reports.export'],
        'academic_dean' => ['dashboard.view', 'notifications.view', 'reports.view', 'reports.results', 'reports.export'],
        'auditor_quality_assurance' => ['dashboard.view', 'notifications.view', 'reports.view', 'reports.results', 'reports.export'],
        'student' => ['dashboard.view', 'notifications.view'],
        'ict_support_officer' => ['dashboard.view', 'notifications.view'],
    ],
];
