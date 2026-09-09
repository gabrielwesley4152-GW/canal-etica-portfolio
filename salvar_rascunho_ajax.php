<?php
header('Content-Type: application/json; charset=utf-8');

require __DIR__ . '/inc_sessao_segura.php';

// Somente administradores autenticados podem gravar rascunhos
if (!isset($_SESSION['admin_logado'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Não autenticado']);
    exit;
}

require 'conexao.php'; // Sua conexão PDO ($pdo)

// Verifica se veio requisição POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método inválido']);
    exit;
}

if (!isset($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Requisição inválida']);
    exit;
}

$id_denuncia = filter_input(INPUT_POST, 'id_denuncia', FILTER_VALIDATE_INT);
$doc_tipo    = strtolower(trim($_POST['doc_tipo'] ?? 'rq1144'));

if (!$id_denuncia) {
    echo json_encode(['success' => false, 'message' => 'ID da denúncia não informado']);
    exit;
}

// Confirma que o registro existe e que o usuário tem permissão para a unidade dele
$stmt_check = $pdo->prepare("SELECT unidade FROM denuncias WHERE id = :id LIMIT 1");
$stmt_check->execute([':id' => $id_denuncia]);
$unidade_denuncia = $stmt_check->fetchColumn();

if ($unidade_denuncia === false) {
    echo json_encode(['success' => false, 'message' => 'Denúncia não encontrada']);
    exit;
}

if ($_SESSION['unidade_permitida'] !== 'Todas' && $_SESSION['unidade_permitida'] !== $unidade_denuncia) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Sem permissão para esta unidade']);
    exit;
}

try {
    $dados_salvar = $_POST;
    unset($dados_salvar['csrf_token']);
    $dados_json   = json_encode($dados_salvar, JSON_UNESCAPED_UNICODE);

    $stmt = $pdo->prepare("
        INSERT INTO rascunhos_tratativa (id_denuncia, doc_tipo, dados_json)
        VALUES (:id, :doc, :dados)
        ON DUPLICATE KEY UPDATE dados_json = :dados
    ");

    $stmt->execute([
        ':id'    => $id_denuncia,
        ':doc'   => $doc_tipo,
        ':dados' => $dados_json
    ]);

    echo json_encode(['success' => true]);
} catch (PDOException $e) {
    error_log("Erro ao salvar rascunho: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Erro interno ao salvar rascunho']);
}