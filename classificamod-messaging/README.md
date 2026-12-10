# ClassificaMod Messaging

Conversas persistentes vinculadas ao CPT `listing` do Core. Cada conversa existe entre comprador e autor do anúncio.

## Funcional
- abertura autenticada por listing publicado;
- inbox autenticada em `GET /conversations`;
- leitura e envio exclusivos aos dois participantes;
- limite de 10 mensagens por minuto por usuário;
- estados de leitura e polling REST;
- mensagens sanitizadas antes do armazenamento.

Endpoints: `POST /conversations`, `GET|POST /conversations/{id}/messages`, `POST /conversations/{id}/read`.

O shortcode `[cm_messaging]` fornece o botão de contato no anúncio, a caixa de entrada e leitura/envio com formulários WordPress protegidos por nonce. Coloque o shortcode em uma página da conta para ver a caixa de entrada; o tema o insere na página do anúncio. A interface pública carrega `assets/css/messaging.css` para controles responsivos e mensagens longas. A conversa só abre para anúncios publicados e não permite contato do autor consigo mesmo. A abertura concorrente da mesma conversa é idempotente.

O WordPress REST nonce padrão é obrigatório para requisições cookie-auth de navegador (`X-WP-Nonce`) e a autenticação Application Password usa o fluxo próprio. Não há websocket; os clientes devem fazer polling. Conteúdo privado não é publicado em endpoints públicos. Desativação não remove dados.
