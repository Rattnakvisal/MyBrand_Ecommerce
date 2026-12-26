<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

/**
 * Location Proxy for OpenStreetMap Nominatim:
 * 1) Reverse geocode: ?lat=11.5564&lon=104.9282&lang=en
 * 2) Forward search:  ?q=Aeon+Mall+2&lang=en
 * Caches responses locally under storage/geocode_cache to keep checkout fast and respect Nominatim usage limits.
 */

$lang = isset($_GET['lang']) ? preg_replace('/[^a-zA-Z\-]/', '', (string)$_GET['lang']) : 'en';
if ($lang === '') $lang = 'en';

$queryText = trim((string)($_GET['q'] ?? ''));
$isSearch  = ($queryText !== '');

$projectRoot = dirname(__DIR__);
$cacheDir = $projectRoot . '/storage/geocode_cache';
if (!is_dir($cacheDir)) {
    @mkdir($cacheDir, 0775, true);
}

/**
 * Shared cURL caller for Nominatim with XAMPP Windows CA bundle detection.
 */
function nominatimFetch(string $url): array
{
    $ch = curl_init($url);
    $curlOptions = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTPHEADER     => [
            'User-Agent: MyBrand_Ecommerce/1.0 (contact: support@mybrand.local)',
            'Accept: application/json',
        ],
    ];

    $caCandidates = array_filter([
        getenv('CURL_CA_BUNDLE') ?: null,
        ini_get('curl.cainfo') ?: null,
        'C:/xampp/apache/bin/curl-ca-bundle.crt',
        'C:/xampp/php/extras/ssl/cacert.pem',
    ]);

    foreach ($caCandidates as $caFile) {
        if (is_string($caFile) && is_file($caFile)) {
            $curlOptions[CURLOPT_CAINFO] = $caFile;
            break;
        }
    }

    curl_setopt_array($ch, $curlOptions);

    $res  = curl_exec($ch);
    $err  = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($res === false || $err !== '' || $code < 200 || $code >= 300) {
        return ['ok' => false, 'http_code' => $code, 'curl_error' => $err ?: null, 'data' => null];
    }

    $decoded = json_decode($res, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'http_code' => $code, 'curl_error' => 'Invalid JSON', 'data' => null];
    }

    return ['ok' => true, 'http_code' => $code, 'curl_error' => null, 'data' => $decoded];
}

/**
 * Light per-IP rate limit applied only before outbound uncached Nominatim calls.
 */
function enforceOutboundRateLimit(string $cacheDir): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $rlFile = $cacheDir . '/rate_' . sha1($ip) . '.txt';
    $now = microtime(true);
    $minInterval = 0.9; // ~1 req/sec per Nominatim policy

    if (is_file($rlFile)) {
        $last = (float)trim((string)@file_get_contents($rlFile));
        $elapsed = $now - $last;
        if ($last > 0 && $elapsed < $minInterval) {
            // Brief sleep avoids noisy 429 errors when a user drags the map pin quickly
            usleep((int)(($minInterval - $elapsed) * 1_000_000));
        }
    }
    @file_put_contents($rlFile, (string)microtime(true), LOCK_EX);
}

/* =====================================================
   MODE 1: FORWARD PLACE SEARCH (?q=...)
===================================================== */
if ($isSearch) {
    if (mb_strlen($queryText, 'UTF-8') < 2) {
        echo json_encode(['results' => []], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $cacheKey  = 'search_' . sha1(mb_strtolower($queryText, 'UTF-8') . '|' . $lang);
    $cacheFile = $cacheDir . '/' . $cacheKey . '.json';
    $ttl       = 300; // 5 min cache

    if (is_file($cacheFile) && (time() - (int)filemtime($cacheFile) <= $ttl)) {
        $cached = @file_get_contents($cacheFile);
        if ($cached !== false && $cached !== '') {
            echo $cached;
            exit;
        }
    }

    enforceOutboundRateLimit($cacheDir);

    // Prioritize Cambodia results first, then fall back globally if none found
    $khUrl = sprintf(
        'https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1&limit=5&countrycodes=kh&accept-language=%s&q=%s',
        rawurlencode($lang),
        rawurlencode($queryText)
    );
    $resp = nominatimFetch($khUrl);

    if ($resp['ok'] && empty($resp['data'])) {
        enforceOutboundRateLimit($cacheDir);
        $globalUrl = sprintf(
            'https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1&limit=5&accept-language=%s&q=%s',
            rawurlencode($lang),
            rawurlencode($queryText)
        );
        $resp = nominatimFetch($globalUrl);
    }

    if (!$resp['ok']) {
        http_response_code(502);
        echo json_encode([
            'error'      => 'Location search failed',
            'http_code'  => $resp['http_code'],
            'curl_error' => $resp['curl_error'],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $results = [];
    foreach ($resp['data'] as $item) {
        if (!isset($item['lat'], $item['lon'])) continue;
        $results[] = [
            'display_name' => (string)($item['display_name'] ?? ''),
            'lat'          => (float)$item['lat'],
            'lon'          => (float)$item['lon'],
            'address'      => is_array($item['address'] ?? null) ? $item['address'] : [],
        ];
    }

    $payload = json_encode(['results' => $results], JSON_UNESCAPED_UNICODE);
    @file_put_contents($cacheFile, $payload, LOCK_EX);
    echo $payload;
    exit;
}

/* =====================================================
   MODE 2: REVERSE GEOCODE (?lat=...&lon=...)
===================================================== */
// Guard with is_numeric before casting so missing params return 400 JSON instead of PHP 8 TypeError
$lat = (isset($_GET['lat']) && is_numeric($_GET['lat'])) ? (float)$_GET['lat'] : null;
$lon = (isset($_GET['lon']) && is_numeric($_GET['lon'])) ? (float)$_GET['lon'] : null;

if (!is_float($lat) || !is_float($lon) || !is_finite($lat) || !is_finite($lon) || $lat < -90 || $lat > 90 || $lon < -180 || $lon > 180) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid coordinates'], JSON_UNESCAPED_UNICODE);
    exit;
}

// Round to 4 decimals (~11m) to improve cache hit rate without losing street precision
$latKey    = number_format($lat, 4, '.', '');
$lonKey    = number_format($lon, 4, '.', '');
$cacheKey  = 'rev_' . sha1($latKey . '|' . $lonKey . '|' . $lang);
$cacheFile = $cacheDir . '/' . $cacheKey . '.json';
$ttl       = 300; // 5 min cache

if (is_file($cacheFile) && (time() - (int)filemtime($cacheFile) <= $ttl)) {
    $cached = @file_get_contents($cacheFile);
    if ($cached !== false && $cached !== '') {
        echo $cached;
        exit;
    }
}

enforceOutboundRateLimit($cacheDir);

$url = sprintf(
    'https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=%s&lon=%s&addressdetails=1&zoom=18&accept-language=%s',
    rawurlencode($latKey),
    rawurlencode($lonKey),
    rawurlencode($lang)
);

$resp = nominatimFetch($url);
if (!$resp['ok']) {
    http_response_code(502);
    echo json_encode([
        'error'      => 'Reverse geocode failed',
        'http_code'  => $resp['http_code'],
        'curl_error' => $resp['curl_error'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$payload = json_encode($resp['data'], JSON_UNESCAPED_UNICODE);
@file_put_contents($cacheFile, $payload, LOCK_EX);
echo $payload;
