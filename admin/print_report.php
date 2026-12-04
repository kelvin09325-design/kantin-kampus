<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/reports.php';
$user = require_role_page('admin');
$pdo  = db();

// Satu laporan operasional untuk harian / mingguan / bulanan. TIDAK memuat nilai rupiah.
$ref = (string)($_GET['ref'] ?? date('Y-m-d'));
if (!valid_date($ref)) { http_response_code(400); exit('Tanggal tidak valid.'); }
$range    = period_range((string)($_GET['period'] ?? 'daily'), $ref);
$tenantId = isset($_GET['tenant']) && (int)$_GET['tenant'] > 0 ? (int)$_GET['tenant'] : null;
$canteen  = get_setting('canteen_name', 'Smart Campus Canteen');
$m        = report_admin_range($pdo, $range['from'], $range['to'], $tenantId);
$S        = $m['summary'];
$tenantName = null;
if ($tenantId !== null) {
    $st = $pdo->prepare('SELECT name FROM tenants WHERE id = ?'); $st->execute([$tenantId]);
    $tenantName = $st->fetchColumn() ?: null;
}
$title  = 'LAPORAN OPERASIONAL ' . strtoupper($range['period_label']);
$period = $range['label'] . ($tenantName ? ' · Tenant: ' . $tenantName : ' · Semua tenant');
$csvUrl = 'export_csv.php?period=' . urlencode($range['period']) . '&ref=' . urlencode($ref) . ($tenantId ? '&tenant=' . $tenantId : '');
$printed = date('d/m/Y H:i') . ' WIB';
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title . ' - ' . $period) ?></title>
<style>
  :root{--ink:#1F1B18;--line:#d6d1ca;--brand:#C94A07}
  *{box-sizing:border-box}
  body{margin:0;background:#ece8e1;font:13px/1.5 "DM Sans","Segoe UI",Arial,sans-serif;color:var(--ink)}
  .toolbar{position:sticky;top:0;display:flex;gap:10px;justify-content:center;padding:12px;background:#1F1B18}
  .toolbar a,.toolbar button{font:600 14px inherit;font-family:inherit;border:0;border-radius:999px;padding:9px 20px;cursor:pointer;text-decoration:none;background:#fff;color:#1F1B18}
  .toolbar .primary{background:#E8590C;color:#fff}
  .sheet{width:210mm;min-height:297mm;margin:16px auto;background:#fff;padding:16mm 16mm 14mm;box-shadow:0 4px 24px rgba(0,0,0,.15)}
  .kop{display:flex;align-items:center;gap:14px;border-bottom:3px double var(--ink);padding-bottom:10px}
  .logo{width:56px;height:56px;border-radius:12px;background:var(--brand);color:#fff;display:grid;place-items:center;font-size:28px}
  .kop h1{margin:0;font-size:20px;letter-spacing:.5px}.kop p{margin:0;font-size:12px;color:#555}
  h2{text-align:center;margin:18px 0 2px;font-size:16px;letter-spacing:1px}
  .period{text-align:center;margin:0 0 14px;color:#444}
  h3{margin:18px 0 6px;font-size:13px;text-transform:uppercase;letter-spacing:.5px;border-left:4px solid var(--brand);padding-left:8px}
  table{width:100%;border-collapse:collapse;margin-bottom:4px}
  th,td{border:1px solid var(--line);padding:5px 8px;text-align:left;vertical-align:top}
  th{background:#f3efe9;font-weight:700}
  td.r,th.r{text-align:right;white-space:nowrap}
  tfoot td{font-weight:700;background:#faf7f2}
  .note{border:1px solid var(--line);border-radius:6px;padding:8px 10px;margin:6px 0;white-space:pre-wrap}
  .note b{display:block;margin-bottom:2px}
  .sign{display:flex;justify-content:space-between;margin-top:34px;page-break-inside:avoid}
  .sign div{width:44%;text-align:center}.sign .space{height:70px}
  .foot{margin-top:18px;font-size:11px;color:#777;display:flex;justify-content:space-between}
  .muted{color:#777}
  @page{size:A4;margin:12mm}
  @media print{
    body{background:#fff}.toolbar{display:none!important}
    .sheet{width:auto;min-height:0;margin:0;padding:0;box-shadow:none}
    tr,.note{page-break-inside:avoid}
  }
</style>
</head>
<body>
<div class="toolbar">
  <button class="primary" onclick="window.print()">🖨 Cetak Laporan</button>
  <a href="<?= e($csvUrl) ?>">⬇ Export CSV / Excel</a>
  <a href="dashboard.php">← Kembali</a>
</div>

<div class="sheet">
  <div class="kop">
    <div class="logo">🍴</div>
    <div>
      <h1><?= e(strtoupper($canteen)) ?></h1>
      <p>Pengelola Kantin Kampus · Sistem Pemesanan & Manajemen Kantin</p>
    </div>
  </div>

  <h2><?= e($title) ?></h2>
  <p class="period"><?= e($period) ?></p>

  <h3>Ringkasan Operasional</h3>
  <table>
    <tbody>
      <tr><td>Total transaksi (tidak dibatalkan)</td><td class="r"><?= $S['orders'] ?></td></tr>
      <tr><td>Total porsi terjual</td><td class="r"><?= $S['porsi'] ?></td></tr>
      <tr><td>Selesai / Masih berjalan / Dibatalkan</td><td class="r"><?= $S['completed'] ?> / <?= $S['open'] ?> / <?= $S['cancelled'] ?></td></tr>
      <tr><td>Makan di tempat / Bawa pulang</td><td class="r"><?= $S['dine_in'] ?> / <?= $S['takeaway'] ?></td></tr>
      <tr><td>Pembayaran Tunai / QRIS / E-Wallet (jumlah transaksi)</td><td class="r"><?= $S['pay_tunai'] ?> / <?= $S['pay_qris'] ?> / <?= $S['pay_ewallet'] ?></td></tr>
    </tbody>
  </table>

  <h3>Operasional per Tenant</h3>
  <table>
    <thead><tr><th>Tenant</th><th class="r">Transaksi</th><th class="r">Porsi</th><th class="r">Selesai</th><th class="r">Batal</th><th class="r">Di tempat</th><th class="r">Bawa pulang</th><th class="r">Tutup kasir</th></tr></thead>
    <tbody>
    <?php $closing = array_column($m['closing'], 'closed_days', 'id'); foreach ($m['per_tenant'] as $t): ?>
      <tr><td><?= e($t['name']) ?></td><td class="r"><?= $t['orders'] ?></td><td class="r"><?= $t['porsi'] ?></td><td class="r"><?= $t['completed'] ?></td><td class="r"><?= $t['cancelled'] ?></td><td class="r"><?= $t['dine_in'] ?></td><td class="r"><?= $t['takeaway'] ?></td>
        <td class="r"><?= $range['period'] === 'daily' ? (($closing[$t['id']] ?? 0) ? 'Sudah' : 'Belum') : (int)($closing[$t['id']] ?? 0) . ' hari' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <h3>10 Menu Terlaris (berdasarkan porsi)</h3>
  <table>
    <thead><tr><th style="width:30px">#</th><th>Menu</th><th>Tenant</th><th class="r">Porsi</th><th class="r">Kontribusi</th></tr></thead>
    <tbody>
    <?php if (!$m['top']): ?><tr><td colspan="5" class="muted">Belum ada penjualan pada periode ini.</td></tr><?php endif; ?>
    <?php foreach ($m['top'] as $i => $p): ?>
      <tr><td><?= $i + 1 ?></td><td><?= e($p['name']) ?></td><td><?= e($p['tenant']) ?></td><td class="r"><?= $p['qty'] ?></td><td class="r"><?= e((string)$p['percent']) ?>%</td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <?php if ($range['period'] !== 'daily'): ?>
  <h3>Rekap Harian</h3>
  <table>
    <thead><tr><th>Tanggal</th><th class="r">Transaksi</th></tr></thead>
    <tbody>
    <?php if (!$m['per_day']): ?><tr><td colspan="2" class="muted">Tidak ada transaksi.</td></tr><?php endif; ?>
    <?php foreach ($m['per_day'] as $d): ?>
      <tr><td><?= e(date_label($d['d'])) ?></td><td class="r"><?= $d['cnt'] ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <h3>Daftar Transaksi Operasional</h3>
  <table>
    <thead><tr><th>Kode</th><th>Waktu</th><th>Tenant</th><th>Tempat</th><th>Bayar</th><th>Status</th><th>Pesanan</th></tr></thead>
    <tbody>
    <?php if (!$m['transactions']): ?><tr><td colspan="7" class="muted">Belum ada transaksi.</td></tr><?php endif; ?>
    <?php foreach ($m['transactions'] as $t): ?>
      <tr><td><?= e($t['order_code']) ?></td><td><?= e(date('d/m H:i', strtotime($t['created_at']))) ?></td><td><?= e($t['tenant_name']) ?></td><td><?= e($t['service_label']) ?></td><td><?= e($t['payment_label']) ?></td><td><?= e($t['status_label']) ?></td><td><?= e($t['items']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <?php if ($m['notes']): ?>
    <h3>Saran Inovasi dari Tenant</h3>
    <?php foreach ($m['notes'] as $n): ?>
      <div class="note"><b><?= e($n['tenant']) ?> · <?= e(date('d/m/Y', strtotime($n['report_date']))) ?></b><?= e($n['innovation_note']) ?></div>
    <?php endforeach; ?>
  <?php endif; ?>

  <div class="sign">
    <div><p>Disusun oleh,<br>Admin Kantin</p><div class="space"></div><p><b><?= e($user['full_name']) ?></b></p></div>
    <div><p>Mengesahkan,<br>Pengelola / Pimpinan Kantin</p><div class="space"></div><p>(______________________)</p></div>
  </div>
  <div class="foot"><span>Dicetak: <?= e($printed) ?> oleh <?= e($user['full_name']) ?></span><span><?= e($canteen) ?></span></div>
</div>
</body>
</html>
