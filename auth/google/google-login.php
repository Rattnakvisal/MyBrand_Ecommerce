<?php

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../../config/conn.php';
require_once __DIR__ . '/../../vendor/autoload.php';

require_once __DIR__ . '/../../config/integrations.php';
$cfg = loadGoogleConfig();

$clientId     = trim((string)($cfg['client_id'] ?? ''));
$clientSecret = trim((string)($cfg['client_secret'] ?? ''));
$redirectUri  = trim((string)($cfg['redirect_uri'] ?? ''));

// Guard against missing or placeholder OAuth credentials before redirecting to Google
$placeholders = ['YOUR_NEW_CLIENT_ID', 'YOUR_NEW_CLIENT_SECRET', ''];
if (
    in_array($clientId, $placeholders, true) ||
    in_array($clientSecret, $placeholders, true) ||
    $redirectUri === ''
) {
    header('Location: /MyBrand_Ecommerce/auth/Log/login.php?error=google_config');
    exit;
}

$client = new Google_Client();
$client->setClientId($clientId);
$client->setClientSecret($clientSecret);
$client->setRedirectUri($redirectUri);

$client->addScope('email');
$client->addScope('profile');
$client->setAccessType('offline');
$client->setPrompt('select_account consent');

try {
    $state = bin2hex(random_bytes(16));
} catch (Exception $e) {
    $state = bin2hex(openssl_random_pseudo_bytes(16));
}
$_SESSION['google_oauth_state'] = $state;
$client->setState($state);

header('Location: ' . $client->createAuthUrl());
exit;
