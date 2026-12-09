# ClassificaMod Analytics

Coleta eventos não sensíveis (`view`, `favorite`, `contact`, `boost`) para anúncios publicados.

## Funcional
- tabela própria com índices por evento, anúncio e data;
- endpoint público apenas para eventos permitidos;
- relatório REST restrito a administradores;
- relatório administrativo agregado;
- não coleta IP bruto, texto privado, cookies ou conteúdo de mensagens;
- retenção operacional configurada/documentada em 365 dias.

Endpoints:
- `POST /wp-json/classificamod-analytics/v1/events`
- `GET /wp-json/classificamod-analytics/v1/reports?listing_id={id}`

Dados históricos não são apagados automaticamente em desativação.
