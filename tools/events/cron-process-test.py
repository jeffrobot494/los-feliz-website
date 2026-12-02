"""Check default visit-triggered WP-Cron in the disposable copy, with a mocked Instagram transport."""
from pathlib import Path
import importlib.util, urllib.request, time
spec=importlib.util.spec_from_file_location('eventsdev',Path(__file__).with_name('dev-environment.py'))
dev=importlib.util.module_from_spec(spec);spec.loader.exec_module(dev)
dev.start_db()
config=dev.SITE/'wp-config.php'
original=config.read_bytes()
mu=dev.SITE/'wp-content/mu-plugins/events-cron-probe.php'
mu.parent.mkdir(exist_ok=True)
if mu.exists():raise RuntimeError('Probe exists; refusing overwrite')
proof=dev.BASE/'cron-proof.json'
if proof.exists():raise RuntimeError('Prior cron proof retained; refusing duplicate test')
probe="""<?php
if(DB_NAME!=='lfar_events_development'){return;}
add_filter('pre_http_request',function($pre,$args,$url){
 if(strpos($url,'https://graph.facebook.com/')!==0){return $pre;}
 $body=strpos($url,'/media?')!==false?array('data'=>array()):array('username'=>'events_cron_probe');
 return array('headers'=>array(),'body'=>wp_json_encode($body),'response'=>array('code'=>200,'message'=>'OK'),'cookies'=>array());
},10,3);
add_action('lfar_ig_cron',function(){
 $status=get_option('lfar_ig_status');
 file_put_contents(dirname(ABSPATH).'/cron-proof.json',wp_json_encode(array('ok'=>empty($status['error'])&&!empty($status['ok']),'time'=>time(),'doing_cron'=>wp_doing_cron())));
},999);
"""
try:
    dev.run_php(dev.ROOT/'tools/events/lifecycle-test.php','cron-prepare')
    mu.write_text(probe,encoding='utf-8')
    config.write_bytes(original.replace(b"define('DISABLE_WP_CRON',true)",b"define('DISABLE_WP_CRON',false)"))
    urllib.request.urlopen(f'http://127.0.0.1:{dev.WEBPORT}/events/?cron-probe=visit',timeout=30).read()
    for _ in range(25):
        if proof.exists():break
        time.sleep(.4)
    dev.run_php(dev.ROOT/'tools/events/lifecycle-test.php','cron-check')
finally:
    config.write_bytes(original)
    if mu.exists():mu.unlink()
    dev.run_php(dev.ROOT/'tools/events/lifecycle-test.php','cron-restore')
