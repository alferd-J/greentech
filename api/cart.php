<?php
// Saves the logged-in user's whole cart (replaces what was there).
require __DIR__ . '/db.php';
$uid = require_login();
$items = body()['items'] ?? [];
if (!is_array($items)) fail('Bad cart');

$pdo->beginTransaction();
$pdo->prepare('DELETE FROM cart_items WHERE user_id=?')->execute([$uid]);
$ins = $pdo->prepare(
  'INSERT INTO cart_items (user_id, product_id, qty)
   SELECT ?, product_id, LEAST(?, stock) FROM products WHERE product_id=? AND is_active=1 AND stock > 0'
);
foreach ($items as $i) {
  $pid = (int)($i['id'] ?? 0);
  $qty = (int)($i['qty'] ?? 0);
  if ($pid > 0 && $qty > 0) $ins->execute([$uid, $qty, $pid]);
}
$pdo->commit();
out(['ok' => true]);
