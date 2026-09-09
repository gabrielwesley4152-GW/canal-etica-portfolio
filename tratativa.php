<?php
require __DIR__ . '/inc_sessao_segura.php';

if (!isset($_SESSION['admin_logado'])) {
    header("Location: login.php");
    exit();
}

require 'conexao.php';

// Garante carregamento do PHPWord (Composer)
$phpword_loaded = false;
$phpword_error = '';
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
    if (class_exists('\PhpOffice\PhpWord\TemplateProcessor')) {
        $phpword_loaded = true;
    } else {
        $phpword_error = 'Classe TemplateProcessor não encontrada após autoload. Verifique se o phpoffice/phpword está instalado.';
    }
} else {
    $phpword_error = 'Arquivo vendor/autoload.php não encontrado. Execute: composer install';
}

$id_denuncia = isset($_GET['id']) ? intval($_GET['id']) : 0;
$doc_tipo    = strtolower($_GET['doc'] ?? 'dq1145_vitima');

if ($id_denuncia <= 0) {
    die("ID de denúncia inválido.");
}

// 1. Busca os dados da denúncia original
$stmt = $pdo->prepare("SELECT * FROM denuncias WHERE id = :id");
$stmt->execute([':id' => $id_denuncia]);
$denuncia = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$denuncia) {
    die("Denúncia não encontrada.");
}

// Controle de acesso: coordenadores só podem tratar denúncias da própria unidade
if ($_SESSION['unidade_permitida'] !== 'Todas' && $_SESSION['unidade_permitida'] !== $denuncia['unidade']) {
    die("Sem permissão para tratar este relato.");
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// 2. Define o papel, modelo de documento e o roteiro correspondente
$is_rq1144 = ($doc_tipo === 'rq1144');
$is_rq1145 = ($doc_tipo === 'rq1145');
$perguntas_padrao = [];

if ($is_rq1144) {
    $papel_titulo = "CHECKLIST DE VALIDAÇÃO - APURAÇÃO DE ASSÉDIO";
    $rotulo_depoente = "Responsável pela Condução";
    $template_nome = "RQ_1144_TEMPLATE.docx";
} elseif ($is_rq1145) {
    $papel_titulo = "Relatório Conclusivo de Apuração";
    $rotulo_depoente = "Investigador/Relator";
    $template_nome = "RQ_1145_TEMPLATE.docx";
} elseif ($doc_tipo === 'dq1145_vitima') {
    $papel_titulo = "Depoimento da Vítima";
    $rotulo_depoente = "Vítima";
    $template_nome = "DQ_1145_TEMPLATE.docx";
    // O template DQ_1145 só tem campos [R1] a [R4] - sem 5ª pergunta
    $perguntas_padrao = [
        "1. Descreva cronologicamente os fatos relatados na denúncia (datas, horários e locais, se lembrar):",
        "2. Houve testemunhas visuais ou auditivas no momento do ocorrido? Quem?",
        "3. Existem registros documentais que comprovem o fato (mensagens de texto, e-mails, áudios)?",
        "4. Como essa situação tem impactado sua rotina de trabalho e seu bem-estar na empresa?"
    ];
} elseif ($doc_tipo === 'dq1145_test1' || $doc_tipo === 'dq1145_test2') {
    $num_test = ($doc_tipo === 'dq1145_test1') ? "01" : "02";
    $papel_titulo = "Depoimento da Testemunha " . $num_test;
    $rotulo_depoente = "Testemunha " . $num_test;
    $template_nome = "DQ_1145_TEMPLATE.docx";
    $perguntas_padrao = [
        "1. O que você presenciou diretamente em relação aos fatos investigados ou à conduta das partes no ambiente de trabalho?",
        "2. Em que datas, horários ou locais aproximados esses fatos ocorreram?",
        "3. Você tem conhecimento de mensagens, e-mails, áudios ou outros registros que confirmem o ocorrido?",
        "4. Como você avalia o clima de trabalho e a dinâmica de convivência no setor?"
    ];
} elseif ($doc_tipo === 'dq1149_denunciado' || $doc_tipo === 'dq1149') {
    $papel_titulo = "Depoimento do Denunciado";
    $rotulo_depoente = "Denunciado(a)";
    $template_nome = "DQ_1149_TEMPLATE.docx";
    // O template DQ_1149 só tem campos [R1] a [R4]; a pergunta 2 já encaixa a tag [DATA_FATO]
    $perguntas_padrao = [
        "1. Qual é a sua percepção sobre a sua postura e o seu tom de comunicação com a sua equipe no dia a dia?",
        "2. Foi relatado um comportamento específico em [DATA_FATO]. O que você tem a declarar sobre este evento?",
        "3. Você possui mensagens, e-mails ou testemunhas que possam esclarecer o contexto dessa situação?",
        "4. Há algo na sua rotina laboral ou na dinâmica do setor que esteja gerando conflitos interpessoais?"
    ];
} else {
    $papel_titulo = "Depoimento de Vítima ou Testemunha de Assédio";
    $rotulo_depoente = "Depoente";
    $template_nome = "DQ_1145_TEMPLATE.docx";
    $perguntas_padrao = [
        "1. Descreva os fatos relatados com detalhes:",
        "2. Indique testemunhas presentes no momento:",
        "3. Apresente provas ou documentos anexos:",
        "4. Descreva o impacto da situação no ambiente de trabalho:"
    ];
}

// 3. Tabela de rascunhos no Banco de Dados
$pdo->exec("CREATE TABLE IF NOT EXISTS tratativas_rascunhos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    denuncia_id INT NOT NULL,
    doc_tipo VARCHAR(50) NOT NULL,
    dados_json LONGTEXT NOT NULL,
    atualizado_em DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY idx_denuncia_doc (denuncia_id, doc_tipo)
)");

// 4. Carrega rascunho existente
$stmt_r = $pdo->prepare("SELECT dados_json FROM tratativas_rascunhos WHERE denuncia_id = :d_id AND doc_tipo = :doc");
$stmt_r->execute([':d_id' => $id_denuncia, ':doc' => $doc_tipo]);
$rascunho_existente = $stmt_r->fetchColumn();

$dados = [
    'unidade'           => $denuncia['unidade'] ?? 'U1',
    'num_processo'      => sprintf("%03d/%s", $id_denuncia, date('Y')),
    'data'              => date('d/m/Y'),
    'hora'              => date('H:i'),
    'investigador'      => $_SESSION['usuario_nome'] ?? 'admin',
    'responsavel'       => $_SESSION['usuario_nome'] ?? 'admin',
    'nome_depoente'     => '',
    'cargo_setor'       => '',
    'matricula'         => '',
    'data_enc'          => date('d/m/Y'),
    'data_fato'         => '',
    'pergunta_1'        => '',
    'pergunta_2'        => '',
    'pergunta_3'        => '',
    'pergunta_4'        => '',
    // Itens específicos do Checklist RQ 1144
    'f1_protocolo'      => 'SIM',
    'f1_conflito'       => 'NAO',
    'f1_juridico'       => 'NAO',
    'f1_classificacao'  => 'SIM',
    'f2_oitiva_vitima'  => 'SIM',
    'f2_evidencias'     => 'SIM',
    'f2_medida_protecao'=> 'NAO',
    'f3_oitiva_testem'  => 'SIM',
    'f3_confidenc'      => 'SIM',
    'f3_cipaa'          => 'SIM',
    'f3_oitiva_denunc'  => 'SIM',
    'f3_preservacao'    => 'SIM',
    'f4_relatorio'      => 'SIM',
    'f5_juridico_envio' => 'SIM',
    'f6_feedback'       => 'SIM',
    // Itens específicos do Relatório Conclusivo RQ 1145
    'data_emissao'      => date('d/m/Y'),
    'denunciante'       => '',
    'rq1145_denunciado' => '',
    'protocolo'         => '',
    'data_denuncia'     => '',
    'sintese'           => '',
    'dt_instr_ini'      => '',
    'dt_instr_fim'      => '',
    'dt_oitiva_vit'     => '',
    'test1_inic'        => '',
    'test2_inic'        => '',
    'provas'            => '',
    'dt_oitiva_den'     => '',
    'defesa_den'        => '',
    'comprovada'        => 'SIM',      // SIM | NAO | PARCIAL
    'habitualidade'     => 'NAO',      // SIM | NAO
    'enq_moral'         => 'NAO',
    'enq_sexual'        => 'NAO',
    'enq_conflito'      => 'NAO',
    'enq_outros'        => 'NAO',
    'enq_outros_txt'    => '',
    'justificativa'     => '',
    'penalidade'        => 'ADVERT',   // ADVERT | SUSP | JUSTA_CAUSA | ARQUIV
    'susp_dias'         => '',
    'sup_remanej'       => 'NAO',
    'sup_psico'         => 'NAO',
    'jur_decisao'       => 'HOMOLOG',  // HOMOLOG | DIVERG
    'jur_diverg_txt'    => ''
];

if ($rascunho_existente) {
    $dados_salvos = json_decode($rascunho_existente, true);
    if (is_array($dados_salvos)) {
        $dados = array_merge($dados, $dados_salvos);
    }
}

// 5. Salvar / Exportar Word
$mensagem_sucesso = "";
$mensagem_erro = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        if (isset($_POST['autosave'])) {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(403);
            echo json_encode(['ok' => false, 'erro' => 'Sessão expirada. Recarregue a página.']);
            exit();
        }
        die("Erro de Segurança: Requisição CSRF inválida ou expirada. Recarregue a página.");
    }

    foreach ($dados as $key => $val) {
        if (isset($_POST[$key])) {
            $dados[$key] = $_POST[$key];
        }
    }

    $json_dados = json_encode($dados, JSON_UNESCAPED_UNICODE);
    $stmt_save = $pdo->prepare("INSERT INTO tratativas_rascunhos (denuncia_id, doc_tipo, dados_json)
        VALUES (:d_id, :doc, :json)
        ON DUPLICATE KEY UPDATE dados_json = :json");
    $stmt_save->execute([
        ':d_id' => $id_denuncia,
        ':doc'  => $doc_tipo,
        ':json' => $json_dados
    ]);

    // ---------------------------------------------------------------------
    // AUTOSAVE (AJAX): usado pelo JS para salvar em segundo plano a cada
    // pausa de digitação. Responde só um JSON e encerra aqui — não roda a
    // exportação de Word nem renderiza a página de novo.
    // ---------------------------------------------------------------------
    if (isset($_POST['autosave'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'hora' => date('H:i:s')]);
        exit();
    }

    $mensagem_sucesso = "Dados salvos com sucesso!";

    if (isset($_POST['acao']) && $_POST['acao'] === 'exportar_word') {
        $template_file = __DIR__ . '/' . $template_nome;

        // Garante que o template seja um arquivo .docx válido
        if (strtolower(pathinfo($template_file, PATHINFO_EXTENSION)) !== 'docx') {
            $template_file = $template_file . '.docx';
        }

        // Verifica se o arquivo template existe
        if (!file_exists($template_file)) {
            // Tenta usar o template padrão DQ_1145 se o específico não existir
            $default_template = __DIR__ . '/DQ_1145_TEMPLATE.docx';
            if (file_exists($default_template)) {
                $template_file = $default_template;
            } else {
                error_log("Template não encontrado: " . $template_file);
                $mensagem_erro = "ERRO: Modelo de documento não encontrado. Contate o suporte técnico.";
            }
        }

        // Verifica se o PHPWord está carregado
        if (!$phpword_loaded) {
            error_log("Falha ao carregar PHPWord: " . $phpword_error);
            $mensagem_erro = "ERRO: Biblioteca de geração de documentos indisponível. Contate o suporte técnico.";
        }

// -----------------------------------------------------------------------------
// HELPER: Repara marcadores [COLCHETE] que o Word "quebrou" em pedaços de XML
// (autocorreção/formatação faz o Word fatiar o texto internamente, mesmo que
// visualmente continue igual — isso impede o PHPWord de encontrar o marcador
// inteiro). Aplica a mesma técnica que o PHPWord já usa para o formato ${...},
// só que para o formato [...] usado nestes templates.
// -----------------------------------------------------------------------------
function repararMacrosColchetes($caminhoOriginal) {
    $tmp = tempnam(sys_get_temp_dir(), 'tpl_') . '.docx';
    copy($caminhoOriginal, $tmp);

    $zip = new \ZipArchive();
    if ($zip->open($tmp) === true) {
        $partes = ['word/document.xml', 'word/header1.xml', 'word/header2.xml', 'word/header3.xml',
                   'word/footer1.xml', 'word/footer2.xml', 'word/footer3.xml'];
        foreach ($partes as $parte) {
            $conteudo = $zip->getFromName($parte);
            if ($conteudo === false) continue;
            $corrigido = preg_replace_callback('/\[[^\[\]]*\]/su', function ($m) {
                return strip_tags($m[0]);
            }, $conteudo);
            $zip->deleteName($parte);
            $zip->addFromString($parte, $corrigido);
        }
        $zip->close();
    }
    return $tmp;
}

        // Verifica se a classe TemplateProcessor está disponível
        if ($phpword_loaded && class_exists('\PhpOffice\PhpWord\TemplateProcessor')) {
            try {
                $template_file_reparado = repararMacrosColchetes($template_file);
                $templateProcessor = new \PhpOffice\PhpWord\TemplateProcessor($template_file_reparado);
                // O template usa colchetes [MARCADOR] como delimitador, não o padrão ${MARCADOR} do PHPWord
                $templateProcessor->setMacroOpeningChars('[');
                $templateProcessor->setMacroClosingChars(']');

                $cargo_setor_partes = explode('-', $dados['cargo_setor'], 2);
                $cargo_valor = trim($cargo_setor_partes[0] ?? $dados['cargo_setor']);
                $setor_valor = trim($cargo_setor_partes[1] ?? $dados['cargo_setor']);

                // SUBSTITUIÇÕES EXCLUSIVAS PARA MARCADORES COM COLCHETES [...]
                // (tags conferidas diretamente nos 4 arquivos .docx reais enviados)
                $templateProcessor->setValue('PROCESSO', $dados['num_processo']);
                $templateProcessor->setValue('DATA', $dados['data']);
                $templateProcessor->setValue('HORA', $dados['hora']);
                $templateProcessor->setValue('INVESTIGADOR', $dados['investigador']);
                $templateProcessor->setValue('RESPONSAVEL', $dados['responsavel']);
                $templateProcessor->setValue('DEPOENTE', $dados['nome_depoente']);
                if (!$is_rq1145) {
                    $templateProcessor->setValue('DENUNCIADO', $dados['nome_depoente']);
                }
                $templateProcessor->setValue('CARGO', $cargo_valor);
                $templateProcessor->setValue('SETOR', $setor_valor);
                $templateProcessor->setValue('DATA_ENC', $dados['data_enc']);
                $templateProcessor->setValue('DATA_FATO', $dados['data_fato']); // usado só no DQ_1149

                // Respostas R1 a R4 (nenhum template tem [R5])
                $templateProcessor->setValue('R1', $dados['pergunta_1']);
                $templateProcessor->setValue('R2', $dados['pergunta_2']);
                $templateProcessor->setValue('R3', $dados['pergunta_3']);
                $templateProcessor->setValue('R4', $dados['pergunta_4']);

                // Substituição da UNIDADE: tags literais [PE] [AL] [CE] [BA] no template
                $unidades_checklist = ['U3', 'U1', 'U2', 'U4'];
                foreach ($unidades_checklist as $uf) {
                    $templateProcessor->setValue($uf, ($dados['unidade'] === $uf) ? 'X' : '');
                }

                // Substituição do Checklist RQ 1144: o .docx usa tags [SIM_1]/[NAO_1] ... [SIM_15]/[NAO_15]
                // (inseridas nas células vazias de cada linha SIM/NÃO), na MESMA ordem em que os
                // itens aparecem no formulário/Fases 1 a 6.
                $ordem_checklist = [
                    'f1_protocolo', 'f1_conflito', 'f1_juridico', 'f1_classificacao',
                    'f2_oitiva_vitima', 'f2_evidencias', 'f2_medida_protecao',
                    'f3_oitiva_testem', 'f3_confidenc', 'f3_cipaa',
                    'f3_oitiva_denunc', 'f3_preservacao',
                    'f4_relatorio', 'f5_juridico_envio', 'f6_feedback'
                ];
                $n = 1;
                foreach ($ordem_checklist as $key) {
                    $valor = $dados[$key] ?? 'NAO';
                    $templateProcessor->setValue('SIM_' . $n, ($valor === 'SIM') ? 'X' : '');
                    $templateProcessor->setValue('NAO_' . $n, ($valor === 'NAO') ? 'X' : '');
                    $n++;
                }

                // Substituições exclusivas do RQ 1145 (Relatório Conclusivo)
                if ($is_rq1145) {
                    $templateProcessor->setValue('DATA_EMISSAO', $dados['data_emissao']);
                    $templateProcessor->setValue('DENUNCIANTE', $dados['denunciante']);
                    $templateProcessor->setValue('DENUNCIADO', $dados['rq1145_denunciado']);
                    $templateProcessor->setValue('PROTOCOLO', $dados['protocolo']);
                    $templateProcessor->setValue('DATA_DENUNCIA', $dados['data_denuncia']);
                    $templateProcessor->setValue('SINTESE', $dados['sintese']);
                    $templateProcessor->setValue('DT_INSTR_INI', $dados['dt_instr_ini']);
                    $templateProcessor->setValue('DT_INSTR_FIM', $dados['dt_instr_fim']);
                    $templateProcessor->setValue('DT_OITIVA_VIT', $dados['dt_oitiva_vit']);
                    $templateProcessor->setValue('TEST1_INIC', $dados['test1_inic']);
                    $templateProcessor->setValue('TEST2_INIC', $dados['test2_inic']);
                    $templateProcessor->setValue('PROVAS', $dados['provas']);
                    $templateProcessor->setValue('DT_OITIVA_DEN', $dados['dt_oitiva_den']);
                    $templateProcessor->setValue('DEFESA_DEN', $dados['defesa_den']);
                    $templateProcessor->setValue('JUSTIFICATIVA', $dados['justificativa']);
                    $templateProcessor->setValue('SUSP_DIAS', $dados['susp_dias']);
                    $templateProcessor->setValue('ENQ_OUTROS_TXT', $dados['enq_outros_txt']);
                    $templateProcessor->setValue('JUR_DIVERG_TXT', $dados['jur_diverg_txt']);

                    // Conduta restou comprovada? (SIM / NÃO / PARCIALMENTE - escolha única)
                    $templateProcessor->setValue('COMP_SIM', ($dados['comprovada'] === 'SIM') ? 'X' : '');
                    $templateProcessor->setValue('COMP_NAO', ($dados['comprovada'] === 'NAO') ? 'X' : '');
                    $templateProcessor->setValue('COMP_PARCIAL', ($dados['comprovada'] === 'PARCIAL') ? 'X' : '');

                    // Houve habitualidade? (SIM / NÃO)
                    $templateProcessor->setValue('HAB_SIM', ($dados['habitualidade'] === 'SIM') ? 'X' : '');
                    $templateProcessor->setValue('HAB_NAO', ($dados['habitualidade'] === 'NAO') ? 'X' : '');

                    // Enquadramento (múltipla escolha)
                    $templateProcessor->setValue('ENQ_MORAL', ($dados['enq_moral'] === 'SIM') ? 'X' : '');
                    $templateProcessor->setValue('ENQ_SEXUAL', ($dados['enq_sexual'] === 'SIM') ? 'X' : '');
                    $templateProcessor->setValue('ENQ_CONFLITO', ($dados['enq_conflito'] === 'SIM') ? 'X' : '');
                    $templateProcessor->setValue('ENQ_OUTROS', ($dados['enq_outros'] === 'SIM') ? 'X' : '');

                    // Penalidade recomendada (escolha única)
                    $templateProcessor->setValue('PEN_ADVERT', ($dados['penalidade'] === 'ADVERT') ? 'X' : '');
                    $templateProcessor->setValue('PEN_SUSP', ($dados['penalidade'] === 'SUSP') ? 'X' : '');
                    $templateProcessor->setValue('PEN_JUSTA_CAUSA', ($dados['penalidade'] === 'JUSTA_CAUSA') ? 'X' : '');
                    $templateProcessor->setValue('PEN_ARQUIV', ($dados['penalidade'] === 'ARQUIV') ? 'X' : '');

                    // Ações de suporte à vítima (múltipla escolha)
                    $templateProcessor->setValue('SUP_REMANEJ', ($dados['sup_remanej'] === 'SIM') ? 'X' : '');
                    $templateProcessor->setValue('SUP_PSICO', ($dados['sup_psico'] === 'SIM') ? 'X' : '');

                    // Decisão do Jurídico (escolha única)
                    $templateProcessor->setValue('JUR_HOMOLOG', ($dados['jur_decisao'] === 'HOMOLOG') ? 'X' : '');
                    $templateProcessor->setValue('JUR_DIVERG', ($dados['jur_decisao'] === 'DIVERG') ? 'X' : '');
                }

                $filename = strtoupper(str_replace('_', '', $doc_tipo)) . "_Proc_" . $id_denuncia . ".docx";

                // Força download no navegador
                header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                header('Cache-Control: max-age=0');
                header('Pragma: public');
                header('Expires: 0');

                $templateProcessor->saveAs('php://output');
                if (isset($template_file_reparado) && file_exists($template_file_reparado)) {
                    @unlink($template_file_reparado);
                }
                exit();

            } catch (Exception $e) {
                if (isset($template_file_reparado) && file_exists($template_file_reparado)) {
                    @unlink($template_file_reparado);
                }
                error_log("Erro ao gerar documento Word (template: {$template_file}): " . $e->getMessage());
                $mensagem_erro = "ERRO ao processar o documento Word. Contate o suporte técnico.";
            }
        } else {
            $mensagem_erro = $mensagem_erro ?: "Dados salvos! Modelo Word não encontrado. Contate o suporte técnico.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SISTEMA - <?= htmlspecialchars($papel_titulo) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-body: #0a0f0c;
            --bg-body-2: #0b1310;
            --card-bg: #10171280;
            --card-border: #ffffff14;
            --card-border-strong: #22c55e33;
            --input-bg: #0b120db3;
            --input-border: #ffffff1c;
            --input-border-focus: #22c55e;
            --txt-p: #f3f4f6;
            --txt-s: #8b968f;
            --txt-muted: #5b665f;
            --accent-green: #22c55e;
            --accent-green-soft: #22c55e1f;
            --accent-green-dim: #16a34a;
            --danger: #ef4444;
            --radius-lg: 16px;
            --radius-md: 10px;
            --radius-sm: 7px;
            --shadow-card: 0 1px 0 #ffffff08 inset, 0 8px 24px -12px #00000080;
        }

        * { box-sizing: border-box; }

        body {
            font-family: 'Inter', -apple-system, sans-serif;
            background:
                radial-gradient(1200px 500px at 15% -10%, #0f2416 0%, transparent 60%),
                radial-gradient(900px 500px at 100% 0%, #0d1a13 0%, transparent 55%),
                var(--bg-body);
            background-attachment: fixed;
            color: var(--txt-p);
            margin: 0;
            padding: 32px 20px 80px;
            display: flex;
            justify-content: center;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }
        .container { width: 100%; max-width: 980px; display: flex; flex-direction: column; gap: 18px; }

        /* ---------- HEADER ---------- */
        .top-header {
            display: flex; justify-content: space-between; align-items: center;
            background: linear-gradient(180deg, #101d15 0%, #0c1610 100%);
            border: 1px solid var(--card-border-strong);
            padding: 18px 26px; border-radius: var(--radius-lg);
            box-shadow: var(--shadow-card);
        }
        .logo-area { display: flex; align-items: center; gap: 14px; }
        .logo-area img { height: 46px; width: auto; }
        .logo-area h1 { margin: 0; font-size: 15px; color: var(--accent-green); font-weight: 800; letter-spacing: 0.04em; text-transform: uppercase; }
        .logo-area p { margin: 4px 0 0 0; font-size: 13px; color: var(--txt-s); font-weight: 500; }
        .btn-voltar {
            background: var(--accent-green-soft); color: var(--accent-green);
            border: 1px solid var(--card-border-strong);
            padding: 10px 18px; border-radius: var(--radius-md);
            text-decoration: none; font-weight: 700; font-size: 13px;
            transition: 0.2s ease;
        }
        .btn-voltar:hover { background: var(--accent-green); color: #06120a; }

        .autosave-status {
            display: flex; align-items: center; gap: 7px;
            font-size: 12px; font-weight: 600; color: var(--txt-muted);
            margin-right: 6px; white-space: nowrap;
        }
        .autosave-status .dot {
            width: 7px; height: 7px; border-radius: 50%;
            background: var(--txt-muted); flex-shrink: 0;
            transition: background 0.2s ease;
        }
        .autosave-status.saving .dot { background: #fbbf24; animation: pulse-dot 0.9s infinite ease-in-out; }
        .autosave-status.saving { color: #fbbf24; }
        .autosave-status.saved .dot { background: var(--accent-green); }
        .autosave-status.saved { color: var(--accent-green); }
        .autosave-status.error .dot { background: var(--danger); }
        .autosave-status.error { color: #f87171; }
        @keyframes pulse-dot { 0%, 100% { opacity: 1; } 50% { opacity: 0.35; } }

        /* ---------- CARDS ---------- */
        .card-box {
            background: var(--card-bg);
            backdrop-filter: blur(6px);
            border: 1px solid var(--card-border);
            border-radius: var(--radius-lg);
            padding: 26px 28px;
            position: relative;
            box-shadow: var(--shadow-card);
        }
        .card-header-badge {
            position: absolute; top: 22px; right: 26px;
            font-size: 10px; font-weight: 700; color: var(--txt-muted);
            letter-spacing: 0.08em; text-transform: uppercase;
            background: #ffffff0a; padding: 4px 9px; border-radius: 20px;
            border: 1px solid var(--input-border);
        }
        .card-title {
            margin: 0 0 22px 0; padding-bottom: 14px;
            border-bottom: 1px solid var(--input-border);
            font-size: 15px; color: var(--txt-p); font-weight: 700;
            display: flex; align-items: center; gap: 10px;
            letter-spacing: 0.01em;
        }
        .card-title::before {
            content: ""; width: 4px; height: 16px; border-radius: 3px;
            background: var(--accent-green); display: inline-block;
        }

        /* ---------- FORM GRID ---------- */
        .grid-4 { display: grid; grid-template-columns: 0.8fr 1.3fr 1fr 1.3fr; gap: 18px; margin-bottom: 18px; }
        .grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 18px; }
        .form-group { display: flex; flex-direction: column; gap: 7px; }
        .form-group label {
            font-size: 12.5px; font-weight: 600; color: var(--txt-s);
            letter-spacing: 0.01em;
        }
        .form-control {
            background: var(--input-bg); border: 1px solid var(--input-border);
            color: var(--txt-p); padding: 11px 13px; border-radius: var(--radius-sm);
            font-size: 13.5px; font-family: inherit; outline: none;
            transition: border-color 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
            width: 100%;
        }
        .form-control::placeholder { color: var(--txt-muted); }
        .form-control:focus {
            border-color: var(--input-border-focus);
            box-shadow: 0 0 0 3px var(--accent-green-soft);
            background: #0d1610;
        }
        textarea.form-control { resize: vertical; min-height: 90px; font-family: inherit; line-height: 1.55; }
        select.form-control { cursor: pointer; appearance: none; -webkit-appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath fill='%238b968f' d='M1 1l5 5 5-5'/%3E%3C/svg%3E");
            background-repeat: no-repeat; background-position: right 13px center; padding-right: 34px;
        }

        /* ---------- BANNER SIGILO ---------- */
        .banner-sigilo {
            background: var(--accent-green-soft); border: 1px solid var(--card-border-strong);
            border-radius: var(--radius-md); padding: 16px 18px;
            color: #86efac; font-size: 12.5px; line-height: 1.6; font-weight: 500;
            margin-bottom: 4px;
        }

        .pergunta-item { margin-bottom: 22px; }
        .pergunta-item:last-child { margin-bottom: 0; }
        .pergunta-item label { display: block; font-size: 13.5px; font-weight: 600; color: var(--txt-p); margin-bottom: 9px; line-height: 1.45; }

        /* ---------- CHECKLIST / TOGGLES ---------- */
        .fase-section { margin-top: 18px; border-top: 1px solid var(--input-border); padding-top: 18px; }
        .fase-title { font-size: 13px; color: var(--accent-green); font-weight: 700; margin-bottom: 14px; text-transform: uppercase; letter-spacing: 0.06em; }

        .check-item {
            display: flex; justify-content: space-between; align-items: center; gap: 16px;
            background: var(--input-bg); padding: 13px 18px; border-radius: var(--radius-md);
            margin-bottom: 8px; border: 1px solid var(--input-border);
            transition: border-color 0.15s ease;
        }
        .check-item:hover { border-color: #ffffff2a; }
        .check-item:last-child { margin-bottom: 0; }
        .check-label { font-size: 13px; color: var(--txt-p); max-width: 65%; line-height: 1.4; }

        .toggle-group { display: flex; gap: 6px; flex-shrink: 0; background: #00000030; padding: 4px; border-radius: 999px; border: 1px solid var(--input-border); }
        .toggle-group label {
            font-size: 11.5px; font-weight: 700; cursor: pointer;
            display: flex; align-items: center; gap: 5px;
            color: var(--txt-s); padding: 6px 13px; border-radius: 999px;
            transition: 0.15s ease; user-select: none;
        }
        .toggle-group input[type="radio"] { accent-color: var(--accent-green); margin: 0; cursor: pointer; }
        .toggle-group label:has(input:checked) { background: var(--accent-green); color: #06120a; }
        .toggle-group .form-control { border-radius: 999px; padding: 6px 12px; font-size: 12px; }

        /* ---------- ACTIONS ---------- */
        .actions-bar { display: flex; justify-content: flex-end; gap: 12px; margin-top: 4px; }
        .btn-exportar {
            border: none; padding: 13px 24px; border-radius: var(--radius-md);
            font-weight: 700; cursor: pointer; font-size: 13.5px;
            transition: transform 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
            display: inline-flex; align-items: center; gap: 8px;
        }
        .btn-exportar { background: var(--accent-green); color: #06120a; box-shadow: 0 6px 18px -6px #22c55e55; }
        .btn-exportar:hover { background: #16d162; transform: translateY(-1px); box-shadow: 0 10px 22px -6px #22c55e70; }
        .btn-exportar:active { transform: translateY(0); }

        .alert-sucesso, .alert-erro {
            padding: 13px 16px; border-radius: var(--radius-md); font-size: 13px;
            font-weight: 500; display: flex; align-items: center; gap: 8px;
        }
        .alert-sucesso { background: #16a34a1f; border: 1px solid #22c55e4d; color: #4ade80; }
        .alert-erro { background: #ef44441f; border: 1px solid #ef444450; color: #f87171; }

        @media (max-width: 720px) {
            body { padding: 16px 12px 60px; }
            .grid-4, .grid-3 { grid-template-columns: 1fr; }
            .card-box { padding: 20px 18px; }
            .top-header { flex-direction: column; align-items: flex-start; gap: 14px; }
            .logo-area img { height: 38px; }
            .check-item { flex-direction: column; align-items: flex-start; gap: 10px; }
            .check-label { max-width: 100%; }
            .toggle-group { flex-wrap: wrap; }
            .actions-bar { flex-direction: column-reverse; }
            .btn-exportar { width: 100%; justify-content: center; }
            #autosaveStatus { justify-content: flex-start !important; }
        }
    </style>
</head>
<body>

<div class="container">

    <div class="top-header">
        <div class="logo-area">
            <img src="assets/logo-placeholder.svg" alt="Logo" onerror="this.style.display='none'">
            <div>
                <h1><?= $is_rq1144 ? 'REGISTRO DA QUALIDADE - RQ 1144' : 'TERMO DE ACOLHIMENTO E OITIVA' ?></h1>
                <p><?= htmlspecialchars($papel_titulo) ?></p>
            </div>
        </div>
        <a href="admin.php" class="btn-voltar">Voltar ao Painel</a>
    </div>

    <div id="autosaveStatus" class="autosave-status" style="justify-content: flex-end; padding: 0 4px;">
        <span class="dot"></span>
        <span class="txt">Alterações são salvas automaticamente</span>
    </div>

    <?php if (!empty($mensagem_erro)): ?>
        <div class="alert-erro">❌ <?= htmlspecialchars($mensagem_erro) ?></div>
    <?php endif; ?>

    <?php if (!empty($mensagem_sucesso)): ?>
        <div class="alert-sucesso">✅ <?= htmlspecialchars($mensagem_sucesso) ?></div>
    <?php endif; ?>

    <form method="POST" action="">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

        <?php if ($is_rq1145): ?>
        <!-- CARD 1 (RQ 1145): IDENTIFICAÇÃO DAS PARTES -->
        <div class="card-box">
            <span class="card-header-badge"><?= strtoupper(htmlspecialchars($doc_tipo)) ?></span>
            <div class="card-title">Identificação do Processo #<?= $id_denuncia ?></div>

            <div class="grid-4">
                <div class="form-group">
                    <label>Unidade</label>
                    <select name="unidade" class="form-control">
                        <option value="U1" <?= ($dados['unidade'] == 'U1' || $dados['unidade'] == 'Unidade 1') ? 'selected' : '' ?>>U1</option>
                        <option value="U2" <?= ($dados['unidade'] == 'U2' || $dados['unidade'] == 'Unidade 2') ? 'selected' : '' ?>>U2</option>
                        <option value="U3" <?= ($dados['unidade'] == 'U3' || $dados['unidade'] == 'Unidade 3') ? 'selected' : '' ?>>U3</option>
                        <option value="U4" <?= ($dados['unidade'] == 'U4' || $dados['unidade'] == 'Unidade 4') ? 'selected' : '' ?>>U4</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Nº Processo de Apuração</label>
                    <input type="text" name="num_processo" class="form-control" value="<?= htmlspecialchars($dados['num_processo']) ?>">
                </div>
                <div class="form-group">
                    <label>Data de Emissão</label>
                    <input type="text" name="data_emissao" class="form-control" value="<?= htmlspecialchars($dados['data_emissao']) ?>">
                </div>
                <div class="form-group">
                    <label>Investigador/Relator</label>
                    <input type="text" name="investigador" class="form-control" value="<?= htmlspecialchars($dados['investigador']) ?>">
                </div>
            </div>

            <div class="grid-3">
                <div class="form-group">
                    <label>Denunciante (Vítima)</label>
                    <input type="text" name="denunciante" class="form-control" placeholder="Nome completo" value="<?= htmlspecialchars($dados['denunciante']) ?>">
                </div>
                <div class="form-group">
                    <label>Denunciado (Acusado)</label>
                    <input type="text" name="rq1145_denunciado" class="form-control" placeholder="Nome completo" value="<?= htmlspecialchars($dados['rq1145_denunciado']) ?>">
                </div>
                <div class="form-group">
                    <label>Nº Protocolo</label>
                    <input type="text" name="protocolo" class="form-control" value="<?= htmlspecialchars($dados['protocolo']) ?>">
                </div>
            </div>
        </div>

        <!-- CARD RQ 1145: SÍNTESE DA DENÚNCIA -->
        <div class="card-box">
            <div class="card-title">📝 SÍNTESE DA DENÚNCIA (HISTÓRICO)</div>
            <div class="grid-3">
                <div class="form-group">
                    <label>Data da Denúncia</label>
                    <input type="text" name="data_denuncia" class="form-control" value="<?= htmlspecialchars($dados['data_denuncia']) ?>">
                </div>
            </div>
            <div class="pergunta-item">
                <label>Resumo dos fatos relatados na denúncia</label>
                <textarea name="sintese" class="form-control"><?= htmlspecialchars($dados['sintese']) ?></textarea>
            </div>
        </div>

        <!-- CARD RQ 1145: INSTRUÇÃO E PROVAS -->
        <div class="card-box">
            <div class="card-title">🔎 INSTRUÇÃO E PROVAS COLHIDAS</div>
            <div class="grid-3">
                <div class="form-group">
                    <label>Início da Instrução</label>
                    <input type="text" name="dt_instr_ini" class="form-control" value="<?= htmlspecialchars($dados['dt_instr_ini']) ?>">
                </div>
                <div class="form-group">
                    <label>Fim da Instrução</label>
                    <input type="text" name="dt_instr_fim" class="form-control" value="<?= htmlspecialchars($dados['dt_instr_fim']) ?>">
                </div>
                <div class="form-group">
                    <label>Data Oitiva da Vítima</label>
                    <input type="text" name="dt_oitiva_vit" class="form-control" value="<?= htmlspecialchars($dados['dt_oitiva_vit']) ?>">
                </div>
            </div>
            <div class="grid-3">
                <div class="form-group">
                    <label>Iniciais Testemunha 01</label>
                    <input type="text" name="test1_inic" class="form-control" placeholder="Ex: J.S." value="<?= htmlspecialchars($dados['test1_inic']) ?>">
                </div>
                <div class="form-group">
                    <label>Iniciais Testemunha 02</label>
                    <input type="text" name="test2_inic" class="form-control" placeholder="Ex: M.O." value="<?= htmlspecialchars($dados['test2_inic']) ?>">
                </div>
                <div class="form-group">
                    <label>Data Oitiva do Denunciado</label>
                    <input type="text" name="dt_oitiva_den" class="form-control" value="<?= htmlspecialchars($dados['dt_oitiva_den']) ?>">
                </div>
            </div>
            <div class="pergunta-item">
                <label>Provas materiais anexadas</label>
                <textarea name="provas" class="form-control"><?= htmlspecialchars($dados['provas']) ?></textarea>
            </div>
            <div class="pergunta-item">
                <label>Defesa apresentada pelo denunciado</label>
                <textarea name="defesa_den" class="form-control"><?= htmlspecialchars($dados['defesa_den']) ?></textarea>
            </div>
        </div>

        <!-- CARD RQ 1145: ANÁLISE TÉCNICA E MATERIALIDADE -->
        <div class="card-box">
            <div class="card-title">⚖️ ANÁLISE TÉCNICA E MATERIALIDADE</div>
            <div class="check-item">
                <span class="check-label">A conduta restou comprovada?</span>
                <div class="toggle-group">
                    <label><input type="radio" name="comprovada" value="SIM" <?= $dados['comprovada'] === 'SIM' ? 'checked' : '' ?>> SIM</label>
                    <label><input type="radio" name="comprovada" value="NAO" <?= $dados['comprovada'] === 'NAO' ? 'checked' : '' ?>> NÃO</label>
                    <label><input type="radio" name="comprovada" value="PARCIAL" <?= $dados['comprovada'] === 'PARCIAL' ? 'checked' : '' ?>> PARCIALMENTE</label>
                </div>
            </div>
            <div class="check-item">
                <span class="check-label">Houve habitualidade (repetição)?</span>
                <div class="toggle-group">
                    <label><input type="radio" name="habitualidade" value="SIM" <?= $dados['habitualidade'] === 'SIM' ? 'checked' : '' ?>> SIM</label>
                    <label><input type="radio" name="habitualidade" value="NAO" <?= $dados['habitualidade'] === 'NAO' ? 'checked' : '' ?>> NÃO</label>
                </div>
            </div>
            <div class="check-item">
                <span class="check-label">Enquadramento — Assédio Moral</span>
                <div class="toggle-group">
                    <label><input type="radio" name="enq_moral" value="SIM" <?= $dados['enq_moral'] === 'SIM' ? 'checked' : '' ?>> SIM</label>
                    <label><input type="radio" name="enq_moral" value="NAO" <?= $dados['enq_moral'] === 'NAO' ? 'checked' : '' ?>> NÃO</label>
                </div>
            </div>
            <div class="check-item">
                <span class="check-label">Enquadramento — Assédio Sexual</span>
                <div class="toggle-group">
                    <label><input type="radio" name="enq_sexual" value="SIM" <?= $dados['enq_sexual'] === 'SIM' ? 'checked' : '' ?>> SIM</label>
                    <label><input type="radio" name="enq_sexual" value="NAO" <?= $dados['enq_sexual'] === 'NAO' ? 'checked' : '' ?>> NÃO</label>
                </div>
            </div>
            <div class="check-item">
                <span class="check-label">Enquadramento — Conflito Interpessoal / Ruído de Comunicação</span>
                <div class="toggle-group">
                    <label><input type="radio" name="enq_conflito" value="SIM" <?= $dados['enq_conflito'] === 'SIM' ? 'checked' : '' ?>> SIM</label>
                    <label><input type="radio" name="enq_conflito" value="NAO" <?= $dados['enq_conflito'] === 'NAO' ? 'checked' : '' ?>> NÃO</label>
                </div>
            </div>
            <div class="check-item">
                <span class="check-label">Enquadramento — Outros</span>
                <div class="toggle-group">
                    <label><input type="radio" name="enq_outros" value="SIM" <?= $dados['enq_outros'] === 'SIM' ? 'checked' : '' ?>> SIM</label>
                    <label><input type="radio" name="enq_outros" value="NAO" <?= $dados['enq_outros'] === 'NAO' ? 'checked' : '' ?>> NÃO</label>
                </div>
            </div>
            <div class="form-group">
                <label>Descrição de "Outros" (se aplicável)</label>
                <input type="text" name="enq_outros_txt" class="form-control" value="<?= htmlspecialchars($dados['enq_outros_txt']) ?>">
            </div>
            <div class="pergunta-item">
                <label>Justificativa do Investigador</label>
                <textarea name="justificativa" class="form-control"><?= htmlspecialchars($dados['justificativa']) ?></textarea>
            </div>
        </div>

        <!-- CARD RQ 1145: PARECER FINAL E PENALIDADE -->
        <div class="card-box">
            <div class="card-title">📌 PARECER FINAL E RECOMENDAÇÃO DE PENALIDADE</div>
            <div class="check-item">
                <span class="check-label">Advertência Escrita</span>
                <div class="toggle-group">
                    <label><input type="radio" name="penalidade" value="ADVERT" <?= $dados['penalidade'] === 'ADVERT' ? 'checked' : '' ?>> Selecionar</label>
                </div>
            </div>
            <div class="check-item">
                <span class="check-label">Suspensão Disciplinar — dias:</span>
                <div class="toggle-group">
                    <label><input type="radio" name="penalidade" value="SUSP" <?= $dados['penalidade'] === 'SUSP' ? 'checked' : '' ?>> Selecionar</label>
                    <input type="text" name="susp_dias" class="form-control" style="width:80px" placeholder="dias" value="<?= htmlspecialchars($dados['susp_dias']) ?>">
                </div>
            </div>
            <div class="check-item">
                <span class="check-label">Rescisão por Justa Causa</span>
                <div class="toggle-group">
                    <label><input type="radio" name="penalidade" value="JUSTA_CAUSA" <?= $dados['penalidade'] === 'JUSTA_CAUSA' ? 'checked' : '' ?>> Selecionar</label>
                </div>
            </div>
            <div class="check-item">
                <span class="check-label">Arquivamento</span>
                <div class="toggle-group">
                    <label><input type="radio" name="penalidade" value="ARQUIV" <?= $dados['penalidade'] === 'ARQUIV' ? 'checked' : '' ?>> Selecionar</label>
                </div>
            </div>
            <div class="check-item">
                <span class="check-label">Suporte à vítima — Remanejamento de setor/escala</span>
                <div class="toggle-group">
                    <label><input type="radio" name="sup_remanej" value="SIM" <?= $dados['sup_remanej'] === 'SIM' ? 'checked' : '' ?>> SIM</label>
                    <label><input type="radio" name="sup_remanej" value="NAO" <?= $dados['sup_remanej'] === 'NAO' ? 'checked' : '' ?>> NÃO</label>
                </div>
            </div>
            <div class="check-item">
                <span class="check-label">Suporte à vítima — Apoio psicológico</span>
                <div class="toggle-group">
                    <label><input type="radio" name="sup_psico" value="SIM" <?= $dados['sup_psico'] === 'SIM' ? 'checked' : '' ?>> SIM</label>
                    <label><input type="radio" name="sup_psico" value="NAO" <?= $dados['sup_psico'] === 'NAO' ? 'checked' : '' ?>> NÃO</label>
                </div>
            </div>
        </div>

        <!-- CARD RQ 1145: HOMOLOGAÇÃO JURÍDICA -->
        <div class="card-box">
            <div class="card-title">🏛️ HOMOLOGAÇÃO E ENCERRAMENTO (PARECER JURÍDICO)</div>
            <div class="check-item">
                <span class="check-label">Homologado — acatada a recomendação do RH</span>
                <div class="toggle-group">
                    <label><input type="radio" name="jur_decisao" value="HOMOLOG" <?= $dados['jur_decisao'] === 'HOMOLOG' ? 'checked' : '' ?>> Selecionar</label>
                </div>
            </div>
            <div class="check-item">
                <span class="check-label">Divergente — outra penalidade</span>
                <div class="toggle-group">
                    <label><input type="radio" name="jur_decisao" value="DIVERG" <?= $dados['jur_decisao'] === 'DIVERG' ? 'checked' : '' ?>> Selecionar</label>
                    <input type="text" name="jur_diverg_txt" class="form-control" placeholder="penalidade divergente" value="<?= htmlspecialchars($dados['jur_diverg_txt']) ?>">
                </div>
            </div>
        </div>

        <?php else: ?>
        <!-- CARD 1: IDENTIFICAÇÃO -->
        <div class="card-box">
            <span class="card-header-badge"><?= strtoupper(htmlspecialchars($doc_tipo)) ?></span>
            <div class="card-title">Identificação do Processo #<?= $id_denuncia ?></div>

            <div class="grid-4">
                <div class="form-group">
                    <label>Unidade</label>
                    <select name="unidade" class="form-control">
                        <option value="U1" <?= ($dados['unidade'] == 'U1' || $dados['unidade'] == 'Unidade 1') ? 'selected' : '' ?>>U1</option>
                        <option value="U2" <?= ($dados['unidade'] == 'U2' || $dados['unidade'] == 'Unidade 2') ? 'selected' : '' ?>>U2</option>
                        <option value="U3" <?= ($dados['unidade'] == 'U3' || $dados['unidade'] == 'Unidade 3') ? 'selected' : '' ?>>U3</option>
                        <option value="U4" <?= ($dados['unidade'] == 'U4' || $dados['unidade'] == 'Unidade 4') ? 'selected' : '' ?>>U4</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Nº Processo de Apuração</label>
                    <input type="text" name="num_processo" class="form-control" value="<?= htmlspecialchars($dados['num_processo']) ?>">
                </div>
                <div class="form-group">
                    <label>Data</label>
                    <input type="text" name="data" class="form-control" value="<?= htmlspecialchars($dados['data']) ?>">
                </div>
                <div class="form-group">
                    <label>Hora</label>
                    <input type="text" name="hora" class="form-control" value="<?= htmlspecialchars($dados['hora']) ?>">
                </div>
            </div>

            <div class="grid-3">
                <div class="form-group">
                    <label><?= $is_rq1144 ? 'Responsável' : 'Investigador' ?></label>
                    <input type="text" name="<?= $is_rq1144 ? 'responsavel' : 'investigador' ?>" class="form-control" value="<?= htmlspecialchars($is_rq1144 ? $dados['responsavel'] : $dados['investigador']) ?>">
                </div>
                <?php if (!$is_rq1144): ?>
                <div class="form-group">
                    <label>Nome do Depoente (<?= $rotulo_depoente ?>)</label>
                    <input type="text" name="nome_depoente" class="form-control" placeholder="Nome completo" value="<?= htmlspecialchars($dados['nome_depoente']) ?>">
                </div>
                <?php endif; ?>
                <div class="form-group">
                    <label>Cargo / Setor</label>
                    <input type="text" name="cargo_setor" class="form-control" placeholder="Ex: Operador - Logística" value="<?= htmlspecialchars($dados['cargo_setor']) ?>">
                </div>
                <?php if ($is_rq1144): ?>
                <div class="form-group">
                    <label>Data de Encerramento</label>
                    <input type="text" name="data_enc" class="form-control" value="<?= htmlspecialchars($dados['data_enc']) ?>">
                </div>
                <?php endif; ?>
            </div>

            <?php if ($doc_tipo === 'dq1149_denunciado' || $doc_tipo === 'dq1149'): ?>
            <div class="grid-3">
                <div class="form-group">
                    <label>Data do Fato relatado</label>
                    <input type="text" name="data_fato" class="form-control" placeholder="Ex: 10/07/2026" value="<?= htmlspecialchars($dados['data_fato']) ?>">
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (!$is_rq1144 && !$is_rq1145): ?>
            <!-- CARD EXCLUSIVO: PERGUNTAS E OITIVA (DQ 1145 / DQ 1149) -->
            <div class="banner-sigilo">
                DECLARAÇÃO DE SIGILO E PROTEÇÃO: O(A) depoente fica ciente de que as informações aqui tratadas são estritamente confidenciais. A empresa garante que nenhuma retaliação será tolerada em decorrência deste depoimento.
            </div>

            <div class="card-box">
                <div class="card-title">🗣️ ROTEIRO DE PERGUNTAS DIRECIONADAS</div>

                <?php for ($i = 1; $i <= 4; $i++): ?>
                    <div class="pergunta-item">
                        <label><?= htmlspecialchars($perguntas_padrao[$i - 1]) ?></label>
                        <textarea name="pergunta_<?= $i ?>" class="form-control"><?= htmlspecialchars($dados['pergunta_' . $i]) ?></textarea>
                    </div>
                <?php endfor; ?>
            </div>
        <?php endif; ?>

        <!-- BOTÕES DE AÇÃO -->
        <div class="actions-bar">
            <button type="submit" name="acao" value="exportar_word" class="btn-exportar">📄 Salvar e Gerar Word (.DOCX)</button>
        </div>

    </form>

</div>


<script>
    // ---------------------------------------------------------------------
    // AUTOSAVE: salva o formulário em segundo plano pouco depois de cada
    // letra digitada/apagada (com um pequeno atraso para não disparar uma
    // requisição a cada tecla e sobrecarregar o servidor).
    // ---------------------------------------------------------------------
    (function () {
        const form = document.querySelector('form[method="POST"]');
        const statusEl = document.getElementById('autosaveStatus');
        if (!form || !statusEl) return;

        const statusTxt = statusEl.querySelector('.txt');
        let debounceTimer = null;
        let inFlight = false;
        let pendingResave = false;
        const DELAY_MS = 600;

        function setStatus(state, text) {
            statusEl.classList.remove('saving', 'saved', 'error');
            if (state) statusEl.classList.add(state);
            statusTxt.textContent = text;
        }

        function enviarAutosave() {
            if (inFlight) { pendingResave = true; return; }
            inFlight = true;
            setStatus('saving', 'Salvando...');

            const dados = new FormData(form);
            dados.set('autosave', '1');
            dados.delete('acao'); // autosave nunca deve disparar exportação de Word

            fetch(window.location.href, {
                method: 'POST',
                body: dados,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(res => { if (!res.ok) throw new Error('HTTP ' + res.status); return res.json(); })
                .then(json => {
                    if (json && json.ok) {
                        setStatus('saved', 'Salvo automaticamente às ' + json.hora);
                    } else {
                        setStatus('error', 'Não foi possível salvar automaticamente');
                    }
                })
                .catch(() => setStatus('error', 'Sem conexão — tentando novamente...'))
                .finally(() => {
                    inFlight = false;
                    if (pendingResave) { pendingResave = false; enviarAutosave(); }
                });
        }

        function agendarAutosave() {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(enviarAutosave, DELAY_MS);
        }

        // Campos de texto / área de texto: salva a cada letra digitada ou apagada
        form.querySelectorAll('input[type="text"], input[type="date"], input[type="time"], textarea').forEach(function (campo) {
            campo.addEventListener('input', agendarAutosave);
        });

        // Selects e opções (rádio): salva assim que o valor muda
        form.querySelectorAll('select, input[type="radio"]').forEach(function (campo) {
            campo.addEventListener('change', agendarAutosave);
        });

        // Antes de sair da página, garante que nada digitado fique sem salvar
        window.addEventListener('beforeunload', function () {
            if (debounceTimer) enviarAutosave();
        });
    })();
</script>
</body>
</html>