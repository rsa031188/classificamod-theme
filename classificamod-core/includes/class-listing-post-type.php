<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
class ClassificaMod_Listing_Post_Type {
    public function __construct() { add_action( 'init', array( $this, 'register' ) ); }
    public function register() { register_post_type( 'listing', array(
        'labels'=>array('name'=>__('Anúncios','classificamod-core'),'singular_name'=>__('Anúncio','classificamod-core'),'add_new_item'=>__('Adicionar anúncio','classificamod-core'),'edit_item'=>__('Editar anúncio','classificamod-core')),
        'public'=>true,'show_in_rest'=>true,'menu_icon'=>'dashicons-megaphone','supports'=>array('title','editor','excerpt','thumbnail','author','comments','custom-fields'),'capability_type'=>array('listing','listings'),'map_meta_cap'=>true,'has_archive'=>true,'rewrite'=>array('slug'=>'anuncios'),'template'=>array(),
    ) ); register_post_type( 'listing_plan', array('labels'=>array('name'=>__('Planos','classificamod-core'),'singular_name'=>__('Plano','classificamod-core')),'public'=>false,'show_ui'=>true,'show_in_rest'=>true,'menu_icon'=>'dashicons-tickets-alt','supports'=>array('title','editor','thumbnail'))); register_post_type( 'listing_review', array('labels'=>array('name'=>__('Avaliações','classificamod-core'),'singular_name'=>__('Avaliação','classificamod-core')),'public'=>false,'show_ui'=>true,'show_in_rest'=>true,'supports'=>array('title','editor','author','custom-fields'))); }
}
