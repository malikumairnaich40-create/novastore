<?php
/**
 * SQLite Schema & Sample Seed Bootstrap
 * Used automatically when running in zero-setup / no-MySQL demo mode.
 */

if (!defined('SQLITE_SEED_VERSION')) {
    // Bump this string on any deploy that should auto-reset & re-seed the embedded SQLite demo DB
    define('SQLITE_SEED_VERSION', '2026-12-25-pkr-v2');
}

function initialize_sqlite_database(PDO $pdo): void {
    $pdo->exec('PRAGMA foreign_keys = ON;');

    $isCurrent = false;
    try {
        $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='seed_meta' LIMIT 1");
        if ($stmt->fetchColumn()) {
            $vStmt = $pdo->prepare("SELECT meta_value FROM seed_meta WHERE meta_key = 'seed_version' LIMIT 1");
            $vStmt->execute();
            $currentVersion = (string)$vStmt->fetchColumn();
            $isCurrent = ($currentVersion === SQLITE_SEED_VERSION);
        }
    } catch (Exception $e) {
        $isCurrent = false;
    }

    if ($isCurrent) {
        return;
    }

    // Old/outdated or empty SQLite DB detected — wipe & rebuild cleanly with current PKR seed data
    $pdo->exec('PRAGMA foreign_keys = OFF;');
    $pdo->beginTransaction();
    try {
        foreach (['order_items', 'orders', 'cart', 'newsletter_subscribers', 'coupons', 'products', 'categories', 'users', 'seed_meta'] as $tbl) {
            $pdo->exec("DROP TABLE IF EXISTS {$tbl}");
        }

        $pdo->exec("
            CREATE TABLE seed_meta (
                meta_key TEXT PRIMARY KEY,
                meta_value TEXT NOT NULL,
                updated_at TEXT NOT NULL DEFAULT (datetime('now'))
            );

            CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                role TEXT NOT NULL DEFAULT 'customer' CHECK(role IN ('admin', 'customer')),
                name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                phone TEXT DEFAULT NULL,
                address TEXT DEFAULT NULL,
                city TEXT DEFAULT NULL,
                state TEXT DEFAULT NULL,
                zip_code TEXT DEFAULT NULL,
                country TEXT DEFAULT 'United States',
                created_at TEXT NOT NULL DEFAULT (datetime('now')),
                updated_at TEXT NOT NULL DEFAULT (datetime('now'))
            );

            CREATE TABLE IF NOT EXISTS categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                description TEXT DEFAULT NULL,
                image TEXT DEFAULT NULL,
                icon TEXT DEFAULT 'fa-layer-group',
                status TEXT NOT NULL DEFAULT 'active' CHECK(status IN ('active', 'inactive')),
                created_at TEXT NOT NULL DEFAULT (datetime('now')),
                updated_at TEXT NOT NULL DEFAULT (datetime('now'))
            );

            CREATE TABLE IF NOT EXISTS products (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                category_id INTEGER NOT NULL,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                sku TEXT DEFAULT NULL UNIQUE,
                short_description TEXT DEFAULT NULL,
                description TEXT DEFAULT NULL,
                price REAL NOT NULL,
                sale_price REAL DEFAULT NULL,
                stock_quantity INTEGER NOT NULL DEFAULT 0,
                featured INTEGER NOT NULL DEFAULT 0,
                image TEXT NOT NULL,
                gallery_images TEXT DEFAULT NULL,
                status TEXT NOT NULL DEFAULT 'active' CHECK(status IN ('active', 'inactive')),
                created_at TEXT NOT NULL DEFAULT (datetime('now')),
                updated_at TEXT NOT NULL DEFAULT (datetime('now')),
                FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE ON UPDATE CASCADE
            );

            CREATE TABLE IF NOT EXISTS cart (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER DEFAULT NULL,
                session_id TEXT NOT NULL,
                product_id INTEGER NOT NULL,
                quantity INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL DEFAULT (datetime('now')),
                updated_at TEXT NOT NULL DEFAULT (datetime('now')),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE,
                FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE ON UPDATE CASCADE
            );

            CREATE TABLE IF NOT EXISTS coupons (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT NOT NULL UNIQUE,
                discount_type TEXT NOT NULL DEFAULT 'percent' CHECK(discount_type IN ('percent', 'fixed')),
                discount_value REAL NOT NULL,
                min_order_amount REAL NOT NULL DEFAULT 0.00,
                max_uses INTEGER DEFAULT NULL,
                used_count INTEGER NOT NULL DEFAULT 0,
                expires_at TEXT DEFAULT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL DEFAULT (datetime('now'))
            );

            CREATE TABLE IF NOT EXISTS newsletter_subscribers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL UNIQUE,
                created_at TEXT NOT NULL DEFAULT (datetime('now'))
            );

            CREATE TABLE IF NOT EXISTS orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER DEFAULT NULL,
                order_number TEXT NOT NULL UNIQUE,
                coupon_code TEXT DEFAULT NULL,
                subtotal REAL NOT NULL,
                tax_amount REAL NOT NULL DEFAULT 0.00,
                shipping_fee REAL NOT NULL DEFAULT 0.00,
                discount_amount REAL NOT NULL DEFAULT 0.00,
                total_amount REAL NOT NULL,
                payment_method TEXT NOT NULL DEFAULT 'cod' CHECK(payment_method IN ('cod', 'card', 'paypal')),
                payment_status TEXT NOT NULL DEFAULT 'pending' CHECK(payment_status IN ('pending', 'paid', 'failed')),
                order_status TEXT NOT NULL DEFAULT 'pending' CHECK(order_status IN ('pending', 'processing', 'shipped', 'delivered', 'cancelled')),
                shipping_name TEXT NOT NULL,
                shipping_email TEXT NOT NULL,
                shipping_phone TEXT NOT NULL,
                shipping_address TEXT NOT NULL,
                shipping_city TEXT NOT NULL,
                shipping_state TEXT NOT NULL,
                shipping_zip TEXT NOT NULL,
                shipping_country TEXT NOT NULL DEFAULT 'United States',
                order_notes TEXT DEFAULT NULL,
                created_at TEXT NOT NULL DEFAULT (datetime('now')),
                updated_at TEXT NOT NULL DEFAULT (datetime('now')),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
            );

            CREATE TABLE IF NOT EXISTS order_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER NOT NULL,
                product_id INTEGER DEFAULT NULL,
                product_name TEXT NOT NULL,
                product_image TEXT DEFAULT NULL,
                price REAL NOT NULL,
                quantity INTEGER NOT NULL,
                total_price REAL NOT NULL,
                FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE ON UPDATE CASCADE,
                FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL ON UPDATE CASCADE
            );
        ");

        // Seed Users (admin123 / customer123)
        $userStmt = $pdo->prepare("INSERT INTO users (id, role, name, email, password_hash, phone, address, city, state, zip_code, country) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $userStmt->execute([1, 'admin', 'Store Administrator', 'admin@ecommerce.com', '$2y$10$p3oppyexnplZni4/ET4sUOc3yXox2rs4r0EmTkkSaYT3llVTmynyi', '03117857616', 'Online Store Headquarters', 'Lahore', 'Punjab', '54000', 'Pakistan']);
        $userStmt->execute([2, 'customer', 'Alex Johnson', 'customer@ecommerce.com', '$2y$10$QZRxqWwhA6ajwkYXWqZ.punew9iUB./i8p4Y4NA3WSttm8ifxKIjS', '03000000001', 'Demo Street 12', 'Karachi', 'Sindh', '74000', 'Pakistan']);
        $userStmt->execute([3, 'customer', 'Sarah Miller', 'sarah@ecommerce.com', '$2y$10$QZRxqWwhA6ajwkYXWqZ.punew9iUB./i8p4Y4NA3WSttm8ifxKIjS', '03000000002', 'Demo Avenue 45', 'Islamabad', 'ICT', '44000', 'Pakistan']);

        // Seed Coupons
        $cpnStmt = $pdo->prepare("INSERT INTO coupons (id, code, discount_type, discount_value, min_order_amount, max_uses, used_count, expires_at, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $cpnStmt->execute([1, 'NOVA10', 'percent', 10.00, 2000.00, 500, 0, null, 1]);
        $cpnStmt->execute([2, 'SAVE500', 'fixed', 500.00, 5000.00, 200, 0, null, 1]);

        // Seed Categories
        $catStmt = $pdo->prepare("INSERT INTO categories (id, name, slug, description, image, icon, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $categories = [
            [1, 'Electronics & Gadgets', 'electronics-gadgets', 'Latest smartphones, noise-cancelling headphones, laptops, and smart wearables.', 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?w=600&auto=format&fit=crop&q=80', 'fa-laptop', 'active'],
            [2, 'Fashion & Apparel', 'fashion-apparel', 'Premium designer clothing, streetwear, casual essentials, and accessories.', 'https://images.unsplash.com/photo-1445205170230-053b83016050?w=600&auto=format&fit=crop&q=80', 'fa-shirt', 'active'],
            [3, 'Home & Living', 'home-living', 'Modern ergonomic furniture, luxury decor, ambient lighting, and kitchenware.', 'https://images.unsplash.com/photo-1555041469-a586c61ea9bc?w=600&auto=format&fit=crop&q=80', 'fa-couch', 'active'],
            [4, 'Beauty & Personal Care', 'beauty-personal-care', 'Organic skincare serums, botanical fragrances, and personal grooming tools.', 'https://images.unsplash.com/photo-1522335789203-aabd1fc54bc9?w=600&auto=format&fit=crop&q=80', 'fa-spa', 'active'],
            [5, 'Sports & Fitness', 'sports-fitness', 'Pro workout gear, outdoor adventure essentials, and athletic smart trackers.', 'https://images.unsplash.com/photo-1517838277536-f5f99be501cd?w=600&auto=format&fit=crop&q=80', 'fa-dumbbell', 'active'],
            [6, 'Watches & Jewelry', 'watches-jewelry', 'Luxury automatic timepieces, minimalist chronograph watches, and fine jewelry.', 'https://images.unsplash.com/photo-1524805444758-089113d48a6d?w=600&auto=format&fit=crop&q=80', 'fa-clock', 'active'],
        ];
        foreach ($categories as $c) {
            $catStmt->execute($c);
        }

        // Seed Products
        $prodStmt = $pdo->prepare("INSERT INTO products (id, category_id, name, slug, sku, short_description, description, price, sale_price, stock_quantity, featured, image, gallery_images, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $products = [
            [1, 1, 'Aura ANC Wireless Headphones', 'aura-anc-wireless-headphones', 'TECH-ANC-001', 'Active noise cancellation with 40-hour ultra battery life and spatial audio.', 'Experience world-class acoustic clarity with the Aura ANC Wireless Headphones. Engineered with custom 45mm neodymium drivers, advanced hybrid active noise cancellation, and plush memory-foam ear cushions designed for all-day comfort. Features Bluetooth 5.3, multi-device multipoint connectivity, and USB-C fast charging that provides 5 hours of playback in just 10 minutes.', 18500, 14500, 35, 1, 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?w=800&auto=format&fit=crop&q=80', '["https://images.unsplash.com/photo-1484704849700-f032a568e944?w=800&auto=format&fit=crop&q=80","https://images.unsplash.com/photo-1546435770-a3e426bf472b?w=800&auto=format&fit=crop&q=80"]', 'active'],
            [2, 1, 'Pulse Pro Smart Fitness Watch', 'pulse-pro-smart-fitness-watch', 'TECH-WCH-002', 'Always-on AMOLED display with heart rate, SpO2, GPS tracking, and 7-day battery.', 'The Pulse Pro Smart Fitness Watch is your ultimate companion for peak performance and daily wellness. Featuring an aerospace-grade titanium bezel, vibrant 1.4-inch AMOLED display, integrated dual-frequency GPS, and 50+ sport tracking modes. 5ATM water resistance allows deep swimming and water sports without worry.', 14500, 11900, 22, 1, 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?w=800&auto=format&fit=crop&q=80', '["https://images.unsplash.com/photo-1508685096489-7aacd43bd3b1?w=800&auto=format&fit=crop&q=80"]', 'active'],
            [3, 1, 'SonicBoom Portable Bluetooth Speaker', 'sonicboom-portable-bluetooth-speaker', 'TECH-SPK-003', '360-degree immersive sound, IPX7 waterproof rating, and 24-hour battery.', 'Take your music everywhere with the SonicBoom. Packed with dual passive radiators and precision tweeters, it delivers crisp highs and thumping bass. Completely waterproof and dustproof, making it perfect for pool parties, beach trips, and mountain hikes.', 6500, 4900, 45, 0, 'https://images.unsplash.com/photo-1608043152269-423dbba4e7e1?w=800&auto=format&fit=crop&q=80', '["https://images.unsplash.com/photo-1545454675-3531b543be5d?w=800&auto=format&fit=crop&q=80"]', 'active'],
            [4, 2, 'Nordic Minimalist Wool Blend Overcoat', 'nordic-minimalist-wool-blend-overcoat', 'FASH-COT-101', 'Tailored fit premium wool-blend coat designed for effortless winter elegance.', 'Crafted from a heavyweight Italian wool-cashmere blend, this tailored minimalist overcoat offers unparalleled warmth and timeless sophisticated style. Features notch lapels, structured shoulders, deep welt pockets, and a silken inner lining for smooth layering over suits or knitwear.', 22500, 17900, 15, 1, 'https://images.unsplash.com/photo-1539571696357-5a69c17a67c6?w=800&auto=format&fit=crop&q=80', '["https://images.unsplash.com/photo-1515886657613-9f3515b0c78f?w=800&auto=format&fit=crop&q=80"]', 'active'],
            [5, 2, 'Urban Velocity Streetwear Hoodie', 'urban-velocity-streetwear-hoodie', 'FASH-HOD-102', '450 GSM heavyweight French terry cotton with relaxed drop-shoulder cut.', 'Crafted from 100% pre-shrunk organic ring-spun cotton, this heavyweight French terry hoodie delivers the perfect streetwear drape. Features double-layered hood, ribbed cuffs and hem, and a discreet kangaroo pocket.', 4500, null, 60, 0, 'https://images.unsplash.com/photo-1556905055-8f358a7a47b2?w=800&auto=format&fit=crop&q=80', '["https://images.unsplash.com/photo-1509967419530-da38b4704bc6?w=800&auto=format&fit=crop&q=80"]', 'active'],
            [6, 2, 'AeroStride Lightweight Knit Runners', 'aerostride-lightweight-knit-runners', 'FASH-SHS-103', 'Breathable engineered knit upper with cloud-cushion responsive EVA sole.', 'Step into weightless comfort with AeroStride Runners. Built with a seamless breathable mesh upper, energy-returning foam midsole, and high-traction rubber pods for superior grip on asphalt or track.', 8900, 6500, 18, 1, 'https://images.unsplash.com/photo-1542291026-7eec264c27ff?w=800&auto=format&fit=crop&q=80', '["https://images.unsplash.com/photo-1560769629-975ec94e6a86?w=800&auto=format&fit=crop&q=80"]', 'active'],
            [7, 3, 'ErgoLuxe Mesh Executive Office Chair', 'ergoluxe-mesh-executive-office-chair', 'HOME-CHR-201', 'Dynamic lumbar support, 4D adjustable armrests, and breathable high-density mesh.', 'Engineered for 12+ hour sitting sessions, the ErgoLuxe provides responsive spinal alignment, synchronous tilt mechanism with 3 locking angles, pneumatic height adjustment, and smooth-glide caster wheels.', 32000, 26500, 12, 1, 'https://images.unsplash.com/photo-1580481077195-c9f1388b1f59?w=800&auto=format&fit=crop&q=80', '["https://images.unsplash.com/photo-1505797149-43b0069ec26b?w=800&auto=format&fit=crop&q=80"]', 'active'],
            [8, 3, 'AromaGlow Ceramic Ultrasonic Diffuser', 'aromaglow-ceramic-ultrasonic-diffuser', 'HOME-DIF-202', 'Handcrafted ceramic stone diffuser with warm ambient LED light and quiet mist.', 'Transform any room into a serene sanctuary. Ultrasonic vibrations disperse essential oils without heat, preserving their natural therapeutic properties. Features auto-shutoff safety timer and gentle ambient mood lighting.', 3500, 2500, 40, 0, 'https://images.unsplash.com/photo-1608571423902-eed4a5ad8108?w=800&auto=format&fit=crop&q=80', '["https://images.unsplash.com/photo-1512496015851-a90fb38ba796?w=800&auto=format&fit=crop&q=80"]', 'active'],
            [9, 4, 'Botanical Hydrating Face Serum', 'botanical-hydrating-face-serum', 'BEAU-SRM-301', 'Pure hyaluronic acid, Vitamin C, and rosehip oil for glowing radiant skin.', 'Infused with cold-pressed organic botanicals and triple-molecular hyaluronic acid, this weightless serum penetrates deeply to plump fine lines, brighten dull complexions, and lock in 24-hour hydration.', 2800, 1950, 85, 1, 'https://images.unsplash.com/photo-1620916566398-39f1143ab7be?w=800&auto=format&fit=crop&q=80', '["https://images.unsplash.com/photo-1608248597359-bb4f4f728c31?w=800&auto=format&fit=crop&q=80"]', 'active'],
            [10, 5, 'HexPro Rubber Grip Dumbbells (Pair 20kg)', 'hexpro-rubber-grip-dumbbells-pair', 'SPRT-DMB-401', 'Commercial-grade anti-roll cast iron hex dumbbells with knurled steel grip.', 'Built for intense home gym sessions or commercial studios. The heavy-duty rubber coating protects your floors and minimizes noise, while the contoured chrome handles ensure a slip-free secure grip.', 12500, null, 4, 0, 'https://images.unsplash.com/photo-1586401100295-7a8096fd231a?w=800&auto=format&fit=crop&q=80', '["https://images.unsplash.com/photo-1517838277536-f5f99be501cd?w=800&auto=format&fit=crop&q=80"]', 'active'],
            [11, 6, "Vanguard Chronograph Men's Leather Watch", 'vanguard-chronograph-mens-leather-watch', 'WAT-CHR-501', 'Sapphire crystal glass, Japanese quartz movement, genuine top-grain leather strap.', 'An icon of masculine craftsmanship. The Vanguard Chronograph features a 42mm surgical-grade stainless steel case, anti-reflective scratch-resistant sapphire crystal, 3 sub-dials, date window, and 50m water resistance.', 16500, 12900, 3, 1, 'https://images.unsplash.com/photo-1524805444758-089113d48a6d?w=800&auto=format&fit=crop&q=80', '["https://images.unsplash.com/photo-1522335789203-aabd1fc54bc9?w=800&auto=format&fit=crop&q=80"]', 'active'],
            [12, 1, 'HyperVision 4K Ultra Webcam', 'hypervision-4k-ultra-webcam', 'TECH-CAM-004', '4K 60FPS Sony sensor with AI autofocus and dual noise-canceling stereo mics.', 'Elevate your streaming, remote meetings, and content creation. Features auto-light correction, magnetic privacy shutter, and plug-and-play USB 3.0 compatibility with Windows, Mac, and Linux.', 9500, 7500, 25, 0, 'https://images.unsplash.com/photo-1587829741301-dc798b83add3?w=800&auto=format&fit=crop&q=80', '["https://images.unsplash.com/photo-1527864550417-7fd91fc51a46?w=800&auto=format&fit=crop&q=80"]', 'active'],
        ];
        foreach ($products as $p) {
            $prodStmt->execute($p);
        }

        // Seed Sample Orders across recent months so charts look authentic right away
        $m0 = date('Y-m-d H:i:s', strtotime('-2 days'));
        $m1 = date('Y-m-d H:i:s', strtotime('-1 month'));
        $m2 = date('Y-m-d H:i:s', strtotime('-2 months'));

        $ordStmt = $pdo->prepare("INSERT INTO orders (id, user_id, order_number, coupon_code, subtotal, tax_amount, shipping_fee, discount_amount, total_amount, payment_method, payment_status, order_status, shipping_name, shipping_email, shipping_phone, shipping_address, shipping_city, shipping_state, shipping_zip, shipping_country, order_notes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $ordStmt->execute([1, 2, 'ORD-20261001-8492', null, 26400, 2112, 0, 0, 28512, 'card', 'paid', 'delivered', 'Alex Johnson', 'customer@ecommerce.com', '03000000001', 'Demo Street 12', 'Karachi', 'Sindh', '74000', 'Pakistan', 'Sample delivered order.', $m2]);
        $ordStmt->execute([2, 3, 'ORD-20261002-3921', null, 14500, 1160, 0, 0, 15660, 'cod', 'pending', 'processing', 'Sarah Miller', 'sarah@ecommerce.com', '03000000002', 'Demo Avenue 45', 'Islamabad', 'ICT', '44000', 'Pakistan', 'Sample COD order in processing.', $m1]);
        $ordStmt->execute([3, 2, 'ORD-20261004-7128', null, 12900, 1032, 0, 0, 13932, 'card', 'paid', 'pending', 'Alex Johnson', 'customer@ecommerce.com', '03000000001', 'Demo Street 12', 'Karachi', 'Sindh', '74000', 'Pakistan', '', $m0]);

        // Seed Order Items
        $oiStmt = $pdo->prepare("INSERT INTO order_items (id, order_id, product_id, product_name, product_image, price, quantity, total_price) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $oiStmt->execute([1, 1, 1, 'Aura ANC Wireless Headphones', 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?w=800&auto=format&fit=crop&q=80', 14500, 1, 14500]);
        $oiStmt->execute([2, 1, 2, 'Pulse Pro Smart Fitness Watch', 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?w=800&auto=format&fit=crop&q=80', 11900, 1, 11900]);
        $oiStmt->execute([3, 2, 1, 'Aura ANC Wireless Headphones', 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?w=800&auto=format&fit=crop&q=80', 14500, 1, 14500]);
        $oiStmt->execute([4, 3, 11, "Vanguard Chronograph Men's Leather Watch", 'https://images.unsplash.com/photo-1524805444758-089113d48a6d?w=800&auto=format&fit=crop&q=80', 12900, 1, 12900]);

        // Record seed version so subsequent requests keep live demo changes until next version bump
        $metaStmt = $pdo->prepare("INSERT INTO seed_meta (meta_key, meta_value) VALUES ('seed_version', ?)");
        $metaStmt->execute([SQLITE_SEED_VERSION]);

        $pdo->commit();
        $pdo->exec('PRAGMA foreign_keys = ON;');
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $pdo->exec('PRAGMA foreign_keys = ON;');
        throw $e;
    }
}
