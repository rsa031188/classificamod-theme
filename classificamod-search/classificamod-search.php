<?php
/**
 * Plugin Name: ClassificaMod Search
 * Description: Search and filters over the Core listing CPT, taxonomies and metadata.
 * Version: 1.0.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Text Domain: classificamod-search
 */
if ( ! defined( 'ABSPATH' ) ) { exit; } if ( defined( 'CLASSIFICAMOD_SEARCH_BOOTSTRAPPED' ) ) { return; }
define( 'CLASSIFICAMOD_SEARCH_BOOTSTRAPPED', true ); define( 'CLASSIFICAMOD_SEARCH_VERSION', '1.0.0' );
final class ClassificaMod_Search {
	public function __construct(){add_action('rest_api_init',array($this,'routes')); }
	public static function activate(){flush_rewrite_rules();} public static function deactivate(){flush_rewrite_rules();}
	public function routes(){register_rest_route('classificamod-search/v1','/listings',array('methods'=>'GET','permission_callback'=>'__return_true','callback'=>array($this,'search')));}
	public function search($request){
		$args=array('post_type'=>'listing','post_status'=>'publish','s'=>sanitize_text_field((string)$request->get_param('search')),'posts_per_page'=>min(100,max(1,absint($request->get_param('per_page')?:12))),'paged'=>max(1,absint($request->get_param('page'))));
		$tax_query=array('relation'=>'AND');
		foreach(array('category'=>'listing_category','type'=>'listing_type','condition'=>'listing_condition','state'=>'listing_state','location'=>'listing_location','brand'=>'listing_brand','feature'=>'listing_feature') as $param=>$taxonomy){$value=$request->get_param($param);if($value)$tax_query[]=array('taxonomy'=>$taxonomy,'field'=>'slug','terms'=>is_array($value)?array_map('sanitize_title',$value):sanitize_title($value),'include_children'=>true);}
		if(count($tax_query)>1)$args['tax_query']=$tax_query;
		$meta=array();
		foreach(array('min_price'=>'>=','max_price'=>'<=') as $param=>$compare){$value=$request->get_param($param);if(is_numeric($value))$meta[]=array('key'=>'_listing_price','value'=>(float)$value,'type'=>'NUMERIC','compare'=>$compare);}
		if($meta)$args['meta_query']=$meta;
		$sort=sanitize_key((string)$request->get_param('sort'));if(in_array($sort,array('price_asc','price_desc'),true)){ $args['meta_key']='_listing_price';$args['orderby']='meta_value_num';$args['order']='price_asc'=== $sort?'ASC':'DESC'; }else{$args['orderby']='date';$args['order']='DESC';}
		$query=new WP_Query($args);$items=array();
		foreach($query->posts as $post){
			$until=get_post_meta($post->ID,'_cm_boost_sponsored_until',true);$sponsored='publish'===get_post_status($post->ID)&&$until&&strtotime($until)>time();
			$items[]=array('id'=>$post->ID,'title'=>get_the_title($post),'url'=>get_permalink($post),'excerpt'=>wp_trim_words(wp_strip_all_tags($post->post_content),25),'price'=>get_post_meta($post->ID,'_listing_price',true),'city'=>get_post_meta($post->ID,'_listing_city',true),'thumbnail'=>get_the_post_thumbnail_url($post,'medium'),'sponsored'=>$sponsored);
		}
		return rest_ensure_response(array('items'=>$items,'total'=>(int)$query->found_posts,'pages'=>(int)$query->max_num_pages));
	}
}
register_activation_hook( __FILE__, array( 'ClassificaMod_Search', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClassificaMod_Search', 'deactivate' ) );
new ClassificaMod_Search();
