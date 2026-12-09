# ClassificaMod Search

Pesquisa funcional sobre o CPT `listing`, taxonomias e campos dinâmicos reais do Core.

## Dependências
WP_Query do WordPress e Core ativo. Taxonomias suportadas: categorias, tipos, condições, estados, localidades, marcas e características. Preço usa `_listing_price`.

## Operação
`GET /wp-json/classificamod-search/v1/listings` aceita `search`, `per_page`, `page`, filtros de taxonomia, `min_price`, `max_price` e `sort` (`recent`, `price_asc`, `price_desc`).

Boosts são incluídos como metadado somente público e rotulados `sponsored`; o plugin não cria nem promove campanhas.
