<?php
// GREENTECH — shared database connection and helpers.
// Change these if your XAMPP MySQL uses a different user or password.
const DB_HOST = '127.0.0.1';
const DB_NAME = 'greentech_db';
const DB_USER = 'root';
const DB_PASS = '';

session_start();
header('Content-Type: application/json; charset=utf-8');

try {
  $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
} catch (PDOException $e) {
  http_response_code(500);
  echo json_encode(['error' => 'Cannot connect to the database. Is MySQL running in XAMPP and greentech_db imported?']);
  exit;
}

function body(): array {
  $d = json_decode(file_get_contents('php://input'), true);
  return is_array($d) ? $d : [];
}
function out($data, int $code = 200): void {
  http_response_code($code);
  echo json_encode($data);
  exit;
}
function fail(string $msg, ?string $field = null, int $code = 400): void {
  out(['error' => $msg, 'field' => $field], $code);
}
function me_id(): ?int {
  return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}
function require_login(): int {
  $id = me_id();
  if (!$id) fail('Please log in first', null, 401);
  return $id;
}
function require_farmer(PDO $pdo): int {
  $id = require_login();
  $r = $pdo->prepare('SELECT role FROM users WHERE user_id=?');
  $r->execute([$id]);
  if ($r->fetchColumn() !== 'Farmer') fail('Only farmers can do this', null, 403);
  return $id;
}
// Saves a base64 image (data:image/...;base64,...) into /uploads and returns its path.
function save_image(?string $data): ?string {
  if (!$data) return null;
  if (!str_starts_with($data, 'data:image/')) return $data; // already a path
  if (!preg_match('#^data:image/(jpeg|png|webp|gif);base64,(.+)$#', $data, $m)) return null;
  $bin = base64_decode($m[2], true);
  if ($bin === false || strlen($bin) > 2_000_000) return null;
  $dir = __DIR__ . '/../uploads';
  if (!is_dir($dir)) mkdir($dir, 0775, true);
  $name = bin2hex(random_bytes(8)) . '.' . ($m[1] === 'jpeg' ? 'jpg' : $m[1]);
  file_put_contents("$dir/$name", $bin);
  return "uploads/$name";
}
const PHONE_RE = '/^(09\d{9}|\+639\d{9})$/';
