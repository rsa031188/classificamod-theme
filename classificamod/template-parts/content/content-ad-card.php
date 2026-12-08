<?php
$post_type = get_post_type();
$is_listing = 'listing' === $post_type;
$prefix = $is_listing ? '_listing_' : '_ad_';
$taxonomy = $is_listing ? 'listing_category' : 'ad_category';
$condition = get_post_meta( get_the_ID(), $prefix . 'condition', true );
if ( ! $condition ) { $condition_terms = get_the_terms( get_the_ID(), $is_listing ? 'listing_condition' : 'ad_condition' ); $condition = ( $condition_terms && ! is_wp_error( $condition_terms ) ) ? $condition_terms[0]->name : ''; }
$category = get_the_terms( get_the_ID(), $taxonomy );
$location = get_post_meta( get_the_ID(), $prefix . 'location_city', true );
$state = get_post_meta( get_the_ID(), $prefix . ( $is_listing ? 'state' : 'location_state' ), true );
if ( ! $state && $is_listing ) { $state_terms = get_the_terms( get_the_ID(), 'listing_state' ); $state = ( $state_terms && ! is_wp_error( $state_terms ) ) ? $state_terms[0]->name : ''; }
?>
<article class="ad-card"><a href="<?php the_permalink(); ?>" aria-label="<?php echo esc_attr( get_the_title() ); ?>"><?php if ( has_post_thumbnail() ) : the_post_thumbnail( 'classificamod-card', array( 'class' => 'ad-card__image', 'loading' => 'lazy' ) ); else : ?><div class="ad-image-placeholder" aria-hidden="true">◆<?php endif; ?><?php if ( $condition ) : ?><span class="ad-condition-badge <?php echo esc_attr( sanitize_title( $condition ) ); ?>"><?php echo esc_html( $condition ); ?></span><?php endif; ?><?php if ( ! has_post_thumbnail() ) : ?></div><?php endif; ?></a><div class="ad-card__body"><?php if ( ! empty( $category ) && ! is_wp_error( $category ) ) : ?><div class="ad-category-tag"><?php echo esc_html( $category[0]->name ); ?></div><?php endif; ?><h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3><div class="ad-card__price"><?php echo classificamod_price( get_post_meta( get_the_ID(), $prefix . 'price', true ) ); ?></div><div class="ad-card__meta"><span aria-hidden="true">⌖</span><?php echo esc_html( trim( $location . ( $state ? ', ' . $state : '' ) ) ); ?></div></div></article>
