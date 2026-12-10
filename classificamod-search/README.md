# ClassificaMod Search

Pesquisa funcional sobre o CPT `listing`, taxonomias e campos dinâmicos reais do Core.

## Dependências
WP_Query do WordPress e Core ativo. Taxonomias suportadas: categorias, tipos, condições, estados, localidades, marcas e características. Preço usa `_listing_price`.

## Operação
`GET /wp-json/classificamod-search/v1/listings` aceita `search`, `per_page`, `page`, filtros de taxonomia, `min_price`, `max_price` e `sort` (`recent`, `price_asc`, `price_desc`). O shortcode `[cm_search]` fornece formulário de busca, filtros de taxonomia/preço, resultados e paginação sem expor registros não publicados. O shortcode Core `[listing_search]` delega para essa interface quando o plugin está ativo.

Campanhas ativas são rotuladas com o estado público fornecido pelo Boost; este plugin não cria nem promove campanhas.

Os controles, filtros, resultados e paginação pertencem a `assets/css/search.css`. A folha usa layouts mobile-first; os filtros legados do tema continuam estilizados por uma folha de compatibilidade carregada somente quando Search não está ativo.
