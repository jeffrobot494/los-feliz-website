"""Create an isolated Events WordPress copy; never import into Local or hosted DBs.

Usage: python tools/events/dev-environment.py setup|start|stop|test
Private runtime state stays in ignored wordpress-exports/events-development.
"""
from pathlib import Path
import subprocess, shutil, time, re, sys, json

ROOT = Path(__file__).resolve().parents[2]
BASE = ROOT / 'wordpress-exports/events-development'
SITE = BASE / 'site'
LOCAL = Path.home() / 'Local Sites/los-feliz-animal-rescue'
SERVICES = Path.home() / 'AppData/Roaming/Local/lightning-services'
MYSQLBIN = SERVICES / 'mysql-8.4.0+2/bin/win64/bin'
PHPBIN = SERVICES / 'php-8.2.30+1/bin/win64'
PORT = 33837
WEBPORT = 33838
DB = 'lfar_events_development'
MYSQL = [str(MYSQLBIN/'mysql.exe'), '--no-defaults', '--host=127.0.0.1', f'--port={PORT}', '--user=root', '--connect-timeout=2', '--default-character-set=utf8mb4', '--batch', '--skip-column-names']
PHP = [str(PHPBIN/'php.exe'), '-n', '-d', 'extension_dir='+str(PHPBIN/'ext')]
for extension in ['mysqli','mbstring','openssl','fileinfo','gd','curl','exif']:
    PHP += ['-d', 'extension='+extension]

def sql(statement, database=None):
    return subprocess.run(MYSQL+([database] if database else [])+['--execute='+statement], check=True, capture_output=True).stdout.decode('utf-8')

def start_db():
    BASE.mkdir(exist_ok=True)
    data = BASE/'mysql-data'
    if not data.exists():
        data.mkdir()
        subprocess.run([str(MYSQLBIN/'mysqld.exe'),'--no-defaults','--initialize-insecure','--datadir='+str(data)],check=True,capture_output=True)
    try:
        actual = Path(sql('SELECT @@datadir').strip()).resolve()
    except subprocess.CalledProcessError:
        proc = subprocess.Popen([str(MYSQLBIN/'mysqld.exe'),'--no-defaults','--datadir='+str(data),'--bind-address=127.0.0.1',f'--port={PORT}','--mysqlx=OFF','--innodb-buffer-pool-size=64M'],stdout=(BASE/'mysql-out.log').open('wb'),stderr=(BASE/'mysql-error.log').open('wb'),creationflags=subprocess.CREATE_NO_WINDOW)
        (BASE/'mysql.pid').write_text(str(proc.pid))
        for _ in range(100):
            try: actual=Path(sql('SELECT @@datadir').strip()).resolve();break
            except subprocess.CalledProcessError: time.sleep(.2)
        else: raise RuntimeError('Disposable MySQL did not become ready')
    if actual != data.resolve(): raise RuntimeError('Unexpected database target; refusing mutation')

def setup():
    start_db()
    if (BASE/'configured.json').exists(): raise RuntimeError('Already configured. Existing isolated state preserved; use start/test.')
    SITE.mkdir(exist_ok=True)
    # WordPress code only; exclude private config and real uploads.
    shutil.copytree(LOCAL/'app/public',SITE,dirs_exist_ok=True,ignore=shutil.ignore_patterns('wp-content','wp-config.php','.htaccess','*.log'))
    content=SITE/'wp-content'
    (content/'themes').mkdir(parents=True,exist_ok=True)
    (content/'plugins').mkdir(exist_ok=True)
    for source,target in [(ROOT/'theme/lfar',content/'themes/lfar'),(ROOT/'plugins/lfar-instagram',content/'plugins/lfar-instagram')]:
        subprocess.run(['cmd','/c','mklink','/J',str(target),str(source)],check=True,capture_output=True)
    fluent=LOCAL/'app/public/wp-content/plugins/fluentform'
    if fluent.exists(): shutil.copytree(fluent,content/'plugins/fluentform',dirs_exist_ok=True)
    source_images=LOCAL/'app/public/wp-content/uploads/lfar-instagram'
    if source_images.exists(): shutil.copytree(source_images,content/'uploads/lfar-instagram',dirs_exist_ok=True)
    source=LOCAL/'app/sql/local.sql'
    prefix=re.search(r'CREATE TABLE `(\w+)options`',source.read_text(encoding='utf-8-sig')).group(1)
    sql('CREATE DATABASE '+DB+' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')
    with source.open('rb') as stream:
        subprocess.run(MYSQL+["--init-command=SET SESSION sql_mode='NO_AUTO_VALUE_ON_ZERO'",DB],stdin=stream,check=True,capture_output=True)
    sql("UPDATE "+prefix+"options SET option_value='' WHERE option_name='lfar_ig_token'; UPDATE "+prefix+"options SET option_value='a:0:{}' WHERE option_name IN ('active_plugins','cron'); UPDATE "+prefix+f"options SET option_value='http://127.0.0.1:{WEBPORT}' WHERE option_name IN ('home','siteurl')",DB)
    config="""<?php
define('DB_NAME','lfar_events_development');define('DB_USER','root');define('DB_PASSWORD','');
define('DB_HOST','127.0.0.1:33837');define('DB_CHARSET','utf8mb4');define('DB_COLLATE','');
define('WP_ENVIRONMENT_TYPE','local');define('WP_HTTP_BLOCK_EXTERNAL',true);
define('WP_DEBUG',true);define('WP_DEBUG_DISPLAY',false);define('WP_DEBUG_LOG',__DIR__.'/../debug.log');
define('DISABLE_WP_CRON',true);define('WP_CACHE',false);
$table_prefix='__PREFIX__';
if(!defined('ABSPATH')){define('ABSPATH',__DIR__.'/');}require_once ABSPATH.'wp-settings.php';
""".replace('__PREFIX__',prefix)
    (SITE/'wp-config.php').write_text(config,encoding='utf-8')
    (BASE/'configured.json').write_text(json.dumps({'prefix':prefix,'database':DB,'source':'aligned Local SQL export','url':f'http://127.0.0.1:{WEBPORT}'}))
    # Activate via the real WordPress activation path, not by editing the option directly.
    run_php(ROOT/'tools/events/setup-site.php')
    print('Isolated WordPress created. External HTTP and automatic cron are blocked in this copy only.')

def run_php(path, *args):
    r=subprocess.run(PHP+[str(path),*args],capture_output=True)
    print(r.stdout.decode('utf-8',errors='replace'))
    if r.returncode:
        print(r.stderr.decode('utf-8',errors='replace'));raise RuntimeError('PHP command failed')

def start_web():
    start_db()
    proc=subprocess.Popen(PHP+['-S',f'127.0.0.1:{WEBPORT}','-t',str(SITE),str(ROOT/'tools/events/router.php')],stdout=(BASE/'web-out.log').open('wb'),stderr=(BASE/'web-error.log').open('wb'),creationflags=subprocess.CREATE_NO_WINDOW)
    (BASE/'web.pid').write_text(str(proc.pid))
    print(f'Isolated preview: http://127.0.0.1:{WEBPORT}/events/')

if __name__=='__main__':
    mode=sys.argv[1] if len(sys.argv)>1 else 'test'
    if mode=='setup': setup()
    elif mode=='start': start_web()
    elif mode=='test': start_db();run_php(ROOT/'tools/events/integration-test.php')
    elif mode=='lifecycle':
        start_db()
        for step in ['deactivate','inactive','switch-away','independent','editor-user']: run_php(ROOT/'tools/events/lifecycle-test.php',step)
    elif mode=='legacy':
        start_db()
        for step in ['legacy-prepare','legacy-reject','inactive']: run_php(ROOT/'tools/events/lifecycle-test.php',step)
    elif mode=='editor-page': start_db();run_php(ROOT/'tools/events/lifecycle-test.php','editor-page')
    elif mode=='fixtures': start_db();run_php(ROOT/'tools/events/fixtures.php',sys.argv[2] if len(sys.argv)>2 else 'load')
    elif mode=='stop':
        # Stop only the server verified to own the private disposable data directory.
        start_db()
        subprocess.run([str(MYSQLBIN/'mysqladmin.exe'),'--no-defaults','--host=127.0.0.1',f'--port={PORT}','--user=root','shutdown'],check=True,capture_output=True)
        pidfile=BASE/'web.pid'
        if pidfile.exists():
            subprocess.run(['powershell','-NoProfile','-Command',f"$p=Get-CimInstance Win32_Process -Filter 'ProcessId={int(pidfile.read_text())}'; if ($p -and $p.CommandLine.Contains('33838') -and $p.CommandLine.Contains('tools/events/router.php')) {{Stop-Process -Id $p.ProcessId}}"],check=True,capture_output=True)
