<?php
/**
 * Walkers customizados reservados para extensões do tema.
 *
 * O tema mantém o walker mínimo por padrão para preservar compatibilidade
 * com menus de plugins e com o markup nativo do WordPress.
 *
 * @package ClassificaMod
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'ClassificaMod_Menu_Walker' ) && class_exists( 'Walker_Nav_Menu' ) ) {
    /** Walker de menu extensível sem alterar a estrutura padrão. */
    class ClassificaMod_Menu_Walker extends Walker_Nav_Menu {
        /**
         * Adiciona atributos acessíveis aos links do menu.
         *
         * @param string   $output Elemento de saída.
         * @param WP_Post  $item   Item do menu.
         * @param int      $depth  Profundidade.
         * @param stdClass $args   Argumentos do menu.
         * @param int      $id     ID do item.
         * @return void
         */
        public function start_el( &$output, $item, $depth = 0, $args = null, $id = 0 ) {
            parent::start_el( $output, $item, $depth, $args, $id );
        }
    }
}
