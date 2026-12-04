<?php
declare(strict_types=1);
require __DIR__ . '/../config/database.php';
security_headers();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_out(['ok' => false, 'error' => 'Method tidak diizinkan.'], 405);
}

$pdo = db();

$tenants = $pdo->query(
    "SELECT t.id, t.name, t.description, t.emoji FROM tenants t JOIN users u ON u.id=t.user_id
     WHERE u.status='active' ORDER BY t.name"
)->fetchAll();

$menus = $pdo->query(
    "SELECT m.id, m.tenant_id, t.name AS tenant_name, m.name, m.category, m.description, m.price, m.promo_price,
            m.is_hit, m.is_promo, m.stock, m.is_available, m.image
     FROM menus m JOIN tenants t ON t.id=m.tenant_id JOIN users u ON u.id=t.user_id
     WHERE u.status='active' ORDER BY m.is_hit DESC, m.name"
)->fetchAll();

foreach ($menus as &$m) {
    $promo         = $m['promo_price'] !== null && (int)$m['is_promo'] === 1 && (int)$m['promo_price'] < (int)$m['price'];
    $m['id']       = (int)$m['id'];
    $m['tenant_id'] = (int)$m['tenant_id'];
    $m['price']    = (int)$m['price'];
    $m['promo_price'] = $promo ? (int)$m['promo_price'] : null;
    $m['final_price'] = $promo ? (int)$m['promo_price'] : (int)$m['price'];
    $m['discount_pct'] = $promo ? (int)round((1 - $m['final_price'] / $m['price']) * 100) : 0;
    $m['is_hit']   = (bool)$m['is_hit'];
    $m['is_promo'] = $promo;
    $m['stock']    = (int)$m['stock'];
    $m['sold_out'] = !$m['is_available'] || $m['stock'] <= 0;
    unset($m['is_available']);
    $m['image'] = menu_image_url((string)$m['image']);
}
unset($m);

$banners = $pdo->query(
    'SELECT id, badge, title, subtitle, image FROM banners WHERE is_active=1 ORDER BY sort_order, id'
)->fetchAll();

json_out([
    'ok'      => true,
    'tenants' => $tenants,
    'menus'   => $menus,
    'banners' => $banners,
    'canteen' => get_setting('canteen_name', 'Smart Campus Canteen'),
    'table_count' => max(1, (int)get_setting('table_count', '20')),
]);
