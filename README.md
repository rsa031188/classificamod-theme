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