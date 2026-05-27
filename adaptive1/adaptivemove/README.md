# AdaptiveMove Pro - Academia Online Full-Stack

Site de academia profissional desenvolvido em **PHP, HTML5, CSS3 e JavaScript** com **banco de dados MySQL**, **autenticação de usuários**, **calendário de treinos**, **mapa interativo** e **chat de suporte com IA (Claude)**.

---

## Funcionalidades

- Sistema de login e registro com hash BCRYPT
- Perfil de usuário personalizável
- Calendário de treinos (agendar, completar, cancelar)
- Mapa interativo com Google Maps
- Chat de suporte com IA (integração com Claude via API Anthropic)
- Painel de administração com gestão de usuários e mensagens
- Comunidade, planos e serviços

---

## Instalação

### Pré-requisitos
- PHP 7.4+, extensão `curl` habilitada
- MySQL 5.7+
- XAMPP, WAMP ou servidor web com PHP

### Passos

1. Extraia o projeto na pasta do servidor (ex: `htdocs/adaptivemove`)
2. Copie o arquivo de configuração:
   ```bash
   cp .env.example .env
   ```
3. Edite o `.env` com suas credenciais reais (banco de dados, chaves de API)
4. Inicie Apache + MySQL
5. Acesse `http://localhost/adaptivemove/` — o banco será criado automaticamente

---

## Configuração do arquivo .env

| Variável | Descrição |
|---|---|
| `DB_HOST` | Host do MySQL (padrão: `localhost`) |
| `DB_USER` | Usuário do banco |
| `DB_PASS` | Senha do banco |
| `DB_NAME` | Nome do banco (criado automaticamente) |
| `GOOGLE_MAPS_KEY` | Chave da API Google Maps |
| `ANTHROPIC_API_KEY` | Chave da API Anthropic (chat IA) |
| `ADMIN_SECRET_KEY` | Chave para criar novos admins |

> **Nunca** comite o arquivo `.env` no Git. O `.gitignore` já o exclui.

---

## Segurança implementada

- Senhas com `password_hash(BCRYPT, cost=12)`
- Todas as queries usam **Prepared Statements** (sem SQL Injection)
- Proteção **CSRF** em todos os formulários POST
- Chaves secretas e de API lidas de variáveis de ambiente (não no código)
- `session_regenerate_id()` no login (previne Session Fixation)
- Saídas protegidas com `htmlspecialchars()`

---

## Estrutura do Projeto

```
adaptivemove/
├── .env.example           # Modelo de configuração (copie para .env)
├── .gitignore
├── README.md
├── config/
│   ├── database.php       # Conexão e criação do banco (lê .env)
│   └── auth.php           # Autenticação, CSRF, Prepared Statements
├── includes/
│   ├── header.php
│   └── footer.php
├── pages/
│   ├── login.php
│   ├── register.php
│   ├── profile.php
│   ├── calendar.php
│   ├── map.php            # Mapa com Google Maps (chave via .env)
│   ├── support-chat.php   # Chat IA com Claude
│   ├── services.php
│   ├── training.php
│   ├── community.php
│   └── contact.php
├── admin/
│   └── dashboard.php      # Painel admin com CSRF
├── api/
│   ├── logout.php
│   ├── complete_workout.php
│   ├── delete_workout.php
│   └── ai_chat.php        # Endpoint IA (chave nunca exposta no JS)
└── assets/
    └── css/style.css
```

---

## Credenciais padrão para teste

Configure as credenciais no banco manualmente ou via painel admin após o primeiro acesso.
Não há credenciais hardcoded no código.

---

Versão: 2.0.0 | Atualizado: Abril 2026
