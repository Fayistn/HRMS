<?php

declare(strict_types=1);

return [
    'max_kilobytes' => (int) env('DOCUMENT_UPLOAD_MAX_KB', 25600),
    'extensions' => [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt',
        'jpg', 'jpeg', 'png', 'webp',
    ],
];
