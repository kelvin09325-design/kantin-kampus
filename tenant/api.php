<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../config/reports.php';

$user = require_role_api('tenant');
$tid  = (int)$user['tenant_id'];
$pdo  = db();
$action = (string)($_GET['action'] ?? '');
$body   = $_SERVER['REQUEST_METHOD'] === 'POST' ? json_body() : [];

switch ($action) {

    /* ---- Daftar pesanan: semua yang masih aktif + selesai/batal hari ini ---- */
    case 'orders': {
        $st = $pdo->prepare(
            "SELECT id, order_code, customer_name, payment_method, service_type, table_no, notes, total, is_paid, status, created_at
             FROM orders WHERE tenant_id = ?
               AND (status IN ('pending','processing','ready') OR DATE(created_at) = ?)
             ORDER BY created_at DESC, id DESC LIMIT 200"
        );
        $st->execute([$tid, date('Y-m-d')]);
        $orders = $st->fetchAll();
        if ($orders) {
            $ids = array_column($orders, 'id');
            $in  = implode(',', array_fill(0, count($ids), '?'));
            $it  = $pdo->prepare("SELECT order_id, menu_name, qty, price FROM order_items WHERE order_id IN ($in)");
            $it->execute($ids);
            $items = [];
            foreach ($it->fetchAll() as $r) {
                $items[$r['order_id']][] = ['name' => $r['menu_name'], 'qty' => (int)$r['qty'], 'price' => (int)$r['price']];
            }
            foreach ($orders as &$o) {
                $o['id']      = (int)$o['id'];
                $o['total']   = (int)$o['total'];
                $o['is_paid'] = (bool)$o['is_paid'];
                $o['payment_label'] = PAYMENT_METHODS[$o['payment_method']] ?? $o['payment_method'];
                $o['table_no'] = $o['table_no'] !== null ? (int)$o['table_no'] : null;
                $o['service_label'] = service_label($o['service_type'], $o['table_no']);
                $o['items']   = $items[$o['id']] ?? [];
            }
            unset($o);
        }
        json_out(['ok' => true, 'orders' => $orders, 'tenant' => $user['tenant_name']]);
    }

    /* ---- Ubah status pesanan ---- */
    case 'order_status': {
        $id = (int)($body['id'] ?? 0);
        $do = (string)($body['do'] ?? '');
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare('SELECT id, status, is_paid FROM orders WHERE id = ? AND tenant_id = ? FOR UPDATE');
            $st->execute([$id, $tid]);
            $o = $st->fetch();
            if (!$o) {
                $pdo->rollBack();
                json_out(['ok' => false, 'error' => 'Pesanan tidak ditemukan.'], 404);
            }
            $s = $o['status'];
            $final = in_array($s, ['completed', 'cancelled'], true);
            $err = null;

            switch ($do) {
                case 'paid':
                    if ($final || $o['is_paid']) { $err = 'Pesanan sudah lunas atau ditutup.'; break; }
                    $pdo->prepare('UPDATE orders SET is_paid = 1 WHERE id = ?')->execute([$id]);
                    break;
                case 'process':
                    if ($s !== 'pending') { $err = 'Pesanan tidak berstatus menunggu.'; break; }
                    $pdo->prepare("UPDATE orders SET status = 'processing' WHERE id = ?")->execute([$id]);
                    break;
                case 'ready':
                    if ($s !== 'processing') { $err = 'Pesanan belum diproses.'; break; }
                    $pdo->prepare("UPDATE orders SET status = 'ready' WHERE id = ?")->execute([$id]);
                    break;
                case 'complete':
                    if ($s !== 'ready') { $err = 'Pesanan belum siap diambil.'; break; }
                    $pdo->prepare("UPDATE orders SET status = 'completed', is_paid = 1 WHERE id = ?")->execute([$id]);
                    break;
                case 'cancel':
                    if ($final) { $err = 'Pesanan sudah ditutup.'; break; }
                    $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?")->execute([$id]);
                    // kembalikan stok
                    $pdo->prepare(
                        'UPDATE menus m JOIN order_items oi ON oi.menu_id = m.id SET m.stock = m.stock + oi.qty WHERE oi.order_id = ?'
                    )->execute([$id]);
                    break;
                default:
                    $err = 'Aksi tidak dikenal.';
            }
            if ($err) {
                $pdo->rollBack();
                json_out(['ok' => false, 'error' => $err], 409);
            }
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log($e->getMessage());
            json_out(['ok' => false, 'error' => 'Gagal memperbarui pesanan.'], 500);
        }
        json_out(['ok' => true]);
    }

    /* ---- Daftar menu & stok ---- */
    case 'menus': {
        $st = $pdo->prepare('SELECT id, name, category, price, promo_price, is_promo, stock, is_available, image FROM menus WHERE tenant_id = ? ORDER BY name');
        $st->execute([$tid]);
        $rows = $st->fetchAll();
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id']; $r['stock'] = (int)$r['stock']; $r['price'] = (int)$r['price'];
            $r['is_available'] = (bool)$r['is_available']; $r['image'] = menu_image_url((string)$r['image'], '../');
        }
        unset($r);
        json_out(['ok' => true, 'menus' => $rows]);
    }

    case 'update_stock': {
        $id    = (int)($body['id'] ?? 0);
        $avail = (bool)($body['is_available'] ?? true);
        $stock = isset($body['stock']) ? (int)$body['stock'] : null;
        if ($stock !== null && ($stock < 0 || $stock > 9999)) {
            json_out(['ok' => false, 'error' => 'Stok harus 0-9999.'], 422);
        }
        if ($stock !== null) {
            $st = $pdo->prepare('UPDATE menus SET stock = ?, is_available = ? WHERE id = ? AND tenant_id = ?');
            $st->execute([$stock, $avail ? 1 : 0, $id, $tid]);
        } else {
            $st = $pdo->prepare('UPDATE menus SET is_available = ? WHERE id = ? AND tenant_id = ?');
            $st->execute([$avail ? 1 : 0, $id, $tid]);
        }
        json_out(['ok' => true]);
    }

    case 'sold_out': {
        $id = (int)($body['id'] ?? 0);
        $pdo->prepare('UPDATE menus SET stock = 0, is_available = 0 WHERE id = ? AND tenant_id = ?')->execute([$id, $tid]);
        json_out(['ok' => true]);
    }

    /* ---- Laporan harian ---- */
    /* Satu endpoint laporan untuk harian / mingguan / bulanan */
    case 'report': {
        $range = period_range((string)($_GET['period'] ?? 'daily'), (string)($_GET['ref'] ?? date('Y-m-d')));
        if ($range['from'] > date('Y-m-d')) {
            json_out(['ok' => false, 'error' => 'Periode belum dimulai.'], 422);
        }
        $comm = (float)$user['commission_percent'];
        $rep  = report_tenant_range($pdo, $tid, $range['from'], $range['to'], $comm);
        $rep['transactions'] = report_transactions($pdo, $range['from'], $range['to'], $tid, true);
        $saved = null;
        if ($range['period'] === 'daily') {
            $st = $pdo->prepare('SELECT innovation_note, updated_at FROM daily_reports WHERE tenant_id = ? AND report_date = ?');
            $st->execute([$tid, $range['from']]);
            $saved = $st->fetch() ?: null;
        }
        json_out(['ok' => true, 'range' => $range, 'report' => $rep, 'saved' => $saved, 'can_close' => $range['period'] === 'daily' && $range['from'] <= date('Y-m-d')]);
    }

    case 'submit_report': {
        $date = (string)($body['date'] ?? '');
        $note = trim((string)($body['note'] ?? ''));
        if (!valid_date($date) || $date > date('Y-m-d')) {
            json_out(['ok' => false, 'error' => 'Tanggal tidak valid.'], 422);
        }
        if (mb_strlen($note) > 2000) {
            json_out(['ok' => false, 'error' => 'Catatan maksimal 2000 karakter.'], 422);
        }
        $rep = report_tenant_day($pdo, $tid, $date, (float)$user['commission_percent']);
        $pdo->prepare(
            'INSERT INTO daily_reports (tenant_id, report_date, total_orders, total_gross, total_net, cash_total, qris_total, ewallet_total, top_products, innovation_note)
             VALUES (?,?,?,?,?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE total_orders=VALUES(total_orders), total_gross=VALUES(total_gross), total_net=VALUES(total_net),
               cash_total=VALUES(cash_total), qris_total=VALUES(qris_total), ewallet_total=VALUES(ewallet_total),
               top_products=VALUES(top_products), innovation_note=VALUES(innovation_note)'
        )->execute([
            $tid, $date, $rep['total_orders'], $rep['total_gross'], $rep['total_net'], $rep['cash_total'],
            $rep['qris_total'], $rep['ewallet_total'], json_encode($rep['top_products'], JSON_UNESCAPED_UNICODE), $note,
        ]);
        json_out(['ok' => true, 'message' => 'Laporan ' . date_label($date) . ' tersimpan dan dikirim ke Admin.']);
    }

    case 'report_history': {
        $st = $pdo->prepare('SELECT report_date, total_orders, total_gross, total_net FROM daily_reports WHERE tenant_id = ? ORDER BY report_date DESC LIMIT 14');
        $st->execute([$tid]);
        $rows = $st->fetchAll();
        foreach ($rows as &$r) {
            $r['total_orders'] = (int)$r['total_orders']; $r['total_gross'] = (int)$r['total_gross']; $r['total_net'] = (int)$r['total_net'];
            $r['label'] = date_label($r['report_date']);
        }
        unset($r);
        json_out(['ok' => true, 'history' => $rows]);
    }

    default:
        json_out(['ok' => false, 'error' => 'Aksi tidak dikenal.'], 400);
}
