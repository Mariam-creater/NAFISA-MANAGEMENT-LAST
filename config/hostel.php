<?php

return [
    'name' => env('HOSTEL_NAME', 'Cyclemat Hostel'),
    'full_name' => env('HOSTEL_FULL_NAME', 'Cyclemat Hostel Management System'),
    'short_code' => 'CH',
    'receipt_prefix' => 'CMH',
    'location' => env('HOSTEL_LOCATION', 'Makerere Kikoni'),
    'contact_person' => env('HOSTEL_CONTACT_PERSON', 'Fatuma'),
    'phone' => env('HOSTEL_PHONE', '0774067242 / 0702368032'),
    'email' => env('HOSTEL_EMAIL', 'Fatumaalibarakadobo@gmail.com'),
    'backup_email' => env('BACKUP_MAIL_TO', 'Fatumaalibarakadobo@gmail.com'),
    'cron_secret' => env('CRON_SECRET'),
    'receipt_banner' => 'Cyclemat Hostel | Makerere Kikoni | Tel: Fatuma 0774067242 / 0702368032 | Fatumaalibarakadobo@gmail.com',
];
