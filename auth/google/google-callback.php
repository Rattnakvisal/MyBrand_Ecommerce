<?php

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../config/conn.php';
require_once __DIR__ . '/../Helper/token.php';
require_once __DIR__ . '/../Helper/helpers.php';

/* ---------------------------------
   Ensure PDO ($conn)
---------------------------------- */
if (!isset($conn) || !($conn instanceof PDO)) {
    if (isset($pdo) && $pdo instanceof PDO) {
        $conn = $pdo;
    }
}
if (!isset($conn) || !($conn instanceof PDO)) {
    http_response_code(500);
    die('Database connection not available');
}

/* ---------------------------------
   Load Google config (local first)
---------------------------------- */
require_once __DIR__ . '/../../config/integrations.php';
$cfg = loadGoogleConfig();

function go_login(string $q = ''): void
{
    header('Location: /MyBrand_Ecommerce/auth/Log/login.php' . $q);
    exit;
}

/* ---------------------------------
   Validate query
---------------------------------- */
if (!isset($_GET['code'])) {
    go_login('?error=no_code');
}

/* ---------------------------------
   OAuth STATE check (CSRF)
---------------------------------- */
$sessionState = (string)($_SESSION['google_oauth_state'] ?? '');
$queryState   = (string)($_GET['state'] ?? '');

if ($sessionState === '' || $queryState === '' || !hash_equals($sessionState, $queryState)) {
    unset($_SESSION['google_oauth_state']);
    go_login('?error=oauth_state');
}
unset($_SESSION['google_oauth_state']);

/* ---------------------------------
   Google client
---------------------------------- */
$clientId     = trim((string)($cfg['client_id'] ?? ''));
$clientSecret = trim((string)($cfg['client_secret'] ?? ''));
$redirectUri  = trim((string)($cfg['redirect_uri'] ?? ''));

$placeholders = ['YOUR_NEW_CLIENT_ID', 'YOUR_NEW_CLIENT_SECRET', ''];
if (
    in_array($clientId, $placeholders, true) ||
    in_array($clientSecret, $placeholders, true) ||
    $redirectUri === ''
) {
    go_login('?error=google_config');
}

$client = new Google_Client();
$client->setClientId($clientId);
$client->setClientSecret($clientSecret);
$client->setRedirectUri($redirectUri);

$token = $client->fetchAccessTokenWithAuthCode((string)$_GET['code']);
if (!empty($token['error'])) {
    error_log('Google token error: ' . (string)$token['error']);
    go_login('?error=google_token');
}

$client->setAccessToken($token);

/* ---------------------------------
   Get Google user info
---------------------------------- */
$oauth = new Google_Service_Oauth2($client);
$gUser = $oauth->userinfo->get();

$googleId = (string)($gUser->id ?? '');
$email    = strtolower(trim((string)($gUser->email ?? '')));
$name     = trim((string)($gUser->name ?? ''));
$picture  = trim((string)($gUser->picture ?? ''));

if ($googleId === '' || $email === '') {
    go_login('?error=google_userinfo');
}
if ($name === '') $name = 'User';

/* ---------------------------------
   1) Find by google_id
---------------------------------- */
$stmt = $conn->prepare(
    "SELECT user_id, name, email, role, status
     FROM users
     WHERE google_id = ?
     LIMIT 1"
);
$stmt->execute([$googleId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if ($user) {
    $user['picture'] = $picture;
}

/* ---------------------------------
   2) If not found: link by email OR create
---------------------------------- */
if (!$user) {
    // try existing email
    $stmt = $conn->prepare(
        "SELECT user_id, name, email, role, status
         FROM users
         WHERE email = ?
         LIMIT 1"
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user) {
        // link google to existing account and persist avatar when available
        $stmt = $conn->prepare(
            "UPDATE users
             SET google_id = ?, provider = 'google', avatar_url = COALESCE(NULLIF(avatar_url, ''), ?)
             WHERE user_id = ?"
        );
        $stmt->execute([$googleId, $picture !== '' ? $picture : null, $user['user_id']]);

        // update name if empty
        if (empty($user['name'])) {
            $stmt = $conn->prepare("UPDATE users SET name = ? WHERE user_id = ?");
            $stmt->execute([$name, $user['user_id']]);
            $user['name'] = $name;
        }

        $user['picture'] = $picture;
    } else {
        // create new user (DEFAULT ROLE = customer)
        $generatedPasswordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        $stmt = $conn->prepare(
            "INSERT INTO users (name, email, avatar_url, password, role, provider, google_id, email_verified, created_at)
             VALUES (?, ?, ?, ?, 'customer', 'google', ?, 1, NOW())"
        );
        $stmt->execute([$name, $email, $picture !== '' ? $picture : null, $generatedPasswordHash, $googleId]);

        $user = [
            'user_id' => (int)$conn->lastInsertId(),
            'name'    => $name,
            'email'   => $email,
            'role'    => 'customer',
            'status'  => 'active',
            'picture' => $picture,
        ];
    }
}

// Block inactive or blocked accounts from completing OAuth login
$userStatus = strtolower(trim((string)($user['status'] ?? 'active')));
if (in_array($userStatus, ['inactive', 'blocked', 'disabled'], true)) {
    go_login('?error=account_inactive');
}

/* ---------------------------------
   Login + Redirect by role
---------------------------------- */
login_set_session_and_cookie($conn, $user);
regenerate_csrf_token();
redirect_by_role((string)($user['role'] ?? 'customer'));
