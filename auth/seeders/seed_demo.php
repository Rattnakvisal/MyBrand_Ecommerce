<?php

declare(strict_types=1);

/**
 * Complete Demo Data Seeder for MyBrand Ecommerce.
 * Safe to run on a fresh database (skips seeding if core catalog/orders already exist,
 * unless --force is passed on CLI).
 */

require_once __DIR__ . '/../../config/conn.php';

$pdo = $pdo ?? ($conn ?? null);
if (!$pdo instanceof PDO) {
    fwrite(STDERR, "Database connection failed.\n");
    exit(1);
}

$force = in_array('--force', $argv ?? [], true);

$existingProducts = (int)$pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
if ($existingProducts > 0 && !$force) {
    echo "Database already contains {$existingProducts} products. Pass --force to re-seed demo data.\n";
    exit(0);
}

try {
    $pdo->beginTransaction();

    if ($force) {
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        foreach ([
            'notification_reads', 'notifications', 'contact_messages',
            'order_status_logs', 'inventory_logs', 'shipping', 'payments',
            'order_items', 'orders', 'featured_items', 'slides',
            'navbar_items', 'navbar_groups', 'navbar_parents',
            'products', 'categories', 'wallet_transactions', 'wallets',
            'email_verifications', 'password_resets', 'users'
        ] as $tbl) {
            $pdo->exec("TRUNCATE TABLE `{$tbl}`");
        }
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    }

    // Ensure all 5 Cambodian payment methods exist
    $pmSeed = [
        ['aba', 'ABA Bank'],
        ['acleda', 'ACLEDA Bank'],
        ['wing', 'Wing'],
        ['chipmong', 'Chip Mong Bank'],
        ['bakong', 'Bakong (NBC)'],
    ];
    $pmStmt = $pdo->prepare("
        INSERT INTO payment_methods (method_code, method_name, is_active)
        VALUES (?, ?, 1)
        ON DUPLICATE KEY UPDATE method_name = VALUES(method_name), is_active = 1
    ");
    foreach ($pmSeed as $pm) {
        $pmStmt->execute($pm);
    }

    $methodIds = [];
    foreach ($pdo->query("SELECT method_id, method_code FROM payment_methods")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $methodIds[strtolower($r['method_code'])] = (int)$r['method_id'];
    }

    /* =====================================================
       1. USERS (Admin, Staff, Customers)
    ===================================================== */
    $usersData = [
        ['Visal Admin', 'admin@mybrand.com', '012 888 999', 'St. 271, Toul Kork, Phnom Penh', 'admin123', 'admin', 'active', 28],
        ['Admin User', 'admin@example.com', '012 000 000', 'Phnom Penh', 'password123', 'admin', 'active', 28],
        ['Admin', 'admin@gmail.com', '012 100 200', 'Norodom Blvd, Phnom Penh', 'anKy9$u_nSQiOJt', 'admin', 'active', 28],
        ['Rithy POS Staff', 'staff@mybrand.com', '016 555 222', 'Monivong Blvd, Phnom Penh', 'staff123', 'staff', 'active', 25],
        ['Sokha Meas', 'customer@mybrand.com', '010 345 678', 'BKK1, St. 310, Phnom Penh', 'customer123', 'customer', 'active', 22],
        ['Dara Chan', 'dara.chan@example.com', '096 223 4455', 'Sen Sok, Phnom Penh', 'customer123', 'customer', 'active', 18],
        ['Bopha Kim', 'bopha.kim@example.com', '089 778 899', 'Pub Street Area, Siem Reap', 'customer123', 'customer', 'active', 14],
        ['Vanna Heng', 'vanna.heng@example.com', '077 654 321', 'St. 63, Chamkar Mon, Phnom Penh', 'customer123', 'customer', 'active', 9],
        ['Piseth Ly', 'piseth.ly@example.com', '015 909 808', 'Krong Battambang, Battambang', 'customer123', 'customer', 'active', 4],
        ['Sreyleak Chhim', 'sreyleak.chhim@example.com', '088 412 3344', 'Otres Beach Rd, Sihanoukville', 'customer123', 'customer', 'active', 0],
        ['Nita Phan', 'nita.phan@example.com', '092 111 456', 'Kampot Riverside, Kampot', 'customer123', 'customer', 'inactive', 12],
    ];

    $userStmt = $pdo->prepare("
        INSERT INTO users (NAME, email, phone, address, PASSWORD, ROLE, STATUS, email_verified, last_login, created_at)
        VALUES (:name, :email, :phone, :address, :password, :role, :status, 1, :last_login, :created_at)
    ");

    $userIds = [];
    foreach ($usersData as $u) {
        $created = date('Y-m-d H:i:s', strtotime("-{$u[7]} days -" . rand(1, 5) . " hours"));
        $lastLogin = date('Y-m-d H:i:s', strtotime('-' . rand(0, 3) . ' days'));
        $userStmt->execute([
            ':name'       => $u[0],
            ':email'      => $u[1],
            ':phone'      => $u[2],
            ':address'    => $u[3],
            ':password'   => password_hash($u[4], PASSWORD_DEFAULT),
            ':role'       => $u[5],
            ':status'     => $u[6],
            ':last_login' => $lastLogin,
            ':created_at' => $created,
        ]);
        $userIds[$u[1]] = (int)$pdo->lastInsertId();
    }

    $adminId = $userIds['admin@mybrand.com'];
    $customerEmails = [
        'customer@mybrand.com',
        'dara.chan@example.com',
        'bopha.kim@example.com',
        'vanna.heng@example.com',
        'piseth.ly@example.com',
        'sreyleak.chhim@example.com',
    ];

    /* =====================================================
       2. CATEGORIES (Parent + Subcategories)
    ===================================================== */
    $catStmt = $pdo->prepare("INSERT INTO categories (category_name, parent_id) VALUES (?, ?)");
    $cats = [];

    foreach (['Men', 'Women', 'Kids', 'Accessories'] as $parentName) {
        $catStmt->execute([$parentName, null]);
        $cats[$parentName] = (int)$pdo->lastInsertId();
    }

    $subCategories = [
        ["Men's Running", 'Men'],
        ["Men's Sneakers", 'Men'],
        ["Men's Apparel", 'Men'],
        ["Women's Running", 'Women'],
        ["Women's Sneakers", 'Women'],
        ["Women's Athleisure", 'Women'],
        ["Kids' Footwear", 'Kids'],
        ['Bags & Backpacks', 'Accessories'],
        ['Caps & Socks', 'Accessories'],
    ];
    foreach ($subCategories as [$subName, $parentName]) {
        $catStmt->execute([$subName, $cats[$parentName]]);
        $cats[$subName] = (int)$pdo->lastInsertId();
    }

    /* =====================================================
       3. PRODUCTS (18 products incl. low-stock & out-of-stock)
    ===================================================== */
    $productsData = [
        [
            'Air Stride Pro Runner', 'MB-MR-001',
            'Lightweight responsive cushioning designed for daily road miles and tempo workouts.',
            149.00, 82.00, 34, "Men's Running",
            '/MyBrand_Ecommerce/assets/Images/products/prod_1771341876_75fca2f5b7c9.jpg', 'active', 18
        ],
        [
            'Velocity Carbon Racer', 'MB-MR-002',
            'Carbon-plated marathon racer with engineered mesh upper for race-day speed.',
            215.00, 125.00, 14, "Men's Running",
            'https://images.unsplash.com/photo-1542291026-7eec264c27ff?auto=format&fit=crop&w=900&q=80', 'active', 16
        ],
        [
            'Court Classic Low Leather', 'MB-MS-003',
            'Timeless full-grain leather court sneaker with tonal stitching and cushioned insole.',
            118.00, 62.00, 42, "Men's Sneakers",
            '/MyBrand_Ecommerce/assets/Images/products/prod_1774899656_be772eb74e77.jpg', 'active', 15
        ],
        [
            'Urban Dunk Retro High', 'MB-MS-004',
            'Heritage basketball-inspired high-top with color-blocked suede overlays.',
            135.00, 74.00, 4, "Men's Sneakers",
            'https://images.unsplash.com/photo-1552346154-21d32810aba3?auto=format&fit=crop&w=900&q=80', 'active', 14
        ],
        [
            'Apex Knit Slip-On', 'MB-MS-005',
            'Breathable stretch-knit everyday sneaker built for all-day city walking.',
            95.00, 48.00, 26, "Men's Sneakers",
            'https://images.unsplash.com/photo-1600185365926-3a2ce3cdb9eb?auto=format&fit=crop&w=900&q=80', 'active', 13
        ],
        [
            'Tech Fleece Zip Hoodie', 'MB-MA-006',
            'Double-sided spacer fabric hoodie offering warmth without bulk.',
            110.00, 55.00, 22, "Men's Apparel",
            'https://images.unsplash.com/photo-1556821840-3a63f95609a7?auto=format&fit=crop&w=900&q=80', 'active', 12
        ],
        [
            'DryFit Performance Tee', 'MB-MA-007',
            'Sweat-wicking athletic tee with flatlock seams for zero chafing.',
            38.00, 16.00, 55, "Men's Apparel",
            'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=900&q=80', 'active', 11
        ],
        [
            'CloudPulse Women Runner', 'MB-WR-008',
            'Plush dual-density foam midsole tuned specifically for women road runners.',
            142.00, 78.00, 29, "Women's Running",
            'https://images.unsplash.com/photo-1595950653106-6c9ebd614d3a?auto=format&fit=crop&w=900&q=80', 'active', 10
        ],
        [
            'Aura Trail Grip Women', 'MB-WR-009',
            'Multi-directional traction lugs with water-repellent mesh for trail adventures.',
            158.00, 86.00, 7, "Women's Running",
            'https://images.unsplash.com/photo-1539185441755-769473a23570?auto=format&fit=crop&w=900&q=80', 'active', 9
        ],
        [
            'Blush Platform Sneaker', 'MB-WS-010',
            'Elevated minimalist silhouette with soft nubuck paneling and cloud footbed.',
            124.00, 66.00, 19, "Women's Sneakers",
            'https://images.unsplash.com/photo-1560769629-975ec94e6a86?auto=format&fit=crop&w=900&q=80', 'active', 8
        ],
        [
            'Sculpt High-Rise Legging', 'MB-WA-011',
            'Four-way stretch matte fabric with hidden waistband pocket.',
            68.00, 30.00, 38, "Women's Athleisure",
            'https://images.unsplash.com/photo-1506629082955-511b1aa562c8?auto=format&fit=crop&w=900&q=80', 'active', 7
        ],
        [
            'Studio Cropped Windbreaker', 'MB-WA-012',
            'Featherlight water-resistant shell with adjustable hem drawcord.',
            89.00, 44.00, 3, "Women's Athleisure",
            'https://images.unsplash.com/photo-1591047139829-d91aecb6caea?auto=format&fit=crop&w=900&q=80', 'active', 6
        ],
        [
            'Junior Sprint Velcro', 'MB-KF-013',
            'Easy on-and-off dual-strap sneaker built for playground durability.',
            58.00, 27.00, 24, "Kids' Footwear",
            'https://images.unsplash.com/photo-1514989940723-e8e51635b782?auto=format&fit=crop&w=900&q=80', 'active', 5
        ],
        [
            'Junior Court All-Star', 'MB-KF-014',
            'Cushioned everyday kids sneaker with non-marking rubber outsole.',
            64.00, 31.00, 17, "Kids' Footwear",
            'https://images.unsplash.com/photo-1515955656352-a1fa3ffcd111?auto=format&fit=crop&w=900&q=80', 'active', 4
        ],
        [
            'Metro 24L Tech Backpack', 'MB-AC-015',
            'Water-resistant ballistic nylon backpack with padded 16-inch laptop sleeve.',
            85.00, 40.00, 31, 'Bags & Backpacks',
            'https://images.unsplash.com/photo-1553062407-98eeb64c6a62?auto=format&fit=crop&w=900&q=80', 'active', 3
        ],
        [
            'Everyday Crossbody Sling', 'MB-AC-016',
            'Compact ripstop sling bag with quick-access zip pockets.',
            45.00, 19.00, 5, 'Bags & Backpacks',
            'https://images.unsplash.com/photo-1548036328-c9fa89d128fa?auto=format&fit=crop&w=900&q=80', 'active', 2
        ],
        [
            'Heritage Structured Cap', 'MB-AC-017',
            'Six-panel cotton twill cap with embroidered brand crest.',
            28.00, 11.00, 48, 'Caps & Socks',
            'https://images.unsplash.com/photo-1588850561407-ed78c282e89b?auto=format&fit=crop&w=900&q=80', 'active', 1
        ],
        [
            'Limited Edition Volt Runner', 'MB-MR-018',
            'Sold-out collector colorway with reflective detailing.',
            195.00, 110.00, 0, "Men's Running",
            'https://images.unsplash.com/photo-1606107557195-0e29a4b5b4aa?auto=format&fit=crop&w=900&q=80', 'active', 1
        ],
        [
            'Archive Winter Parka (Draft)', 'MB-MA-019',
            'Upcoming seasonal release currently paused from storefront catalog.',
            240.00, 130.00, 12, "Men's Apparel",
            'https://images.unsplash.com/photo-1544923246-77307dd654cb?auto=format&fit=crop&w=900&q=80', 'inactive', 2
        ],
    ];

    $prodStmt = $pdo->prepare("
        INSERT INTO products (NAME, sku, DESCRIPTION, price, cost, stock, category_id, image_url, STATUS, created_at)
        VALUES (:name, :sku, :desc, :price, :cost, :stock, :cat_id, :img, :status, :created)
    ");

    $prodIds = [];
    $prodPrices = [];
    foreach ($productsData as $p) {
        $prodStmt->execute([
            ':name'    => $p[0],
            ':sku'     => $p[1],
            ':desc'    => $p[2],
            ':price'   => $p[3],
            ':cost'    => $p[4],
            ':stock'   => $p[5],
            ':cat_id'  => $cats[$p[6]],
            ':img'     => $p[7],
            ':status'  => $p[8],
            ':created' => date('Y-m-d H:i:s', strtotime("-{$p[9]} days")),
        ]);
        $pid = (int)$pdo->lastInsertId();
        $prodIds[$p[1]] = $pid;
        $prodPrices[$pid] = $p[3];
    }

    /* =====================================================
       4. HERO SLIDES
    ===================================================== */
    $slidesData = [
        [
            'RUN BEYOND LIMITS',
            'Discover the new Air Stride Pro & Velocity Carbon collection engineered for effortless speed.',
            'https://images.unsplash.com/photo-1556906781-9a412961c28c?auto=format&fit=crop&w=1600&q=80',
            '/MyBrand_Ecommerce/view/content/products.php?category=' . $cats["Men's Running"],
            'Shop Running', 1
        ],
        [
            'STREETWEAR ESSENTIALS',
            'Clean silhouettes, breathable tech fleece, and everyday court icons built for Phnom Penh streets.',
            'https://images.unsplash.com/photo-1515886657613-9f3515b0c78f?auto=format&fit=crop&w=1600&q=80',
            '/MyBrand_Ecommerce/view/content/products.php?category=' . $cats["Women's Athleisure"],
            'Explore Collection', 2
        ],
        [
            'NEW SEASON DROPS',
            'Fresh colorways across Men, Women, and Kids with fast local delivery and KHQR / ABA Pay.',
            'https://images.unsplash.com/photo-1460353581641-37baddab0fa2?auto=format&fit=crop&w=1600&q=80',
            '/MyBrand_Ecommerce/view/content/products.php?sort=newest',
            'Shop New Arrivals', 3
        ],
    ];
    $slideStmt = $pdo->prepare("
        INSERT INTO slides (title, description, image_url, link_url, button_text, display_order, is_active)
        VALUES (?, ?, ?, ?, ?, ?, 1)
    ");
    foreach ($slidesData as $sl) {
        $slideStmt->execute($sl);
    }

    /* =====================================================
       5. FEATURED ITEMS
    ===================================================== */
    $featuredData = [
        ['MB-MR-001', 'Air Stride Pro Runner', '/MyBrand_Ecommerce/assets/Images/products/prod_1771341876_75fca2f5b7c9.jpg', 1],
        ['MB-MR-002', 'Velocity Carbon Racer', 'https://images.unsplash.com/photo-1542291026-7eec264c27ff?auto=format&fit=crop&w=900&q=80', 2],
        ['MB-WR-008', 'CloudPulse Women', 'https://images.unsplash.com/photo-1595950653106-6c9ebd614d3a?auto=format&fit=crop&w=900&q=80', 3],
        ['MB-MS-003', 'Court Classic Low', '/MyBrand_Ecommerce/assets/Images/products/prod_1774899656_be772eb74e77.jpg', 4],
        ['MB-MA-006', 'Tech Fleece Hoodie', 'https://images.unsplash.com/photo-1556821840-3a63f95609a7?auto=format&fit=crop&w=900&q=80', 5],
        ['MB-AC-015', 'Metro 24L Backpack', 'https://images.unsplash.com/photo-1553062407-98eeb64c6a62?auto=format&fit=crop&w=900&q=80', 6],
    ];
    $featStmt = $pdo->prepare("
        INSERT INTO featured_items (product_id, title, image_url, POSITION, is_active)
        VALUES (?, ?, ?, ?, 1)
    ");
    foreach ($featuredData as [$sku, $title, $img, $pos]) {
        $featStmt->execute([$prodIds[$sku], $title, $img, $pos]);
    }

    /* =====================================================
       6. DYNAMIC MEGA NAVBAR (Parents -> Groups -> Items)
    ===================================================== */
    $navParentStmt = $pdo->prepare("INSERT INTO navbar_parents (title, position) VALUES (?, ?)");
    $navGroupStmt  = $pdo->prepare("INSERT INTO navbar_groups (parent_id, group_title, position, link_url) VALUES (?, ?, ?, ?)");
    $navItemStmt   = $pdo->prepare("INSERT INTO navbar_items (group_id, item_title, link_url, position) VALUES (?, ?, ?, ?)");

    $navStructure = [
        'New & Featured' => [
            'Trending' => [
                ['New Arrivals', '/MyBrand_Ecommerce/view/content/products.php?sort=newest'],
                ['Best Value', '/MyBrand_Ecommerce/view/content/products.php?sort=price_low'],
                ['Pick Up Today', '/MyBrand_Ecommerce/view/content/products.php?pickup=pick_up_today'],
            ],
            'Shop By Sport' => [
                ['Road Running', '/MyBrand_Ecommerce/view/content/products.php?category=' . $cats["Men's Running"]],
                ['Everyday Training', '/MyBrand_Ecommerce/view/content/products.php?category=' . $cats["Women's Athleisure"]],
                ['Street Lifestyle', '/MyBrand_Ecommerce/view/content/products.php?category=' . $cats["Men's Sneakers"]],
            ],
        ],
        'Men' => [
            'Shoes' => [
                ["Men's Running", '/MyBrand_Ecommerce/view/content/products.php?category=' . $cats["Men's Running"]],
                ["Men's Sneakers", '/MyBrand_Ecommerce/view/content/products.php?category=' . $cats["Men's Sneakers"]],
            ],
            'Clothing & Gear' => [
                ["Men's Apparel", '/MyBrand_Ecommerce/view/content/products.php?category=' . $cats["Men's Apparel"]],
                ['Bags & Backpacks', '/MyBrand_Ecommerce/view/content/products.php?category=' . $cats['Bags & Backpacks']],
            ],
        ],
        'Women' => [
            'Shoes' => [
                ["Women's Running", '/MyBrand_Ecommerce/view/content/products.php?category=' . $cats["Women's Running"]],
                ["Women's Sneakers", '/MyBrand_Ecommerce/view/content/products.php?category=' . $cats["Women's Sneakers"]],
            ],
            'Clothing' => [
                ["Women's Athleisure", '/MyBrand_Ecommerce/view/content/products.php?category=' . $cats["Women's Athleisure"]],
                ['Caps & Socks', '/MyBrand_Ecommerce/view/content/products.php?category=' . $cats['Caps & Socks']],
            ],
        ],
        'Kids' => [
            'Footwear' => [
                ["Kids' Footwear", '/MyBrand_Ecommerce/view/content/products.php?category=' . $cats["Kids' Footwear"]],
                ['All In-Stock', '/MyBrand_Ecommerce/view/content/products.php?availability=in_stock'],
            ],
        ],
        'Accessories' => [
            'Essentials' => [
                ['Bags & Backpacks', '/MyBrand_Ecommerce/view/content/products.php?category=' . $cats['Bags & Backpacks']],
                ['Caps & Socks', '/MyBrand_Ecommerce/view/content/products.php?category=' . $cats['Caps & Socks']],
            ],
        ],
    ];

    $pPos = 1;
    foreach ($navStructure as $parentTitle => $groups) {
        $navParentStmt->execute([$parentTitle, $pPos++]);
        $parentId = (int)$pdo->lastInsertId();
        $gPos = 1;
        foreach ($groups as $groupTitle => $items) {
            $navGroupStmt->execute([$parentId, $groupTitle, $gPos++, '/MyBrand_Ecommerce/view/content/products.php']);
            $groupId = (int)$pdo->lastInsertId();
            $iPos = 1;
            foreach ($items as [$itemTitle, $itemUrl]) {
                $navItemStmt->execute([$groupId, $itemTitle, $itemUrl, $iPos++]);
            }
        }
    }

    /* =====================================================
       7. ORDERS, ITEMS, PAYMENTS, SHIPPING (Cambodia GPS), LOGS
    ===================================================== */
    $locations = [
        ['BKK1, St. 310, Chamkar Mon', 'Phnom Penh', 'Cambodia', '120102', 11.5517, 104.9225],
        ['Toul Kork, St. 315', 'Phnom Penh', 'Cambodia', '120407', 11.5761, 104.8987],
        ['Sen Sok, Aeon Mall 2 Area', 'Phnom Penh', 'Cambodia', '120801', 11.5997, 104.8851],
        ['Pub Street, Svay Dangkum', 'Siem Reap', 'Cambodia', '171202', 13.3545, 103.8548],
        ['St. 1, Krong Battambang', 'Battambang', 'Cambodia', '020301', 13.0957, 103.2022],
        ['Serendipity Beach Rd', 'Sihanoukville', 'Cambodia', '180102', 10.6093, 103.5296],
        ['Riverside Rd, Krong Kampot', 'Kampot', 'Cambodia', '070701', 10.6104, 104.1815],
        ['Chroy Changvar Peninsula', 'Phnom Penh', 'Cambodia', '121101', 11.5889, 104.9312],
    ];

    // [daysAgo, hoursAgo, customerEmail, orderType, orderStatus, paymentStatus, gateway, items[[sku, qty]], locIndex]
    $ordersPlan = [
        // Today (4 orders: 2 online + 2 pos)
        [0, 1, 'customer@mybrand.com', 'online', 'processing', 'paid', 'aba', [['MB-MR-001', 1], ['MB-AC-017', 2]], 0],
        [0, 2, 'dara.chan@example.com', 'online', 'pending', 'unpaid', 'bakong', [['MB-MS-003', 1]], 1],
        [0, 3, 'vanna.heng@example.com', 'pos', 'completed', 'paid', 'aba', [['MB-MA-006', 1], ['MB-MA-007', 2]], 2],
        [0, 4, 'sreyleak.chhim@example.com', 'pos', 'completed', 'paid', 'wing', [['MB-WS-010', 1]], 5],

        // Yesterday (3 orders)
        [1, 3, 'bopha.kim@example.com', 'online', 'shipped', 'paid', 'acleda', [['MB-WR-008', 1], ['MB-WA-011', 1]], 3],
        [1, 6, 'piseth.ly@example.com', 'online', 'delivered', 'paid', 'chipmong', [['MB-MR-002', 1]], 4],
        [1, 8, 'customer@mybrand.com', 'pos', 'completed', 'paid', 'bakong', [['MB-AC-015', 1], ['MB-AC-016', 1]], 0],

        // 2-6 days ago (last 7 days chart)
        [2, 2, 'dara.chan@example.com', 'online', 'completed', 'paid', 'aba', [['MB-MS-004', 1], ['MB-MA-007', 1]], 1],
        [2, 5, 'vanna.heng@example.com', 'online', 'delivered', 'paid', 'wing', [['MB-KF-013', 2]], 7],
        [3, 4, 'bopha.kim@example.com', 'online', 'completed', 'paid', 'aba', [['MB-WA-012', 1], ['MB-WS-010', 1]], 3],
        [3, 7, 'sreyleak.chhim@example.com', 'pos', 'completed', 'paid', 'acleda', [['MB-MS-005', 1]], 5],
        [4, 2, 'customer@mybrand.com', 'online', 'shipped', 'paid', 'bakong', [['MB-WR-009', 1]], 0],
        [4, 6, 'piseth.ly@example.com', 'online', 'cancelled', 'refunded', 'wing', [['MB-MS-003', 1]], 4],
        [5, 3, 'dara.chan@example.com', 'online', 'completed', 'paid', 'aba', [['MB-MR-001', 2]], 2],
        [6, 5, 'vanna.heng@example.com', 'pos', 'completed', 'paid', 'chipmong', [['MB-KF-014', 1], ['MB-AC-017', 1]], 7],

        // 8-22 days ago (30-day & monthly trends)
        [8, 4, 'bopha.kim@example.com', 'online', 'completed', 'paid', 'aba', [['MB-MR-002', 1], ['MB-AC-015', 1]], 3],
        [10, 2, 'customer@mybrand.com', 'online', 'completed', 'paid', 'acleda', [['MB-WR-008', 1]], 0],
        [12, 6, 'piseth.ly@example.com', 'online', 'completed', 'paid', 'bakong', [['MB-MA-006', 2]], 4],
        [15, 3, 'sreyleak.chhim@example.com', 'online', 'completed', 'paid', 'wing', [['MB-WA-011', 2], ['MB-AC-016', 1]], 6],
        [18, 5, 'dara.chan@example.com', 'pos', 'completed', 'paid', 'aba', [['MB-MS-005', 1], ['MB-MA-007', 2]], 1],
        [21, 4, 'vanna.heng@example.com', 'online', 'completed', 'paid', 'chipmong', [['MB-MR-001', 1], ['MB-KF-013', 1]], 2],
    ];

    $orderStmt = $pdo->prepare("
        INSERT INTO orders (
            user_id, order_type, total, payment_status, order_status,
            latitude, longitude, processing_at, shipped_at, delivered_at, completed_at, cancelled_at, cancelled_reason, created_at
        ) VALUES (
            :uid, :otype, :total, :pstat, :ostat,
            :lat, :lng, :pat, :sat, :dat, :cat, :xat, :xreason, :created
        )
    ");
    $itemStmt = $pdo->prepare("
        INSERT INTO order_items (order_id, product_id, quantity, price)
        VALUES (?, ?, ?, ?)
    ");
    $payStmt = $pdo->prepare("
        INSERT INTO payments (order_id, payment_method_id, amount, payment_date)
        VALUES (?, ?, ?, ?)
    ");
    $shipStmt = $pdo->prepare("
        INSERT INTO shipping (order_id, address, city, country, postal_code, latitude, longitude, STATUS)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $invStmt = $pdo->prepare("
        INSERT INTO inventory_logs (product_id, change_qty, reason, created_at)
        VALUES (?, ?, ?, ?)
    ");
    $oslStmt = $pdo->prepare("
        INSERT INTO order_status_logs (order_id, changed_by, from_status, to_status, note, created_at)
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    $orderIdsCreated = [];
    foreach ($ordersPlan as $op) {
        [$daysAgo, $hoursAgo, $custEmail, $orderType, $orderStatus, $payStatus, $gw, $items, $locIdx] = $op;
        $ts = strtotime("-{$daysAgo} days -{$hoursAgo} hours");
        $createdAt = date('Y-m-d H:i:s', $ts);

        $subtotal = 0.0;
        foreach ($items as [$sku, $qty]) {
            $subtotal += $prodPrices[$prodIds[$sku]] * $qty;
        }
        // Apply 2% tax for online checkout consistency
        $total = $orderType === 'online' ? round($subtotal * 1.02, 2) : round($subtotal, 2);

        $loc = $locations[$locIdx];
        $procAt = in_array($orderStatus, ['processing', 'shipped', 'delivered', 'completed'], true) ? date('Y-m-d H:i:s', $ts + 1800) : null;
        $shipAt = in_array($orderStatus, ['shipped', 'delivered', 'completed'], true) ? date('Y-m-d H:i:s', $ts + 7200) : null;
        $delvAt = in_array($orderStatus, ['delivered', 'completed'], true) ? date('Y-m-d H:i:s', $ts + 21600) : null;
        $compAt = ($orderStatus === 'completed') ? date('Y-m-d H:i:s', $ts + 28800) : null;
        $cancAt = ($orderStatus === 'cancelled') ? date('Y-m-d H:i:s', $ts + 3600) : null;
        $cancReason = ($orderStatus === 'cancelled') ? 'Customer requested size change refund' : null;

        $orderStmt->execute([
            ':uid'     => $userIds[$custEmail],
            ':otype'   => $orderType,
            ':total'   => $total,
            ':pstat'   => $payStatus,
            ':ostat'   => $orderStatus,
            ':lat'     => $loc[4],
            ':lng'     => $loc[5],
            ':pat'     => $procAt,
            ':sat'     => $shipAt,
            ':dat'     => $delvAt,
            ':cat'     => $compAt,
            ':xat'     => $cancAt,
            ':xreason' => $cancReason,
            ':created' => $createdAt,
        ]);
        $oid = (int)$pdo->lastInsertId();
        $orderIdsCreated[] = $oid;

        foreach ($items as [$sku, $qty]) {
            $pid = $prodIds[$sku];
            $itemStmt->execute([$oid, $pid, $qty, $prodPrices[$pid]]);
            $invStmt->execute([$pid, -$qty, $orderType === 'pos' ? 'pos_sale' : 'online_order', $createdAt]);
        }

        $payAmount = ($payStatus === 'paid') ? $total : 0.00;
        $payStmt->execute([$oid, $methodIds[$gw], $payAmount, $createdAt]);

        $shipStatus = match ($orderStatus) {
            'shipped' => 'shipped',
            'delivered', 'completed' => 'delivered',
            default => 'pending',
        };
        $shipStmt->execute([$oid, $loc[0], $loc[1], $loc[2], $loc[3], $loc[4], $loc[5], $shipStatus]);

        if ($orderStatus !== 'pending') {
            $oslStmt->execute([$oid, $adminId, 'pending', $orderStatus, $cancReason ?? 'Order status updated', $createdAt]);
        }
    }

    // Add initial restock inventory logs
    foreach (['MB-MR-001' => 50, 'MB-MS-003' => 60, 'MB-WR-008' => 40, 'MB-MA-006' => 30] as $sku => $qty) {
        $invStmt->execute([$prodIds[$sku], $qty, 'initial_stock', date('Y-m-d H:i:s', strtotime('-20 days'))]);
    }

    /* =====================================================
       8. NOTIFICATIONS (Global Admin + Customer)
    ===================================================== */
    $notifStmt = $pdo->prepare("
        INSERT INTO notifications (user_id, title, message, TYPE, reference_id, is_read, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $notifs = [
        [null, 'New paid order #' . $orderIdsCreated[0], 'Sokha Meas placed a paid ABA Bank order.', 'order', $orderIdsCreated[0], 0, date('Y-m-d H:i:s', strtotime('-1 hour'))],
        [null, 'Low stock alert', 'Studio Cropped Windbreaker has only 3 units left.', 'inventory', $prodIds['MB-WA-012'], 0, date('Y-m-d H:i:s', strtotime('-3 hours'))],
        [null, 'Out of stock warning', 'Limited Edition Volt Runner stock reached 0.', 'inventory', $prodIds['MB-MR-018'], 0, date('Y-m-d H:i:s', strtotime('-5 hours'))],
        [null, 'Daily settlement completed', 'ABA, ACLEDA, Wing, Chip Mong and Bakong transactions synced.', 'payment', null, 1, date('Y-m-d H:i:s', strtotime('-1 day'))],
        [$userIds['customer@mybrand.com'], 'Order confirmed', 'Your order #' . $orderIdsCreated[0] . ' is now being processed.', 'order', $orderIdsCreated[0], 0, date('Y-m-d H:i:s', strtotime('-1 hour'))],
        [$userIds['customer@mybrand.com'], 'Order shipped', 'Your order #' . $orderIdsCreated[11] . ' is on its way via express courier.', 'shipping', $orderIdsCreated[11], 0, date('Y-m-d H:i:s', strtotime('-2 days'))],
    ];
    foreach ($notifs as $n) {
        $notifStmt->execute($n);
    }

    /* =====================================================
       9. CONTACT MESSAGES
    ===================================================== */
    $msgStmt = $pdo->prepare("
        INSERT INTO contact_messages (NAME, email, message, is_read, read_at, created_at)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $messages = [
        ['Sokha Meas', 'customer@mybrand.com', 'Hi MyBrand team, do you have EU 42 available for Air Stride Pro Runner for pickup today?', 0, null, date('Y-m-d H:i:s', strtotime('-2 hours'))],
        ['Bopha Kim', 'bopha.kim@example.com', 'Can you deliver to Siem Reap within 24 hours via Virak Buntham Express?', 0, null, date('Y-m-d H:i:s', strtotime('-6 hours'))],
        ['Kosal Nhem', 'kosal.nhem@example.com', 'Interested in wholesale pricing for 20 pairs of DryFit Performance Tees for our running club.', 0, null, date('Y-m-d H:i:s', strtotime('-1 day'))],
        ['Dara Chan', 'dara.chan@example.com', 'Thank you! My Urban Dunk Retro High arrived in perfect condition.', 1, date('Y-m-d H:i:s', strtotime('-1 day')), date('Y-m-d H:i:s', strtotime('-2 days'))],
        ['Vanna Heng', 'vanna.heng@example.com', 'Do you support Bakong KHQR for both USD and KHR payments?', 1, date('Y-m-d H:i:s', strtotime('-3 days')), date('Y-m-d H:i:s', strtotime('-4 days'))],
    ];
    foreach ($messages as $m) {
        $msgStmt->execute($m);
    }

    /* =====================================================
       10. WALLETS & WALLET TRANSACTIONS
    ===================================================== */
    $walletStmt = $pdo->prepare("INSERT INTO wallets (user_id, balance, STATUS) VALUES (?, ?, 'active')");
    $txStmt     = $pdo->prepare("INSERT INTO wallet_transactions (wallet_id, admin_id, TYPE, amount, note, created_at) VALUES (?, ?, ?, ?, ?, ?)");

    foreach ($customerEmails as $idx => $cEmail) {
        $uid = $userIds[$cEmail];
        $bal = 50.00 + ($idx * 25.00);
        $walletStmt->execute([$uid, $bal]);
        $wid = (int)$pdo->lastInsertId();
        $txStmt->execute([$wid, $adminId, 'deposit', $bal + 30.00, 'Welcome store credit top-up', date('Y-m-d H:i:s', strtotime('-10 days'))]);
        $txStmt->execute([$wid, null, 'purchase', 30.00, 'Applied to online order', date('Y-m-d H:i:s', strtotime('-3 days'))]);
    }

    $pdo->commit();

    echo "Demo data seeded successfully!\n";
    echo "---------------------------------------------\n";
    echo "Admin Login   : admin@mybrand.com / admin123\n";
    echo "Legacy Admin  : admin@gmail.com / anKy9\$u_nSQiOJt\n";
    echo "Staff POS     : staff@mybrand.com / staff123\n";
    echo "Customer Login: customer@mybrand.com / customer123\n";
    echo "---------------------------------------------\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Seeder error: " . $e->getMessage() . "\n");
    exit(1);
}
