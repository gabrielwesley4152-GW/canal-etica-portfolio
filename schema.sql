-- Estrutura do banco de dados do Canal de Ética & Denúncias
-- Rode este script no banco vazio indicado em DB_NAME (ver .env.example)

CREATE TABLE IF NOT EXISTS usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(150) NOT NULL,
    usuario VARCHAR(100) NOT NULL UNIQUE,
    senha VARCHAR(255) NOT NULL,
    email_alerta VARCHAR(150) DEFAULT NULL,
    unidade_permitida VARCHAR(100) NOT NULL DEFAULT 'Todas',
    nivel ENUM('admin', 'auditor') NOT NULL DEFAULT 'auditor',
    pode_excluir TINYINT(1) NOT NULL DEFAULT 0,
    criado_em DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS denuncias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    unidade VARCHAR(100) NOT NULL,
    data_envio DATETIME DEFAULT CURRENT_TIMESTAMP,
    data_ocorrido DATE NOT NULL,
    horario_ocorrido TIME NOT NULL,
    descricao TEXT NOT NULL,
    emails_alertados TEXT DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT DEFAULT NULL,
    acao VARCHAR(150) NOT NULL,
    descricao TEXT DEFAULT NULL,
    ip VARCHAR(45) DEFAULT NULL,
    data_hora DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rascunhos_tratativa (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_denuncia INT NOT NULL,
    doc_tipo VARCHAR(50) NOT NULL,
    dados_json LONGTEXT NOT NULL,
    atualizado_em DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY idx_denuncia_doc (id_denuncia, doc_tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- A tabela "tratativas_rascunhos" (usada por tratativa.php) é criada
-- automaticamente pela própria aplicação na primeira execução.

-- Usuário administrador inicial de exemplo (login: admin / senha: TrocarSenha123!)
-- Gere o hash real com: php -r "echo password_hash('SuaSenhaForte', PASSWORD_DEFAULT);"
-- INSERT INTO usuarios (nome, usuario, senha, email_alerta, unidade_permitida, nivel, pode_excluir)
-- VALUES ('Administrador', 'admin', '$2y$10$SUBSTITUA_PELO_HASH_GERADO', 'admin@seudominio.com', 'Todas', 'admin', 1);
