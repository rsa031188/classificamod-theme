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
- paginação por vendedor;
- shortcode `[cm_reviews]` oferece avaliação elegível no anúncio, lista aprovações públicas e permite denunciar avaliações de terceiros;
- painel administrativo permite analisar texto/denúncias e aprovar, rejeitar ou marcar avaliações reportadas;
- filtro `classificamod_reviews_summary` fornece média real para a integração de avaliações do tema.
- a folha `assets/css/reviews.css` aplica bordas responsivas e foco visível aos formulários públicos, sem alterar o fluxo de avaliações.

Endpoints REST em `/wp-json/classificamod-reviews/v1/`.
