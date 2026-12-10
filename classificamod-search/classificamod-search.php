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
	public function __construct(){add_action('rest_api_init',array($this,'routes'));add_action('wp_enqueue_scripts',array($this,'enqueue_styles'));add_shortcode('cm_search',array($this,'shortcode')); }
	public function enqueue_styles(){wp_enqueue_style('classificamod-search',plugins_url('assets/css/search.css',__FILE__),array(),CLASSIFICAMOD_SEARCH_VERSION);}
	public static function activate(){flush_rewrite_rules();} public static function deactivate(){flush_rewrite_rules();}
	public function routes(){register_rest_route('classificamod-search/v1','/listings',array('methods'=>'GET','permission_callback'=>'__return_true','callback'=>array($this,'search')));}
	public function search($request){
		$min=$request->get_param('min_price');$max=$request->get_param('max_price');
		if(null!==$min&&(!is_numeric($min)||(float)$min<0)||null!==$max&&(!is_numeric($max)||(float)$max<0))return new WP_Error('invalid_price','Price filters must be non-negative numbers.',array('status'=>400));
		if(null!==$min&&null!==$max&&(float)$min>(float)$max)return new WP_Error('invalid_price_range','Minimum price must not exceed maximum price.',array('status'=>400));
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
			$sponsored='publish'===get_post_status($post->ID)&&(bool)apply_filters('classificamod_boost_sponsored',false,$post->ID);
			$items[]=array('id'=>$post->ID,'title'=>get_the_title($post),'url'=>get_permalink($post),'excerpt'=>wp_trim_words(wp_strip_all_tags($post->post_content),25),'price'=>get_post_meta($post->ID,'_listing_price',true),'city'=>get_post_meta($post->ID,'_listing_city',true),'thumbnail'=>get_the_post_thumbnail_url($post,'medium'),'sponsored'=>$sponsored);
		}
		return rest_ensure_response(array('items'=>$items,'total'=>(int)$query->found_posts,'pages'=>(int)$query->max_num_pages));
	}
	public function shortcode(){
		$request=new WP_REST_Request('GET','/classificamod-search/v1/listings');
		$fields=array('search'=>'cm_search','category'=>'cm_category','type'=>'cm_type','condition'=>'cm_condition','state'=>'cm_state','location'=>'cm_location','min_price'=>'cm_min_price','max_price'=>'cm_max_price','sort'=>'cm_sort');
		foreach($fields as $param=>$key){$value=wp_unslash($_GET[$key]??'');if(!is_scalar($value)||''===(string)$value)continue;$request->set_param($param,sanitize_text_field((string)$value));}
		$page=max(1,absint($_GET['cm_page']??1));$request->set_param('page',$page);
		$response=$this->search($request);if(is_wp_error($response))return '<p role="alert">'.esc_html($response->get_error_message()).'</p>';$data=$response->get_data();
		$taxonomies=array('category'=>'listing_category','type'=>'listing_type','condition'=>'listing_condition','state'=>'listing_state','location'=>'listing_location');
		ob_start();
		?>
		<form method="get" class="cm-search-filters">
			<label><?php esc_html_e('Search','classificamod-search'); ?><input type="search" name="cm_search" value="<?php echo esc_attr($request->get_param('search')); ?>"></label>
			<?php foreach($taxonomies as $param=>$taxonomy): if(!taxonomy_exists($taxonomy))continue;$terms=get_terms(array('taxonomy'=>$taxonomy,'hide_empty'=>false));if(is_wp_error($terms)||!$terms)continue;$key=$fields[$param]; ?>
			<label><?php echo esc_html(ucfirst($param)); ?><select name="<?php echo esc_attr($key); ?>"><option value=""><?php esc_html_e('All','classificamod-search'); ?></option><?php foreach($terms as $term): ?><option value="<?php echo esc_attr($term->slug); ?>" <?php selected($request->get_param($param),$term->slug); ?>><?php echo esc_html($term->name); ?></option><?php endforeach; ?></select></label>
			<?php endforeach; ?>
			<label><?php esc_html_e('Minimum price','classificamod-search'); ?><input type="number" min="0" step="0.01" name="cm_min_price" value="<?php echo esc_attr($request->get_param('min_price')); ?>"></label>
			<label><?php esc_html_e('Maximum price','classificamod-search'); ?><input type="number" min="0" step="0.01" name="cm_max_price" value="<?php echo esc_attr($request->get_param('max_price')); ?>"></label>
			<label><?php esc_html_e('Sort','classificamod-search'); ?><select name="cm_sort"><option value="recent" <?php selected($request->get_param('sort'),'recent'); ?>><?php esc_html_e('Recent','classificamod-search'); ?></option><option value="price_asc" <?php selected($request->get_param('sort'),'price_asc'); ?>><?php esc_html_e('Price: low to high','classificamod-search'); ?></option><option value="price_desc" <?php selected($request->get_param('sort'),'price_desc'); ?>><?php esc_html_e('Price: high to low','classificamod-search'); ?></option></select></label>
			<button type="submit"><?php esc_html_e('Search listings','classificamod-search'); ?></button>
		</form>
		<div class="cm-search-results" aria-live="polite">
		<?php if(!$data['items']): ?><p><?php esc_html_e('No listings found.','classificamod-search'); ?></p><?php else: foreach($data['items'] as $item): ?>
		<article class="cm-search-result"><?php if($item['thumbnail']): ?><a href="<?php echo esc_url($item['url']); ?>"><img src="<?php echo esc_url($item['thumbnail']); ?>" alt=""></a><?php endif; ?><h2><a href="<?php echo esc_url($item['url']); ?>"><?php echo esc_html($item['title']); ?></a></h2><?php if($item['sponsored']): ?><span class="cm-sponsored"><?php esc_html_e('Sponsored','classificamod-search'); ?></span><?php endif; ?><p><?php echo esc_html($item['excerpt']); ?></p><?php if(''!==$item['price']): ?><p><?php echo esc_html(number_format_i18n((float)$item['price'],2)); ?></p><?php endif; ?><?php if($item['city']): ?><p><?php echo esc_html($item['city']); ?></p><?php endif; ?></article>
		<?php endforeach; endif; ?>
		</div>
		<?php if($data['pages']>1): ?><nav class="cm-search-pagination" aria-label="<?php esc_attr_e('Search pages','classificamod-search'); ?>"><?php if($page>1): ?><a href="<?php echo esc_url(add_query_arg('cm_page',$page-1)); ?>"><?php esc_html_e('Previous','classificamod-search'); ?></a><?php endif; ?> <span><?php echo esc_html(sprintf(__('%1$d of %2$d','classificamod-search'),$page,$data['pages'])); ?></span> <?php if($page<$data['pages']): ?><a href="<?php echo esc_url(add_query_arg('cm_page',$page+1)); ?>"><?php esc_html_e('Next','classificamod-search'); ?></a><?php endif; ?></nav><?php endif; ?>
		<?php
		return ob_get_clean();
	}
}
register_activation_hook( __FILE__, array( 'ClassificaMod_Search', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ClassificaMod_Search', 'deactivate' ) );
new ClassificaMod_Search();
