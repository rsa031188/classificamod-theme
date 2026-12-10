# ClassificaMod Boost

Cria campanhas próprias vinculadas a anúncios publicados.

## Dependência funcional
Exige:
- anúncio publicado pertencente ao usuário;
- feature explícita `boost` em entitlement Accounts ativo, ou
- referência de pagamento confirmada pela tabela Payments server-side e vinculada ao mesmo usuário/listing.

Não aceita `paid_active` de planos sem feature `boost`, nem inferência por redirect, parâmetro URL ou metadado legado.

## Funcional
REST `POST /wp-json/classificamod-boost/v1/campaigns` com `listing_id` e `days`; `GET /campaigns` lista as campanhas do usuário autenticado e `POST /campaigns/{id}/cancel` permite cancelamento pelo proprietário ou administrador. Estado público em `GET /sponsor/{id}` consulta somente anúncios publicados. O shortcode `[cm_boost_campaigns]` permite iniciar/cancelar campanhas e consultar o estado. Campanhas expiradas são marcadas por cron e ao consultar o painel.

O Search e o tema consultam o estado persistido da campanha, não um sinal visual independente. Reembolsos verificados cancelam campanhas ligadas à referência do pagamento. Desativar/remover o plugin não apaga campanhas. O plugin não altera o dono dos anúncios.

A apresentação patrocinada e o formulário público de campanhas são estilizados por `assets/css/boost.css`, no próprio módulo Boost.
