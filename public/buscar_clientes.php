<?php
require_once '../config/database.php';

$term = $_GET['q'] ?? '';

$stmt = $pdo->prepare("SELECT id_cliente, nombre 
                       FROM Clientes 
                       WHERE nombre LIKE ? 
                       ORDER BY nombre ASC 
                       LIMIT 20");
$stmt->execute(["%$term%"]);
$clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$resultados = [];
foreach ($clientes as $cliente) {
    $resultados[] = [
        "id" => $cliente['id_cliente'],
        "text" => $cliente['nombre']
    ];
}

echo json_encode($resultados);
?>
