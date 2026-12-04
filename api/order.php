<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
security_headers();
start_secure_session();

$method = $_SERVER['REQUEST_METHOD'];

/* ---------- GET: cek status pesanan berdasarkan kode ---------- */
if ($method === 'GET') {
    $codes = array_filter(array_map('trim', explode(',', (string)($_GET['codes'] ?? ''))));
    $codes = array_slice(array_values(array_filter($codes, fn($c) => preg_match('/^ORD-\d{8}-\d{3,}$/', $c))), 0, 20);
    if (!$codes) {
        json_out(['ok' => true, 'orders' => []]);
    }
    $in = implode(',', array_fill(0, count($codes), '?'));
    $st = db()->prepare("SELECT order_code, status, is_paid FROM orders WHERE order_code IN ($in)");
    $st->execute($codes);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[$r['order_code']] = ['status' => $r['status'], 'is_paid' => (bool)$r['is_paid']];
    }
    json_out(['ok' => true, 'orders' => $out]);
}

if ($method !== 'POST') {
    json_out(['ok' => false, 'error' => 'Method tidak diizinkan.'], 405);
}
if (!csrf_valid()) {
    json_out(['ok' => false, 'error' => 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.'], 419);
}

/* ---------- Validasi input ---------- */
$in       = json_body();
$name     = trim((string)($in['customer_name'] ?? ''));
$payment  = (string)($in['payment_method'] ?? '');
$notes    = trim((string)($in['notes'] ?? ''));
$rawItems = $in['items'] ?? [];
$service  = (string)($in['service_type'] ?? 'takeaway');
$tableNo  = isset($in['table_no']) && $in['table_no'] !== '' ? (int)$in['table_no'] : null;
$tableMax = max(1, (int)get_setting('table_count', '20'));

if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
    json_out(['ok' => false, 'error' => 'Nama pemesan wajib diisi (2-60 karakter).'], 422);
}
if (!isset(PAYMENT_METHODS[$payment])) {
    json_out(['ok' => false, 'error' => 'Pilih metode pembayaran.'], 422);
}
if (!in_array($service, ['dine_in', 'takeaway'], true)) {
    json_out(['ok' => false, 'error' => 'Pilih makan di tempat atau bawa pulang.'], 422);
}
if ($service === 'dine_in') {
    if ($tableNo === null || $tableNo < 1 || $tableNo > $tableMax) {
        json_out(['ok' => false, 'error' => "Nomor meja tidak valid (1-$tableMax). Scan QR di meja atau isi nomor meja."], 422);
    }
} else {
    $tableNo = null;
}
if (mb_strlen($notes) > 200) {
    json_out(['ok' => false, 'error' => 'Catatan maksimal 200 karakter.'], 422);
}
if (!is_array($rawItems) || !$rawItems || count($rawItems) > 30) {
    json_out(['ok' => false, 'error' => 'Keranjang kosong.'], 422);
}

$want = []; // menu_id => qty
foreach ($rawItems as $it) {
    $id  = (int)($it['id'] ?? 0);
    $qty = (int)($it['qty'] ?? 0);
    if ($id <= 0 || $qty <= 0 || $qty > 20) {
        json_out(['ok' => false, 'error' => 'Data item tidak valid (maks. 20 porsi per menu).'], 422);
    }
    $want[$id] = ($want[$id] ?? 0) + $qty;
}
ksort($want); // urutan kunci konsisten agar tidak deadlock
foreach ($want as $q) {
    if ($q > 20) {
        json_out(['ok' => false, 'error' => 'Maksimal 20 porsi per menu.'], 422);
    }
}

/* ---------- Transaksi (dengan retry untuk deadlock / bentrok kode) ---------- */
$pdo = db();
$result = null;

for ($attempt = 1; $attempt <= 4 && $result === null; $attempt++) {
    try {
        $pdo->beginTransaction();

        // Kunci baris menu & validasi stok
        $in   = implode(',', array_fill(0, count($want), '?'));
        $st   = $pdo->prepare(
            "SELECT m.id, m.tenant_id, m.name, m.price, m.promo_price, m.is_promo, m.stock, m.is_available, t.name AS tenant_name, t.emoji
             FROM menus m JOIN tenants t ON t.id=m.tenant_id JOIN users u ON u.id=t.user_id
             WHERE m.id IN ($in) AND u.status='active' ORDER BY m.id FOR UPDATE"
        );
        $st->execute(array_keys($want));
        $rows = [];
        foreach ($st->fetchAll() as $r) {
            $rows[(int)$r['id']] = $r;
        }

        $byTenant = [];
        foreach ($want as $mid => $qty) {
            if (!isset($rows[$mid])) {
                throw new RuntimeException('Salah satu menu sudah tidak tersedia. Muat ulang halaman.');
            }
            $m = $rows[$mid];
            if (!(int)$m['is_available'] || (int)$m['stock'] < $qty) {
                $left = max(0, (int)$m['stock']);
                throw new RuntimeException($left > 0
                    ? "Stok {$m['name']} tinggal {$left} porsi."
                    : "Maaf, {$m['name']} sudah habis.");
            }
            $price = ($m['promo_price'] !== null && (int)$m['is_promo'] === 1 && (int)$m['promo_price'] < (int)$m['price'])
                ? (int)$m['promo_price'] : (int)$m['price'];
            $byTenant[(int)$m['tenant_id']]['tenant_name'] = $m['tenant_name'];
            $byTenant[(int)$m['tenant_id']]['emoji']       = $m['emoji'];
            $byTenant[(int)$m['tenant_id']]['items'][]     = ['id' => $mid, 'name' => $m['name'], 'price' => $price, 'qty' => $qty];
        }

        // Nomor urut hari ini
        $today  = date('Ymd');
        $prefix = "ORD-$today-";
        $st = $pdo->prepare(
            "SELECT COALESCE(MAX(CAST(SUBSTRING(order_code, ?) AS UNSIGNED)),0) FROM orders WHERE order_code LIKE ? FOR UPDATE"
        );
        $st->execute([strlen($prefix) + 1, $prefix . '%']);
        $seq = (int)$st->fetchColumn();

        $created = [];
        $insOrder = $pdo->prepare(
            'INSERT INTO orders (order_code, tenant_id, customer_name, payment_method, service_type, table_no, notes, total) VALUES (?,?,?,?,?,?,?,?)'
        );
        $insItem  = $pdo->prepare(
            'INSERT INTO order_items (order_id, menu_id, menu_name, price, qty, subtotal) VALUES (?,?,?,?,?,?)'
        );
        $decStock = $pdo->prepare('UPDATE menus SET stock = stock - ? WHERE id = ? AND stock >= ?');

        foreach ($byTenant as $tenantId => $grp) {
            $seq++;
            $code  = $prefix . str_pad((string)$seq, 3, '0', STR_PAD_LEFT);
            $total = 0;
            foreach ($grp['items'] as $it) {
                $total += $it['price'] * $it['qty'];
            }
            $insOrder->execute([$code, $tenantId, $name, $payment, $service, $tableNo, $notes, $total]);
            $orderId = (int)$pdo->lastInsertId();
            foreach ($grp['items'] as $it) {
                $insItem->execute([$orderId, $it['id'], $it['name'], $it['price'], $it['qty'], $it['price'] * $it['qty']]);
                $decStock->execute([$it['qty'], $it['id'], $it['qty']]);
                if ($decStock->rowCount() !== 1) {
                    throw new RuntimeException("Stok {$it['name']} baru saja berubah. Coba lagi.");
                }
            }
            $created[] = [
                'order_code'     => $code,
                'tenant_name'    => $grp['tenant_name'],
                'emoji'          => $grp['emoji'],
                'customer_name'  => $name,
                'payment_method' => $payment,
                'payment_label'  => PAYMENT_METHODS[$payment],
                'notes'          => $notes,
                'service_type'   => $service,
                'table_no'       => $tableNo,
                'service_label'  => $service === 'dine_in' ? 'Meja ' . $tableNo : 'Bawa pulang',
                'items'          => $grp['items'],
                'total'          => $total,
                'status'         => 'pending',
                'is_paid'        => false,
                'created_at'     => date('d M Y, H:i'),
            ];
        }
        $pdo->commit();
        $result = $created;
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        json_out(['ok' => false, 'error' => $e->getMessage()], 409);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $retryable = in_array($e->getCode(), ['40001', '23000', '1213', '1205'], true) || str_contains($e->getMessage(), 'Deadlock');
        if (!$retryable || $attempt === 4) {
            error_log('Order failed: ' . $e->getMessage());
            json_out(['ok' => false, 'error' => 'Gagal memproses pesanan. Silakan coba lagi.'], 500);
        }
        usleep(random_int(30000, 120000));
    }
}

json_out(['ok' => true, 'orders' => $result]);
