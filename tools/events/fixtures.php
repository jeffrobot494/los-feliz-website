<?php
/** Development-only fixtures using the actual importer persistence path. */
if ( PHP_SAPI !== 'cli' ) { exit(1); }
if ( ! defined( 'ABSPATH' ) ) {
	$_SERVER['HTTP_HOST']='127.0.0.1:33838'; $_SERVER['REQUEST_URI']='/'; $_SERVER['REQUEST_METHOD']='GET';
	require dirname(__DIR__,2).'/wordpress-exports/events-development/site/wp-load.php';
}
const LFAR_EVENTS_FIXTURE_ACCOUNT = '990000000000001';
function lfar_events_fixture_guard() {
	if ( 'local' !== wp_get_environment_type() || DB_NAME !== 'lfar_events_development' ) { throw new RuntimeException('Fixtures are permitted only in the named disposable development database.'); }
}
function lfar_events_fixture_cleanup() {
	lfar_events_fixture_guard();
	global $wpdb;
	foreach ( $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type='lfar_ig_event'") as $id ) {
		$p=get_post_meta($id,'_lfar_data',true);
		if ( ( $p['account_id'] ?? '' ) === LFAR_EVENTS_FIXTURE_ACCOUNT ) { wp_delete_post($id,true); }
	}
}
/** Human-review variants; the deterministic baseline below remains available to integration tests. */
function lfar_events_review_post( $i, $now, $p ) {
	$photos=array('three-volunteers-sitting-with-a-dog.jpg','a-black-and-white-kitten-held-by-its-foster.jpg','five-puppies-looking-out-of-a-crate.jpg','sherlock-a-young-grey-brindle-dog-held-by-his-fo.jpg','pepper-a-brown-and-white-puppy-with-her-new-fami.jpg','a-woman-in-red-glasses-cuddling-a-black-and-whit.jpg','a-scruffy-black-puppy-held-close-in-someone-s-ar.jpg','a-brown-and-white-puppy-with-floppy-ears-held-up.jpg');
	$dir=lfar_ig_upload_dir();$name='events-review-'.($i%count($photos)).'.jpg';
	copy(get_theme_file_path('assets/images/'.$photos[$i%count($photos)]),$dir['path'].'/'.$name);
	$p['image']=$name;
	$date=$now->modify('-'.(1+$i%9).' days');
	$when=$date->format('F j, Y').' · 11 am – 2 pm';
	$titles=array('Kitten introductions at the neighborhood café','Foster supply swap at the community garden','Petco adoption afternoon with our volunteers','A walk in the park for rescue dogs','Bake sale for our veterinary care fund','Meet the foster families behind the rescue','Senior pets and Sunday coffee','Volunteer orientation and welcome picnic');
	$details=array('Meet our cats and talk to their foster families about life at home.','Bring clean blankets, unopened food or spare carriers to share with another foster.','Our team will answer adoption questions and introduce animals in foster care.','A gentle neighborhood walk, with water stops and time to meet the volunteers.','Neighbors are bringing cakes and cookies to help cover upcoming vet visits.','Hear foster stories and learn how to help, even if you cannot foster right now.','Spend a quiet afternoon with older animals and the people who care for them.','Meet the team, ask questions and find a volunteer role that fits your schedule.');
	$title=$titles[$i%8];$body=$details[$i%8];$tags='#event #'.array('adoption','fundraiser','petco','volunteer')[$i%4];
	$p['ts']=$date->modify('-3 days')->getTimestamp();
	switch($i){
		case 0:
			$title='Date range: a weekend adoption pop-up';$when=$now->modify('-3 days')->format('F j, Y').' – '.$now->modify('-1 day')->format('F j, Y').' · 11 am – 2 pm';$body='One event spans several days. Its archive position uses the final day and time.';$tags.=' #daterange';break;
		case 1:
			$title='All-day event: blankets for every foster';$when=$now->modify('-1 day')->format('F j, Y');$body='No clock time was supplied. This stays upcoming through the end of its last day in Los Angeles.';$tags.=' #allday';break;
		case 2: case 3:
			$title=$i===2?'Same end time: the kitten meet-and-greet':'Same end time: the volunteer welcome';
			$when=$now->modify('-2 days')->format($i===2?'Y-m-d':'n/j/Y').' · 10 am – 12 pm';$body='These two posts have exactly the same event end time. Their order must stay consistent across refreshes.';$tags.=' #tiedate '.($i===2?'#isodate':'#usdate');break;
		case 4:
			$title='One start time: an evening foster social';$when=$now->modify('-3 days')->format('F j, Y').' · 6 pm';$body='Only a start time is provided. The card shows 6 pm, while classification uses the end of that day.';$tags.=' #singletime';break;
		case 5:
			$title='Undated archive: a neighborhood pet picnic';$when='';$p['ts']=$now->modify('-2 days')->getTimestamp();$body='This post never supplied an event date. A newer qualifying post has replaced it, so it belongs in Past events and shows its publication date.';$tags.=' #undated';break;
		case 6:
			$title='A very long adoption event title about bringing neighbors, foster families, dogs, cats and rescue volunteers together for an afternoon at the community garden';$body=str_repeat('Families can meet the animals, ask questions and learn about fostering. ',12).'The secret full-caption search phrase is blue lantern. Juniper appears only here, well beyond the visible excerpt.';$tags.=' #longcaption';break;
		case 7:
			$title='Image fallback: a pet supply exchange';$p['image']='';$body='This imported record has no saved image. The card should use the site’s fallback photograph and keep its text and post link usable.';$tags.=' #fallbackimage';break;
		case 8:
			$title='Mixed-case tags: an adoption café meetup';$body='This post uses mixed-case hashtags. Search ADOPTION, adoption or #adoption to find it; CAFÉ also matches café.';$tags='#EvEnT #AdOpTiOn #CaFÉ #mixedcase';break;
		case 9:
			$title='Literal punctuation: our 100% supply match';$body='Search these exact caption strings: 100%, under_score, [brackets], café, C:\\rescue\\kits and <captionneedle>. They are literal text, rather than search operators.';$tags.=' #literal';break;
		case 10:
			$title='Moonbeam meetup: a kitten social hour';$body='The unusual name appears only in the title. Search for it to confirm titles are part of full-caption search.';$tags.=' #titlematch';break;
		case 11:
			$title='Short caption: a quick volunteer coffee';$body='';$tags.=' #shortcaption';break;
		case 12:
			$title='🐾 Family day: cats, dogs & café treats';$body='A caption with emoji, accents, an ampersand and “curly quotes”. Check the title and excerpt on a narrow screen.';$tags.=' #unicode';break;
		case 13:
			$title='Invalid date: a foster welcome afternoon';$when='February 31, 2026';$p['ts']=$now->modify('-3 days')->getTimestamp();$body='The written date is invalid. It should be treated as undated, show its publication date and remain in the archive because it is not the newest post.';$tags.=' #invaliddate';break;
		case 14: case 15:
			$title='Two posts, one title: neighborhood adoption day';$when=$now->modify('-4 days')->format('F j, Y').' · 11 am – 2 pm';$body='Two Instagram posts deliberately share this caption. Different media IDs must remain separate records.';$tags='#event #adoption #samecaption';break;
		case 16:
			$title='Date range: a foster weekend across two months';$month=$now->modify('first day of this month')->modify('-1 day');$when=$month->format('F j, Y').' – '.$month->modify('+2 days')->format('F j, Y');$body='This date range crosses a month boundary. Both its start and end should display.';$tags.=' #crossmonth';break;
		case 17:
			$title='Several hashtags: adoption volunteers at Petco';$body='Search adoption petco to narrow results to captions containing both terms. Upcoming events should stay unchanged.';$tags='#events #adoption #volunteer #petco #multiterm';break;
		case 18:
			$title='Caption separator: an adoption story and its tags';$body="A short visible description before the Instagram-style separator.\n.\n.\n.\nThe hidden-caption keyword is marigold. It must still be searchable even though it is omitted from the card excerpt.";$tags.=' #separator';break;
		case 19:
			$title='Large media ID: a foster supply afternoon';$p['id']='99999999999999999999999';$body='This development post uses an ID longer than a normal integer can hold. It must retain one stable identity on repeated loads.';$tags.=' #largeid';break;
		case 20:
			$title='Year boundary: a New Year foster drive';$last=new DateTimeImmutable(((int)$now->format('Y')-1).'-12-31',wp_timezone());$when=$last->format('F j, Y').' – '.$last->modify('+2 days')->format('F j, Y');$p['ts']=$last->modify('-1 day')->getTimestamp();$body='This archived event crosses from December into January. Search crossyear, or find it at the end of the complete archive.';$tags.=' #crossyear';break;
		case 83:
			$title='Ongoing range: our three-day adoption fair';$when=$now->modify('-1 day')->format('F j, Y').' – '.$now->modify('+1 day')->format('F j, Y').' · 11 am – 2 pm';$p['ts']=$now->modify('-2 days')->getTimestamp();$body='This event already started, but has not ended. It should remain upcoming, match Home’s next event and never appear in a Past events search.';$tags='#event #adoption #ongoingrange';break;
		case 84:
			$title='Upcoming evening: a fundraiser for vet care';$when=$now->modify('+4 days')->format('Y-m-d').' · 6 pm – 8 pm';$p['ts']=$now->modify('-3 days')->getTimestamp();$body='A future event written in ISO format with explicit evening times. It should appear after the earlier event.';$tags='#events #fundraiser #upcomingevening';break;
		case 85:
			$title='Undated upcoming: our next foster gathering';$when='';$p['ts']=time()-60;$body='No event date was supplied. As the newest qualifying post, this stays upcoming after the dated events until a newer event post replaces it.';$tags='#event #undated #newestpost';break;
	}
	// Keep the remaining pagination examples older than the cases above and vary their subjects/photos.
	if($i>=21 && $i<83){$when=$now->modify('-'.($i+1).' days')->format($i%2?'F j, Y':'n/j/Y').' · '.($i%3?'11 am – 2 pm':'4 pm – 6 pm');$p['ts']=$now->modify('-'.($i+4).' days')->getTimestamp();$title.=' — '.(1+intdiv($i,8));}
	$p['caption']=$title.'. '.($body?'Development fixture — '.$body.' ':'Development fixture. ').($when?$when.' ':'')."\n".$tags;
	return $p;
}

function lfar_events_fixture_load( $review = false ) {
	lfar_events_fixture_guard();
	$dir=lfar_ig_upload_dir(); wp_mkdir_p($dir['path']);
	copy(get_theme_file_path('assets/images/a-volunteer-holding-a-small-tan-dog.jpg'),$dir['path'].'/events-fixture.jpg');
	$now=new DateTimeImmutable('today',wp_timezone());
	for($i=0;$i<86;$i++) {
		$up=$i>=83;
		$date=$now->modify(($up?'+':'-').($up?$i-80:$i+1).' days');
		$kind=array('Adoption meet and greet','Community fundraiser','Volunteer afternoon','Petco adoption day')[$i%4];
		$tag=array('adoption','fundraiser','volunteer','petco')[$i%4];
		$caption='[Development fixture] '.$kind.'. '.$date->format('F j, Y').' · 11 am – 2 pm. Meet our foster families and support the rescue. '.str_repeat('Community friends and animals. ',8).'Body-only needle'.$i.' #event #'.$tag;
		if($i===12){$caption.=' Literal 100% under_score [brackets] café';}
		$p=array('id'=>(string)(990000000000100+$i),'caption'=>$caption,'type'=>'IMAGE','permalink'=>'https://www.instagram.com/p/fixture-'.($i+1).'/','ts'=>$date->modify('-3 days')->getTimestamp(),'image'=>'events-fixture.jpg');
		if($review){$p=lfar_events_review_post($i,$now,$p);}
		$r=lfar_events_upsert($p,LFAR_EVENTS_FIXTURE_ACCOUNT);
		if(is_wp_error($r)){throw new RuntimeException($r->get_error_message());}
	}
	if($review){
		// Deliberately retained but ineligible: it must never show in the archive.
		$removed=array('id'=>'990000000009001','caption'=>'Removed hashtag example. #event #removedtag','type'=>'IMAGE','permalink'=>'https://www.instagram.com/p/fixture-removed/','ts'=>$now->modify('-5 days')->getTimestamp(),'image'=>'events-fixture.jpg');
		$r=lfar_events_upsert($removed,LFAR_EVENTS_FIXTURE_ACCOUNT);if(is_wp_error($r)){throw new RuntimeException($r->get_error_message());}
		$removed['caption']='Removed hashtag example. This is now only an update. #update #removedtag';
		$r=lfar_events_upsert($removed,LFAR_EVENTS_FIXTURE_ACCOUNT);if(is_wp_error($r)){throw new RuntimeException($r->get_error_message());}
	}
	return 86;
}
if ( realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__ ) {
	if(($argv[1]??'')==='cleanup'){lfar_events_fixture_cleanup();echo "Removed only namespaced development records.\n";}
	else {
		lfar_events_fixture_cleanup();
		$count=lfar_events_fixture_load(true);
		$r=lfar_events_query();$up=lfar_events_upcoming();
		if($r['total']!==83 || count($up)!==3){throw new RuntimeException('Review fixtures failed the expected 83 past / 3 upcoming split.');}
		if($up[0]['event_start']>=time() || $up[0]['event_end']<=time() || $up[2]['event_end']!==null){throw new RuntimeException('Ongoing/newest-undated review classification failed.');}
		foreach(array('blue lantern','marigold','Moonbeam','100%','under_score','<captionneedle>') as $query){if(lfar_events_query($query)['total']!==1){throw new RuntimeException('Review search case failed: '.$query);}}
		if(lfar_events_query('removedtag')['total']!==0){throw new RuntimeException('Removed-tag record leaked into review results.');}
		$a=lfar_events_find(LFAR_EVENTS_FIXTURE_ACCOUNT,'990000000000114');$b=lfar_events_find(LFAR_EVENTS_FIXTURE_ACCOUNT,'990000000000115');
		if(!$a || !$b || $a===$b || get_post_meta($a,'_lfar_data',true)['caption']!==get_post_meta($b,'_lfar_data',true)['caption']){throw new RuntimeException('Matching-caption/different-ID review case failed.');}
		$invalid=get_post_meta(lfar_events_find(LFAR_EVENTS_FIXTURE_ACCOUNT,'990000000000113'),'_lfar_data',true);
		if($invalid['event_end']!==null){throw new RuntimeException('Invalid-date review case was not treated as undated.');}
		$a=get_post_meta(lfar_events_find(LFAR_EVENTS_FIXTURE_ACCOUNT,'990000000000102'),'_lfar_data',true);$b=get_post_meta(lfar_events_find(LFAR_EVENTS_FIXTURE_ACCOUNT,'990000000000103'),'_lfar_data',true);
		if($a['event_end']!==$b['event_end']){throw new RuntimeException('ISO/US equal-date review case failed.');}
		echo 'Loaded '.$count." varied review events (83 past, 3 upcoming), plus one retained ineligible record. Review search cases passed.\n";
	}
}
