# ClassificaMod Boost

Cria campanhas próprias vinculadas a anúncios publicados.

## Dependência funcional
Exige:
- anúncio publicado pertencente ao usuário;
- feature explícita `boost` em entitlement Accounts ativo, ou
- referência de pagamento confirmada pela tabela Payments server-side e vinculada ao mesmo usuário/listing.

Não aceita `paid_active` de planos sem feature `boost`, nem inferência por redirect, parâmetro URL ou metadado legado.

## Funcional
REST `POST /wp-json/classificamod-boost/v1/campaigns` com `listing_id` e `days`; estado público em `GET /wp-json/classificamod-boost/v1/sponsor/{id}`. Lista somente anúncios publicados e rotula títulos de cards com “Patrocinado”. Campanhas são expiradas pelo servidor.

Desativar/remover o plugin não apaga campanhas. O plugin não altera o donador oficial dos anúncios.
