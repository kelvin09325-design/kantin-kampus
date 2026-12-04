<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/reports.php';
require_role_page('admin');
$pdo = db();

/** Cegah CSV/Excel formula injection pada teks yang diisi pengguna. */
function safe(string $v): string
{
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
}

$ref = (string)($_GET['ref'] ?? date('Y-m-d'));
if (!valid_date($ref)) { http_response_code(400); exit('Tanggal tidak valid.'); }
$range    = period_range((string)($_GET['period'] ?? 'daily'), $ref);
$tenantId = isset($_GET['tenant']) && (int)$_GET['tenant'] > 0 ? (int)$_GET['tenant'] : null;
$m = report_admin_range($pdo, $range['from'], $range['to'], $tenantId);
$S = $m['summary'];

$fname = 'laporan-operasional-' . $range['period'] . '-' . $range['from'] . '.csv';
$rows = [];
$rows[] = ['LAPORAN OPERASIONAL ' . strtoupper($range['period_label']), $range['label']];
$rows[] = [];
$rows[] = ['RINGKASAN'];
$rows[] = ['Transaksi (tidak dibatalkan)', $S['orders']];
$rows[] = ['Porsi terjual', $S['porsi']];
$rows[] = ['Selesai', $S['completed']]; $rows[] = ['Masih berjalan', $S['open']]; $rows[] = ['Dibatalkan', $S['cancelled']];
$rows[] = ['Makan di tempat', $S['dine_in']]; $rows[] = ['Bawa pulang', $S['takeaway']];
$rows[] = ['Bayar Tunai (jumlah)', $S['pay_tunai']]; $rows[] = ['Bayar QRIS (jumlah)', $S['pay_qris']]; $rows[] = ['Bayar E-Wallet (jumlah)', $S['pay_ewallet']];
$rows[] = [];
$rows[] = ['OPERASIONAL PER TENANT'];
$rows[] = ['Tenant', 'Transaksi', 'Porsi', 'Selesai', 'Batal', 'Makan di tempat', 'Bawa pulang'];
foreach ($m['per_tenant'] as $t) $rows[] = [safe($t['name']), $t['orders'], $t['porsi'], $t['completed'], $t['cancelled'], $t['dine_in'], $t['takeaway']];
$rows[] = [];
$rows[] = ['MENU TERLARIS'];
$rows[] = ['Menu', 'Tenant', 'Porsi', 'Kontribusi %'];
foreach ($m['top'] as $p) $rows[] = [safe($p['name']), safe($p['tenant']), $p['qty'], $p['percent']];
$rows[] = [];
$rows[] = ['REKAP HARIAN'];
$rows[] = ['Tanggal', 'Transaksi'];
foreach ($m['per_day'] as $d) $rows[] = [$d['d'], $d['cnt']];
$rows[] = [];
$rows[] = ['DAFTAR TRANSAKSI'];
$rows[] = ['Kode', 'Waktu', 'Tenant', 'Tempat', 'Pembayaran', 'Status', 'Pesanan'];
foreach ($m['transactions'] as $t) $rows[] = [$t['order_code'], $t['created_at'], safe($t['tenant_name']), $t['service_label'], $t['payment_label'], $t['status_label'], safe($t['items'])];
if ($m['notes']) {
    $rows[] = [];
    $rows[] = ['SARAN INOVASI TENANT'];
    $rows[] = ['Tanggal', 'Tenant', 'Catatan'];
    foreach ($m['notes'] as $n) $rows[] = [$n['report_date'], safe($n['tenant']), safe((string)$n['innovation_note'])];
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $fname . '"');
header('X-Content-Type-Options: nosniff');
echo "\xEF\xBB\xBF"; // BOM agar Excel membaca UTF-8
$out = fopen('php://output', 'w');
foreach ($rows as $r) {
    fputcsv($out, $r, ';', '"', '\\'); // pemisah titik koma: cocok untuk Excel locale Indonesia
}
fclose($out);
