<?php

return [
    'firebase' => [
        'project_id' => env('FCM_PROJECT_ID', env('FIREBASE_PROJECT_ID', 'pawsocial-9acf9')),
        'fcm_enabled' => filter_var(env('FCM_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'credentials_path' => env('FCM_CREDENTIALS_PATH', 'storage/app/firebase-service-account.json'),
    ],
];
