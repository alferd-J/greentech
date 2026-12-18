<?php
// Newsletter and Get In Touch sign-ups.
require __DIR__ . '/db.php';
$email = strtolower(trim(body()['email'] ?? ''));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Please enter a valid email.');
$pdo->prepare('INSERT IGNORE INTO subscribers (email) VALUES (?)')->execute([$email]);
out(['ok' => true]);
