<?php
// Place an order (checkout) or change an order's status (farmer).
require __DIR__ . '/db.php';
$b = body();
$action = $b['action'] ?? '';
const FEE = 50;

if ($action === 'place') {
  $uid = require_login();
  $name = trim($b['name'] ?? '');
  $phone = preg_replace('/[\s-]/', '', $b['phone'] ?? '');
  $mode = ($b['mode'] ?? '') === 'Pickup' ? 'Pickup' : 'Delivery';
  $addr = $mode === 'Delivery' ? trim($b['address'] ?? '') : 'Farm pickup';
  $pay = $b['pay'] ?? '';
  if ($name === '') fail('Full name is required', 'co-name');
  if (!preg_match(PHONE_RE, $phone)) fail('Use 09XXXXXXXXX or +639XXXXXXXXX', 'co-phone');
  if ($addr === '') fail('Address is required for delivery', 'co-addr');
  if (!in_array($pay, ['GCash', 'Landbank', 'Cash on Delivery'], true)) fail('Choose a payment method', 'co-stock');

  $pdo->beginTransaction();
  try {
    // Lock the cart's products so two buyers can't take the same last item.
    $s = $pdo->prepare(
      'SELECT c.product_id, c.qty, p.name, p.price, p.unit, p.stock, p.farmer_id
       FROM cart_items c JOIN products p USING(product_id)
       WHERE c.user_id=? AND p.is_active=1 FOR UPDATE'
    );
    $s->execute([$uid]);
    $cart = $s->fetchAll();
    if (!$cart) { $pdo->rollBack(); fail('Your cart is empty', 'co-stock'); }
    foreach ($cart as $c) {
      if ($c['stock'] < $c['qty']) {
        $pdo->rollBack();
        fail($c['stock'] <= 0 ? "{$c['name']} just sold out — remove it from your cart."
                              : "Only {$c['stock']} {$c['unit']} of {$c['name']} left — lower the quantity.", 'co-stock');
      }
    }
    $next = (int)$pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(group_no,4) AS UNSIGNED)),1040) + 1 FROM orders")->fetchColumn();
    $group = 'GT-' . $next;

    $byFarmer = [];
    foreach ($cart as $c) $byFarmer[$c['farmer_id']][] = $c;

    $insO = $pdo->prepare('INSERT INTO orders (order_no, group_no, customer_id, farmer_id, recipient_name, phone, address,
      fulfillment, payment_method, subtotal, delivery_fee, total) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
    $insI = $pdo->prepare('INSERT INTO order_items (order_id, product_id, product_name, unit_price, unit, qty) VALUES (?,?,?,?,?,?)');
    $dec = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE product_id=? AND stock >= ?');

    $k = 0;
    foreach ($byFarmer as $fid => $items) {
      $sub = array_sum(array_map(fn($i) => $i['price'] * $i['qty'], $items));
      $fee = ($k === 0 && $mode === 'Delivery') ? FEE : 0;
      $k++;
      $insO->execute(["$group-$k", $group, $uid, $fid, $name, $phone, $addr, $mode, $pay, $sub, $fee, $sub + $fee]);
      $oid = (int)$pdo->lastInsertId();
      foreach ($items as $i) {
        $insI->execute([$oid, $i['product_id'], $i['name'], $i['price'], $i['unit'], $i['qty']]);
        $dec->execute([$i['qty'], $i['product_id'], $i['qty']]);
      }
    }
    $pdo->prepare('DELETE FROM cart_items WHERE user_id=?')->execute([$uid]);
    $pdo->commit();
    out(['ok' => true, 'group' => $group]);
  } catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fail('Could not place the order. Please try again.', 'co-stock', 500);
  }
}

if ($action === 'status') {
  $fid = require_farmer($pdo);
  $status = $b['status'] ?? '';
  if (!in_array($status, ['Pending', 'Preparing', 'Out for Delivery', 'Delivered'], true)) fail('Unknown status');
  $s = $pdo->prepare('UPDATE orders SET status=? WHERE order_no=? AND farmer_id=?');
  $s->execute([$status, $b['id'] ?? '', $fid]);
  $chk = $pdo->prepare('SELECT 1 FROM orders WHERE order_no=? AND farmer_id=?');
  $chk->execute([$b['id'] ?? '', $fid]);
  if (!$chk->fetch()) fail('Order not found', null, 404);
  out(['ok' => true]);
}

fail('Unknown action');
