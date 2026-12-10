<?php
get_header();
while ( have_posts() ) :
	the_post();
	$gallery = (array) get_post_meta( get_the_ID(), '_listing_gallery', true );
	$thumbnail_id = get_post_thumbnail_id();
	if ( $thumbnail_id && ! in_array( $thumbnail_id, $gallery, true ) ) { array_unshift( $gallery, $thumbnail_id ); }
	$gallery = array_slice( $gallery, 0, 5 );
	$city = get_post_meta( get_the_ID(), '_listing_city', true );
	$neighborhood = get_post_meta( get_the_ID(), '_listing_neighborhood', true );
	$postcode = get_post_meta( get_the_ID(), '_listing_postcode', true );
	$phone = get_post_meta( get_the_ID(), '_listing_phone', true );
	$whatsapp = get_post_meta( get_the_ID(), '_listing_whatsapp', true );
	$email = get_post_meta( get_the_ID(), '_listing_contact_email', true );
	$website = get_post_meta( get_the_ID(), '_listing_website', true );
	?>
	<article class="section cm-container single-ad">
		<?php do_action( 'classificamod_before_content' ); ?>
		<div class="single-ad__layout">
			<div class="cm-gallery">
				<div class="cm-gallery__main">
					<?php if ( $gallery ) : ?>
						<img src="<?php echo esc_url( wp_get_attachment_image_url( $gallery[0], 'large' ) ); ?>" alt="<?php echo esc_attr( get_the_title() ); ?>" loading="eager">
					<?php else : ?>
						<div class="ad-image-placeholder" aria-hidden="true">◆</div>
					<?php endif; ?>
				</div>
				<?php if ( count( $gallery ) > 1 ) : ?>
					<div class="cm-gallery__thumbs">
						<?php foreach ( $gallery as $image_id ) : ?>
							<a href="<?php echo esc_url( wp_get_attachment_image_url( $image_id, 'large' ) ); ?>"><img src="<?php echo esc_url( wp_get_attachment_image_url( $image_id, 'thumbnail' ) ); ?>" alt="" loading="lazy"></a>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
			<div>
				<h1><?php the_title(); ?></h1>
				<p class="cm-price"><?php echo classificamod_price( get_post_meta( get_the_ID(), '_listing_price', true ) ); ?></p>
				<p class="ad-card__meta"><?php echo esc_html( trim( $neighborhood . ( $city ? ', ' . $city : '' ) . ( $postcode ? ' — ' . $postcode : '' ) ) ); ?></p>
				<?php if ( $phone ) : ?><p><strong><?php esc_html_e( 'Telefone:', 'classificamod' ); ?></strong> <?php echo esc_html( $phone ); ?></p><?php endif; ?>
				<?php if ( $email ) : ?><p><a href="<?php echo esc_url( 'mailto:' . $email ); ?>"><?php echo esc_html( $email ); ?></a></p><?php endif; ?>
				<?php if ( $website ) : ?><p><a href="<?php echo esc_url( $website ); ?>" target="_blank" rel="nofollow noopener"><?php esc_html_e( 'Visitar site ou link externo', 'classificamod' ); ?></a></p><?php endif; ?>
				<?php if ( $whatsapp ) : ?><p><a class="button button--primary" href="<?php echo esc_url( 'https://wa.me/' . preg_replace( '/\D+/', '', $whatsapp ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Conversar no WhatsApp', 'classificamod' ); ?></a></p><?php endif; ?>
				<?php if ( shortcode_exists( 'classificamod_favorites' ) ) { echo do_shortcode( '[classificamod_favorites]' ); } ?>
			</div>
		</div>
		<div class="section">
			<h2><?php esc_html_e( 'Descrição', 'classificamod' ); ?></h2>
			<div class="single-ad__description"><?php the_content(); ?></div>
			<?php do_action( 'classificamod_after_ad_content' ); ?>
			<?php if ( shortcode_exists( 'cm_messaging' ) ) { echo do_shortcode( '[cm_messaging]' ); } ?>
			<?php if ( shortcode_exists( 'cm_reviews' ) ) { echo do_shortcode( '[cm_reviews]' ); } ?>
		</div>
	</article>
<?php endwhile; ?>
<?php get_footer(); ?>
