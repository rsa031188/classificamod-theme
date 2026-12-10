# ClassificaMod Admin Sidebar

Plugin independente que oculta visualmente a barra lateral de navegação do wp-admin para usuários que não possuem a capacidade `manage_options`. Isso abrange assinantes e usuários comuns sem essa capacidade, sem depender do papel atribuído. Administradores e qualquer outra conta que possua `manage_options` mantêm a navegação normal.

## Instalação

1. Copie a pasta `classificamod-admin-sidebar` para `wp-content/plugins/`.
2. Ative **ClassificaMod Admin Sidebar** em **Plugins**.

## Comportamento e limites

- O plugin carrega uma folha de estilos somente nas telas administrativas e somente para contas sem `manage_options`.
- A folha oculta a navegação lateral e remove a margem esquerda correspondente do conteúdo e do rodapé.
- Para novas contas, o plugin desativa a preferência de perfil **Mostrar a barra de ferramentas ao visualizar o site**. As preferências de contas existentes não são alteradas.
- A alteração é apenas visual: não bloqueia URLs, páginas, ações ou qualquer acesso ao wp-admin.
- A preferência da barra de ferramentas e a navegação oculta não alteram papéis, capacidades ou permissões. O WordPress continua responsável por autorizar cada acesso com suas capacidades nativas.

Compatível com WordPress 6.4 ou superior e PHP 8.1 ou superior.
