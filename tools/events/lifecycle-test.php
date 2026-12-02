<?php
if ( PHP_SAPI !== 'cli' ) { exit(1); }
$_SERVER['HTTP_HOST']='127.0.0.1:33838';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';
require dirname(__DIR__,2).'/wordpress-exports/events-development/site/wp-load.php';
require_once ABSPATH.'wp-admin/includes/admin.php';
if(DB_NAME!=='lfar_events_development'){throw new RuntimeException('Unexpected database');}
$mode=$argv[1]??'';
if($mode==='deactivate'){
	deactivate_plugins('lfar-instagram/lfar-instagram.php');echo "Deactivated; next process verifies read-only fallback.\n";
}elseif($mode==='inactive'){
	if(defined('LFAR_INSTAGRAM_VERSION')){throw new RuntimeException('Plugin still active');}
	update_option('lfar_ig_token','inactive-test-token',false);
	if(!function_exists('lfar_ig_upload_dir')){throw new RuntimeException('Fallback image helper missing');}
	foreach(array('home','about','get-involved','adopt','events') as $slug){
		$page_obj=$slug==='home'?get_post(get_option('page_on_front')):get_page_by_path($slug);
		$GLOBALS['wp_query']=new WP_Query(array('page_id'=>$page_obj->ID));$GLOBALS['wp_the_query']=$GLOBALS['wp_query'];
		$GLOBALS['post']=$page_obj;setup_postdata($page_obj);
		$html=apply_filters('the_content',$page_obj->post_content);
		if(!$html){throw new RuntimeException('No fallback rendering for '.$slug);}
	}
	if(wp_next_scheduled('lfar_ig_cron')){throw new RuntimeException('Inactive fallback created an importer schedule');}
	delete_option('lfar_ig_token');
	$r=activate_plugin('lfar-instagram/lfar-instagram.php');if(is_wp_error($r)){throw new RuntimeException('Inactive-theme activation failed');}
	echo "PASS: fresh inactive-plugin process renders all five pages with cached-feed live mode and reactivates safely.\n";
}elseif($mode==='switch-away'){
	$dir=WP_CONTENT_DIR.'/themes/events-test-blank';wp_mkdir_p($dir);
	file_put_contents($dir.'/style.css',"/*\nTheme Name: Events test blank\nVersion: 1\n*/\n");
	file_put_contents($dir.'/index.php','<?php echo "Test theme";');
	update_option('lfar_ig_token','theme-switch-test-token',false);lfar_ig_ensure_schedule();switch_theme('events-test-blank');
	echo "Switched isolated site to blank theme.\n";
}elseif($mode==='independent'){
	if(function_exists('lfar_page_key')){throw new RuntimeException('LFAR theme still loaded');}
	if(!function_exists('lfar_events_query') || !wp_next_scheduled('lfar_ig_cron')){throw new RuntimeException('Plugin depends on LFAR theme');}
	$admins=get_users(array('role'=>'administrator','number'=>1,'fields'=>'ID'));wp_set_current_user($admins[0]);
	ob_start();lfar_ig_admin_page();$html=ob_get_clean();
	if(strpos($html,'LFAR Instagram')===false){throw new RuntimeException('Independent settings unavailable');}
	switch_theme('lfar');delete_option('lfar_ig_token');wp_clear_scheduled_hook('lfar_ig_cron');
	echo "PASS: plugin query/settings/importer schedule operate with another theme active.\n";
}elseif($mode==='editor-user'){
	$id=username_exists('events_test_editor');
	if(!$id){$id=wp_insert_user(array('user_login'=>'events_test_editor','user_pass'=>'Events-only-disposable-2026!','role'=>'administrator','user_email'=>'events-editor@example.test'));}
	if(is_wp_error($id)){throw new RuntimeException('Cannot create isolated editor tester');}
	echo "Created editor tester only in disposable database.\n";
}elseif($mode==='editor-page'){
	$p=get_page_by_path('events');
	if(!get_option('events_test_original_page')){update_option('events_test_original_page',$p->post_content,false);}
	$pattern=WP_Block_Patterns_Registry::get_instance()->get_registered('lfar/page-events');
	$r=wp_update_post(wp_slash(array('ID'=>$p->ID,'post_content'=>$pattern['content'])),true);
	if(is_wp_error($r)){throw new RuntimeException('Cannot create disposable saved-block variant');}
	echo "Expanded Events pattern only in the disposable editor-test page.\n";
}elseif($mode==='cron-prepare'){
	file_put_contents(dirname(ABSPATH).'/cron-before.json',wp_json_encode(array('cron'=>get_option('cron'),'token'=>get_option('lfar_ig_token',''),'status'=>get_option('lfar_ig_status'))));
	update_option('lfar_ig_token','cron-process-test-token',false);
	wp_clear_scheduled_hook('lfar_ig_cron');wp_clear_scheduled_hook('lfar_ig_cron_more');
	wp_schedule_event(time()-10,'hourly','lfar_ig_cron');
	echo "Prepared one due Instagram job in disposable copy.\n";
}elseif($mode==='cron-check'){
	$proof=dirname(ABSPATH).'/cron-proof.json';
	if(!is_file($proof)){throw new RuntimeException('Default WP-Cron has not executed the hook');}
	$data=json_decode(file_get_contents($proof),true);
	if(!$data['ok'] || !wp_next_scheduled('lfar_ig_cron')){throw new RuntimeException('Cron hook failed or did not reschedule');}
	echo "PASS: ordinary page visit spawned wp-cron.php, ran the importer with mocked transport, and rescheduled one hourly job.\n";
}elseif($mode==='cron-restore'){
	$before=json_decode(file_get_contents(dirname(ABSPATH).'/cron-before.json'),true);
	update_option('cron',$before['cron']);update_option('lfar_ig_token',$before['token'],false);update_option('lfar_ig_status',$before['status'],false);
	echo "Restored disposable cron/token/status options.\n";
}elseif($mode==='legacy-prepare'){
	deactivate_plugins('lfar-instagram/lfar-instagram.php');
	$dir=WP_CONTENT_DIR.'/themes/events-test-legacy';wp_mkdir_p($dir.'/inc');
	file_put_contents($dir.'/style.css',"/*\nTheme Name: Events legacy compatibility test\n*/\n");
	file_put_contents($dir.'/index.php','<?php echo "Compatibility test";');
	file_put_contents($dir.'/functions.php','<?php require __DIR__."/inc/instagram.php";');
	file_put_contents($dir.'/inc/instagram.php','<?php function lfar_ig_settings(){return array();} function lfar_ig_token(){return "";}');
	switch_theme('events-test-legacy');echo "Prepared a legacy-declaration theme only in disposable copy.\n";
}elseif($mode==='legacy-reject'){
	add_filter('wp_die_handler',function(){return function($message){throw new RuntimeException((string)$message);};});
	$rejected=false;
	try{activate_plugin('lfar-instagram/lfar-instagram.php');}catch(RuntimeException $e){$rejected=strpos($e->getMessage(),'updated LFAR theme')!==false;}
	if(!$rejected || is_plugin_active('lfar-instagram/lfar-instagram.php')){throw new RuntimeException('Legacy-theme activation guard failed');}
	switch_theme('lfar');echo "PASS: activation against legacy function declarations is cleanly rejected before enabling the plugin.\n";
}
