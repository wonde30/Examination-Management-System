<?php

return [
    'permissions' => [
        'examinations.paper' => 'FR-33: read scoped unreleased paper content',
        'question_bank.view' => 'FR-10: read scoped question-bank content',
        'question_bank.manage' => 'FR-10: author scoped question-bank revisions',
        'question_bank.keys' => 'FR-33: read scoped restricted answer keys',
        'examinations.view' => 'FR-08: read scoped examination preparation',
        'examinations.manage' => 'FR-09: author and configure scoped examination drafts',
        'examinations.review' => 'Functional scope: independently review examination revisions',
        'examinations.release' => 'FR-15: schedule, publish, unpublish and cancel approved papers',
        'eligibility.view' => 'FR-14: read examination eligibility decisions',
        'eligibility.manage' => 'FR-14: decide examination eligibility',
        'exam_configuration.view' => 'FR-38: read examination types, rules and grading scales',
        'exam_configuration.manage' => 'FR-38: configure examination types, rules and grading scales',
    ],
    'initial_grants' => [
        'system_administrator' => ['examinations.paper', 'question_bank.view', 'question_bank.manage', 'question_bank.keys', 'examinations.view', 'examinations.manage', 'examinations.review', 'examinations.release', 'eligibility.view', 'eligibility.manage', 'exam_configuration.view', 'exam_configuration.manage'],
        'examination_officer' => ['examinations.paper', 'examinations.view', 'examinations.manage', 'examinations.review', 'examinations.release', 'eligibility.view', 'eligibility.manage', 'exam_configuration.view'],
        'department_head' => ['examinations.paper', 'question_bank.view', 'question_bank.keys', 'examinations.view', 'examinations.review', 'eligibility.view', 'exam_configuration.view'],
        'instructor' => ['examinations.paper', 'question_bank.view', 'question_bank.manage', 'question_bank.keys', 'examinations.view', 'examinations.manage', 'eligibility.view', 'eligibility.manage', 'exam_configuration.view'],
        'academic_dean' => ['examinations.view', 'exam_configuration.view'],
        'auditor_quality_assurance' => ['examinations.view', 'eligibility.view', 'exam_configuration.view'],
        'student' => [], 'ict_support_officer' => [],
    ],
];
