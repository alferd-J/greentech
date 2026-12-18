<?php
// Farmer's My Products: add, edit and delete.
require __DIR__ . '/db.php';
$fid = require_farmer($pdo);
$b = body();
$action = $b['action'] ?? '';

if ($action === 'save') {
  $name = trim($b['name'] ?? '');
  $price = (float)($b['price'] ?? 0);
  $old = isset($b['old']) && $b['old'] !== null && $b['old'] !== '' ? (float)$b['old'] : null;
  $stock = $b['stock'] ?? null;
  $unit = trim($b['unit'] ?? '');
  $desc = trim($b['desc'] ?? '');
  $tag = $b['tag'] ?? 'Fresh';
  if ($name === '') fail('Name is required', 'pm-name');
  if ($price <= 0) fail('Enter a price above 0', 'pm-price');
  if ($old !== null && $old <= $price) fail('Old price must be higher than the price', 'pm-old');
  if ($unit === '') fail('Unit is required', 'pm-unit');
  if (!is_int($stock) || $stock < 0) fail('Enter a whole number, 0 or more', 'pm-stock');
  if ($desc === '') fail('Description is required', 'pm-desc');
  if (!in_array($tag, ['Fresh', 'Eco Product', 'Ugly Produce'], true)) $tag = 'Fresh';
  $c = $pdo->prepare('SELECT category_id FROM categories WHERE name=?');
  $c->execute([$b['category'] ?? '']);
  $cat = $c->fetchColumn();
  if (!$cat) fail('Choose a category', 'pm-name');
  $photo = save_image($b['img'] ?? null);

  if (!empty($b['id'])) {
    $s = $pdo->prepare('UPDATE products SET category_id=?, name=?, tag=?, price=?, old_price=?, unit=?, stock=?, description=?,
      photo=COALESCE(?, photo) WHERE product_id=? AND farmer_id=? AND is_active=1');
    $s->execute([$cat, $name, $tag, $price, $old, $unit, $stock, $desc, $photo, (int)$b['id'], $fid]);
    out(['ok' => true, 'id' => (string)$b['id']]);
  }
  $s = $pdo->prepare('INSERT INTO products (farmer_id, category_id, name, tag, price, old_price, unit, stock, description, photo)
    VALUES (?,?,?,?,?,?,?,?,?,?)');
  $s->execute([$fid, $cat, $name, $tag, $price, $old, $unit, $stock, $desc, $photo]);
  out(['ok' => true, 'id' => (string)$pdo->lastInsertId()]);
}

if ($action === 'delete') {
  // Soft delete: hides the product but keeps it for past orders.
  $pdo->prepare('UPDATE products SET is_active=0 WHERE product_id=? AND farmer_id=?')->execute([(int)($b['id'] ?? 0), $fid]);
  $pdo->prepare('DELETE FROM cart_items WHERE product_id=?')->execute([(int)($b['id'] ?? 0)]);
  out(['ok' => true]);
}

fail('Unknown action');
