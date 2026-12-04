<?php
declare(strict_types=1);

/**
 * Perhitungan laporan (satu fungsi untuk harian / mingguan / bulanan).
 *
 *  - Laporan TENANT  : menampilkan pendapatan milik tenant itu sendiri (lunas, tidak dibatalkan).
 *  - Laporan ADMIN   : OPERASIONAL SAJA (jumlah transaksi, porsi, status, meja, metode bayar, daftar transaksi).
 *                      Tidak ada satu pun angka rupiah / pendapatan tenant yang dihitung atau dikirim ke Admin.
 */

const PERIODS = ['daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan'];

/* ---------------- Periode ---------------- */

function period_range(string $period, string $ref): array
{
    if (!isset(PERIODS[$period])) {
        $period = 'daily';
    }
    if (!valid_date($ref)) {
        $ref = date('Y-m-d');
    }
    $ts = strtotime($ref);
    if ($period === 'daily') {
        $from = $to = $ref;
        $label = date_label($ref);
    } elseif ($period === 'weekly') {
        $dow  = (int)date('N', $ts);                       // 1 = Senin
        $from = date('Y-m-d', strtotime('-' . ($dow - 1) . ' days', $ts));
        $to   = date('Y-m-d', strtotime('+6 days', strtotime($from)));
        $label = 'Minggu ' . short_date($from) . ' - ' . short_date($to);
    } else {
        $from = date('Y-m-01', $ts);
        $to   = date('Y-m-t', $ts);
        $label = month_label(date('Y-m', $ts));
    }
    return ['period' => $period, 'period_label' => PERIODS[$period], 'from' => $from, 'to' => $to, 'label' => $label, 'ref' => $ref];
}

function month_label(string $month): string
{
    static $names = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    [$y, $m] = explode('-', $month);
    return $names[(int)$m] . ' ' . $y;
}

function date_label(string $date): string
{
    static $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $ts = strtotime($date);
    return $days[(int)date('w', $ts)] . ', ' . short_date($date);
}

function short_date(string $date): string
{
    $ts = strtotime($date);
    return date('j', $ts) . ' ' . month_label(date('Y-m', $ts));
}

function service_label(?string $type, $table): string
{
    return $type === 'dine_in' ? 'Meja ' . (int)$table : 'Bawa pulang';
}

const STATUS_LABELS = ['pending' => 'Menunggu', 'processing' => 'Disiapkan', 'ready' => 'Siap diambil', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'];

/* ---------------- Daftar transaksi (dipakai tenant & admin) ---------------- */

/**
 * @param bool $withMoney false untuk Admin: kolom total TIDAK diambil dari database.
 */
function report_transactions(PDO $pdo, string $from, string $to, ?int $tenantId, bool $withMoney, int $limit = 300): array
{
    $cols = 'o.id, o.order_code, o.created_at, o.customer_name, o.payment_method, o.service_type, o.table_no, o.status, o.is_paid, t.name AS tenant_name'
          . ($withMoney ? ', o.total' : '');
    $sql  = "SELECT $cols FROM orders o JOIN tenants t ON t.id = o.tenant_id WHERE o.created_at BETWEEN ? AND ?";
    $args = [$from . ' 00:00:00', $to . ' 23:59:59'];
    if ($tenantId !== null) {
        $sql .= ' AND o.tenant_id = ?';
        $args[] = $tenantId;
    }
    $sql .= ' ORDER BY o.created_at DESC, o.id DESC LIMIT ' . (int)$limit;
    $st = $pdo->prepare($sql);
    $st->execute($args);
    $rows = $st->fetchAll();
    if (!$rows) {
        return [];
    }
    $ids = array_column($rows, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $it  = $pdo->prepare("SELECT order_id, menu_name, qty FROM order_items WHERE order_id IN ($in) ORDER BY id");
    $it->execute($ids);
    $items = [];
    foreach ($it->fetchAll() as $r) {
        $items[$r['order_id']][] = (int)$r['qty'] . '× ' . $r['menu_name'];
    }
    foreach ($rows as &$r) {
        $r['items']         = implode(', ', $items[$r['id']] ?? []);
        $r['service_label'] = service_label($r['service_type'], $r['table_no']);
        $r['status_label']  = STATUS_LABELS[$r['status']] ?? $r['status'];
        $r['payment_label'] = PAYMENT_METHODS[$r['payment_method']] ?? $r['payment_method'];
        $r['is_paid']       = (bool)$r['is_paid'];
        if ($withMoney) {
            $r['total'] = (int)$r['total'];
        }
        unset($r['id']);
    }
    unset($r);
    return $rows;
}

/* ---------------- Laporan TENANT (boleh memuat uang milik tenant itu sendiri) ---------------- */

function report_tenant_range(PDO $pdo, int $tenantId, string $from, string $to, float $commission): array
{
    $start = $from . ' 00:00:00';
    $end   = $to . ' 23:59:59';
    $paid  = "o.is_paid = 1 AND o.status <> 'cancelled'";

    $st = $pdo->prepare(
        "SELECT COUNT(*) cnt, COALESCE(SUM(o.total),0) gross,
                COALESCE(SUM(CASE WHEN o.payment_method='tunai'   THEN o.total END),0) cash,
                COALESCE(SUM(CASE WHEN o.payment_method='qris'    THEN o.total END),0) qris,
                COALESCE(SUM(CASE WHEN o.payment_method='ewallet' THEN o.total END),0) ewallet,
                COALESCE(SUM(o.service_type='dine_in'),0) dine_in,
                COALESCE(SUM(o.service_type='takeaway'),0) takeaway
         FROM orders o WHERE o.tenant_id = ? AND $paid AND o.created_at BETWEEN ? AND ?"
    );
    $st->execute([$tenantId, $start, $end]);
    $s = $st->fetch();
    $gross = (int)$s['gross'];

    $st = $pdo->prepare(
        "SELECT oi.menu_name AS name, SUM(oi.qty) AS qty, SUM(oi.subtotal) AS revenue
         FROM order_items oi JOIN orders o ON o.id = oi.order_id
         WHERE o.tenant_id = ? AND $paid AND o.created_at BETWEEN ? AND ?
         GROUP BY oi.menu_name ORDER BY qty DESC, revenue DESC LIMIT 10"
    );
    $st->execute([$tenantId, $start, $end]);
    $top = $st->fetchAll();
    foreach ($top as &$t) {
        $t['qty']     = (int)$t['qty'];
        $t['revenue'] = (int)$t['revenue'];
        $t['percent'] = $gross > 0 ? round($t['revenue'] / $gross * 100, 1) : 0;
    }
    unset($t);

    $st = $pdo->prepare(
        "SELECT DATE(o.created_at) d, COUNT(*) cnt, SUM(o.total) gross FROM orders o
         WHERE o.tenant_id = ? AND $paid AND o.created_at BETWEEN ? AND ? GROUP BY DATE(o.created_at) ORDER BY d"
    );
    $st->execute([$tenantId, $start, $end]);
    $perDay = array_map(fn($r) => ['d' => $r['d'], 'cnt' => (int)$r['cnt'], 'gross' => (int)$r['gross']], $st->fetchAll());

    $st = $pdo->prepare(
        "SELECT COUNT(*) FROM orders WHERE tenant_id = ? AND created_at BETWEEN ? AND ? AND status NOT IN ('completed','cancelled')"
    );
    $st->execute([$tenantId, $start, $end]);

    return [
        'from'          => $from,
        'to'            => $to,
        'total_orders'  => (int)$s['cnt'],
        'total_gross'   => $gross,
        'total_net'     => (int)round($gross * (1 - $commission / 100)),
        'commission'    => $commission,
        'cash_total'    => (int)$s['cash'],
        'qris_total'    => (int)$s['qris'],
        'ewallet_total' => (int)$s['ewallet'],
        'dine_in'       => (int)$s['dine_in'],
        'takeaway'      => (int)$s['takeaway'],
        'top_products'  => $top,
        'per_day'       => $perDay,
        'open_orders'   => (int)$st->fetchColumn(),
    ];
}

/** Dipakai saat "Tutup Kasir" (harian). */
function report_tenant_day(PDO $pdo, int $tenantId, string $date, float $commission): array
{
    return report_tenant_range($pdo, $tenantId, $date, $date, $commission);
}

/* ---------------- Laporan ADMIN: operasional saja, TANPA angka rupiah ---------------- */

function report_admin_range(PDO $pdo, string $from, string $to, ?int $tenantId = null): array
{
    $start = $from . ' 00:00:00';
    $end   = $to . ' 23:59:59';
    $tf    = $tenantId !== null ? ' AND o.tenant_id = ' . (int)$tenantId : '';

    // Ringkasan transaksi (hanya hitungan)
    $st = $pdo->prepare(
        "SELECT COUNT(*) all_cnt,
                COALESCE(SUM(o.status<>'cancelled'),0) orders,
                COALESCE(SUM(o.status='completed'),0) completed,
                COALESCE(SUM(o.status='cancelled'),0) cancelled,
                COALESCE(SUM(o.status IN ('pending','processing','ready')),0) open_cnt,
                COALESCE(SUM(o.status<>'cancelled' AND o.is_paid=1),0) paid_cnt,
                COALESCE(SUM(o.status<>'cancelled' AND o.service_type='dine_in'),0) dine_in,
                COALESCE(SUM(o.status<>'cancelled' AND o.service_type='takeaway'),0) takeaway,
                COALESCE(SUM(o.status<>'cancelled' AND o.payment_method='tunai'),0) pay_tunai,
                COALESCE(SUM(o.status<>'cancelled' AND o.payment_method='qris'),0) pay_qris,
                COALESCE(SUM(o.status<>'cancelled' AND o.payment_method='ewallet'),0) pay_ewallet
         FROM orders o WHERE o.created_at BETWEEN ? AND ? $tf"
    );
    $st->execute([$start, $end]);
    $s = array_map('intval', $st->fetch());

    $st = $pdo->prepare(
        "SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id
         WHERE o.status <> 'cancelled' AND o.created_at BETWEEN ? AND ? $tf"
    );
    $st->execute([$start, $end]);
    $porsi = (int)$st->fetchColumn();

    // Per tenant (hitungan saja)
    $st = $pdo->prepare(
        "SELECT t.id, t.name,
                COALESCE(SUM(o.status<>'cancelled'),0) orders,
                COALESCE(SUM(o.status='completed'),0) completed,
                COALESCE(SUM(o.status='cancelled'),0) cancelled,
                COALESCE(SUM(o.status<>'cancelled' AND o.service_type='dine_in'),0) dine_in,
                COALESCE(SUM(o.status<>'cancelled' AND o.service_type='takeaway'),0) takeaway
         FROM tenants t LEFT JOIN orders o ON o.tenant_id = t.id AND o.created_at BETWEEN ? AND ?
         " . ($tenantId !== null ? 'WHERE t.id = ' . (int)$tenantId : '') . "
         GROUP BY t.id, t.name ORDER BY t.name"
    );
    $st->execute([$start, $end]);
    $perTenant = $st->fetchAll();

    $st = $pdo->prepare(
        "SELECT o.tenant_id, COALESCE(SUM(oi.qty),0) porsi FROM order_items oi JOIN orders o ON o.id = oi.order_id
         WHERE o.status <> 'cancelled' AND o.created_at BETWEEN ? AND ? $tf GROUP BY o.tenant_id"
    );
    $st->execute([$start, $end]);
    $porsiBy = array_column($st->fetchAll(), 'porsi', 'tenant_id');
    foreach ($perTenant as &$t) {
        foreach (['orders', 'completed', 'cancelled', 'dine_in', 'takeaway'] as $k) {
            $t[$k] = (int)$t[$k];
        }
        $t['id']    = (int)$t['id'];
        $t['porsi'] = (int)($porsiBy[$t['id']] ?? 0);
    }
    unset($t);

    // Menu terlaris berdasarkan JUMLAH PORSI (bukan nilai uang)
    $st = $pdo->prepare(
        "SELECT oi.menu_name name, t.name tenant, SUM(oi.qty) qty
         FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN tenants t ON t.id = o.tenant_id
         WHERE o.status <> 'cancelled' AND o.created_at BETWEEN ? AND ? $tf
         GROUP BY oi.menu_name, t.name ORDER BY qty DESC, name LIMIT 10"
    );
    $st->execute([$start, $end]);
    $top = $st->fetchAll();
    foreach ($top as &$p) {
        $p['qty']     = (int)$p['qty'];
        $p['percent'] = $porsi > 0 ? round($p['qty'] / $porsi * 100, 1) : 0;   // porsi, bukan rupiah
    }
    unset($p);

    // Jumlah transaksi per hari
    $st = $pdo->prepare(
        "SELECT DATE(o.created_at) d, COUNT(*) cnt FROM orders o
         WHERE o.status <> 'cancelled' AND o.created_at BETWEEN ? AND ? $tf GROUP BY DATE(o.created_at) ORDER BY d"
    );
    $st->execute([$start, $end]);
    $perDay = array_map(fn($r) => ['d' => $r['d'], 'cnt' => (int)$r['cnt']], $st->fetchAll());

    // Catatan inovasi dari laporan tutup kasir (hanya teks; kolom uang TIDAK dipilih)
    $st = $pdo->prepare(
        "SELECT r.report_date, t.name tenant, r.innovation_note
         FROM daily_reports r JOIN tenants t ON t.id = r.tenant_id
         WHERE r.report_date BETWEEN ? AND ? AND r.innovation_note IS NOT NULL AND r.innovation_note <> ''
         " . ($tenantId !== null ? 'AND r.tenant_id = ' . (int)$tenantId : '') . "
         ORDER BY r.report_date DESC, t.name"
    );
    $st->execute([$from, $to]);
    $notes = $st->fetchAll();

    // Tenant yang sudah / belum menutup kasir (tanpa angka)
    $st = $pdo->prepare(
        "SELECT t.id, t.name, COUNT(r.id) AS closed_days
         FROM tenants t JOIN users u ON u.id = t.user_id AND u.status = 'active'
         LEFT JOIN daily_reports r ON r.tenant_id = t.id AND r.report_date BETWEEN ? AND ?
         " . ($tenantId !== null ? 'WHERE t.id = ' . (int)$tenantId : '') . "
         GROUP BY t.id, t.name ORDER BY t.name"
    );
    $st->execute([$from, $to]);
    $closing = array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'closed_days' => (int)$r['closed_days']], $st->fetchAll());

    return [
        'from'         => $from,
        'to'           => $to,
        'summary'      => [
            'all_orders' => $s['all_cnt'], 'orders' => $s['orders'], 'completed' => $s['completed'], 'cancelled' => $s['cancelled'],
            'open' => $s['open_cnt'], 'paid' => $s['paid_cnt'], 'porsi' => $porsi,
            'dine_in' => $s['dine_in'], 'takeaway' => $s['takeaway'],
            'pay_tunai' => $s['pay_tunai'], 'pay_qris' => $s['pay_qris'], 'pay_ewallet' => $s['pay_ewallet'],
        ],
        'per_tenant'   => $perTenant,
        'top'          => $top,
        'per_day'      => $perDay,
        'notes'        => $notes,
        'closing'      => $closing,
        'transactions' => report_transactions($pdo, $from, $to, $tenantId, false),
        'days'         => (int)((strtotime($to) - strtotime($from)) / 86400) + 1,
    ];
}
