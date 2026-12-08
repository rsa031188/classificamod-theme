<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function classificamod_price($price){ return $price ? esc_html('R$ '.number_format((float)$price,2,',','.')) : esc_html__('Preço sob consulta','classificamod'); }
function classificamod_ad_card(){ get_template_part('template-parts/content/content','ad-card'); }
function classificamod_breadcrumbs(){ if(function_exists('yoast_breadcrumb')){ yoast_breadcrumb('<nav class="cm-breadcrumbs" aria-label="Breadcrumb">','</nav>'); return; } if(function_exists('rank_math_the_breadcrumbs')){ echo '<nav class="cm-breadcrumbs" aria-label="Breadcrumb">'; rank_math_the_breadcrumbs(); echo '</nav>'; return; } echo '<nav class="cm-breadcrumbs" aria-label="Breadcrumb"><a href="'.esc_url(home_url('/')).'">'.esc_html__('Início','classificamod').'</a> / '.esc_html(get_the_title()).'</nav>'; }
