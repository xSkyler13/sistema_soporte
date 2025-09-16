<?php
require_once '../config/database.php';

$termino = $_GET['termino'] ?? '';

$stmt = $pdo->prepare("SELECT id_cliente, nombre FROM Clientes 
                       WHERE nombre LIKE :termino 
                       ORDER BY nombre ASC LIMIT 10");
$stmt->execute([':termino' => "%$termino%"]);
$clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);

header('Content-Type: application/json');
echo json_encode($clientes);
?>