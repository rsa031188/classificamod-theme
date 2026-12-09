# ClassificaMod Messaging

Conversas persistentes vinculadas ao CPT `listing` do Core. Cada conversa existe entre comprador e autor do anúncio.

## Funcional
- abertura autenticada por listing publicado;
- leitura e envio exclusivos aos dois participantes;
- limite de 10 mensagens por minuto por usuário;
- estados de leitura e polling REST;
- mensagens sanitizadas antes do armazenamento.

Endpoints: `POST /conversations`, `GET|POST /conversations/{id}/messages`, `POST /conversations/{id}/read`.

O WordPress REST nonce padrão é exigido pelo mecanismo de autenticação instalado no site. Não há websocket; os clientes devem fazer polling. Conteúdo privado não é publicado em endpoints públicos. Desativação não remove dados.
