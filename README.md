# Canal de Ética & Denúncias

Sistema web para recebimento anônimo de denúncias de assédio e irregularidades no ambiente de trabalho, com painel administrativo para apuração, geração de documentos e trilha de auditoria — desenvolvido em conformidade com a Lei Federal nº 14.457/2022.

> Este projeto foi originalmente desenvolvido como trabalho freelance para uma empresa real. Nomes, unidades e identidade visual foram generalizados nesta versão pública; os templates `.docx` reais e as credenciais não estão incluídos.

## Funcionalidades

- Formulário público de denúncia anônima, com proteção anti-spam (honeypot, limite de tempo de preenchimento, rate limit por IP) e sem qualquer coleta de identificação do denunciante.
- Notificação por e-mail automática para os responsáveis da unidade afetada.
- Painel administrativo com controle de acesso por nível (`admin` / `auditor`) e por unidade.
- Fluxo de apuração interna com geração de documentos Word (`.docx`) a partir de templates, incluindo checklist, termos de oitiva e relatório conclusivo.
- Autosave dos formulários de apuração.
- Trilha de auditoria (log) de todas as ações administrativas.
- Cabeçalhos de segurança HTTP, proteção CSRF em todas as ações destrutivas, sessões com cookies `HttpOnly`/`SameSite`, senhas com `password_hash`.

## Requisitos

- PHP 8.1+
- MySQL/MariaDB
- Composer
- Extensão PHP `zip` (usada para gerar os `.docx`)

## Instalação

```bash
composer install
cp .env.example .env
```

Edite o `.env` com as credenciais do seu banco e do seu servidor SMTP.

Crie o banco de dados e rode a estrutura:

```bash
mysql -u root -p seu_banco < schema.sql
```

Gere o hash de uma senha para o primeiro usuário administrador:

```bash
php -r "echo password_hash('SuaSenhaForte123!', PASSWORD_DEFAULT);"
```

Insira o usuário administrador (substitua o hash gerado acima):

```sql
INSERT INTO usuarios (nome, usuario, senha, email_alerta, unidade_permitida, nivel, pode_excluir)
VALUES ('Administrador', 'admin', '<hash_gerado>', 'admin@seudominio.com', 'Todas', 'admin', 1);
```

## Templates de documento (.docx)

Os templates reais usados em produção não fazem parte deste repositório (contêm identidade visual e dados específicos do cliente original). Para usar a geração de documentos, crie seus próprios arquivos `.docx` na raiz do projeto, usando marcadores entre colchetes que serão substituídos automaticamente pelo `tratativa.php`:

| Arquivo esperado | Marcadores usados |
|---|---|
| `RQ_1144_TEMPLATE.docx` | `[PROCESSO]`, `[DATA]`, `[HORA]`, `[RESPONSAVEL]`, `[CARGO]`, `[SETOR]`, `[DATA_ENC]`, `[U1]`…`[U4]`, `[SIM_1]`/`[NAO_1]` … `[SIM_15]`/`[NAO_15]` |
| `RQ_1145_TEMPLATE.docx` | `[PROCESSO]`, `[DATA_EMISSAO]`, `[INVESTIGADOR]`, `[DENUNCIANTE]`, `[DENUNCIADO]`, `[PROTOCOLO]`, `[SINTESE]`, `[PROVAS]`, `[JUSTIFICATIVA]`, `[COMP_SIM]`/`[COMP_NAO]`/`[COMP_PARCIAL]`, `[PEN_ADVERT]`/`[PEN_SUSP]`/`[PEN_JUSTA_CAUSA]`/`[PEN_ARQUIV]`, entre outros — veja `tratativa.php` para a lista completa. |
| `DQ_1145_TEMPLATE.docx` | `[PROCESSO]`, `[DATA]`, `[HORA]`, `[INVESTIGADOR]`, `[DEPOENTE]`, `[CARGO]`, `[SETOR]`, `[R1]`…`[R4]`, `[U1]`…`[U4]` |
| `DQ_1149_TEMPLATE.docx` | Igual ao `DQ_1145`, mais `[DATA_FATO]` |

## Estrutura de pastas

```
├── index.php              # Formulário público de denúncia
├── login.php               # Login administrativo
├── admin.php               # Painel principal
├── usuarios.php             # Gestão de contas (admin)
├── logs.php                 # Trilha de auditoria (admin)
├── tratativa.php             # Fluxo de apuração + geração de .docx
├── imprimir.php              # Impressão do relato original
├── salvar_rascunho_ajax.php  # Autosave (endpoint AJAX)
├── conexao.php               # Conexão PDO + carregamento do .env
├── inc_sessao_segura.php     # Bootstrap de sessão segura (cookies, timeouts)
├── src/                      # PHPMailer
├── assets/                   # Ícones/placeholders genéricos
├── schema.sql                # Estrutura do banco de dados
└── .env.example               # Modelo de variáveis de ambiente
```

## Segurança

- Nunca commite o arquivo `.env` (já está no `.gitignore`).
- Em produção, mantenha o `.env` fora da pasta pública do servidor web sempre que possível.
- Use um usuário de banco de dados dedicado com privilégios restritos à base da aplicação — nunca o usuário `root`.
- Sirva o sistema sempre via HTTPS.

## Licença

Este projeto é disponibilizado para fins de portfólio/estudo. Ajuste conforme a licença que desejar aplicar.
