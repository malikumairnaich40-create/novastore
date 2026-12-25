<?php
/**
 * Admin Panel - Dashboard & Analytics (100% real DB metrics, zero fake/random data)
 */
$adminTitle = 'Admin Dashboard';
$activePage = 'dashboard';
$loadCharts = true;
require_once __DIR__ . '/includes/header.php';

$pdo = db();

// Real Total Paid Revenue
$totalRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE payment_status = 'paid' AND order_status != 'cancelled'")->fetchColumn();

// Real Month-over-Month revenue comparison
$ymExpr = sql_year_month('created_at');
$currentMonthKey = date('Y-m');
$prevMonthKey = date('Y-m', strtotime('-1 month'));
$mCmp = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE {$ymExpr} = ? AND payment_status = 'paid' AND order_status != 'cancelled'");
$mCmp->execute([$currentMonthKey]);
$thisMonthRev = (float)$mCmp->fetchColumn();
$mCmp->execute([$prevMonthKey]);
$lastMonthRev = (float)$mCmp->fetchColumn();

$growthLabel = null;
if ($lastMonthRev > 0) {
    $pct = round((($thisMonthRev - $lastMonthRev) / $lastMonthRev) * 100, 1);
    $growthLabel = ($pct >= 0 ? '+' : '') . $pct . '% vs last month';
} else {
    $growthLabel = format_price($thisMonthRev) . ' this month';
}

$totalOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$totalProducts = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE status = 'active'")->fetchColumn();
$totalCustomers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();

$lowStockProducts = $pdo->query("
    SELECT p.*, c.name as category_name
    FROM products p
    JOIN categories c ON p.category_id = c.id
    WHERE p.stock_quantity <= 5 AND p.status = 'active'
    ORDER BY p.stock_quantity ASC
    LIMIT 5
")->fetchAll();

$recentOrders = $pdo->query("
    SELECT o.*, u.name as customer_name
    FROM orders o
    LEFT JOIN users u ON o.user_id = u.id
    ORDER BY o.created_at DESC
    LIMIT 5
")->fetchAll();

$statusData = $pdo->query("SELECT order_status, COUNT(*) as count FROM orders GROUP BY order_status")->fetchAll();
$orderStatuses = ['pending' => 0, 'processing' => 0, 'shipped' => 0, 'delivered' => 0, 'cancelled' => 0];
foreach ($statusData as $row) {
    $st = strtolower($row['order_status']);
    if (isset($orderStatuses[$st])) {
        $orderStatuses[$st] = (int)$row['count'];
    }
}

// Real Monthly Revenue for last 6 months (NO random/simulated fallback values)
$monthlyRevenue = [];
$mStmt = $pdo->prepare("
    SELECT COALESCE(SUM(total_amount), 0)
    FROM orders
    WHERE {$ymExpr} = ? AND payment_status = 'paid' AND order_status != 'cancelled'
");
for ($i = 5; $i >= 0; $i--) {
    $monthKey = date('Y-m', strtotime("-$i months"));
    $monthLabel = date('M Y', strtotime("-$i months"));
    $mStmt->execute([$monthKey]);
    $monthlyRevenue[$monthLabel] = round((float)$mStmt->fetchColumn(), 2);
}
?>

<div class="space-y-8">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-slate-950 p-6 sm:p-8 rounded-3xl border border-slate-800 shadow-sm">
        <div>
            <span class="text-xs font-bold text-purple-400 uppercase tracking-wider">Store Administration</span>
            <h2 class="text-2xl sm:text-3xl font-black text-white tracking-tight mt-1">Welcome back, <?= e($currentAdmin['name'] ?? 'Admin') ?>!</h2>
            <p class="text-slate-400 text-sm mt-1">Real-time overview of sales, inventory alerts, and recent orders.</p>
        </div>
        <div class="flex items-center gap-3">
            <a href="<?= BASE_URL ?>/admin/product-add.php" class="px-5 py-3 rounded-2xl bg-brand-600 hover:bg-brand-500 text-white font-bold text-xs uppercase tracking-wider shadow-lg shadow-brand-600/30 transition-all flex items-center gap-2">
                <i class="fa-solid fa-plus"></i>
                <span>Add Product</span>
            </a>
            <a href="<?= BASE_URL ?>/admin/orders.php" class="px-5 py-3 rounded-2xl bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold text-xs uppercase tracking-wider transition-all">
                Manage Orders
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">

        <div class="bg-slate-950 p-6 rounded-3xl border border-slate-800 shadow-sm space-y-4">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Paid Sales</span>
                <div class="w-10 h-10 rounded-2xl bg-emerald-500/10 text-emerald-400 flex items-center justify-center text-lg">
                    <i class="fa-solid fa-coins"></i>
                </div>
            </div>
            <div>
                <p class="text-2xl sm:text-3xl font-black text-white break-words"><?= format_price($totalRevenue) ?></p>
                <p class="text-xs text-emerald-400 font-semibold mt-1"><?= e($growthLabel) ?></p>
            </div>
        </div>

        <div class="bg-slate-950 p-6 rounded-3xl border border-slate-800 shadow-sm space-y-4">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Total Orders</span>
                <div class="w-10 h-10 rounded-2xl bg-brand-500/10 text-brand-400 flex items-center justify-center text-lg">
                    <i class="fa-solid fa-cart-shopping"></i>
                </div>
            </div>
            <div>
                <p class="text-3xl font-black text-white"><?= $totalOrders ?></p>
                <p class="text-xs text-slate-400 mt-1"><?= $pendingOrdersCount ?> pending fulfillment</p>
            </div>
        </div>

        <div class="bg-slate-950 p-6 rounded-3xl border border-slate-800 shadow-sm space-y-4">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Active Inventory</span>
                <div class="w-10 h-10 rounded-2xl bg-purple-500/10 text-purple-400 flex items-center justify-center text-lg">
                    <i class="fa-solid fa-box-open"></i>
                </div>
            </div>
            <div>
                <p class="text-3xl font-black text-white"><?= $totalProducts ?></p>
                <p class="text-xs <?= $lowStockCount > 0 ? 'text-amber-400' : 'text-slate-400' ?> font-semibold mt-1">
                    <?= $lowStockCount ?> items in low stock
                </p>
            </div>
        </div>

        <div class="bg-slate-950 p-6 rounded-3xl border border-slate-800 shadow-sm space-y-4">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Registered Users</span>
                <div class="w-10 h-10 rounded-2xl bg-cyan-500/10 text-cyan-400 flex items-center justify-center text-lg">
                    <i class="fa-solid fa-users"></i>
                </div>
            </div>
            <div>
                <p class="text-3xl font-black text-white"><?= $totalCustomers ?></p>
                <p class="text-xs text-cyan-400 font-semibold mt-1 flex items-center gap-1">
                    <i class="fa-solid fa-user-check"></i> Customer accounts
                </p>
            </div>
        </div>

    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">

        <div class="lg:col-span-8 bg-slate-950 p-6 sm:p-8 rounded-3xl border border-slate-800 shadow-sm space-y-6">
            <div class="flex items-center justify-between border-b border-slate-800 pb-4">
                <div>
                    <h3 class="font-bold text-white text-base">Monthly Revenue Trend</h3>
                    <p class="text-xs text-slate-400 mt-0.5">Actual paid sales over the last 6 months</p>
                </div>
                <span class="px-3 py-1 rounded-full text-xs font-bold bg-brand-500/20 text-brand-300 border border-brand-500/30">
                    <?= e(APP_CURRENCY_CODE) ?>
                </span>
            </div>
            <div class="h-72">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>

        <div class="lg:col-span-4 bg-slate-950 p-6 sm:p-8 rounded-3xl border border-slate-800 shadow-sm space-y-6">
            <div class="border-b border-slate-800 pb-4">
                <h3 class="font-bold text-white text-base">Order Status Distribution</h3>
                <p class="text-xs text-slate-400 mt-0.5">Fulfillment pipeline breakdown</p>
            </div>
            <div class="h-56 flex items-center justify-center">
                <canvas id="statusChart"></canvas>
            </div>
            <div class="grid grid-cols-2 gap-2 text-xs pt-2 border-t border-slate-800 text-slate-400">
                <div>Pending: <span class="text-white font-bold"><?= $orderStatuses['pending'] ?></span></div>
                <div>Processing: <span class="text-white font-bold"><?= $orderStatuses['processing'] ?></span></div>
                <div>Shipped: <span class="text-white font-bold"><?= $orderStatuses['shipped'] ?></span></div>
                <div>Delivered: <span class="text-white font-bold"><?= $orderStatuses['delivered'] ?></span></div>
                <div>Cancelled: <span class="text-white font-bold"><?= $orderStatuses['cancelled'] ?></span></div>
            </div>
        </div>

    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">

        <div class="lg:col-span-5 bg-slate-950 p-6 sm:p-8 rounded-3xl border border-slate-800 shadow-sm space-y-6">
            <div class="flex items-center justify-between border-b border-slate-800 pb-4">
                <div class="flex items-center gap-2">
                    <i class="fa-solid fa-triangle-exclamation text-amber-400"></i>
                    <h3 class="font-bold text-white text-base">Low Stock Alerts</h3>
                </div>
                <a href="<?= BASE_URL ?>/admin/products.php?stock=low" class="text-xs font-bold text-brand-400 hover:underline">View All</a>
            </div>

            <?php if (empty($lowStockProducts)): ?>
                <p class="text-slate-500 text-xs py-8 text-center">All products are healthy with adequate stock levels.</p>
            <?php else: ?>
                <div class="divide-y divide-slate-800/80">
                    <?php foreach ($lowStockProducts as $lowP): ?>
                        <div class="py-3 flex items-center justify-between gap-4">
                            <div class="flex items-center gap-3">
                                <img src="<?= e(get_image_url($lowP['image'])) ?>" alt="" class="w-10 h-10 object-cover rounded-xl bg-slate-900 border border-slate-800 shrink-0">
                                <div>
                                    <h4 class="text-xs font-bold text-white line-clamp-1"><?= e($lowP['name']) ?></h4>
                                    <span class="text-[11px] text-slate-400"><?= e($lowP['category_name']) ?></span>
                                </div>
                            </div>
                            <div class="flex items-center gap-3 shrink-0">
                                <span class="px-2 py-0.5 rounded-lg text-xs font-extrabold <?= (int)$lowP['stock_quantity'] === 0 ? 'bg-rose-500/20 text-rose-400 border border-rose-500/30' : 'bg-amber-500/20 text-amber-400 border border-amber-500/30' ?>">
                                    <?= (int)$lowP['stock_quantity'] ?> left
                                </span>
                                <a href="<?= BASE_URL ?>/admin/product-edit.php?id=<?= (int)$lowP['id'] ?>" class="text-xs font-bold text-brand-400 hover:text-brand-300">
                                    Restock
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="lg:col-span-7 bg-slate-950 p-6 sm:p-8 rounded-3xl border border-slate-800 shadow-sm space-y-6">
            <div class="flex items-center justify-between border-b border-slate-800 pb-4">
                <div class="flex items-center gap-2">
                    <i class="fa-solid fa-clock-rotate-left text-brand-400"></i>
                    <h3 class="font-bold text-white text-base">Recent Orders</h3>
                </div>
                <a href="<?= BASE_URL ?>/admin/orders.php" class="text-xs font-bold text-brand-400 hover:underline">All Orders</a>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="text-slate-400 border-b border-slate-800">
                            <th class="pb-3 font-semibold">Order</th>
                            <th class="pb-3 font-semibold">Customer</th>
                            <th class="pb-3 font-semibold">Total</th>
                            <th class="pb-3 font-semibold">Status</th>
                            <th class="pb-3 font-semibold text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80">
                        <?php foreach ($recentOrders as $ro): ?>
                            <tr>
                                <td class="py-3 font-mono font-bold text-white"><?= e($ro['order_number']) ?></td>
                                <td class="py-3 text-slate-300"><?= e($ro['shipping_name'] ?: $ro['customer_name'] ?: 'Guest') ?></td>
                                <td class="py-3 font-black text-white"><?= format_price($ro['total_amount']) ?></td>
                                <td class="py-3"><?= render_order_status_badge($ro['order_status']) ?></td>
                                <td class="py-3 text-right">
                                    <a href="<?= BASE_URL ?>/admin/order-detail.php?id=<?= (int)$ro['id'] ?>" class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-brand-600 text-slate-200 hover:text-white font-bold transition-colors">
                                        View
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const currency = <?= json_encode(CURRENCY_SYMBOL) ?>;
    const revenueCtx = document.getElementById('revenueChart').getContext('2d');
    const revLabels = <?= json_encode(array_keys($monthlyRevenue)) ?>;
    const revValues = <?= json_encode(array_values($monthlyRevenue)) ?>;

    new Chart(revenueCtx, {
        type: 'bar',
        data: {
            labels: revLabels,
            datasets: [{
                label: 'Monthly Paid Sales (' + currency + ')',
                data: revValues,
                backgroundColor: 'rgba(99, 102, 241, 0.65)',
                borderColor: 'rgb(99, 102, 241)',
                borderWidth: 2,
                borderRadius: 8
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: ctx => ' Sales: ' + currency + Number(ctx.parsed.y).toLocaleString()
                    }
                }
            },
            scales: {
                x: {
                    grid: { color: 'rgba(255, 255, 255, 0.05)' },
                    ticks: { color: '#94a3b8' }
                },
                y: {
                    beginAtZero: true,
                    grid: { color: 'rgba(255, 255, 255, 0.05)' },
                    ticks: {
                        color: '#94a3b8',
                        callback: val => currency + val
                    }
                }
            }
        }
    });

    const statusCtx = document.getElementById('statusChart').getContext('2d');
    new Chart(statusCtx, {
        type: 'doughnut',
        data: {
            labels: ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled'],
            datasets: [{
                data: [
                    <?= $orderStatuses['pending'] ?>,
                    <?= $orderStatuses['processing'] ?>,
                    <?= $orderStatuses['shipped'] ?>,
                    <?= $orderStatuses['delivered'] ?>,
                    <?= $orderStatuses['cancelled'] ?>
                ],
                backgroundColor: ['#f59e0b', '#3b82f6', '#a855f7', '#10b981', '#f43f5e'],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { color: '#cbd5e1', font: { size: 11 }, boxWidth: 12 }
                }
            },
            cutout: '70%'
        }
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
