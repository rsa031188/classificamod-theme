# ClassificaMod Reviews

Avaliações persistentes de vendedores vinculadas a anúncios publicados.

## Contratos externos
O plugin não assume elegibilidade ou compra verificada:
- `classificamod_reviews_eligible` deve retornar `true` apenas por evidência server-side;
- `classificamod_reviews_verified_purchase` deve retornar `true` apenas por transação concluída do domínio Payments.

Sem os contratos externos ou evidência real, a avaliação é negada e o campo não recebe selo de compra verificada.

## Funcional
- nota inteira de 1 a 5;
- deduplicação por anúncio e comprador;
- criação pendente de moderação;
- denúncia muda para `reported`;
- média pública usa somente avaliações `approved`;
- paginação por vendedor.

Endpoints REST em `/wp-json/classificamod-reviews/v1/`.
