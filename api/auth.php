<?php
// Log in, sign up and log out.
require __DIR__ . '/db.php';
$b = body();
$action = $b['action'] ?? '';

if ($action === 'logout') {
  $_SESSION = [];
  session_destroy();
  out(['ok' => true]);
}

if ($action === 'login') {
  $email = strtolower(trim($b['email'] ?? ''));
  $pw = (string)($b['password'] ?? '');
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Enter a valid email', 'li-email');
  if (strlen($pw) < 8) fail('Password must be at least 8 characters', 'li-pass');
  $s = $pdo->prepare('SELECT user_id, password_hash FROM users WHERE email=?');
  $s->execute([$email]);
  $u = $s->fetch();
  if (!$u || !password_verify($pw, $u['password_hash'])) fail('Incorrect email or password', 'li-pass');
  session_regenerate_id(true);
  $_SESSION['user_id'] = (int)$u['user_id'];
  if (empty($b['remember'])) {
    // session cookie only: ends when the browser closes
    setcookie(session_name(), session_id(), ['path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
  } else {
    setcookie(session_name(), session_id(), ['expires' => time() + 60 * 60 * 24 * 30, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
  }
  out(['ok' => true, 'id' => (string)$u['user_id']]);
}

if ($action === 'signup') {
  $role = ($b['role'] ?? '') === 'Farmer' ? 'Farmer' : 'Customer';
  $name = trim($b['name'] ?? '');
  $email = strtolower(trim($b['email'] ?? ''));
  $phone = preg_replace('/[\s-]/', '', $b['phone'] ?? '');
  $loc = trim($b['location'] ?? '');
  $pw = (string)($b['password'] ?? '');
  if ($name === '') fail('Full name is required', 'su-name');
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Enter a valid email', 'su-email');
  if (!preg_match(PHONE_RE, $phone)) fail('Use 09XXXXXXXXX or +639XXXXXXXXX', 'su-phone');
  if ($loc === '' || !str_contains($loc, ',')) fail('Write it as City, Province', 'su-loc');
  if (strlen($pw) < 8) fail('Password must be at least 8 characters', 'su-pass');
  $s = $pdo->prepare('SELECT 1 FROM users WHERE email=?');
  $s->execute([$email]);
  if ($s->fetch()) fail('This email is already registered', 'su-email');

  if ($role === 'Farmer') {
    $bio = trim($b['bio'] ?? '');
    $ptype = $b['payType'] ?? '';
    $acct = preg_replace('/\D/', '', $b['account'] ?? '');
    if ($bio === '') fail('Short bio is required', 'su-bio');
    if (!in_array($ptype, ['GCash', 'Landbank'], true)) fail('Choose GCash or Landbank', 'su-paytype');
    if (!preg_match('/^\d{10,16}$/', $acct)) fail('Account number must be 10–16 digits', 'su-acct');
  }

  $pdo->beginTransaction();
  try {
    $photo = $role === 'Farmer' ? save_image($b['photo'] ?? null) : null;
    $pdo->prepare('INSERT INTO users (role, full_name, email, phone, location, password_hash, photo) VALUES (?,?,?,?,?,?,?)')
        ->execute([$role, $name, $email, $phone, $loc, password_hash($pw, PASSWORD_DEFAULT), $photo]);
    $id = (int)$pdo->lastInsertId();
    if ($role === 'Farmer') {
      $pdo->prepare('INSERT INTO farmer_profiles (farmer_id, bio, joined_date) VALUES (?,?,CURDATE())')->execute([$id, $bio]);
      $pdo->prepare('INSERT INTO pay_accounts (farmer_id, provider, account_last4, account_hash) VALUES (?,?,?,?)')
          ->execute([$id, $ptype, substr($acct, -4), password_hash($acct, PASSWORD_DEFAULT)]);
    }
    $pdo->commit();
  } catch (Throwable $e) {
    $pdo->rollBack();
    fail('Could not create the account. Please try again.', null, 500);
  }
  session_regenerate_id(true);
  $_SESSION['user_id'] = $id;
  out(['ok' => true, 'id' => (string)$id, 'role' => $role]);
}

fail('Unknown action');
