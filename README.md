# Canal de Ética & Denúncias

Sistema web para recebimento anônimo de denúncias de assédio e irregularidades no ambiente de trabalho, com painel administrativo para apuração, geração de documentos e trilha de auditoria — desenvolvido em conformidade com a Lei Federal nº 14.457/2022.

> Este projeto foi originalmente desenvolvido como trabalho freelance para uma empresa real. Nomes, unidades e identidade visual foram generalizados nesta versão pública; os templates `.docx` reais e as credenciais não estão incluídos.

![Diagrama: da denúncia anônima ao relatório conclusivo](docs/diagrama.svg)

## O problema

A Lei 14.457/2022 exige que empresas com CIPA tenham procedimentos para receber e apurar denúncias de assédio. A empresa precisava de um canal em que o colaborador denunciasse sem se identificar e de um fluxo para apurar, documentar e registrar cada caso.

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

Os templates reais usados em produção não fazem parte deste repositório (contêm identidade visual e dados específicos do cliente original). O fluxo de apuração espera 4 arquivos `.docx` na raiz do projeto (checklist, termos de oitiva e relatório conclusivo), cada um com seus próprios marcadores entre colchetes (ex: `[PROCESSO]`, `[DATA]`) que são substituídos automaticamente pelo `tratativa.php` — veja esse arquivo para a lista completa de marcadores esperados por template.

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

## Uso

Código publicado como portfólio: pode ser lido e estudado à vontade. Para usar numa empresa, fale comigo.

---

Quer um sistema parecido para a sua empresa? Fale comigo pelo **[WhatsApp (82) 99602-1569](https://wa.me/5582996021569)** ou por **[e-mail](mailto:gabrielwesley4152@gmail.com)**: me conte o problema e eu digo como resolveria.

Desenvolvido por **Gabriel Wesley**: sistemas sob medida, automação e monitoramento. Veja outros projetos no [meu perfil](https://github.com/gabrielwesley4152-GW).
