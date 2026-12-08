# ClassificaMod Accounts

Plugin independente para criação e controle de contas compatível com o tema ClassificaMod e o plugin ClassificaMod Core.

Versão integrada: **1.1.0**.

## Campos da conta

Cadastro frontend com **Nome, Sobrenome, e-mail, senha e telefone**. Os dados são salvos nos usuários nativos do WordPress, com perfil editável, status, tipo de conta e integração com anúncios `listing`.

## Instalação

1. Instale o ClassificaMod Core.
2. Instale e ative este plugin.
3. Crie páginas usando os shortcodes abaixo.

## Shortcodes

- `[cm_account_register]` — cadastro completo.
- `[cm_account_login]` — login e recuperação de senha.
- `[cm_account_dashboard]` — painel com plano e anúncios do usuário.
- `[cm_account_profile]` — edição de nome, sobrenome e telefone.

O plugin também assume os aliases `[listing_register]`, `[listing_login]` e `[listing_account]` usados pelas páginas criadas automaticamente pelo Core. Assim, instalar o Accounts depois do Core não exige recriar as páginas.

## CPT e taxonomia

O plugin registra o CPT `account_plan` para planos de conta e a taxonomia `account_plan_type` para organizar planos gratuitos, profissionais, empresariais e premium. Metadados dos planos incluem preço, duração, limite de anúncios, limite de imagens, destaques e recursos.

## Recursos premium

O plugin registra os papéis `cm_vendor` e `cm_premium_vendor`, além dos metadados `cm_account_plan` e `cm_premium_expires_at`. Use `classificamod_account_is_premium($user_id)` ou `ClassificaMod_Account_Premium::has('nome_do_recurso', $user_id)` para proteger recursos. O filtro `classificamod_premium_feature_{feature}` permite autorização adicional por módulo.

## Compatibilidade

- Usa usuários nativos e não cria banco paralelo.
- Integra-se ao hook `classificamod_after_registration` do Core.
- Lista anúncios do CPT `listing` na área do usuário.
- Compartilha os hooks `classificamod_after_registration` e `classificamod_accounts_registered`.
- Usa as classes `.cm-account-form`, `.cm-account-dashboard` e `.cm-account-notice`, estilizadas nativamente pelo tema.
- Não substitui o tema nem exige Elementor.
- Administradores recebem capacidades de gerenciamento dos planos.

## Segurança

Formulários usam nonce, validação de e-mail, senha mínima de 8 caracteres, sanitização e permissões nativas. O e-mail não pode ser editado pelo frontend. O plugin não remove usuários, anúncios ou planos ao ser desativado.
