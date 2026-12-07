<?php

return [
    'max_upload_bytes' => (int) env('MEDIA_MAX_UPLOAD_BYTES', 25 * 1024 * 1024),
    'allowed_mime_types' => [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/heic',
        'video/mp4',
        'video/quicktime',
    ],
];
