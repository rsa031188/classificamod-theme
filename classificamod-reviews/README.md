# ClassificaMod Reviews

Avaliações persistentes de vendedores vinculadas a anúncios publicados.

## Contratos externos
Elegibilidade padrão real:
- existe conversa do Messaging vinculada ao listing;
- comprador e vendedor enviaram mensagens nessa conversa.

O filtro `classificamod_reviews_eligible` pode reforçar essa elegibilidade por evidência server-side adicional. `classificamod_reviews_verified_purchase` só deve retornar `true` por transação concluída no Payments; sem evidência, não recebe selo.

## Funcional
- nota inteira de 1 a 5;
- deduplicação por anúncio e comprador;
- criação pendente de moderação;
- denúncia cria registro próprio por usuário; o mesmo usuário não duplica denúncia e a avaliação não muda status automaticamente;
- média pública usa somente avaliações `approved`;
- paginação por vendedor.

Endpoints REST em `/wp-json/classificamod-reviews/v1/`.
