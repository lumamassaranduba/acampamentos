<?php
// config/database.php
$host = "localhost";
$user = "root";
$pass = "";
$db   = "gestao_acampamentos"; 

$conn = new mysqli($host, $user, $pass, $db);

if ($conn->connect_error) {
    die("Falha na conexão: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

// Ativa automaticamente o bloqueio (Modo Somente Leitura) para edições inativas
if (file_exists(__DIR__ . '/../includes/bloqueio_edicao.php')) {
    require_once __DIR__ . '/../includes/bloqueio_edicao.php';
}
?>