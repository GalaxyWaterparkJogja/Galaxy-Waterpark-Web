<?php

return [
    'public_per_minute' => max(1, (int) env('RATE_LIMIT_PUBLIC_PER_MINUTE', 120)),
    'review_submissions_per_15_minutes' => max(1, (int) env('RATE_LIMIT_REVIEWS_PER_15M', 5)),
    'admin_login_per_15_minutes' => max(1, (int) env('RATE_LIMIT_ADMIN_LOGIN_PER_15M', 5)),
    'admin_dashboard_per_minute' => max(1, (int) env('RATE_LIMIT_ADMIN_PER_MINUTE', 120)),
];
