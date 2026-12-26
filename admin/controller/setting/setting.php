<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../config/conn.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pdo = $pdo ?? ($conn ?? null);
if (!$pdo instanceof PDO) {
    http_response_code(500);
    exit('Database connection missing.');
}

// Require admin or staff before emitting HTML
$role = strtolower((string)($_SESSION['role'] ?? ''));
if (empty($_SESSION['user_id']) || !in_array($role, ['admin', 'staff'], true)) {
    header('Location: /MyBrand_Ecommerce/auth/Log/login.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
$csrf = (string)$_SESSION['csrf'];
$flash = null;

$configDir       = __DIR__ . '/../../../config';
$googleLocalPath = $configDir . '/google.local.php';
$telegramPath    = $configDir . '/telegram.php';
$defaultRedirect = 'http://localhost/MyBrand_Ecommerce/auth/google/google-callback.php';

/**
 * Safely writes a PHP array config file using var_export to prevent code injection.
 */
function writePhpConfigFile(string $path, array $data, string $headerComment): bool
{
    $lines = [
        "<?php",
        "",
        "declare(strict_types=1);",
        "",
        "require_once __DIR__ . '/env.php';",
        "",
        "// {$headerComment}",
        "return " . var_export($data, true) . ";",
        "",
    ];
    $ok = file_put_contents($path, implode("\n", $lines), LOCK_EX) !== false;
    if ($ok && function_exists('opcache_invalidate')) {
        @opcache_invalidate($path, true);
    }
    return $ok;
}

function maskSecret(string $val): string
{
    $len = strlen($val);
    if ($len === 0) return '';
    if ($len <= 6) return str_repeat('•', $len);
    return str_repeat('•', min(12, $len - 4)) . substr($val, -4);
}

require_once $configDir . '/integrations.php';

$googleCfg   = loadGoogleConfig();
$telegramCfg = loadTelegramConfig();

/* =====================================================
   POST ACTIONS (ADMIN ONLY + CSRF)
===================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if ($role !== 'admin') {
        $flash = ['type' => 'error', 'text' => 'Only administrators can modify settings.'];
    } elseif (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $flash = ['type' => 'error', 'text' => 'Invalid CSRF token. Please refresh and try again.'];
    } elseif ($action === 'toggle_gateway') {
        $methodId = (int)($_POST['method_id'] ?? 0);
        if ($methodId > 0) {
            $stmt = $pdo->prepare("UPDATE payment_methods SET is_active = IF(is_active = 1, 0, 1) WHERE method_id = ?");
            $stmt->execute([$methodId]);
            $flash = ['type' => 'success', 'text' => 'Payment gateway status updated.'];
        }
    } elseif ($action === 'save_google') {
        $newClientId     = trim((string)($_POST['google_client_id'] ?? ''));
        $newClientSecret = cleanGoogleSecret((string)($_POST['google_client_secret'] ?? ''));
        $newRedirectUri  = trim((string)($_POST['google_redirect_uri'] ?? '')) ?: $defaultRedirect;

        // Preserve existing secret when admin leaves secret input blank
        $finalSecret = $newClientSecret !== '' ? $newClientSecret : $googleCfg['client_secret'];

        // A different client must never inherit the previous client's secret.
        if (!preg_match('/^[a-zA-Z0-9_-]+\.apps\.googleusercontent\.com$/D', $newClientId)
            || $finalSecret === '' || ($newClientId !== $googleCfg['client_id'] && $newClientSecret === '')) {
            $flash = ['type' => 'error', 'text' => 'Enter the Google Client ID and its matching Client Secret.'];
        } elseif (!filter_var($newRedirectUri, FILTER_VALIDATE_URL)) {
            $flash = ['type' => 'error', 'text' => 'Redirect URI must be a valid URL.'];
        } else {
            $saved = writePhpConfigFile($googleLocalPath, [
                'client_id'     => $newClientId,
                'client_secret' => $finalSecret,
                'redirect_uri'  => $newRedirectUri,
            ], 'Local Google OAuth credentials (gitignored, managed via Admin Settings)');

            if ($saved) {
                $googleCfg = loadGoogleConfig();
                $flash = ['type' => 'success', 'text' => 'Google OAuth credentials saved to config/google.local.php.'];
            } else {
                $flash = ['type' => 'error', 'text' => 'Failed to write config/google.local.php. Check file permissions.'];
            }
        }
    } elseif ($action === 'save_telegram') {
        $newBotToken = trim((string)($_POST['telegram_bot_token'] ?? ''));
        $newChatId   = trim((string)($_POST['telegram_chat_id'] ?? ''));
        $newUsername = ltrim(trim((string)($_POST['telegram_username'] ?? '')), '@');

        // Preserve existing bot token when input is left blank
        $finalToken = $newBotToken !== '' ? $newBotToken : $telegramCfg['bot_token'];

        if (!telegramConfigured($finalToken, $newChatId)) {
            $flash = ['type' => 'error', 'text' => 'Enter the complete BotFather token including the numeric prefix and colon, and a valid Chat ID.'];
        } else {
            $saved = writePhpConfigFile($telegramPath, [
                'bot_token' => $finalToken,
                'chat_id'   => $newChatId,
                'username'  => $newUsername,
            ], 'Local Telegram Bot credentials (gitignored, managed via Admin Settings)');

            if ($saved) {
                $telegramCfg = loadTelegramConfig();
                $flash = ['type' => 'success', 'text' => 'Telegram credentials saved to config/telegram.php.'];
            } else {
                $flash = ['type' => 'error', 'text' => 'Failed to write config/telegram.php. Check file permissions.'];
            }
        }
    } elseif ($action === 'test_telegram') {
        $token  = $telegramCfg['bot_token'];
        $chatId = $telegramCfg['chat_id'];

        if (!telegramConfigured($token, $chatId)) {
            $flash = ['type' => 'error', 'text' => 'Save both Telegram Bot Token and Chat ID before running a test.'];
        } else {
            $url = 'https://api.telegram.org/bot' . $token . '/sendMessage';
            $payload = [
                'chat_id'    => $chatId,
                'parse_mode' => 'HTML',
                'text'       => "<b>MyBrand Ecommerce Test</b>\nTelegram notifications are connected successfully!\nTime: " . date('Y-m-d H:i:s'),
            ];

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_POSTFIELDS     => http_build_query($payload),
            ]);
            $res  = curl_exec($ch);
            $err  = curl_error($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $body = is_string($res) ? json_decode($res, true) : null;
            if ($res !== false && $err === '' && $code >= 200 && $code < 300 && !empty($body['ok'])) {
                $flash = ['type' => 'success', 'text' => 'Test message sent to Telegram successfully! Check your Telegram chat.'];
            } else {
                $apiDesc = is_array($body) ? (string)($body['description'] ?? '') : '';
                $detail = trim($err !== '' ? $err : ($apiDesc !== '' ? $apiDesc : "HTTP {$code}"));
                $flash = ['type' => 'error', 'text' => 'Telegram test failed: ' . $detail];
            }
        }
    }
}

$methods = $pdo->query("SELECT method_id, method_code, method_name, is_active, created_at FROM payment_methods ORDER BY method_name")->fetchAll(PDO::FETCH_ASSOC);

$googleReady   = $googleCfg['client_id'] !== '' && $googleCfg['client_secret'] !== '';
$telegramReady = telegramConfigured($telegramCfg['bot_token'], $telegramCfg['chat_id']);

$mailCfg   = require __DIR__ . '/../../../config/mail.php';
$mailReady = !empty($mailCfg['smtp_username']) && $mailCfg['smtp_username'] !== 'your-email@gmail.com';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Settings | MyBrand Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="bg-gray-50 min-h-screen">
    <?php require_once __DIR__ . '/../../include/navbar.php'; ?>

    <main class="md:ml-64 p-4 sm:p-6 lg:p-8">
        <div class="max-w-5xl mx-auto space-y-6">
            <div>
                <h1 class="text-2xl font-bold text-gray-900">Store Settings &amp; Integrations</h1>
                <p class="text-sm text-gray-500 mt-1">Configure Google OAuth, Telegram Bot notifications, and Cambodia payment gateways. Credentials are stored locally in gitignored config files.</p>
            </div>

            <?php if ($flash): ?>
                <div class="rounded-xl border px-4 py-3 text-sm flex items-center gap-2 <?= $flash['type'] === 'success' ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-rose-200 bg-rose-50 text-rose-700' ?>">
                    <i class="fas <?= $flash['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?>"></i>
                    <span><?= htmlspecialchars($flash['text'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endif; ?>

            <!-- Google OAuth & Telegram Forms -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

                <!-- Google OAuth Card -->
                <section class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden flex flex-col">
                    <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <span class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center">
                                <i class="fab fa-google"></i>
                            </span>
                            <div>
                                <h2 class="text-base font-semibold text-gray-900">Google OAuth 2.0</h2>
                                <p class="text-xs text-gray-500">Saves to <code>config/google.local.php</code></p>
                            </div>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold <?= $googleReady ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' ?>">
                            <?= $googleReady ? 'Configured' : 'Not Configured' ?>
                        </span>
                    </div>

                    <form method="POST" class="p-6 space-y-4 flex-1 flex flex-col">
                        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="save_google">

                        <div>
                            <label for="google_client_id" class="block text-xs font-semibold text-gray-700 mb-1.5">Google Client ID</label>
                            <input type="text"
                                id="google_client_id"
                                name="google_client_id"
                                value="<?= htmlspecialchars($googleCfg['client_id'], ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="1234567890-xxxx.apps.googleusercontent.com"
                                class="w-full rounded-xl border border-gray-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-indigo-200 focus:border-indigo-500 outline-none"
                                <?= $role !== 'admin' ? 'disabled' : '' ?>>
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <label for="google_client_secret" class="block text-xs font-semibold text-gray-700">Google Client Secret</label>
                                <?php if ($googleCfg['client_secret'] !== ''): ?>
                                    <span class="text-[11px] text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded">
                                        Saved: <?= htmlspecialchars(maskSecret($googleCfg['client_secret']), ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="relative">
                                <input type="password"
                                    id="google_client_secret"
                                    name="google_client_secret"
                                    value=""
                                    autocomplete="new-password"
                                    placeholder="<?= $googleCfg['client_secret'] !== '' ? 'Leave blank to keep saved secret' : 'GOCSPX-xxxxxxxxxxxx' ?>"
                                    class="w-full rounded-xl border border-gray-300 px-3.5 py-2.5 pr-10 text-sm focus:ring-2 focus:ring-indigo-200 focus:border-indigo-500 outline-none"
                                    <?= $role !== 'admin' ? 'disabled' : '' ?>>
                                <button type="button" onclick="toggleSecretField('google_client_secret', this)"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-700" aria-label="Toggle visibility">
                                    <i class="fas fa-eye text-xs"></i>
                                </button>
                            </div>
                        </div>

                        <div>
                            <label for="google_redirect_uri" class="block text-xs font-semibold text-gray-700 mb-1.5">Authorized Redirect URI</label>
                            <div class="flex gap-2">
                                <input type="url"
                                    id="google_redirect_uri"
                                    name="google_redirect_uri"
                                    value="<?= htmlspecialchars($googleCfg['redirect_uri'], ENT_QUOTES, 'UTF-8') ?>"
                                    class="w-full rounded-xl border border-gray-300 px-3.5 py-2.5 text-xs font-mono focus:ring-2 focus:ring-indigo-200 focus:border-indigo-500 outline-none"
                                    <?= $role !== 'admin' ? 'disabled' : '' ?>>
                                <button type="button" onclick="copyFieldValue('google_redirect_uri', this)"
                                    class="px-3 py-2 rounded-xl border border-gray-300 text-xs font-medium text-gray-700 hover:bg-gray-50 shrink-0" title="Copy Redirect URI">
                                    <i class="fas fa-copy"></i>
                                </button>
                            </div>
                            <p class="text-[11px] text-gray-500 mt-1">Paste this exact URI into Google Cloud Console &rarr; Credentials &rarr; OAuth 2.0 Client.</p>
                        </div>

                        <?php if ($role === 'admin'): ?>
                            <div class="pt-2 mt-auto flex items-center gap-3">
                                <button type="submit" class="px-4 py-2.5 rounded-xl bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 transition">
                                    <i class="fas fa-save mr-1.5"></i>Save Google Keys
                                </button>
                                <?php if ($googleReady): ?>
                                    <a href="/MyBrand_Ecommerce/auth/google/google-login.php" target="_blank"
                                        class="px-3.5 py-2.5 rounded-xl border border-gray-300 text-xs font-semibold text-gray-700 hover:bg-gray-50 transition">
                                        Test OAuth <i class="fas fa-external-link-alt ml-1"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </form>
                </section>

                <!-- Telegram Bot Card -->
                <section class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden flex flex-col">
                    <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                        <div class="flex items-center gap-2.5">
                            <span class="w-9 h-9 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center">
                                <i class="fab fa-telegram-plane"></i>
                            </span>
                            <div>
                                <h2 class="text-base font-semibold text-gray-900">Telegram Bot Alerts</h2>
                                <p class="text-xs text-gray-500">Saves to <code>config/telegram.php</code></p>
                            </div>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold <?= $telegramReady ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' ?>">
                            <?= $telegramReady ? 'Configured' : 'Not Configured' ?>
                        </span>
                    </div>

                    <div class="p-6 space-y-4 flex-1 flex flex-col">
                        <form method="POST" class="space-y-4 flex-1 flex flex-col">
                            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="action" value="save_telegram">

                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <label for="telegram_bot_token" class="block text-xs font-semibold text-gray-700">Bot Token (from @BotFather)</label>
                                    <?php if ($telegramCfg['bot_token'] !== ''): ?>
                                        <span class="text-[11px] text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded">
                                            Saved: <?= htmlspecialchars(maskSecret($telegramCfg['bot_token']), ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="relative">
                                    <input type="password"
                                        id="telegram_bot_token"
                                        name="telegram_bot_token"
                                        value=""
                                        autocomplete="new-password"
                                        placeholder="<?= $telegramCfg['bot_token'] !== '' ? 'Leave blank to keep saved token' : '123456789:ABCdefGhIJKlmNoPQRsTUVwxyZ' ?>"
                                        class="w-full rounded-xl border border-gray-300 px-3.5 py-2.5 pr-10 text-sm focus:ring-2 focus:ring-sky-200 focus:border-sky-500 outline-none"
                                        <?= $role !== 'admin' ? 'disabled' : '' ?>>
                                    <button type="button" onclick="toggleSecretField('telegram_bot_token', this)"
                                        class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-700" aria-label="Toggle visibility">
                                        <i class="fas fa-eye text-xs"></i>
                                    </button>
                                </div>
                            </div>

                            <div>
                                <label for="telegram_chat_id" class="block text-xs font-semibold text-gray-700 mb-1.5">Chat ID / Group ID</label>
                                <input type="text"
                                    id="telegram_chat_id"
                                    name="telegram_chat_id"
                                    value="<?= htmlspecialchars($telegramCfg['chat_id'], ENT_QUOTES, 'UTF-8') ?>"
                                    placeholder="-1001234567890 or 123456789"
                                    class="w-full rounded-xl border border-gray-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-sky-200 focus:border-sky-500 outline-none"
                                    <?= $role !== 'admin' ? 'disabled' : '' ?>>
                                <p class="text-[11px] text-gray-500 mt-1">Message your bot first (or add it to your group), then check <code>@userinfobot</code> or <code>getUpdates</code> for Chat ID.</p>
                            </div>

                            <div>
                                <label for="telegram_username" class="block text-xs font-semibold text-gray-700 mb-1.5">Bot / Admin Username (Optional)</label>
                                <input type="text"
                                    id="telegram_username"
                                    name="telegram_username"
                                    value="<?= htmlspecialchars($telegramCfg['username'], ENT_QUOTES, 'UTF-8') ?>"
                                    placeholder="mybrand_order_bot"
                                    class="w-full rounded-xl border border-gray-300 px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-sky-200 focus:border-sky-500 outline-none"
                                    <?= $role !== 'admin' ? 'disabled' : '' ?>>
                            </div>

                            <?php if ($role === 'admin'): ?>
                                <div class="pt-2 mt-auto flex flex-wrap items-center gap-3">
                                    <button type="submit" class="px-4 py-2.5 rounded-xl bg-sky-600 text-white text-sm font-semibold hover:bg-sky-700 transition">
                                        <i class="fas fa-save mr-1.5"></i>Save Telegram Keys
                                    </button>
                                </div>
                            <?php endif; ?>
                        </form>

                        <?php if ($role === 'admin' && $telegramReady): ?>
                            <form method="POST" class="pt-3 border-t border-gray-100">
                                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                <input type="hidden" name="action" value="test_telegram">
                                <button type="submit" class="w-full px-4 py-2 rounded-xl border border-sky-200 bg-sky-50 text-sky-700 text-xs font-semibold hover:bg-sky-100 transition">
                                    <i class="fas fa-paper-plane mr-1.5"></i>Send Test Message to Telegram
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </section>
            </div>

            <!-- Payment Methods -->
            <section class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900">Payment Gateways</h2>
                        <p class="text-xs text-gray-500">Enabled methods appear during storefront checkout.</p>
                    </div>
                    <span class="text-xs font-medium text-gray-500"><?= count($methods) ?> configured</span>
                </div>
                <div class="divide-y divide-gray-100">
                    <?php foreach ($methods as $m): ?>
                        <?php $active = (int)$m['is_active'] === 1; ?>
                        <div class="px-6 py-4 flex items-center justify-between gap-4">
                            <div>
                                <p class="text-sm font-semibold text-gray-900"><?= htmlspecialchars((string)$m['method_name'], ENT_QUOTES, 'UTF-8') ?></p>
                                <p class="text-xs text-gray-500">Code: <code class="bg-gray-100 px-1.5 py-0.5 rounded"><?= htmlspecialchars((string)$m['method_code'], ENT_QUOTES, 'UTF-8') ?></code></p>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold <?= $active ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-600' ?>">
                                    <?= $active ? 'Active' : 'Disabled' ?>
                                </span>
                                <?php if ($role === 'admin'): ?>
                                    <form method="POST">
                                        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="action" value="toggle_gateway">
                                        <input type="hidden" name="method_id" value="<?= (int)$m['method_id'] ?>">
                                        <button type="submit" class="px-3 py-1.5 rounded-lg text-xs font-medium border border-gray-300 hover:bg-gray-50 transition">
                                            <?= $active ? 'Disable' : 'Enable' ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <!-- SMTP Status -->
            <section class="bg-white rounded-2xl border border-gray-200 p-5 shadow-sm flex items-center justify-between gap-4">
                <div>
                    <span class="text-sm font-semibold text-gray-900"><i class="fas fa-envelope mr-2 text-indigo-500"></i>SMTP Mail</span>
                    <p class="text-xs text-gray-500 mt-1">Configure SMTP credentials in <code>config/mail.php</code> for email verification and password reset emails.</p>
                </div>
                <span class="px-2.5 py-1 rounded-full text-xs font-medium <?= $mailReady ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' ?>">
                    <?= $mailReady ? 'Configured' : 'Optional' ?>
                </span>
            </section>
        </div>
    </main>

    <script>
        function toggleSecretField(id, btn) {
            const input = document.getElementById(id);
            if (!input) return;
            const icon = btn.querySelector('i');
            if (input.type === 'password') {
                input.type = 'text';
                if (icon) icon.className = 'fas fa-eye-slash text-xs';
            } else {
                input.type = 'password';
                if (icon) icon.className = 'fas fa-eye text-xs';
            }
        }

        function copyFieldValue(id, btn) {
            const input = document.getElementById(id);
            if (!input) return;
            navigator.clipboard?.writeText(input.value).then(() => {
                const orig = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check text-emerald-600"></i>';
                setTimeout(() => { btn.innerHTML = orig; }, 1400);
            });
        }
    </script>
</body>
</html>
