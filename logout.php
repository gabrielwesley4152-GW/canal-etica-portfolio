<?php
require __DIR__ . '/inc_sessao_segura.php';

// Garante que haja um log registrado antes de destruir os dados ativos de sessão
if (isset($_SESSION['usuario_nome'])) {
    require 'conexao.php';
    registrarLog($pdo, 'Logout efetuado', 'Sessão encerrada de forma ativa e voluntária');
}

session_unset();
session_destroy();
header("Location: login.php");
exit();
?>