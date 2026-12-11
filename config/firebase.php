<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Firebase Mobile Integration
    |--------------------------------------------------------------------------
    | Aktifkan setelah Service Account JSON dari Firebase Console tersedia.
    | Pisahkan file kredensial antara environment development dan production.
    */
    'enabled' => filter_var(env('FIREBASE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    'env' => env('FIREBASE_ENV', env('APP_ENV', 'local')),

    'project_id' => env('FIREBASE_PROJECT_ID', ''),

    /*
    | Path file Service Account JSON (bisa absolut atau relatif dari base_path).
    | Contoh: storage/app/firebase/service-account-dev.json
    | WAJIB diabaikan oleh Git (jangan pernah commit file ini).
    */
    'credentials' => env('FIREBASE_CREDENTIALS', ''),

    // Firebase Auth Custom Token maksimal berlaku 3600 detik (1 jam).
    'token_ttl_seconds' => (int) env('FIREBASE_CUSTOM_TOKEN_TTL', 3600),
];
