<?php

return [
    'permissions' => [
        'grading.view' => 'FR-23: read scoped closed answer scripts and grade history',
        'grading.auto' => 'FR-22: run objective grading on closed attempts',
        'grading.manual' => 'FR-23: grade configured manual questions',
        'grading.override' => 'FR-23: append reasoned corrections to existing grades',
        'results.view' => 'FR-25: read scoped staff result versions and reviews',
        'results.calculate' => 'FR-24: calculate and submit exact result versions',
        'results.review' => 'FR-25: independently approve or reject result versions',
        'results.publish' => 'FR-26: publish an independently approved result version',
        'results.revoke' => 'FR-26: revoke an active result publication with a reason',
        'student_results.view' => 'FR-27: read own active published results',
    ],
    'initial_grants' => [
        'system_administrator' => ['grading.view', 'grading.auto', 'grading.manual', 'grading.override', 'results.view', 'results.calculate', 'results.review', 'results.publish', 'results.revoke'],
        'examination_officer' => ['grading.view', 'grading.auto', 'results.view', 'results.calculate', 'results.review', 'results.publish', 'results.revoke'],
        'department_head' => ['results.view', 'results.review'],
        'instructor' => ['grading.view', 'grading.auto', 'grading.manual', 'grading.override', 'results.view', 'results.calculate', 'results.review'],
        'academic_dean' => ['results.view'],
        'auditor_quality_assurance' => ['results.view'],
        'student' => ['student_results.view'],
        'ict_support_officer' => [],
    ],
];
