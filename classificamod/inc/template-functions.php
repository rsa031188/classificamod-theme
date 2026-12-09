<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function classificamod_listing_post_type(){ return post_type_exists( 'listing' ) ? 'listing' : 'ad'; }
function classificamod_listing_archive_url(){ return get_post_type_archive_link( classificamod_listing_post_type() ); }
function classificamod_state_options(){ if ( taxonomy_exists( 'listing_state' ) ) { $terms=get_terms(array('taxonomy'=>'listing_state','hide_empty'=>false,'orderby'=>'name','order'=>'ASC')); if(!is_wp_error($terms)){ $options=array(); foreach($terms as $term){$options[strtoupper($term->slug)]=$term->name;} return $options; } } return array('AC'=>'Acre','AL'=>'Alagoas','AP'=>'Amapá','AM'=>'Amazonas','BA'=>'Bahia','CE'=>'Ceará','DF'=>'Distrito Federal','ES'=>'Espírito Santo','GO'=>'Goiás','MA'=>'Maranhão','MT'=>'Mato Grosso','MS'=>'Mato Grosso do Sul','MG'=>'Minas Gerais','PA'=>'Pará','PB'=>'Paraíba','PR'=>'Paraná','PE'=>'Pernambuco','PI'=>'Piauí','RJ'=>'Rio de Janeiro','RN'=>'Rio Grande do Norte','RS'=>'Rio Grande do Sul','RO'=>'Rondônia','RR'=>'Roraima','SC'=>'Santa Catarina','SP'=>'São Paulo','SE'=>'Sergipe','TO'=>'Tocantins'); }
function classificamod_query_ads($args=array()){
    $base=array('post_type'=>classificamod_listing_post_type(),'post_status'=>'publish','posts_per_page'=>get_option('posts_per_page',12),'s'=>sanitize_text_field(wp_unslash($_GET['s']??''))); $args=wp_parse_args($args,$base); $tax_query=array('relation'=>'AND');
    $taxonomies=array('ad_category'=>'listing_category','listing_category'=>'listing_category','listing_type'=>'listing_type','ad_type'=>'listing_type','ad_condition'=>'listing_condition','listing_condition'=>'listing_condition','ad_state'=>'listing_state','listing_state'=>'listing_state');
    foreach($taxonomies as $query_key=>$taxonomy){if(!empty($_GET[$query_key])){$values=(array)$_GET[$query_key];$tax_query[]=array('taxonomy'=>$taxonomy,'field'=>'slug','terms'=>array_map('sanitize_title',$values));}}
    if(count($tax_query)>1)$args['tax_query']=$tax_query;
    $meta_query=array('relation'=>'AND'); $min=isset($_GET['min_price'])&&is_numeric($_GET['min_price'])?(float)$_GET['min_price']:null; $max=isset($_GET['max_price'])&&is_numeric($_GET['max_price'])?(float)$_GET['max_price']:null;
    if($min!==null)$meta_query[]=array('key'=>'_listing_price','value'=>$min,'type'=>'NUMERIC','compare'=>'>='); if($max!==null)$meta_query[]=array('key'=>'_listing_price','value'=>$max,'type'=>'NUMERIC','compare'=>'<=');
    foreach(array('city'=>'_listing_city','neighborhood'=>'_listing_neighborhood','postcode'=>'_listing_postcode') as $param=>$key){if(!empty($_GET[$param]))$meta_query[]=array('key'=>$key,'value'=>sanitize_text_field(wp_unslash($_GET[$param])),'compare'=>'LIKE');}
    if(!empty($meta_query)&&count($meta_query)>1)$args['meta_query']=$meta_query;
    $sort=sanitize_key($_GET['sort']??''); if('price_asc'===$sort||'price_desc'===$sort){$args['meta_key']='_listing_price';$args['orderby']='meta_value_num';$args['order']='price_asc'===$sort?'ASC':'DESC';} elseif('relevance'===$sort){$args['orderby']='relevance';} else {$args['orderby']='date';$args['order']='DESC';}
    return new WP_Query($args);
}
function classificamod_register_meta(){foreach(array('_ad_price','_ad_condition','_ad_location_state','_ad_location_city','_ad_contact_phone','_ad_contact_whatsapp','_ad_gallery','_ad_expires_at','_ad_status','_ad_featured','_ad_views') as $key){register_post_meta('ad',$key,array('show_in_rest'=>true,'single'=>true,'auth_callback'=>function(){return current_user_can('edit_posts');},'sanitize_callback'=>'sanitize_text_field'));}}
add_action('init','classificamod_register_meta');
function classificamod_apply_listing_filters($query){
    if(is_admin()||!$query->is_main_query()||!($query->is_post_type_archive('listing')||$query->is_post_type_archive('ad')||$query->is_search()))return;
    $public_post_type=classificamod_listing_post_type();
    if($query->is_search()&&isset($_GET['post_type'])){
        $requested_post_type=sanitize_key(wp_unslash($_GET['post_type']));
        if(!in_array($requested_post_type,array('listing','ad'),true))return;
        if('ad'=== $requested_post_type && post_type_exists('ad'))$public_post_type='ad';
    }
    if($query->is_post_type_archive('ad')&&post_type_exists('ad'))$public_post_type='ad';
    $filters=classificamod_query_ads(array('posts_per_page'=>get_option('posts_per_page',12),'paged'=>max(1,get_query_var('paged'))));
    $query->set('post_type',$public_post_type);
    $query->set('post_status','publish');
    $query->set('posts_per_page',$filters->query_vars['posts_per_page']);
    if(isset($filters->query_vars['s']))$query->set('s',$filters->query_vars['s']);
    foreach(array('tax_query','meta_query','meta_key','orderby','order','paged') as $key){
        if(isset($filters->query_vars[$key]))$query->set($key,$filters->query_vars[$key]);
    }
}
add_action('pre_get_posts','classificamod_apply_listing_filters');
