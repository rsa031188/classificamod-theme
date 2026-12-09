# ClassificaMod Analytics

Coleta eventos não sensíveis (`view`, `favorite`, `contact`, `boost`) para anúncios publicados.

## Funcional
- tabela própria com índices por evento, anúncio e data;
- endpoint autenticado para eventos permitidos, limitado a 60 eventos por usuário por minuto;
- chave opcional `event_key` para idempotência;
- relatório REST disponível ao proprietário do anúncio ou administrador;
- relatório administrativo agregado;
- não coleta IP bruto, texto privado, cookies ou conteúdo de mensagens;
- limpeza automática diária via cron WordPress após 365 dias.

Endpoints:
- `POST /wp-json/classificamod-analytics/v1/events`
- `GET /wp-json/classificamod-analytics/v1/reports?listing_id={id}`

Dados históricos não são apagados automaticamente em desativação.
