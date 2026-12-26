<?php

declare(strict_types=1);

require_once __DIR__ . '/env.php';

function cleanGoogleSecret(string $secret): string
{
    // Copying a wrapped OAuth secret can introduce spaces or line breaks.
    return preg_replace('/\s+/u', '', $secret) ?? '';
}

function telegramConfigured(string $token, string $chat): bool
{
    // A token suffix alone produces a 404 even when the chat ID is valid.
    return preg_match('/^[0-9]+:[A-Za-z0-9_-]{30,}$/D', $token) === 1
        && preg_match('/^(?:-?[0-9]+|@[A-Za-z0-9_]+)$/D', $chat) === 1;
}

/**
 * Loads current config values (local PHP file first, then .env fallback).
 */
function loadGoogleConfig(): array
{
    $localPath = __DIR__ . '/google.local.php';
    $defaultRedirect = 'http://localhost/MyBrand_Ecommerce/auth/google/google-callback.php';
    $cfg = is_file($localPath) ? (array)(require $localPath) : (array)(require dirname($localPath) . '/google.php');
    $clientId     = trim((string)($cfg['client_id'] ?? ''));
    $clientSecret = trim((string)($cfg['client_secret'] ?? ''));
    $redirectUri  = trim((string)($cfg['redirect_uri'] ?? ''));

    if ($clientId === '' || $clientId === 'YOUR_NEW_CLIENT_ID') {
        $clientId = trim((string)(getenv('GOOGLE_CLIENT_ID') ?: ''));
    }
    if ($clientSecret === '' || $clientSecret === 'YOUR_NEW_CLIENT_SECRET') {
        $clientSecret = trim((string)(getenv('GOOGLE_CLIENT_SECRET') ?: ''));
    }
    if ($redirectUri === '') {
        $redirectUri = trim((string)(getenv('GOOGLE_REDIRECT_URI') ?: $defaultRedirect));
    }

    return [
        'client_id'     => $clientId,
        'client_secret' => cleanGoogleSecret($clientSecret),
        'redirect_uri'  => $redirectUri,
    ];
}

function loadTelegramConfig(): array
{
    $telegramPath = __DIR__ . '/telegram.php';
    $cfg = is_file($telegramPath) ? (array)(require $telegramPath) : [];
    $botToken = trim((string)($cfg['bot_token'] ?? ''));
    $chatId   = trim((string)($cfg['chat_id'] ?? ''));
    $username = trim((string)($cfg['username'] ?? ''));

    if ($botToken === '') $botToken = trim((string)(getenv('TELEGRAM_BOT_TOKEN') ?: ''));
    if ($chatId === '')   $chatId   = trim((string)(getenv('TELEGRAM_CHAT_ID') ?: ''));
    if ($username === '') $username = trim((string)(getenv('TELEGRAM_USERNAME') ?: ''));

    return [
        'bot_token' => $botToken,
        'chat_id'   => $chatId,
        'username'  => $username,
    ];
}
