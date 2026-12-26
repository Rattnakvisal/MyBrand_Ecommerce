<?php

declare(strict_types=1);

require_once __DIR__ . '/env.php';

return [
    'client_id'     => (string)(getenv('GOOGLE_CLIENT_ID') ?: ''),
    'client_secret' => (string)(getenv('GOOGLE_CLIENT_SECRET') ?: ''),
    'redirect_uri'  => (string)(getenv('GOOGLE_REDIRECT_URI')
        ?: 'http://localhost/MyBrand_Ecommerce/auth/google/google-callback.php'),
];
