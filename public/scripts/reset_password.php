<?php
require_once __DIR__ . '/../../config/database.php';

$id_usuario = 1;
$nuevaPassword = '123456';

$nuevoHash = password_hash($nuevaPassword, PASSWORD_BCRYPT);
$pdo = db();

$stmt = $pdo->prepare("
  UPDATE usuarios
  SET password_hash = :hash
  WHERE id_usuario = :id
");

$stmt->execute([
  ':hash' => $nuevoHash,
  ':id' => $id_usuario
]);

echo 'Password actualizado correctamente';
