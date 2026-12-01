<?php

return [
    'test_2fa_code' => env('AUTH_2FA_TEST_CODE', '123456'),
    'max_campaign_contacts' => (int) env('MAX_CAMPAIGN_CONTACTS', 500),
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),
    'finance_report_recipient' => env('FINANCE_REPORT_EMAIL', 'finance@callforce.local'),
];
