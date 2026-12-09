# ClassificaMod Core

Plugin principal independente do tema ClassificaMod. Ele mantém os dados de negócio quando o tema é trocado.

Versão atual: **1.1.0**.

## Instalação

1. Copie a pasta `classificamod-core` para `wp-content/plugins/` e ative-a em **Plugins**.
2. Ative depois o tema ClassificaMod.
3. Salve **Configurações > Links permanentes** após a ativação.

## O que está implementado

- CPT canônico `listing` para anúncios, com REST API, capacidades próprias e status de moderação.
- CPTs complementares `listing_plan` e `listing_review`.
- Taxonomias de categoria, tipo, condição, localização, marca e características.
- Metadados de preço, localização, contato, validade, destaque, visualizações, favoritos e UUID.
- Contas frontend com cadastro, login, logout, perfil editável e área do usuário.
- Taxonomia de estados com os 26 estados brasileiros e o Distrito Federal cadastrados automaticamente.
- Papel Administrador com acesso irrestrito ao núcleo: anúncios, planos, avaliações, campos, taxonomias, dashboard, REST autorizado e configurações.
- Dashboard administrativo com contagens reais.
- Campos dinâmicos persistidos em `classificamod_dynamic_fields` e metabox nos anúncios.
- Colunas administrativas para preço, status e visualizações.
- Shortcodes `[listing_grid]`, `[listing_latest]`, `[listing_featured]`, `[listing_search]`, `[listing_submit_form]`, `[listing_favorites]`, `[listing_register]`, `[listing_login]` e `[listing_account]`.
- Endpoints REST: `GET /wp-json/classificamod/v1/listings`, `GET /wp-json/classificamod/v1/listings/{id}` e `POST /wp-json/classificamod/v1/listings`.
- Dados não são removidos ao desativar o plugin.

## Arquitetura

O plugin é responsável por persistência, regras e API. O tema é responsável por HTML, CSS, navegação e experiência visual. Plugins complementares podem usar os CPTs, filtros e REST API sem depender do tema.

## Páginas recomendadas

Crie páginas WordPress com estes shortcodes: `Cadastro` com `[listing_register]`, `Entrar` com `[listing_login]`, `Minha conta` com `[listing_account]` e `Publicar anúncio` com `[listing_submit_form]`. O cadastro cria usuário como assinante, exige senha mínima de 8 caracteres, usa nonce e inicia a sessão após o cadastro.

## Estados brasileiros

A taxonomia `listing_state` é hierárquica e recebe automaticamente AC, AL, AP, AM, BA, CE, DF, ES, GO, MA, MT, MS, MG, PA, PB, PR, PE, PI, RJ, RN, RS, RO, RR, SC, SP, SE e TO. Estados existentes não são duplicados e os dados não são apagados ao desativar o plugin.

## Próxima camada de extensão

A estrutura está preparada para módulos independentes de localização, lojas, pagamentos, mensagens, comparação, importação/exportação, mapas e relatórios. Cada módulo deve verificar dependências, registrar seus próprios hooks e nunca apagar dados na desativação.

## Segurança

Entradas são sanitizadas, saídas escapadas, publicação frontend usa nonce e capability, e o endpoint de criação exige usuário autorizado. Para produção, configure moderação, política de uploads, privacidade e gateways em plugins complementares especializados.

## Acesso público aos anúncios

Anúncios `listing` com status `publish` podem ser vistos por visitantes nas páginas individuais e no arquivo público do CPT; suas URLs permanecem acessíveis para indexação. Itens `private`, `pending` e demais status não públicos continuam sujeitos às regras de visibilidade e capacidade do WordPress.

A leitura pública não libera operações de escrita: o formulário de publicação exige usuário conectado, o endpoint REST de criação exige a capacidade `publish_posts` e a edição continua sujeita às capacidades próprias do CPT. Contas, favoritos e contato não foram alterados. O modelo legado `ad` permanece disponível para compatibilidade; esta etapa não migra nem remove esse modelo.

## Permissões do Administrador

Na ativação e em cada carregamento do plugin, o papel nativo `administrator` recebe as capacidades customizadas do ClassificaMod, incluindo `manage_classificamod`, gerenciamento completo de `listing`, `listing_plan` e `listing_review`, edição de anúncios de outros usuários, publicação, exclusão, moderação e leitura de itens privados. Essas capacidades não são concedidas automaticamente a assinantes, autores ou editores.

### Publicação e busca avançadas

O formulário frontend de publicação aceita tipo (produto ou serviço), título, descrição, categoria, condição, preço, negociação, fotos, cidade, bairro, estado, CEP, telefone, WhatsApp, e-mail e site/link externo. A busca pode filtrar tipo, categoria, condição, estado, cidade/bairro/CEP e faixa de preço, além de ordenar por relevância, data ou preço.
