<?php
/** CLI-only installation/verification on the specifically approved Local instance. No API fetch. */
if ( PHP_SAPI !== 'cli' ) { exit(1); }
define('DISABLE_WP_CRON',true);define('WP_HTTP_BLOCK_EXTERNAL',true);
$_SERVER['HTTP_HOST']='los-feliz-animal-rescue.local';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';
require 'C:/Users/jeffr/Local Sites/los-feliz-animal-rescue/app/public/wp-load.php';
require_once ABSPATH.'wp-admin/includes/admin.php';
global $wpdb,$wp_version;
$datadir=str_replace('\\','/',$wpdb->get_var('SELECT @@datadir'));
if(DB_NAME!=='local' || get_option('home')!=='http://los-feliz-animal-rescue.local' || strpos($datadir,'/Local/run/60LUuDI-c/mysql/data')===false){throw new RuntimeException('Unexpected target; refusing install');}
$base=dirname(__DIR__,2).'/wordpress-exports/events-local-backup';
wp_mkdir_p($base);
$state=array('wordpress'=>$wp_version,'theme'=>wp_get_theme()->get('Version'),'timezone'=>wp_timezone_string(),
	'settings_hash'=>hash('sha256',serialize(get_option('lfar_ig_settings'))),'token_hash'=>hash('sha256',lfar_ig_token()),'pages'=>array());
foreach(array('home','events','adopt') as $slug){$p=get_page_by_path($slug);$state['pages'][$slug]=array('id'=>$p->ID,'hash'=>hash('sha256',$p->post_content),'pattern'=>strpos($p->post_content,'wp:pattern')!==false);}
$mode=$argv[1]??'verify';
if($mode==='before'){
	file_put_contents($base.'/before.json',wp_json_encode($state,JSON_PRETTY_PRINT));
	echo wp_json_encode(array('target'=>'approved Local site','wordpress'=>$wp_version,'timezone'=>$state['timezone'],'events_pattern'=>$state['pages']['events']['pattern'],'connection_present'=>lfar_ig_token()!==''),JSON_PRETTY_PRINT)."\n";exit;
}
if($mode==='activate'){
	$r=activate_plugin('lfar-instagram/lfar-instagram.php');if(is_wp_error($r)){throw new RuntimeException($r->get_error_message());}
	echo "Activated LFAR Instagram on approved Local; no manual fetch performed.\n";exit;
}
$before=json_decode(file_get_contents($base.'/before.json'),true);
foreach(array('settings_hash','token_hash','pages') as $key){if($before[$key]!==$state[$key]){throw new RuntimeException('Unexpected change to preserved '.$key);}}
$jobs=0;foreach(_get_cron_array() as $hooks){if(isset($hooks['lfar_ig_cron'])){$jobs+=count($hooks['lfar_ig_cron']);}}
$state['hourly_jobs']=$jobs;$state['plugin']=LFAR_INSTAGRAM_VERSION;$state['archive_past_count']=lfar_events_query()['total'];$state['upcoming_count']=count(lfar_events_upcoming());
$state['schema']=get_option('lfar_events_schema');$state['preserved_settings_token_pages']=true;
foreach($wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type='lfar_ig_event'") as $id){$p=get_post_meta($id,'_lfar_data',true);if(($p['account_id']??'')==='990000000000001'){throw new RuntimeException('Fixture account present in Local');}}
file_put_contents($base.'/after.json',wp_json_encode($state,JSON_PRETTY_PRINT));
echo wp_json_encode(array('target'=>'approved Local','plugin'=>$state['plugin'],'theme'=>$state['theme'],'hourly_jobs'=>$jobs,'upcoming'=>$state['upcoming_count'],'past'=>$state['archive_past_count'],'preserved_settings_token_pages'=>true,'no_fixtures'=>true),JSON_PRETTY_PRINT)."\n";
