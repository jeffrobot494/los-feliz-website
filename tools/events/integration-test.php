<?php
/** Run only through dev-environment.py against its disposable database. */
if ( PHP_SAPI !== 'cli' ) { exit(1); }
$_SERVER['HTTP_HOST']='127.0.0.1:33838'; $_SERVER['REQUEST_URI']='/events/'; $_SERVER['REQUEST_METHOD']='GET';
require dirname(__DIR__,2).'/wordpress-exports/events-development/site/wp-load.php';
require_once ABSPATH.'wp-admin/includes/admin.php';
require __DIR__.'/fixtures.php';
require __DIR__.'/lfar-events-page-update.php';
lfar_events_fixture_guard();
$assertions=0;
function ev_assert($condition,$message){global $assertions;if(!$condition){throw new RuntimeException($message);} $assertions++;}
function ev_ok($result,$message){ev_assert(!is_wp_error($result),$message);return $result;}
global $wpdb,$wp_version;
ev_assert($wp_version==='7.1.5','WordPress must match aligned 7.1.5');
ev_assert(wp_timezone_string()==='America/Los_Angeles','Site timezone must match Los Angeles');
$admin=get_users(array('role'=>'administrator','number'=>1,'fields'=>'ID'));wp_set_current_user($admin[0]);
$home=get_page_by_path('home');$events=get_page_by_path('events');
$home_before=$home->post_content;$events_before=$events->post_content;
$settings_before=get_option('lfar_ig_settings');$posts_before=get_option('lfar_ig_posts');
$status_before=get_option('lfar_ig_status');$token_before=get_option('lfar_ig_token','');
$hidden_before=get_option('lfar_ig_hidden',array());
$settings=lfar_ig_settings();$settings['event_tags']='event events';update_option('lfar_ig_settings',$settings,false);
// This DB is disposable. Remove its automatically migrated cache records for exact fixture counts.
foreach($wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type='lfar_ig_event'") as $id){wp_delete_post($id,true);}
try {
	lfar_events_fixture_load();
	$r=lfar_events_query();ev_assert($r['total']===83 && $r['pages']===5,'Expected 83 past records on five pages');
	foreach(array(20,20,20,20,3) as $i=>$count){ev_assert(count(lfar_events_query('',$i+1)['items'])===$count,'Wrong page size');}
	ev_assert(count(lfar_events_upcoming())===3,'Expected three upcoming events');
	lfar_events_fixture_load();ev_assert(lfar_events_query()['total']===83,'Repeated upserts created duplicates');
	ev_assert(lfar_events_query('ADOPTION')['total']===lfar_events_query('#adoption')['total'],'Case/# normalization mismatch');
	ev_assert(lfar_events_query('needle12')['total']===1,'Full caption body-only search failed');
	ev_assert(lfar_events_query('adoption needle12')['total']===1,'AND matching failed');
	ev_assert(lfar_events_query('fundraiser needle12')['total']===0,'Terms did not narrow results');
	ev_assert(lfar_events_query('100%')['total']===1,'Literal percent matching failed');
	ev_assert(lfar_events_query('under_score')['total']===1,'Literal underscore matching failed');
	ev_assert(lfar_events_query('[brackets]')['total']===1,'Literal punctuation matching failed');
	ev_assert(lfar_events_query('CAFÉ')['total']===1 && lfar_events_query('cafe')['total']===0,'Literal accent/case search semantics failed');
	ev_assert(is_array(lfar_events_query("\xFF")),'Invalid UTF-8 query did not normalize safely');
	ev_assert(lfar_events_query("' OR 1=1 --")['total']===0,'SQL punctuation must remain literal');
	ev_assert(lfar_events_query('needle83')['total']===0,'Future event leaked into archive');
	ev_assert(lfar_events_query('',999)['page']===5,'High page was not clamped');
	ev_assert(lfar_events_query('',array(9))['page']===1,'Malformed page not rejected');
	ev_assert(lfar_events_query(array('x'))['query']==='','Malformed search not rejected');
	ev_assert(mb_strlen(lfar_events_query(str_repeat('a',200))['query'])===160,'Search length not capped');
	$all=array();for($i=1;$i<=5;$i++){$all=array_merge($all,array_column(lfar_events_query('',$i)['items'],'id'));}
	ev_assert(count(array_unique($all))===83,'Pagination duplicates/skips');
	$first=lfar_events_query()['items'][0];$copy=$first;$copy['id']='99999999999999999999999';
	$id=ev_ok(lfar_events_upsert($copy,LFAR_EVENTS_FIXTURE_ACCOUNT),'String identity upsert');
	ev_assert(get_post_meta($id,'_lfar_data',true)['id']===$copy['id'],'Media ID lost numeric precision');
	$copy['caption']='Removed event tag. #adoption';ev_ok(lfar_events_upsert($copy,LFAR_EVENTS_FIXTURE_ACCOUNT),'Removed-tag update');
	ev_assert(get_post($id)!==null && get_post_meta($id,'_lfar_eligible',true)==='0','Removed tag must retain but disqualify record');
	$settings['event_tags']='nomatches';update_option('lfar_ig_settings',$settings,false);
	ev_assert(lfar_events_query()['total']===0,'Tag changes did not re-evaluate saved records');
	$settings['event_tags']='event events';update_option('lfar_ig_settings',$settings,false);
	ev_assert(lfar_events_query()['total']===83,'Changing tags back did not restore eligibility');
	$boundary=lfar_ig_event_window('November 28, 2026 · 11 am – 2 pm',strtotime('2026-11-20 UTC'));
	ev_assert(gmdate('Y-m-d H:i',$boundary['end'])==='2026-11-28 22:00','Los Angeles clock conversion failed');
	foreach(array('Oct 3–5, 2026','2026-10-03','10/3/2026','November 28, 2026 · 11:30 a.m. – 2 p.m.') as $caption){ev_assert(lfar_ig_event_window($caption,time())!==null,'Supported date form failed: '.$caption);}
	ev_assert(lfar_ig_event_window('February 31, 2026',time())===null,'Invalid date accepted');
	$summer=lfar_ig_event_window('July 3, 2026 2 pm',time());ev_assert(gmdate('H:i',$summer['start'])==='21:00','Daylight saving timezone failed');
	$up=lfar_events_upcoming();$target=$up[0];
	ev_assert(in_array($target['id'],array_column(lfar_events_upcoming($target['event_end']),'id'),true),'End boundary must remain upcoming');
	ev_assert(!in_array($target['id'],array_column(lfar_events_upcoming($target['event_end']+1),'id'),true),'Event failed to become past without sync');
	$undated=$first;$undated['id']='99999999999999999999998';$undated['caption']='Undated test #event';$undated['ts']=time()+9999999;
	$uid=ev_ok(lfar_events_upsert($undated,LFAR_EVENTS_FIXTURE_ACCOUNT),'Undated upsert');
	$up=lfar_events_upcoming();ev_assert(end($up)['id']===$undated['id'],'Newest undated post must follow dated upcoming');
	$newer=$first;$newer['id']='99999999999999999999997';$newer['ts']=$undated['ts']+1;
	$nid=ev_ok(lfar_events_upsert($newer,LFAR_EVENTS_FIXTURE_ACCOUNT),'Newer dated upsert');
	ev_assert(!in_array($undated['id'],array_column(lfar_events_upcoming(),'id'),true),'Older undated post remained upcoming');
	ev_assert(lfar_events_query('Undated test')['total']===1,'Undated post missing from archive');
	wp_delete_post($uid,true);wp_delete_post($nid,true);
	$raw=$first;$raw['id']='99999999999999999999995';$raw['caption']='Original <captionneedle> is literal caption text. #event';
	wp_set_current_user(0);kses_init();$raw_id=ev_ok(lfar_events_upsert($raw,LFAR_EVENTS_FIXTURE_ACCOUNT),'Unprivileged caption import failed');
	ev_assert(lfar_events_query('<captionneedle>')['total']===1,'WordPress post-content filtering altered full-caption search');
	wp_delete_post($raw_id,true);wp_set_current_user($admin[0]);kses_init();
	$equal=$first;$equal['id']='99999999999999999999996';$eid=ev_ok(lfar_events_upsert($equal,LFAR_EVENTS_FIXTURE_ACCOUNT),'Tie upsert');
	ev_assert(lfar_events_query()['items'][0]['id']===$equal['id'],'Equal-date deterministic tie-break failed');wp_delete_post($eid,true);
	$lock=lfar_events_lock();ev_assert((bool)$lock,'Could not acquire writer lock');
	ev_assert(lfar_events_lock()===false,'Second writer acquired lock');
	ev_assert(is_wp_error(lfar_events_upsert($first,LFAR_EVENTS_FIXTURE_ACCOUNT)),'Upsert ignored writer lock');
	lfar_events_unlock(array('token'=>'wrong','expires'=>0));ev_assert(lfar_events_lock()===false,'Wrong owner released lock');
	lfar_events_unlock($lock);
	update_option('lfar_events_writer',array('token'=>'abandoned','expires'=>time()-1),false);
	$lock=lfar_events_lock();ev_assert((bool)$lock,'Expired lock did not recover');lfar_events_unlock($lock);
	// The archive ignores connection state, empty feed, and legacy hidden list.
	delete_option('lfar_ig_token');update_option('lfar_ig_posts',array(),false);update_option('lfar_ig_hidden',$all,false);
	ev_assert(lfar_events_query()['total']===83 && count(lfar_events_upcoming())===3,'Archive depends on token/cache/hidden state');
	ev_assert(lfar_ig_home_columns()['event']['id']===lfar_events_upcoming()[0]['id'],'Home/Events next event disagree');
	$image=lfar_events_query()['items'][0];ev_assert(is_file(lfar_events_dir()['path'].'/'.$image['image']),'Durable local image missing');
	ev_assert(strpos(lfar_ig_img_url($image),'/lfar-events/')!==false,'Homepage image helper does not resolve archive image');
	// Real importer hooks, mocked at the HTTP transport. No external requests permitted.
	update_option('lfar_ig_token','test-sentinel-token',false);
	$http_mode='failure';$http_calls=0;
	$mock=function($pre,$args,$url)use(&$http_mode,&$http_calls,$first){
		$http_calls++;
		if($http_mode==='failure'){return new WP_Error('transport','Failed https://remote.test/?access_token=test-sentinel-token');}
		if(strpos($url,'/media?')!==false){
			$data=array('data'=>array(array('id'=>$first['id'],'caption'=>$first['caption'],'media_type'=>'IMAGE','permalink'=>$first['permalink'],'timestamp'=>gmdate('c',$first['ts']),'media_url'=>'')),'paging'=>array('next'=>'https://graph.facebook.com/next-page'));
			if(strpos($url,'next-page')!==false){$data=array('data'=>array());}
		}elseif(strpos($url,'next-page')!==false){$data=array('data'=>array(),'paging'=>array('next'=>'https://graph.facebook.com/must-not-fetch'));}
		else{$data=array('username'=>'lfar_test');}
		return array('headers'=>array(),'body'=>wp_json_encode($data),'response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array());
	};
	add_filter('pre_http_request',$mock,10,3);
	$before_count=lfar_events_query()['total'];$failed=lfar_ig_fetch(0);
	ev_assert(is_wp_error($failed) && lfar_events_query()['total']===$before_count,'Failed sync damaged archive');
	ev_assert(strpos(get_option('lfar_ig_status')['error'],'test-sentinel-token')===false,'Token leaked into status');
	ev_assert(!get_option('lfar_events_writer'),'Failed sync did not release lock');
	$http_mode='success';$http_calls=0;ev_ok(lfar_ig_fetch(0),'Mocked importer sync failed');
	ev_assert($http_calls===3,'Importer exceeded newest two pages or did not fetch expected profile/pages');
	ev_assert(is_file(lfar_events_dir()['path'].'/'.$image['image']),'Legacy image cleanup removed archive image');
	ev_assert(lfar_events_query()['total']>=83,'Recent-feed sync deleted older events');
	remove_filter('pre_http_request',$mock,10);
	// Image failures retain usable bytes; a successful later download switches to a versioned local file.
	$image_id=lfar_events_find(LFAR_EVENTS_FIXTURE_ACCOUNT,$image['id']);
	$image_data=get_post_meta($image_id,'_lfar_data',true);
	$image_data['image_checked']=0;$image_data['image_retry']=0;$image_data['src']='https://images.example.test/retry.jpg';
	$old_image=$image_data['image'];update_post_meta($image_id,'_lfar_data',wp_slash($image_data));
	$image_failure=function(){return new WP_Error('download','Synthetic image failure');};
	add_filter('pre_http_request',$image_failure);lfar_events_images(1);remove_filter('pre_http_request',$image_failure);
	$failed_image=get_post_meta($image_id,'_lfar_data',true);
	ev_assert($failed_image['image']===$old_image && $failed_image['image_retry']>time(),'Image failure did not retain old image/retry metadata');
	$failed_image['image_retry']=0;update_post_meta($image_id,'_lfar_data',wp_slash($failed_image));
	$image_success=function($pre,$args,$url){
		if(strpos($url,'images.example.test')===false){return $pre;}
		$im=imagecreatetruecolor(60,40);$color=imagecolorallocate($im,80,30,120);imagefill($im,0,0,$color);imagejpeg($im,$args['filename']);imagedestroy($im);
		return array('headers'=>array('content-type'=>'image/jpeg'),'body'=>'','response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array());
	};
	add_filter('pre_http_request',$image_success,10,3);lfar_events_images(1);remove_filter('pre_http_request',$image_success,10);
	$replaced=get_post_meta($image_id,'_lfar_data',true);
	ev_assert($replaced['image']!==$old_image && is_file(lfar_events_dir()['path'].'/'.$replaced['image']),'Successful image retry did not switch local version');
	ev_assert(is_file(lfar_events_dir()['path'].'/'.$old_image),'Replacement deleted old usable image');
	$replaced['image_checked']=0;$replaced['src']='https://images.example.test/retry.jpg?signature=changed';update_post_meta($image_id,'_lfar_data',wp_slash($replaced));
	add_filter('pre_http_request',$image_success,10,3);lfar_events_images(1);remove_filter('pre_http_request',$image_success,10);
	ev_assert(get_post_meta($image_id,'_lfar_data',true)['image']===$replaced['image'],'Signed URL change changed identical image version');
	// Settings: one owner, no manual fetch; saved token is never printed.
	ob_start();lfar_ig_admin_page();$admin_html=ob_get_clean();
	ev_assert(strpos($admin_html,'fetch_now')===false,'Manual fetch UI remains');
	ev_assert(strpos($admin_html,'test-sentinel-token')===false,'Token leaked into settings HTML');
	lfar_ig_ensure_schedule();lfar_ig_ensure_schedule();$jobs=0;
	foreach(_get_cron_array() as $hooks){if(isset($hooks['lfar_ig_cron'])){$jobs+=count($hooks['lfar_ig_cron']);}}
	ev_assert($jobs===1,'Hourly schedule duplicated');
	// REST publishes only rendered cards and safe metadata.
	do_action('rest_api_init');$request=new WP_REST_Request('GET','/lfar/v1/events');$request->set_param('q','needle12');
	$response=rest_do_request($request);$public=$response->get_data();
	ev_assert($response->get_status()===200 && $public['total']===1,'REST search failed');
	ev_assert(!isset($public['items']) && strpos(wp_json_encode($public),'test-sentinel-token')===false,'REST exposed internal data');
	ev_assert($response->get_headers()['Cache-Control']==='no-store','REST cache control missing');
	$_GET=array('events_q'=>'needle12');$markup=lfar_events_archive_block();
	ev_assert(strpos($markup,'method="get"')!==false && strpos($markup,'name="events_q"')!==false,'No-JS search fallback missing');
	ev_assert(strpos($markup,'needle12')!==false && strpos($markup,'<dialog')===false,'Server search or dialog exclusion failed');$_GET=array();
	ev_assert(strpos(lfar_events_results_html(lfar_events_query()),'events_page=2')!==false,'Real pagination links missing');
	ev_assert(strpos(lfar_events_link('#adoption'), 'events_q=%23adoption')!==false,'Hashtag URLs must encode fragment characters');
	// Page migration: exact surrounding content, idempotence, ambiguity, lock and stale recovery.
	$pattern=WP_Block_Patterns_Registry::get_instance()->get_registered('lfar/page-events');
	ev_assert(strpos($pattern['content'],'lfar/events-archive')!==false,'Updated pattern missing archive block');
	ev_assert(ev_ok(LFAR_Events_Page_Update::plan(),'Pattern plan')['changed']===false,'Pattern page incorrectly requires migration');
	$legacy=file_get_contents(__DIR__.'/legacy-events.html');
	$legacy=preg_replace('/^<\?php[\s\S]*?\?>\s*/','',$legacy);
	$legacy=preg_replace('/<\?php[\s\S]*?\?>/','https://example.test/owner-hero.jpg',$legacy);
	$legacy=str_replace('What is coming up, and what has already happened.','Owner introduction &amp; friends.',$legacy).'<!-- wp:paragraph --><p>Keep owner footer.</p><!-- /wp:paragraph -->';
	wp_update_post(wp_slash(array('ID'=>$events->ID,'post_content'=>$legacy)));
	$plan=ev_ok(LFAR_Events_Page_Update::plan(),'Saved-page migration plan');ev_assert($plan['changed'],'Saved-page migration expected');
	ev_assert(strpos($plan['after'],'Owner introduction &amp; friends.')!==false && strpos($plan['after'],'Keep owner footer.')!==false,'Migration lost custom copy');
	ev_assert(LFAR_Events_Page_Update::transform($plan['after'])===$plan['after'],'Migration not idempotent');
	ev_assert(is_wp_error(LFAR_Events_Page_Update::transform('ambiguous custom page')),'Ambiguous page accepted');
	update_post_meta($events->ID,'_edit_lock',time().':'.$admin[0]);ev_assert(is_wp_error(LFAR_Events_Page_Update::apply($plan)),'Editor lock ignored');delete_post_meta($events->ID,'_edit_lock');
	wp_update_post(wp_slash(array('ID'=>$events->ID,'post_content'=>$legacy.'<!-- later edit -->')));
	ev_assert(is_wp_error(LFAR_Events_Page_Update::apply($plan)),'Stale preview accepted');
	wp_update_post(wp_slash(array('ID'=>$events->ID,'post_content'=>$legacy)));
	ev_ok(LFAR_Events_Page_Update::apply($plan),'Migration failed');
	wp_update_post(wp_slash(array('ID'=>$events->ID,'post_content'=>$plan['after'].'<!-- later edit -->')));
	ev_assert(is_wp_error(LFAR_Events_Page_Update::apply($plan,true)),'Recovery overwrote later edit');
	wp_update_post(wp_slash(array('ID'=>$events->ID,'post_content'=>$plan['after'])));
	ev_ok(LFAR_Events_Page_Update::apply($plan,true),'Safe reversal failed');
	ev_assert(get_post($events->ID)->post_content===$legacy,'Reversal did not restore exact saved content');
	ev_assert(get_post($home->ID)->post_content===$home_before,'Home saved content changed');
	// Deactivation retains storage/settings, and removes only its owned hooks.
	$count=lfar_events_query()['total'];deactivate_plugins('lfar-instagram/lfar-instagram.php');
	ev_assert(!wp_next_scheduled('lfar_ig_cron') && !wp_next_scheduled('lfar_ig_cron_more'),'Deactivation left scheduled jobs');
	ev_assert(lfar_events_query()['total']===$count && lfar_ig_token()==='test-sentinel-token','Deactivation deleted archive/settings');
	ev_ok(activate_plugin('lfar-instagram/lfar-instagram.php'),'Reactivation failed');
	echo "PASS: $assertions WordPress integration assertions.\n";
} finally {
	wp_update_post(wp_slash(array('ID'=>$events->ID,'post_content'=>$events_before)));
	update_option('lfar_ig_settings',$settings_before,false);update_option('lfar_ig_posts',$posts_before,false);
	update_option('lfar_ig_hidden',$hidden_before,false);update_option('lfar_ig_status',$status_before,false);
	update_option('lfar_ig_token',$token_before,false);
	wp_clear_scheduled_hook('lfar_ig_cron');wp_clear_scheduled_hook('lfar_ig_cron_more');
	$mock_id=lfar_events_find($settings_before['account_id'] ?? LFAR_IG_DEFAULT,'990000000000100');
	if($mock_id){wp_delete_post($mock_id,true);}
	lfar_events_fixture_cleanup();
}
