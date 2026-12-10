# classificamod-theme

## Pacotes Premium complementares

Core mantém anúncios e APIs; Accounts mantém usuários e o catálogo canônico de planos. O Admin Sidebar é uma camada de navegação/UX, não um domínio de dados independente: permissões continuam a ser impostas pelas capacidades do WordPress.

Os seguintes plugins são pacotes independentes instaláveis no WordPress:

- `classificamod-payments`: ledger de transações, HMAC webhook e integração opcional futura de gateways.
- `classificamod-boost`: campanhas de anúncios com confirmação por pagamento ou entitlement.
- `classificamod-messaging`: conversas persistentes entre participantes de um anúncio.
- `classificamod-analytics`: eventos agregados não sensíveis e relatórios administrativos.
- `classificamod-verification`: aplicação e moderação de confiança sem selo automático por pagamento.
- `classificamod-search`: busca sobre CPT, taxonomias e metadados reais do Core.
- `classificamod-reviews`: avaliações persistentes, elegibilidade evidenciada e moderação.

Os fluxos complementares incluem shortcodes independentes para checkout interno, campanhas, mensagens, analytics, verificação, busca e avaliações. Instale somente as integrações necessárias: gateways de pagamento e upload documental privado não são simulados nem ativados por esses fluxos internos.

## CSS modular e responsivo

O tema (`classificamod/style.css`) mantém os tokens visuais e a estrutura global: navegação, hero, container, rodapé e componentes gerais. Os estilos de domínio ficam nos módulos que possuem os fluxos: Core (`classificamod-core/assets/css/`) para cards, detalhes e formulários de anúncios; Search (`classificamod-search/assets/css/`) para busca e filtros; Boost (`classificamod-boost/assets/css/`) para anúncios patrocinados e campanhas; Accounts, Messaging, Reviews, Payments, Verification e Analytics mantêm seus estilos de interface nos próprios plugins. O Admin Sidebar e o dashboard administrativo do Core usam folhas de estilo restritas ao admin.

As folhas públicas usam layouts móveis como base e breakpoints `min-width` para aprimoramento progressivo. Conteúdo dinâmico pode quebrar linhas, mídia respeita o contêiner e tabelas largas rolam dentro do próprio componente. Os estilos `legacy-*` do tema só são carregados quando Core ou Search não estão ativos, preservando as interfaces legadas sem duplicar os estilos dos plugins na experiência modular.