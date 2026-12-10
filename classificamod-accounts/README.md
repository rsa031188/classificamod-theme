# ClassificaMod Accounts

Plugin independente para criação e controle de contas compatível com o tema ClassificaMod e o plugin ClassificaMod Core.

Versão instalada: **1.1.6**.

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
- `[cm_account_plans]` — catálogo válido de planos; usuários podem ativar explicitamente planos publicados gratuitos.

O plugin também assume os aliases `[listing_register]`, `[listing_login]` e `[listing_account]` usados pelas páginas criadas automaticamente pelo Core. Assim, instalar o Accounts depois do Core não exige recriar as páginas.

## CPT e taxonomia

O CPT `account_plan` é o catálogo comercial canônico proposto por esta arquitetura. O Core e o tema legado também possuem CPTs de plano (`listing_plan` e `plan`); eles não são removidos nem migrados por Accounts. Módulos de pagamento devem referenciar os IDs de `account_plan`, sem criar um segundo catálogo. Esta escolha exige compatibilidade explícita antes de integrar planos existentes.

### API pública do catálogo e benefícios

`ClassificaMod_Accounts_Plan_Contract` é o contrato PHP público, carregado pelo bootstrap do plugin:

- `ClassificaMod_Accounts_Plan_Contract::get_catalog()` retorna uma lista de planos publicados.
- `ClassificaMod_Accounts_Plan_Contract::get_plan($plan_id)` retorna um plano publicado ou `null`.
- `ClassificaMod_Accounts_Plan_Contract::get_entitlement($user_id)` resolve o estado e benefícios da conta.
- `ClassificaMod_Accounts_Plan_Contract::has_feature($feature, $user_id = 0)` verifica uma feature de um entitlement ativo.

Cada plano normalizado contém `id`, `slug`, `name`, `status`, `published`, `catalog_valid`, `price`, `currency`, `duration_days`, `limits` (`listings`, `featured`, `images`) e `features`. `catalog_valid` só é verdadeiro quando preço, duração, os três limites e os dados de features são válidos; planos publicados incompletos continuam visíveis no catálogo, mas não ativam benefícios. Preço válido é devolvido como string decimal de duas casas; dados incompletos ou inválidos resultam em `null`, nunca num preço ou limite presumido. O CPT não define moeda, portanto `currency` é `null`. Limites são inteiros não negativos ou `null`; limite `0` mantém o significado legado de ilimitado nos verificadores de anúncios. `_cm_plan_features` aceita nomes delimitados por vírgula ou ponto e vírgula; a API devolve uma lista de chaves sanitizadas ou `null` para dados malformados.

O entitlement contém `status`, `stored_status`, `active`, `is_paid_plan`, `paid_active`, `payment_status`, `starts_at`, `ends_at`, `period_valid`, `plan`, `benefits` e `reason`. `status` é `active`, `pending`, `expired`, `cancelled`, `inactive` ou `legacy_unverified`; `payment_status` é `confirmed`, `not_required` ou `unconfirmed`. `benefits` só é preenchido quando o entitlement está ativo; `active` exige plano publicado, estado explicitamente `active` e período válido explicitamente informado (`starts_at`/`ends_at`). Datas aceitam `Y-m-d H:i:s` no fuso WordPress ou ISO 8601 com fuso. Planos gratuitos com preço explícito zero podem conceder benefícios durante o período explícito sem pagamento. Um plano de preço positivo requer `cm_account_entitlement_payment_status=confirmed`; preço ausente/inválido nunca é considerado gratuito, e catálogo ou duração não ativam entitlement. `paid_active` é a condição apropriada para verificar acesso Premium.

O contrato lê os metadados de usuário `cm_account_entitlement_plan_id`, `cm_account_entitlement_status`, `cm_account_entitlement_payment_status`, `cm_account_entitlement_starts_at` e `cm_account_entitlement_ends_at`. `activate_free_plan()` aceita somente um plano publicado gratuito e válido; `activate_paid_plan()` só deve ser chamado por uma integração confiável após confirmar o pagamento. Accounts não processa pagamentos. O plugin Payments atualiza o entitlement apenas após um webhook HMAC válido e com valor/moeda correspondentes; não há gateway real ativado.

### Compatibilidade Premium e migração

Os metadados legados `cm_account_plan` e `cm_premium_expires_at`, o filtro `classificamod_account_is_premium`, a função `classificamod_account_is_premium($user_id)`, `ClassificaMod_Account_Premium::has('nome_do_recurso', $user_id)` e o filtro `classificamod_premium_feature_{feature}` permanecem disponíveis. `cm_account_plan` pode ser usado como referência de plano legada quando não existe `cm_account_entitlement_plan_id`, mas por si só não demonstra pagamento, estado ativo ou período. `cm_premium_expires_at` não é convertido em período confirmado. Registos antigos sem estado e período explícitos são devolvidos como `legacy_unverified`/inativos e não recebem benefícios pelo contrato; migre-os apenas após verificar a origem do benefício e, para planos pagos, o pagamento. O checker Premium legado agora retorna verdadeiro somente para `paid_active`.

## Compatibilidade

- Usa usuários nativos e não cria banco paralelo. Quando instalado, Accounts registra os aliases de conta do Core e torna-se o fluxo canônico de cadastro e perfil.
- Integra-se ao hook `classificamod_after_registration` do Core.
- Lista anúncios do CPT `listing` na área do usuário.
- Compartilha os hooks `classificamod_after_registration` e `classificamod_accounts_registered`.
- É proprietário das classes `.cm-account-form`, `.cm-account-dashboard` e `.cm-account-notice`, com estilos responsivos em `assets/css/accounts.css`; o Core mantém apenas um fallback de conta com classes isoladas para instalações sem Accounts.
- Não substitui o tema nem exige Elementor.
- Administradores recebem capacidades de gerenciamento dos planos.
- A área administrativa lista entitlements e permite revogar um benefício; não oferece confirmação manual de pagamentos.

## Segurança

Formulários usam nonce, validação de e-mail, senha mínima de 8 caracteres, sanitização e permissões nativas. O e-mail não pode ser editado pelo frontend. O plugin não remove usuários, anúncios ou planos ao ser desativado.
