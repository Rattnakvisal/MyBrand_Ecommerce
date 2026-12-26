<?php

declare(strict_types=1);

/**
 * Loads project .env once into both $_ENV and process environment (getenv()).
 * Uses safeLoad() so missing .env files never break local or server setups.
 */
if (!defined('MYBRAND_ENV_LOADED')) {
    define('MYBRAND_ENV_LOADED', true);

    $rootDir = dirname(__DIR__);
    $autoload = $rootDir . '/vendor/autoload.php';

    if (is_file($rootDir . '/.env') && is_file($autoload)) {
        require_once $autoload;

        if (class_exists(\Dotenv\Dotenv::class)) {
            // createUnsafeImmutable populates getenv() in addition to $_ENV/$_SERVER
            \Dotenv\Dotenv::createUnsafeImmutable($rootDir)->safeLoad();
        }
    }
}
