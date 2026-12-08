<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function classificamod_sanitize_text($v){ return sanitize_text_field($v); } function classificamod_sanitize_url($v){ return esc_url_raw($v); } function classificamod_sanitize_hex($v){ return sanitize_hex_color($v) ?: '#2457d6'; } function classificamod_sanitize_int($v){ return absint($v); } function classificamod_sanitize_bool($v){ return (bool)$v; }
