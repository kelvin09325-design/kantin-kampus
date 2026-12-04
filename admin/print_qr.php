<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require_role_page('admin');

$canteen = get_setting('canteen_name', 'Smart Campus Canteen');
$count   = max(1, min(200, (int)get_setting('table_count', '20')));
$base    = rtrim(get_setting('public_base_url', ''), '/');
if ($base === '') {
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $folder = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    $base   = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $folder;
}
$local = (bool)preg_match('#^https?://(localhost|127\.0\.0\.1|\[::1\])#i', $base);
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>QR Code Meja - <?= e($canteen) ?></title>
<script src="../assets/qrcode.js"></script>
<style>
  *{box-sizing:border-box}
  body{margin:0;background:#ece8e1;font-family:"DM Sans","Segoe UI",Arial,sans-serif;color:#1F1B18}
  .toolbar{position:sticky;top:0;display:flex;gap:10px;justify-content:center;align-items:center;padding:12px;background:#1F1B18;color:#fff;flex-wrap:wrap}
  .toolbar button,.toolbar a{font:600 14px inherit;font-family:inherit;border:0;border-radius:999px;padding:9px 20px;cursor:pointer;text-decoration:none;background:#fff;color:#1F1B18}
  .toolbar .primary{background:#E8590C;color:#fff}
  .warn{background:#fff3cd;color:#664d03;padding:10px 16px;text-align:center;font-weight:600}
  .grid{display:grid;grid-template-columns:repeat(2,1fr);gap:8mm;width:210mm;margin:16px auto;padding:10mm;background:#fff}
  .card{border:2px dashed #999;border-radius:6mm;padding:6mm 4mm;text-align:center;page-break-inside:avoid;break-inside:avoid}
  .card .brand{font-size:11pt;font-weight:700;letter-spacing:.3px}
  .card .qr{width:52mm;height:52mm;margin:3mm auto}
  .card .qr svg{width:100%;height:100%}
  .card .no{font-size:30pt;font-weight:800;line-height:1}
  .card .hint{margin-top:2mm;font-size:10.5pt}
  @page{size:A4;margin:8mm}
  @media print{body{background:#fff}.toolbar,.warn{display:none!important}.grid{margin:0;padding:0;width:auto}}
</style>
</head>
<body>
<div class="toolbar"><button class="primary" onclick="window.print()">🖨 Cetak QR Meja</button><a href="dashboard.php#qr">← Kembali</a><span>Alamat QR: <?= e($base) ?>/index.php?meja=N</span></div>
<?php if ($local): ?><p class="warn">⚠ Alamat memakai localhost/127.0.0.1, HP pelanggan tidak akan bisa membukanya. Atur alamat website di Dashboard Admin → QR Meja.</p><?php endif; ?>
<div class="grid" id="grid"></div>
<script>
(function () {
  var base = <?= json_encode($base, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var count = <?= $count ?>, canteen = <?= json_encode($canteen, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var grid = document.getElementById('grid');
  for (var n = 1; n <= count; n++) {
    var q = qrcode(0, 'M'); q.addData(base + '/index.php?meja=' + n); q.make();
    var c = document.createElement('div'); c.className = 'card';
    var b = document.createElement('div'); b.className = 'brand'; b.textContent = canteen;
    var qr = document.createElement('div'); qr.className = 'qr'; qr.innerHTML = q.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
    var no = document.createElement('div'); no.className = 'no'; no.textContent = 'MEJA ' + n;
    var h = document.createElement('div'); h.className = 'hint'; h.textContent = 'Scan untuk memesan';
    c.append(b, qr, no, h); grid.appendChild(c);
  }
})();
</script>
</body>
</html>
