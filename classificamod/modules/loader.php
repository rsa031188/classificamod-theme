<?php
if(!defined('ABSPATH'))exit; function classificamod_load_modules(){ $base=get_template_directory().'/modules/'; foreach(classificamod_active_modules() as $slug){$file=$base.$slug.'/functions.php'; if(file_exists($file))require_once $file;} } add_action('after_setup_theme','classificamod_load_modules',20);
