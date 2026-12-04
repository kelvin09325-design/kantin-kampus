<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/reports.php';

$user   = require_role_api('admin');
$pdo    = db();
$action = (string)($_GET['action'] ?? '');
$isJson = !str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data');
$body   = ($_SERVER['REQUEST_METHOD'] === 'POST' && $isJson) ? json_body() : $_POST;

const UPLOAD_DIR = __DIR__ . '/../uploads/menus/';

/** Simpan gambar upload dengan validasi MIME sebenarnya. Mengembalikan nama file atau null. */
function save_upload(array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        json_out(['ok' => false, 'error' => 'Upload gambar gagal (kode ' . (int)$file['error'] . ').'], 422);
    }
    if ($file['size'] > 2 * 1024 * 1024) {
        json_out(['ok' => false, 'error' => 'Ukuran gambar maksimal 2 MB.'], 422);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext || !@getimagesize($file['tmp_name'])) {
        json_out(['ok' => false, 'error' => 'Format gambar harus JPG, PNG, atau WEBP.'], 422);
    }
    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }
    $name = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . $name)) {
        json_out(['ok' => false, 'error' => 'Gagal menyimpan gambar di server.'], 500);
    }
    return $name;
}

function delete_local_image(?string $img): void
{
    if ($img && !preg_match('#^https?://#i', $img) && preg_match('/^[a-f0-9]{24}\.(jpg|png|webp)$/', $img)) {
        @unlink(UPLOAD_DIR . $img);
    }
}

switch ($action) {

    /* ---------------- Ringkasan ---------------- */
    case 'overview': {
        // Hanya hitungan operasional. TIDAK ada angka pendapatan/rupiah untuk Admin.
        $today = date('Y-m-d');
        $s = $pdo->prepare(
            "SELECT COUNT(*) cnt, COALESCE(SUM(o.service_type='dine_in'),0) dine_in FROM orders o
             WHERE o.status <> 'cancelled' AND o.created_at BETWEEN ? AND ?"
        );
        $s->execute([$today . ' 00:00:00', $today . ' 23:59:59']);
        $t = $s->fetch();
        $p = $pdo->prepare(
            "SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id
             WHERE o.status <> 'cancelled' AND o.created_at BETWEEN ? AND ?"
        );
        $p->execute([$today . ' 00:00:00', $today . ' 23:59:59']);
        $porsi = (int)$p->fetchColumn();
        $open = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('pending','processing','ready')")->fetchColumn();
        $tenantsActive  = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='tenant' AND status='active'")->fetchColumn();
        $tenantsPending = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='tenant' AND status='pending'")->fetchColumn();
        $low = $pdo->query(
            "SELECT m.id, m.name, m.stock, t.name tenant FROM menus m JOIN tenants t ON t.id=m.tenant_id
             WHERE m.stock <= 5 OR m.is_available = 0 ORDER BY m.stock, m.name LIMIT 12"
        )->fetchAll();
        $top = $pdo->prepare(
            "SELECT oi.menu_name name, SUM(oi.qty) qty FROM order_items oi JOIN orders o ON o.id=oi.order_id
             WHERE o.status <> 'cancelled' AND o.created_at BETWEEN ? AND ? GROUP BY oi.menu_name ORDER BY qty DESC LIMIT 5"
        );
        $top->execute([$today . ' 00:00:00', $today . ' 23:59:59']);
        json_out(['ok' => true, 'today' => ['orders' => (int)$t['cnt'], 'porsi' => $porsi, 'dine_in' => (int)$t['dine_in']], 'open' => $open,
                  'tenants_active' => $tenantsActive, 'tenants_pending' => $tenantsPending, 'low_stock' => $low, 'top' => $top->fetchAll()]);
    }

    /* ---------------- Menu ---------------- */
    case 'menus': {
        $rows = $pdo->query(
            "SELECT m.*, t.name AS tenant_name FROM menus m JOIN tenants t ON t.id=m.tenant_id ORDER BY t.name, m.name"
        )->fetchAll();
        foreach ($rows as &$r) {
            foreach (['id', 'tenant_id', 'price', 'stock'] as $k) $r[$k] = (int)$r[$k];
            $r['promo_price'] = $r['promo_price'] !== null ? (int)$r['promo_price'] : null;
            $r['is_hit'] = (bool)$r['is_hit']; $r['is_promo'] = (bool)$r['is_promo']; $r['is_available'] = (bool)$r['is_available'];
            $r['image_url'] = menu_image_url((string)$r['image'], '../');
        }
        unset($r);
        $tenants = $pdo->query('SELECT id, name FROM tenants ORDER BY name')->fetchAll();
        json_out(['ok' => true, 'menus' => $rows, 'tenants' => $tenants, 'categories' => CATEGORIES]);
    }

    case 'save_menu': {
        $id       = (int)($body['id'] ?? 0);
        $tenantId = (int)($body['tenant_id'] ?? 0);
        $name     = trim((string)($body['name'] ?? ''));
        $category = (string)($body['category'] ?? '');
        $desc     = trim((string)($body['description'] ?? ''));
        $price    = (int)($body['price'] ?? 0);
        $promoRaw = $body['promo_price'] ?? '';
        $promo    = ($promoRaw === '' || $promoRaw === null) ? null : (int)$promoRaw;
        $isHit    = filter_var($body['is_hit'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $isPromo  = filter_var($body['is_promo'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $stock    = (int)($body['stock'] ?? 0);
        $avail    = filter_var($body['is_available'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;

        $st = $pdo->prepare('SELECT 1 FROM tenants WHERE id = ?');
        $st->execute([$tenantId]);
        $errs = [];
        if (!$st->fetchColumn())                               $errs[] = 'Pilih tenant pemilik menu.';
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120)    $errs[] = 'Nama menu 2-120 karakter.';
        if (!in_array($category, CATEGORIES, true))            $errs[] = 'Kategori tidak valid.';
        if (mb_strlen($desc) > 255)                            $errs[] = 'Deskripsi maksimal 255 karakter.';
        if ($price < 500 || $price > 10000000)                 $errs[] = 'Harga normal tidak valid.';
        if ($promo !== null && ($promo <= 0 || $promo >= $price)) $errs[] = 'Harga promo harus lebih kecil dari harga normal.';
        if ($isPromo && $promo === null)                       $errs[] = 'Isi harga promo bila menu ditandai promo.';
        if ($stock < 0 || $stock > 9999)                       $errs[] = 'Stok harus 0-9999.';
        if ($errs) json_out(['ok' => false, 'error' => implode(' ', $errs)], 422);

        $newImg = isset($_FILES['image']) ? save_upload($_FILES['image']) : null;

        if ($id > 0) {
            $st = $pdo->prepare('SELECT image FROM menus WHERE id = ?');
            $st->execute([$id]);
            $old = $st->fetchColumn();
            if ($old === false) json_out(['ok' => false, 'error' => 'Menu tidak ditemukan.'], 404);
            $image = $newImg ?? $old;
            $pdo->prepare(
                'UPDATE menus SET tenant_id=?, name=?, category=?, description=?, price=?, promo_price=?, is_hit=?, is_promo=?, stock=?, is_available=?, image=? WHERE id=?'
            )->execute([$tenantId, $name, $category, $desc, $price, $promo, $isHit, $isPromo, $stock, $avail, $image, $id]);
            if ($newImg) delete_local_image((string)$old);
        } else {
            $pdo->prepare(
                'INSERT INTO menus (tenant_id, name, category, description, price, promo_price, is_hit, is_promo, stock, is_available, image) VALUES (?,?,?,?,?,?,?,?,?,?,?)'
            )->execute([$tenantId, $name, $category, $desc, $price, $promo, $isHit, $isPromo, $stock, $avail, $newImg ?? '']);
        }
        json_out(['ok' => true]);
    }

    case 'delete_menu': {
        $id = (int)($body['id'] ?? 0);
        $st = $pdo->prepare('SELECT image FROM menus WHERE id = ?');
        $st->execute([$id]);
        $img = $st->fetchColumn();
        if ($img === false) json_out(['ok' => false, 'error' => 'Menu tidak ditemukan.'], 404);
        $pdo->prepare('DELETE FROM menus WHERE id = ?')->execute([$id]);
        delete_local_image((string)$img);
        json_out(['ok' => true]);
    }

    case 'set_stock': {
        $id = (int)($body['id'] ?? 0);
        $stock = (int)($body['stock'] ?? -1);
        if ($stock < 0 || $stock > 9999) json_out(['ok' => false, 'error' => 'Stok harus 0-9999.'], 422);
        $pdo->prepare('UPDATE menus SET stock = ?, is_available = ? WHERE id = ?')->execute([$stock, $stock > 0 ? 1 : 0, $id]);
        json_out(['ok' => true]);
    }

    /* ---------------- Tenant ---------------- */
    case 'tenants': {
        $rows = $pdo->query(
            "SELECT t.id AS tenant_id, u.id AS user_id, t.name AS stall_name, t.commission_percent, t.description,
                    u.full_name, u.email, u.phone, u.address_ktp, u.status, u.created_at,
                    (SELECT COUNT(*) FROM menus m WHERE m.tenant_id = t.id) AS menu_count
             FROM tenants t JOIN users u ON u.id = t.user_id ORDER BY FIELD(u.status,'pending','active','suspended'), u.created_at DESC"
        )->fetchAll();
        json_out(['ok' => true, 'tenants' => $rows, 'auto_approve' => get_setting('tenant_auto_approve', '0') === '1']);
    }

    case 'tenant_status': {
        $uid = (int)($body['user_id'] ?? 0);
        $to  = (string)($body['status'] ?? '');
        if (!in_array($to, ['active', 'suspended'], true)) json_out(['ok' => false, 'error' => 'Status tidak valid.'], 422);
        $st = $pdo->prepare("UPDATE users SET status = ? WHERE id = ? AND role = 'tenant'");
        $st->execute([$to, $uid]);
        json_out(['ok' => true]);
    }

    case 'save_tenant': {
        $uid     = (int)($body['user_id'] ?? 0);
        $owner   = trim((string)($body['full_name'] ?? ''));
        $stall   = trim((string)($body['stall_name'] ?? ''));
        $email   = strtolower(trim((string)($body['email'] ?? '')));
        $phone   = trim((string)($body['phone'] ?? ''));
        $addr    = trim((string)($body['address_ktp'] ?? ''));
        $comm    = (float)($body['commission_percent'] ?? 5);
        $newPass = (string)($body['new_password'] ?? '');
        $errs = [];
        if (mb_strlen($owner) < 3) $errs[] = 'Nama pemilik minimal 3 karakter.';
        if (mb_strlen($stall) < 3) $errs[] = 'Nama stan minimal 3 karakter.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errs[] = 'Email tidak valid.';
        if (!preg_match('/^\+?[0-9]{9,15}$/', $phone)) $errs[] = 'No. HP tidak valid.';
        if ($comm < 0 || $comm > 50) $errs[] = 'Komisi harus 0-50%.';
        if ($newPass !== '' && (strlen($newPass) < 8 || !preg_match('/[A-Za-z]/', $newPass) || !preg_match('/\d/', $newPass))) $errs[] = 'Password baru minimal 8 karakter, huruf + angka.';
        if ($errs) json_out(['ok' => false, 'error' => implode(' ', $errs)], 422);

        $st = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
        $st->execute([$email, $uid]);
        if ($st->fetchColumn()) json_out(['ok' => false, 'error' => 'Email sudah dipakai akun lain.'], 409);

        $pdo->beginTransaction();
        $pdo->prepare("UPDATE users SET full_name=?, email=?, phone=?, address_ktp=? WHERE id=? AND role='tenant'")->execute([$owner, $email, $phone, $addr, $uid]);
        $pdo->prepare('UPDATE tenants SET name=?, commission_percent=? WHERE user_id=?')->execute([$stall, $comm, $uid]);
        if ($newPass !== '') {
            $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($newPass, PASSWORD_DEFAULT), $uid]);
        }
        $pdo->commit();
        json_out(['ok' => true]);
    }

    case 'delete_tenant': {
        $uid = (int)($body['user_id'] ?? 0);
        $st = $pdo->prepare("SELECT t.id FROM tenants t JOIN users u ON u.id=t.user_id WHERE u.id=? AND u.role='tenant'");
        $st->execute([$uid]);
        $tid = $st->fetchColumn();
        if (!$tid) json_out(['ok' => false, 'error' => 'Tenant tidak ditemukan.'], 404);
        $c = $pdo->prepare('SELECT (SELECT COUNT(*) FROM orders WHERE tenant_id=?) + (SELECT COUNT(*) FROM daily_reports WHERE tenant_id=?)');
        $c->execute([$tid, $tid]);
        if ((int)$c->fetchColumn() > 0) {
            json_out(['ok' => false, 'error' => 'Tenant ini punya riwayat pesanan/laporan yang harus tetap tersimpan. Gunakan "Nonaktifkan" agar datanya aman.'], 409);
        }
        $imgs = $pdo->prepare('SELECT image FROM menus WHERE tenant_id = ?');
        $imgs->execute([$tid]);
        $files = $imgs->fetchAll(PDO::FETCH_COLUMN);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]); // cascade ke tenants & menus
        foreach ($files as $f) delete_local_image((string)$f);
        json_out(['ok' => true]);
    }

    /* ---------------- Pengaturan & QR meja ---------------- */
    case 'get_settings': {
        $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        $folder = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
        $suggest = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $folder;
        json_out(['ok' => true,
            'auto_approve'    => get_setting('tenant_auto_approve', '0') === '1',
            'table_count'     => max(1, (int)get_setting('table_count', '20')),
            'public_base_url' => get_setting('public_base_url', ''),
            'suggested_base'  => $suggest]);
    }

    case 'save_settings': {
        if (array_key_exists('tenant_auto_approve', $body)) {
            set_setting('tenant_auto_approve', !empty($body['tenant_auto_approve']) ? '1' : '0');
        }
        if (array_key_exists('table_count', $body)) {
            $n = (int)$body['table_count'];
            if ($n < 1 || $n > 200) json_out(['ok' => false, 'error' => 'Jumlah meja harus 1-200.'], 422);
            set_setting('table_count', (string)$n);
        }
        if (array_key_exists('public_base_url', $body)) {
            $u = trim((string)$body['public_base_url']);
            $u = preg_replace('#/index\.php.*$#i', '', $u);
            $u = rtrim($u, '/');
            if ($u !== '' && (!preg_match('#^https?://[^\s/?\#]+(/[^\s?\#]*)?$#i', $u) || strlen($u) > 200)) {
                json_out(['ok' => false, 'error' => 'Alamat website tidak valid. Contoh: http://192.168.1.10/projekweb075'], 422);
            }
            set_setting('public_base_url', $u);
        }
        json_out(['ok' => true]);
    }

    /* ---------------- Laporan operasional (harian / mingguan / bulanan) ---------------- */
    case 'report': {
        $range = period_range((string)($_GET['period'] ?? 'daily'), (string)($_GET['ref'] ?? date('Y-m-d')));
        $tenantId = isset($_GET['tenant']) && (int)$_GET['tenant'] > 0 ? (int)$_GET['tenant'] : null;
        $rep = report_admin_range($pdo, $range['from'], $range['to'], $tenantId);
        $tenants = $pdo->query('SELECT id, name FROM tenants ORDER BY name')->fetchAll();
        json_out(['ok' => true, 'range' => $range, 'tenant' => $tenantId, 'tenants' => $tenants, 'report' => $rep]);
    }

    default:
        json_out(['ok' => false, 'error' => 'Aksi tidak dikenal.'], 400);
}
