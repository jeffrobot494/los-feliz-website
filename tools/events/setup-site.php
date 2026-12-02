<?php
if ( PHP_SAPI !== 'cli' ) { exit(1); }
$_SERVER['HTTP_HOST']='127.0.0.1:33838'; $_SERVER['REQUEST_URI']='/'; $_SERVER['REQUEST_METHOD']='GET';
require dirname(__DIR__,2).'/wordpress-exports/events-development/site/wp-load.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
if ( DB_NAME!=='lfar_events_development' || wp_get_environment_type()!=='local' ) { throw new RuntimeException('Unexpected target'); }
$r=activate_plugin('lfar-instagram/lfar-instagram.php');
if(is_wp_error($r)){throw new RuntimeException($r->get_error_message());}
if(file_exists(WP_PLUGIN_DIR.'/fluentform/fluentform.php')){activate_plugin('fluentform/fluentform.php');}
echo "Plugin activation succeeded against the updated inactive-plugin theme.\n";
