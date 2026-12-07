<?php

return [
    'passing_points' => 2.0,
    'religion_alternatives' => ['MKU100', 'MKU101', 'MKU102', 'MKU103', 'MKU104', 'MKU105'],
    'max_sks_per_semester' => 24,
    'first_semester_limit' => 24,
    'future_semester_limit' => 24,
    'milestones' => [
        'sempro_codes' => ['CSF701'],
        'sempro_names' => ['Seminar Proposal'],
        'sempro_min_semester' => 7,
        'sempro_min_credits' => 120,
        'ta_codes' => ['CSF801'],
        'ta_names' => ['Skripsi', 'Tugas Akhir'],
        'ta_target_credits' => 144,
        'ta_sks_fallback' => 6,
    ],
    'grades' => [
        ['min' => 85, 'grade' => 'A', 'points' => 4],
        ['min' => 80, 'grade' => 'A-', 'points' => 3.7],
        ['min' => 75, 'grade' => 'B+', 'points' => 3.3],
        ['min' => 70, 'grade' => 'B', 'points' => 3],
        ['min' => 65, 'grade' => 'B-', 'points' => 2.7],
        ['min' => 60, 'grade' => 'C', 'points' => 2],
        ['min' => 45, 'grade' => 'D', 'points' => 1],
        ['min' => 0, 'grade' => 'E', 'points' => 0],
    ],
    'demo_password' => env('DEMO_PASSWORD', 'DemoSiakad2026!'),
];
