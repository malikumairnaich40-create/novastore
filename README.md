# NovaStore — Multi-Category E-Commerce Platform

A modern multi-category e-commerce web application built with **PHP 8.x**, **MySQL / MariaDB (PDO)**, **Tailwind CSS 3**, **FontAwesome 6**, **Chart.js**, and **AJAX / Vanilla JS**.

## Key Features

### Storefront
- Responsive homepage with dynamic hero product, categories, live Flash Sale countdown, and featured products.
- Catalog filtering (`products.php`): search, category, price range, in-stock, on-sale/deals, featured, sorting, and pagination.
- Product detail page (`product.php`): image gallery switcher, live stock badge, quantity stepper, and related products.
- **AJAX Cart (`api/cart.php` & `cart.php`)**: POST-only CSRF-protected cart operations, free shipping progress bar, and guest-to-user cart migration (clamped to available stock).
- **Real Coupon / Promo System (`api/coupon.php` & `admin/coupons.php`)**: DB-backed percentage and fixed discounts with minimum spend, expiry, and usage limits (seeded with `NOVA10` and `SAVE20`).
- **Transactional Checkout (`checkout.php`)**: Re-locks product stock & prices inside a MySQL transaction, validates coupons, and records orders safely.
- **Newsletter Signup (`api/newsletter.php`)**: Saves email subscribers in `newsletter_subscribers`.
- **Customer Account (`account.php`)**: Order history with tracking timeline, receipt printing, pending order cancellation (with stock restore), profile/address editor, and password change.

### Admin Panel (`/admin`)
- Real-time analytics dashboard (`admin/index.php`) with actual DB revenue (no fake/random data) and Chart.js visualizations.
- Full CRUD for **Products**, **Categories**, and **Coupons**.
- **Order Management**: Status tabs (including Cancelled), search, quick status update with automatic stock restore/deduct, detailed order view, and printable invoices (`admin/order-invoice.php`).
- **Customer Directory**: Total non-cancelled order counts (including COD) and lifetime paid spend.

### Security Hardening
- 100% PDO prepared statements (`ATTR_EMULATE_PREPARES => false`).
- CSRF verification on all forms and JSON API endpoints (`POST` only).
- Order receipt ownership authorization (`order-success.php`) preventing IDOR/PII leaks.
- Hardened session cookies (`HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS, `use_strict_mode=1`).
- Brute-force throttling on `login.php` and `session_regenerate_id(true)` on login and password change.
- Strict upload validation (`finfo` MIME + `getimagesize` + folder allowlist + `assets/uploads/.htaccess` script blocking).
- `.htaccess` blocks direct access to `.env`, `database.sql`, `config/`, and `includes/`.
- XSS-safe escaping (`e()`) and `textContent`-based toast notifications.
- `DEMO_MODE` flag (default `false`) keeps demo quick-login and simulated card checkout disabled in production.

## Installation

1. Place the `novastore` folder in your web root (e.g. `C:\xampp\htdocs\novastore` or any folder name — `BASE_URL` is auto-detected).
2. Copy `.env.example` to `.env` and update your database credentials and store details.
3. Start Apache & MySQL and import `database.sql`.
4. Visit `http://localhost/novastore/` (or run `php -S localhost:8000` inside the folder).
5. Change the seeded admin/customer passwords immediately before going live.

### Seeded Sample Accounts (change before production!)
- **Admin**: `admin@ecommerce.com` / `admin123`
- **Customer**: `customer@ecommerce.com` / `customer123`
- **Sample Coupons**: `NOVA10` (10% off $50+), `SAVE20` ($20 off $150+)

### Preview Demo Mode
To enable 1-click demo login and simulated card checkout for a public preview site, set `APP_DEMO_MODE=true` in `.env`. Keep it `false` in production!

### Payment Note
Cash on Delivery (COD) is enabled out of the box. Integrate a real payment gateway (Stripe, PayPal, JazzCash, EasyPaisa, etc.) before accepting live online card payments.
