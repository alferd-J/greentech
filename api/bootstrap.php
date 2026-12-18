<?php
// Returns everything the website needs on load: farmers, products,
// the logged-in user, their cart and their orders.
require __DIR__ . '/db.php';

$farmers = $pdo->query(
  "SELECT u.user_id, u.full_name, u.location, u.photo, u.status, f.bio, f.joined_date
   FROM users u JOIN farmer_profiles f ON f.farmer_id = u.user_id ORDER BY u.user_id"
)->fetchAll();
$pays = $pdo->query('SELECT farmer_id, provider, account_last4 FROM pay_accounts ORDER BY pay_account_id')->fetchAll();

$users = [];
foreach ($farmers as $f) {
  $users[] = [
    'id' => (string)$f['user_id'], 'role' => 'Farmer', 'name' => $f['full_name'],
    'location' => $f['location'], 'photo' => $f['photo'], 'status' => $f['status'],
    'bio' => $f['bio'], 'joined' => $f['joined_date'],
    'pay' => array_values(array_map(fn($p) => ['type' => $p['provider'], 'last4' => $p['account_last4']],
      array_filter($pays, fn($p) => $p['farmer_id'] == $f['user_id']))),
  ];
}

$products = array_map(fn($p) => [
  'id' => (string)$p['product_id'], 'farmerId' => (string)$p['farmer_id'], 'name' => $p['name'],
  'category' => $p['category'], 'tag' => $p['tag'], 'price' => (float)$p['price'],
  'old' => $p['old_price'] !== null ? (float)$p['old_price'] : null, 'unit' => $p['unit'],
  'stock' => (int)$p['stock'], 'desc' => $p['description'], 'img' => $p['photo'],
  'created' => $p['created_at'],
], $pdo->query(
  "SELECT p.*, c.name AS category FROM products p JOIN categories c USING(category_id)
   WHERE p.is_active = 1 ORDER BY p.created_at DESC"
)->fetchAll());

$me = null; $cart = []; $orders = [];
if ($id = me_id()) {
  $s = $pdo->prepare('SELECT user_id, role, full_name, email, phone, location, photo, status, created_at FROM users WHERE user_id=?');
  $s->execute([$id]);
  if ($u = $s->fetch()) {
    $me = ['id' => (string)$u['user_id'], 'role' => $u['role'], 'name' => $u['full_name'], 'email' => $u['email'],
           'phone' => $u['phone'], 'location' => $u['location'], 'photo' => $u['photo'], 'status' => $u['status'],
           'joined' => substr($u['created_at'], 0, 10)];
    foreach ($users as $x) if ($x['id'] === $me['id']) $me = array_merge($x, $me);

    $s = $pdo->prepare('SELECT product_id, qty FROM cart_items WHERE user_id=? ORDER BY added_at');
    $s->execute([$id]);
    $cart = array_map(fn($c) => ['id' => (string)$c['product_id'], 'qty' => (int)$c['qty']], $s->fetchAll());

    $col = $u['role'] === 'Farmer' ? 'farmer_id' : 'customer_id';
    // A farmer sees orders placed with them; any user also sees orders they placed.
    $s = $pdo->prepare("SELECT * FROM orders WHERE $col = ? OR customer_id = ? ORDER BY order_id");
    $s->execute([$id, $id]);
    $rows = $s->fetchAll();
    $it = $pdo->prepare('SELECT oi.*, p.photo FROM order_items oi JOIN products p USING(product_id) WHERE order_id=?');
    foreach ($rows as $o) {
      $it->execute([$o['order_id']]);
      $orders[] = [
        'id' => $o['order_no'], 'group' => $o['group_no'], 'customerId' => (string)$o['customer_id'],
        'farmerId' => (string)$o['farmer_id'],
        'items' => array_map(fn($i) => ['pid' => (string)$i['product_id'], 'name' => $i['product_name'],
          'price' => (float)$i['unit_price'], 'qty' => (int)$i['qty'], 'unit' => $i['unit'], 'img' => $i['photo']], $it->fetchAll()),
        'subtotal' => (float)$o['subtotal'], 'fee' => (float)$o['delivery_fee'], 'total' => (float)$o['total'],
        'delivery' => ['name' => $o['recipient_name'], 'phone' => $o['phone'], 'address' => $o['address'], 'mode' => $o['fulfillment']],
        'pay' => $o['payment_method'], 'status' => $o['status'], 'date' => substr($o['created_at'], 0, 10),
      ];
    }
  } else {
    unset($_SESSION['user_id']);
  }
}

out(['server' => true, 'users' => $users, 'products' => $products, 'me' => $me, 'cart' => $cart, 'orders' => $orders]);
