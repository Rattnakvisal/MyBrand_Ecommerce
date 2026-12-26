<?php
require_once __DIR__ . '/../../includes/contract/checkout.php';
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Checkout - Complete Your Purchase</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="../assets/Css/font.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <style>
        * {
            font-family: 'Inter', sans-serif;
        }

        .payment-card {
            transition: all 0.3s ease;
        }

        .payment-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, .1);
        }

        .payment-card.selected {
            border-color: #667eea;
            background-color: #f0f4ff;
        }

        .qr-modal {
            animation: fadeIn 0.25s ease-out;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: scale(.96);
            }

            to {
                opacity: 1;
                transform: scale(1);
            }
        }
    </style>
</head>

<body class="bg-gray-50">
    <?php
    require_once __DIR__ . '/../../includes/shader/topbar.php';
    require_once __DIR__ . '/../../includes/shader/navbar.php';
    ?>

    <!-- QR Code Modal -->
    <div id="qrModal" class="fixed inset-0 bg-black/50 hidden items-center justify-center z-50 p-4 qr-modal">
        <div class="bg-white rounded-2xl max-w-md w-full p-6">
            <div class="flex justify-between items-center mb-6">
                <h3 class="text-xl font-bold text-gray-900">Scan to Pay</h3>
                <button type="button" onclick="closeQRModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>

            <div class="text-center">
                <div class="mb-4 p-4 bg-gray-50 rounded-lg inline-block">
                    <div class="w-48 h-48 rounded-lg overflow-hidden bg-white">
                        <img id="qrImage" src="" alt="QR Code" class="w-full h-full object-cover">
                    </div>
                </div>

                <p class="text-sm text-gray-600 mb-2">Scan this QR code with your payment app</p>
                <p class="font-bold text-lg text-gray-900 mb-6">$<?= number_format((float)$total, 2) ?></p>

                <div class="flex items-center justify-center text-sm text-gray-600">
                    <i class="fas fa-clock mr-2"></i>
                    <span>Valid for 15 minutes</span>
                </div>

                <div class="mt-8 pt-6 border-t border-gray-200">
                    <button id="btnCompletePayment" type="button" onclick="confirmPaidAndSubmit(event)"
                        class="w-full py-3 bg-gray-900 hover:bg-black text-white font-semibold rounded-lg transition duration-300">
                        I've Completed Payment
                    </button>
                    <p class="text-xs text-gray-500 mt-3">
                        After payment, your order will be processed
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Processing / Reload Overlay -->
    <div id="reloadOverlay"
        class="fixed inset-0 bg-white/90 backdrop-blur-sm hidden z-[60] flex flex-col items-center justify-center p-6">
        <i class="fas fa-circle-notch text-gray-900 text-6xl mb-6 animate-spin"></i>
        <p class="text-lg font-semibold text-gray-900">Processing your payment...</p>
        <p class="text-sm text-gray-500 mt-2 text-center max-w-sm">
            Please wait, do not close this page.
        </p>
    </div>

    <main class="max-w-7xl mx-auto px-4 py-8">
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900">Checkout</h1>
            <p class="text-gray-600 mt-2">Complete your purchase securely</p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="mb-6 bg-red-50 border-l-4 border-red-500 text-red-700 p-4 rounded-lg">
                <div class="flex items-center">
                    <i class="fas fa-exclamation-circle mr-3"></i>
                    <span><?= e($error) ?></span>
                </div>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Checkout Form -->
            <div class="lg:col-span-2 space-y-8">
                <form method="POST" id="checkoutForm" class="bg-white rounded-2xl shadow-lg p-6 space-y-6">

                    <div class="flex items-center justify-between">
                        <h2 class="text-xl font-bold text-gray-900">Shipping Information</h2>
                        <span class="text-xs bg-blue-100 text-blue-800 px-3 py-1 rounded-full">Required *</span>
                    </div>

                    <!-- Interactive Delivery Location Picker (GPS + Map + Place Search) -->
                    <div class="rounded-2xl border border-gray-200 bg-gray-50 p-4 space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                            <div>
                                <p class="font-bold text-gray-900 flex items-center gap-2">
                                    <i class="fas fa-map-location-dot text-blue-600"></i>
                                    Delivery Location &amp; Map Pin
                                </p>
                                <p class="text-xs text-gray-600 mt-0.5">
                                    Use GPS, search a landmark, or click/drag the pin to your exact drop-off spot.
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                <button type="button" id="btnUseLocation"
                                    class="px-3.5 py-2 rounded-xl bg-gray-900 text-white text-xs font-semibold hover:bg-black transition">
                                    <i class="fas fa-location-crosshairs mr-1.5"></i> Use My GPS
                                </button>
                                <button type="button" id="btnLiveTrack"
                                    class="px-3 py-2 rounded-xl border border-gray-300 bg-white text-gray-700 text-xs font-semibold hover:bg-gray-100 transition"
                                    title="Continuously follow your GPS movement">
                                    <i class="fas fa-satellite-dish mr-1"></i> Live Track
                                </button>
                                <button type="button" id="btnStopLocation"
                                    class="hidden px-3 py-2 rounded-xl bg-rose-600 text-white text-xs font-semibold hover:bg-rose-700 transition">
                                    <i class="fas fa-stop mr-1"></i> Stop
                                </button>
                            </div>
                        </div>

                        <!-- Place search input -->
                        <div class="relative">
                            <i class="fas fa-search absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                            <input type="text"
                                id="locationSearchInput"
                                autocomplete="off"
                                placeholder="Search place or street (e.g. Aeon Mall 2, BKK1, Siem Reap)..."
                                class="w-full pl-9 pr-20 py-2.5 text-sm bg-white border border-gray-300 rounded-xl focus:border-blue-500 focus:ring-2 focus:ring-blue-100 outline-none">
                            <button type="button" id="btnSearchLocation"
                                class="absolute right-1.5 top-1/2 -translate-y-1/2 px-3 py-1.5 rounded-lg bg-blue-600 text-white text-xs font-semibold hover:bg-blue-700 transition">
                                Search
                            </button>
                            <div id="locationSearchResults"
                                class="hidden absolute left-0 right-0 mt-1 bg-white border border-gray-200 rounded-xl shadow-xl z-[500] max-h-56 overflow-y-auto divide-y divide-gray-100 text-sm">
                            </div>
                        </div>

                        <!-- Interactive Leaflet Map -->
                        <div class="relative rounded-xl overflow-hidden border border-gray-300 bg-gray-200">
                            <div id="checkoutMap" class="w-full h-64 z-10"></div>
                        </div>

                        <!-- Status + Coords + Google Maps preview -->
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <p id="locStatus" class="text-gray-500">Click the map, search a place, or press Use My GPS.</p>
                            <div id="locCoordsWrap" class="hidden items-center gap-3">
                                <span id="locCoordsText" class="font-mono text-gray-600 bg-white px-2 py-0.5 rounded border border-gray-200"></span>
                                <a id="locGoogleMapsLink" href="#" target="_blank" rel="noopener"
                                    class="text-blue-600 font-semibold hover:underline">
                                    Open Google Maps <i class="fas fa-external-link-alt text-[10px] ml-0.5"></i>
                                </a>
                            </div>
                        </div>

                        <!-- hidden gps values (send to backend) -->
                        <input type="hidden" name="lat" id="lat" value="<?= e($form['lat'] ?? '') ?>">
                        <input type="hidden" name="lng" id="lng" value="<?= e($form['lng'] ?? '') ?>">
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Full Name *</label>
                            <div class="relative">
                                <i class="fas fa-user absolute left-3 top-3.5 text-gray-400"></i>
                                <input id="fullName" name="name" value="<?= e($form['name'] ?? '') ?>" required
                                    class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-lg focus:border-blue-500">
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Email *</label>
                            <div class="relative">
                                <i class="fas fa-envelope absolute left-3 top-3.5 text-gray-400"></i>
                                <input id="email" type="email" name="email" value="<?= e($form['email'] ?? '') ?>" required
                                    class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-lg focus:border-blue-500">
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Address *</label>
                        <div class="relative">
                            <i class="fas fa-map-marker-alt absolute left-3 top-3.5 text-gray-400"></i>
                            <input id="address" name="address" value="<?= e($form['address'] ?? '') ?>" required
                                class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-lg focus:border-blue-500">
                        </div>
                        <p class="text-xs text-gray-500 mt-2">
                            Tip: Click <b>Use Location</b> to auto-fill your address.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">City</label>
                            <div class="relative">
                                <i class="fas fa-city absolute left-3 top-3.5 text-gray-400"></i>
                                <input id="city" name="city" value="<?= e($form['city'] ?? '') ?>"
                                    class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-lg focus:border-blue-500">
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Country</label>
                            <div class="relative">
                                <i class="fas fa-globe absolute left-3 top-3.5 text-gray-400"></i>
                                <input id="country" name="country" value="<?= e($form['country'] ?? 'Cambodia') ?>"
                                    class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-lg focus:border-blue-500">
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Phone *</label>
                            <div class="relative">
                                <i class="fas fa-phone absolute left-3 top-3.5 text-gray-400"></i>
                                <input id="phone" name="phone" value="<?= e($form['phone'] ?? '') ?>" required
                                    class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-lg focus:border-blue-500">
                            </div>
                        </div>
                    </div>

                    <div class="pt-6 border-t border-gray-200">
                        <h2 class="text-xl font-bold text-gray-900 mb-6">Payment Method</h2>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6 p-4 rounded-lg">
                            <?php if (empty($paymentMethods)): ?>
                                <div class="text-sm text-red-600">No payment methods found. Insert into payment_methods table.</div>
                            <?php else: ?>
                                <?php foreach ($paymentMethods as $m):
                                    $code = strtolower(trim($m['method_code']));
                                    $name = $m['method_name'];

                                    $logo = '../assets/Payments/logo.png';
                                    if ($code === 'aba') $logo = '../assets/Payments/aba.png';
                                    elseif ($code === 'acleda') $logo = '../assets/Payments/acleda.png';
                                    elseif ($code === 'wing') $logo = '../assets/Payments/wing.png';
                                    elseif ($code === 'chipmong') $logo = '../assets/Payments/chipmong.png';
                                    elseif ($code === 'bakong') $logo = '../assets/Payments/icon.png';
                                ?>
                                    <button type="button"
                                        class="payment-card text-left p-4 border-2 border-gray-200 rounded-xl cursor-pointer hover:border-blue-500 transition"
                                        data-method="<?= e($code) ?>"
                                        onclick="selectPayment(event,'<?= e($code) ?>')">
                                        <div class="flex items-center gap-4">
                                            <div class="w-12 h-12 rounded-lg bg-white flex items-center justify-center border border-gray-200">
                                                <img src="<?= e($logo) ?>" alt="<?= e($name) ?>"
                                                    class="max-h-8 max-w-10 object-contain"
                                                    onerror="this.style.display='none';">
                                            </div>
                                            <div>
                                                <p class="font-semibold text-gray-900"><?= e($name) ?></p>
                                                <p class="text-sm text-gray-600"><?= e(strtoupper($code)) ?> Payment</p>
                                            </div>
                                        </div>
                                    </button>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <input type="hidden" name="payment" id="paymentMethod" value="">
                        <input type="hidden" name="confirm_paid" id="confirmPaid" value="0">
                    </div>
                </form>
            </div>

            <!-- Summary -->
            <div class="lg:col-span-1">
                <div class="sticky top-24 bg-white rounded-2xl shadow-xl border border-gray-100 overflow-hidden">
                    <div class="p-6">
                        <h2 class="text-xl text-gray-900 font-bold">
                            <i class="fas fa-receipt mr-2"></i> Order Summary
                        </h2>
                        <p class="text-gray-600 text-sm mt-1">Review your items</p>
                    </div>

                    <div class="p-6 space-y-6 max-h-[400px] overflow-y-auto">
                        <?php foreach ($products as $p):
                            $pid = (int)$p['product_id'];
                            $qty = (int)($cart[$pid] ?? 0);
                            if ($qty < 1) continue;
                            $itemTotal = ((float)$p['price']) * $qty;
                        ?>
                            <div class="flex items-center gap-4 pb-4 border-b border-gray-100">
                                <div class="relative">
                                    <img src="<?= e($p['image_url']) ?>" class="w-20 h-20 rounded-xl object-cover bg-gray-100" alt="">
                                    <span class="absolute -top-2 -right-2 bg-blue-600 text-white text-xs font-bold w-6 h-6 rounded-full flex items-center justify-center">
                                        <?= e($qty) ?>
                                    </span>
                                </div>
                                <div class="flex-1">
                                    <p class="font-semibold text-gray-900"><?= e($p['name']) ?></p>
                                    <p class="text-sm text-gray-600 mt-1">
                                        $<?= number_format((float)$p['price'], 2) ?> × <?= e($qty) ?>
                                    </p>
                                </div>
                                <p class="font-bold text-gray-900">$<?= number_format((float)$itemTotal, 2) ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="p-6 border-t border-gray-100 space-y-4">
                        <div class="flex justify-between items-center">
                            <span class="text-gray-600">Subtotal</span>
                            <span class="font-medium">$<?= number_format((float)$subtotal, 2) ?></span>
                        </div>
                        <div class="flex justify-between items-center text-sm">
                            <span class="text-gray-600">Estimated Tax (2%)</span>
                            <span class="font-medium">$<?= number_format((float)$tax, 2) ?></span>
                        </div>
                        <div class="flex justify-between items-center text-lg font-bold text-gray-900 pt-4 border-t border-gray-200">
                            <span>Total</span>
                            <span class="text-blue-600">$<?= number_format((float)$total, 2) ?></span>
                        </div>
                    </div>

                    <div class="p-6 bg-gray-50">
                        <div class="flex items-center text-sm text-gray-600 mb-4">
                            <i class="fas fa-lock text-green-600 mr-2"></i>
                            <span>Secure SSL encryption</span>
                        </div>

                        <button type="submit" form="checkoutForm" onclick="processOrder(event)"
                            class="w-full bg-black hover:bg-gray-900 text-white py-4 rounded-xl font-bold text-lg transition-all duration-300 flex items-center justify-center shadow-lg">
                            <i class="fas fa-qrcode mr-3"></i>
                            Place Order – $<?= number_format((float)$total, 2) ?>
                        </button>

                        <p class="text-center text-xs text-gray-500 mt-4">
                            By placing your order, you agree to our
                            <a href="#" class="text-blue-600 hover:underline">Terms & Conditions</a>
                        </p>
                    </div>
                </div>
            </div>

        </div>
    </main>

    <?php require_once __DIR__ . '/../../includes/shader/footer.php'; ?>

    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
    <script src="../assets/Js/checkout.js"></script>
    <script src="../assets/Js/Location.js"></script>

</body>

</html>
