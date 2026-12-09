# ClassificaMod

Tema WordPress independente para portais de classificados, compatível com WordPress 6.4+ e PHP 8.1+.

## Instalação

1. Copie a pasta `classificamod` para `wp-content/themes/` e ative-a em **Aparência > Temas**.
2. No WordPress, abra **Aparência > Temas > Adicionar novo > Enviar tema**.
3. Ative o tema e visite **Configurações > Links permanentes** para salvar as regras.
4. Cadastre menus em **Aparência > Menus** e personalize em **Aparência > Personalizar**.

## Módulos

Em **Aparência > Módulos do Tema**, ative ou desative Featured Ads, Ratings, Plans, Favorites, Contact Form, WhatsApp, SEO Schema e Breadcrumbs. O loader carrega somente módulos ativos; cada módulo possui `module.json` e `functions.php` autocontidos.

Shortcodes incluídos: `[classificamod_featured limit="6"]` e `[classificamod_favorites]`.

## CPTs e taxonomias

CPTs: `ad`, `plan`, `review`. Taxonomias: `ad_category`, `ad_type`, `ad_condition`, `ad_location`. Os metadados do anúncio são expostos na REST API. A implementação usa capacidades próprias no CPT de anúncios para permitir delegação a plugins de membership.

## Hooks públicos

- `classificamod_before_content`: antes do conteúdo de anúncio.
- `classificamod_after_ad_content`: depois da descrição no single.
- `classificamod_plan_max_ads`: filtra o limite de anúncios por usuário (`$limit, $user_id`).
- `classificamod_integration_{slug}_enabled`: ponto de integração para plugins assumirem Google Maps, reCAPTCHA, WhatsApp, Stripe/Pagar.me, Mailchimp ou Brevo.
- `classificamod_after_login_redirect`: extensão de redirecionamento após login.
- `classificamod_before_profile_render`: extensão da área de perfil.

Exemplo: `add_filter('classificamod_plan_max_ads', fn($limit,$user_id)=>50, 10, 2);`

## Como adicionar módulo

Crie `modules/meu-modulo/module.json` com `name`, `description`, `version`, `dependencies` e `settings_schema`. Depois crie `functions.php`, adicione o slug ao retorno de `classificamod_available_modules()` e conecte funções a hooks do WordPress ou do tema. Evite saída sem escape e valide nonces em ações administrativas/AJAX.

## Compatibilidade

A base é compatível com Gutenberg, Yoast SEO, Rank Math, ACF, WooCommerce opcional e plugins de formulário. O tema não depende desses plugins. Breadcrumbs detecta Yoast/Rank Math; o conteúdo do anúncio permanece editável no editor de blocos; as credenciais de integrações ficam apenas no painel próprio. Contact Form 7, WPForms e Fluent Forms podem assumir o formulário por filtros ou integração posterior.

## Segurança, performance e acessibilidade

- Escapamento nas saídas e sanitização de entradas.
- Nonces e `manage_options` no painel de módulos; campos da Settings API com sanitização.
- Imagens com lazy loading, assets sem dependências externas e script com estratégia defer.
- HTML semântico, labels associados, foco visível, `aria-label`, contraste baseado em paleta escura/clara e suporte a `prefers-reduced-motion`.
- JSON-LD no módulo SEO Schema e cache-ready por não definir cookies prematuramente.

## Checklist de teste

- [ ] Ativar com `WP_DEBUG=true` sem notices.
- [ ] Criar anúncio com imagem, preço, condição e localização.
- [ ] Verificar arquivo, single, taxonomias e busca `post_type=ad`.
- [ ] Alternar cada módulo e validar que o front continua carregando.
- [ ] Testar Customizer, modo escuro, teclado e viewport 320/768/1024/1440px.
- [ ] Verificar permissões de usuário, nonce, uploads e conteúdo não confiável.
- [ ] Testar com Yoast SEO, Contact Form 7 e WP User Frontend sem dependências obrigatórias.

Esta entrega é uma base funcional extensível. Pagamentos e integrações de terceiros permanecem deliberadamente sob responsabilidade de plugins especializados.

## Fluxos de usuário implementados

Com o ClassificaMod Core e o ClassificaMod Accounts ativos, o usuário consegue criar conta, entrar, editar o perfil e acompanhar/editar os próprios anúncios. Alterações em anúncios publicados voltam para moderação. A página **Publicar anúncio** aceita título, categoria, condição, descrição, preço, negociação, cidade, estado, telefone, WhatsApp e até cinco fotos; a primeira foto vira a capa e as demais aparecem na galeria. `[listing_favorites]` persiste favoritos por usuário.

A busca usa o CPT `listing` e aceita texto, categoria, condição, estado, faixa de preço e ordenação por preço. Com Search ativo, `[listing_search]` apresenta formulário com filtros e paginação; a REST API do Search consulta somente anúncios publicados. Na página individual do Core, o tema inclui os shortcodes do Messaging e Reviews quando os plugins estiverem instalados; estrelas e campanhas destacadas vêm de dados persistidos dos respectivos plugins.

Shortcodes complementares: `[cm_payment_checkout]` e `[cm_payment_history]` (Payments), `[cm_boost_campaigns]` (Boost), `[cm_messaging]` (Messaging), `[cm_analytics]` (Analytics), `[cm_verification]` (Verification), `[cm_search]` (Search) e `[cm_reviews]` (Reviews). Verifique os READMEs dos plugins para permissões e limites. Configurar segredos não habilita um gateway; envio de documentos de identidade não está implementado.
