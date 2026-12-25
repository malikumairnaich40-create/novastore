<?php
/**
 * Admin Panel - Coupon / Promo Code Management (Full CRUD)
 * POST handling runs BEFORE header output.
 */
require_once __DIR__ . '/includes/auth_check.php';

$pdo = db();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token()) {
        $errors[] = 'Invalid CSRF security token.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'create') {
            $code = strtoupper(trim($_POST['code'] ?? ''));
            $type = in_array($_POST['discount_type'] ?? 'percent', ['percent', 'fixed'], true) ? $_POST['discount_type'] : 'percent';
            $value = filter_input(INPUT_POST, 'discount_value', FILTER_VALIDATE_FLOAT);
            $minOrder = filter_input(INPUT_POST, 'min_order_amount', FILTER_VALIDATE_FLOAT);
            $maxUsesRaw = trim($_POST['max_uses'] ?? '');
            $maxUses = $maxUsesRaw !== '' ? filter_var($maxUsesRaw, FILTER_VALIDATE_INT) : null;
            $expiresRaw = trim($_POST['expires_at'] ?? '');
            $expiresAt = $expiresRaw !== '' ? date('Y-m-d H:i:s', strtotime($expiresRaw)) : null;

            if ($code === '' || !preg_match('/^[A-Z0-9_-]{3,40}$/', $code)) {
                $errors[] = 'Coupon code must be 3-40 alphanumeric characters (A-Z, 0-9, -, _).';
            }
            if ($value === false || $value <= 0) {
                $errors[] = 'Discount value must be greater than zero.';
            } elseif ($type === 'percent' && $value > 100) {
                $errors[] = 'Percentage discount cannot exceed 100%.';
            }
            if ($minOrder === false || $minOrder < 0) $minOrder = 0;

            if (empty($errors)) {
                $chk = $pdo->prepare("SELECT id FROM coupons WHERE UPPER(code) = ? LIMIT 1");
                $chk->execute([$code]);
                if ($chk->fetch()) {
                    $errors[] = "Coupon code \"{$code}\" already exists.";
                } else {
                    $pdo->prepare("
                        INSERT INTO coupons (code, discount_type, discount_value, min_order_amount, max_uses, expires_at, is_active)
                        VALUES (?, ?, ?, ?, ?, ?, 1)
                    ")->execute([$code, $type, $value, $minOrder, $maxUses ?: null, $expiresAt]);
                    set_flash('success', "Coupon \"{$code}\" created.");
                    header('Location: ' . BASE_URL . '/admin/coupons.php');
                    exit;
                }
            }
        } elseif ($action === 'toggle') {
            $id = filter_input(INPUT_POST, 'coupon_id', FILTER_VALIDATE_INT);
            if ($id) {
                $pdo->prepare("UPDATE coupons SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ?")->execute([$id]);
                set_flash('success', 'Coupon status updated.');
            }
            header('Location: ' . BASE_URL . '/admin/coupons.php');
            exit;
        } elseif ($action === 'delete') {
            $id = filter_input(INPUT_POST, 'coupon_id', FILTER_VALIDATE_INT);
            if ($id) {
                $pdo->prepare("DELETE FROM coupons WHERE id = ?")->execute([$id]);
                set_flash('success', 'Coupon deleted.');
            }
            header('Location: ' . BASE_URL . '/admin/coupons.php');
            exit;
        }
    }
}

$adminTitle = 'Coupon Management';
$activePage = 'coupons';
require_once __DIR__ . '/includes/header.php';

$coupons = $pdo->query("SELECT * FROM coupons ORDER BY created_at DESC")->fetchAll();
?>

<div class="space-y-8">
    <div>
        <h2 class="text-2xl font-black text-white tracking-tight">Coupons &amp; Promo Codes</h2>
        <p class="text-slate-400 text-sm mt-1">Create and manage real discount codes applied at cart &amp; checkout</p>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="p-4 rounded-2xl bg-rose-500/10 border border-rose-500/30 text-rose-400 text-sm space-y-1">
            <?php foreach ($errors as $err): ?>
                <p><i class="fa-solid fa-circle-exclamation mr-1.5"></i> <?= e($err) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Create Coupon Form -->
    <form action="<?= BASE_URL ?>/admin/coupons.php" method="POST" class="bg-slate-950 p-6 rounded-3xl border border-slate-800 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4 items-end">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <div>
            <label class="block text-xs font-bold text-slate-400 uppercase mb-1.5">Code *</label>
            <input type="text" name="code" required placeholder="WELCOME15" class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-800 text-white text-xs uppercase">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-400 uppercase mb-1.5">Type</label>
            <select name="discount_type" class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-800 text-white text-xs">
                <option value="percent">Percent (%)</option>
                <option value="fixed">Fixed (<?= e(trim(CURRENCY_SYMBOL)) ?>)</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-400 uppercase mb-1.5">Value *</label>
            <input type="number" step="0.01" min="0.01" name="discount_value" required placeholder="10" class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-800 text-white text-xs">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-400 uppercase mb-1.5">Min Order</label>
            <input type="number" step="0.01" min="0" name="min_order_amount" value="0" class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-800 text-white text-xs">
        </div>
        <div>
            <label class="block text-xs font-bold text-slate-400 uppercase mb-1.5">Max Uses</label>
            <input type="number" min="1" name="max_uses" placeholder="Unlimited" class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-800 text-white text-xs">
        </div>
        <div>
            <button type="submit" class="w-full py-2.5 rounded-xl bg-brand-600 hover:bg-brand-500 text-white text-xs font-bold uppercase tracking-wider">Add Coupon</button>
        </div>
    </form>

    <!-- Coupons Table -->
    <div class="bg-slate-950 rounded-3xl border border-slate-800 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-300">
                <thead class="bg-slate-900/60 text-xs uppercase font-bold text-slate-400 border-b border-slate-800">
                    <tr>
                        <th class="px-6 py-4">Code</th>
                        <th class="px-6 py-4">Discount</th>
                        <th class="px-6 py-4">Min Order</th>
                        <th class="px-6 py-4">Usage</th>
                        <th class="px-6 py-4">Status</th>
                        <th class="px-6 py-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/80">
                    <?php if (empty($coupons)): ?>
                        <tr><td colspan="6" class="px-6 py-8 text-center text-slate-500">No coupons created yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($coupons as $c): ?>
                            <tr class="hover:bg-slate-900/40">
                                <td class="px-6 py-4 font-mono font-bold text-white"><?= e($c['code']) ?></td>
                                <td class="px-6 py-4 font-bold text-brand-400">
                                    <?= $c['discount_type'] === 'percent' ? e((string)(float)$c['discount_value']) . '% OFF' : format_price($c['discount_value']) . ' OFF' ?>
                                </td>
                                <td class="px-6 py-4 text-xs"><?= format_price($c['min_order_amount']) ?></td>
                                <td class="px-6 py-4 text-xs"><?= (int)$c['used_count'] ?> / <?= $c['max_uses'] !== null ? (int)$c['max_uses'] : '∞' ?></td>
                                <td class="px-6 py-4">
                                    <form action="<?= BASE_URL ?>/admin/coupons.php" method="POST" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="coupon_id" value="<?= (int)$c['id'] ?>">
                                        <button type="submit" class="px-3 py-1 rounded-full text-xs font-bold border <?= (int)$c['is_active'] === 1 ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30' : 'bg-slate-800 text-slate-400 border-slate-700' ?>">
                                            <?= (int)$c['is_active'] === 1 ? 'Active' : 'Inactive' ?>
                                        </button>
                                    </form>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <form action="<?= BASE_URL ?>/admin/coupons.php" method="POST" onsubmit="return confirm('Delete coupon <?= e($c['code']) ?>?');" class="inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="coupon_id" value="<?= (int)$c['id'] ?>">
                                        <button type="submit" class="p-2 rounded-lg bg-rose-500/10 hover:bg-rose-500/20 text-rose-400" title="Delete">
                                            <i class="fa-solid fa-trash-can text-xs"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
