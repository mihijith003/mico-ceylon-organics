<?php

return [
    /*
     | After drying, the graded quantity may differ from the dried quantity by this share (in %) without an
     | explanation. A bigger gap needs a written reason. Set GRADING_TOLERANCE_PERCENT in .env to change it
     | (then run `php artisan config:clear`).
     */
    'grading_tolerance_percent' => (float) env('GRADING_TOLERANCE_PERCENT', 2),

    /*
     | Why fruit was written off while sorting raw fruit (rotten or damaged quantities). One is chosen for every lot
     | that has waste. "Other" needs a note. Order is the order shown.
     */
    'waste_reasons' => [
        'Rotten on arrival',
        'Spoiled in storage',
        'Damaged in transport',
        'Pest damage',
        'Other',
    ],
];
