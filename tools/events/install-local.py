"""Install the reviewed plugin only on the explicitly named Local site, with a private DB backup."""
from pathlib import Path
import os,re,subprocess,shutil
ROOT=Path(__file__).resolve().parents[2]
LOCAL=Path.home()/'Local Sites/los-feliz-animal-rescue/app/public'
BASE=ROOT/'wordpress-exports/events-local-backup'
SERVICES=Path.home()/'AppData/Roaming/Local/lightning-services'
PHPBIN=SERVICES/'php-8.2.30+1/bin/win64'
MYSQLBIN=SERVICES/'mysql-8.4.0+2/bin/win64/bin'
PHP=[str(PHPBIN/'php.exe'),'-n','-d','extension_dir='+str(PHPBIN/'ext'),'-d','extension=mysqli','-d','extension=mbstring','-d','extension=openssl','-d','mysqli.default_port=10011']
def run(mode):
 r=subprocess.run(PHP+[str(ROOT/'tools/events/local-install.php'),mode],capture_output=True)
 if r.returncode:
  (BASE/('failed-'+mode+'.log')).write_bytes(r.stdout+r.stderr)
  raise RuntimeError('Local verification failed; private diagnostic retained')
 print(r.stdout.decode('utf-8',errors='replace'))
if (LOCAL/'wp-content/themes/lfar').resolve()!=(ROOT/'theme/lfar').resolve():raise RuntimeError('Unexpected Local theme link')
BASE.mkdir(exist_ok=True)
if (BASE/'before.sql').exists():raise RuntimeError('Installation backup already exists; preserving it rather than rerunning')
# Capture credentials privately in memory; never print or put them in command arguments.
config=(LOCAL/'wp-config.php').read_text(encoding='utf-8')
def setting(key):
 m=re.search(r"define\(\s*['\"]"+key+r"['\"]\s*,\s*['\"]([^'\"]*)['\"]\s*\)",config)
 if not m:raise RuntimeError('Could not read Local database configuration')
 return m.group(1)
environment=os.environ.copy();environment['MYSQL_PWD']=setting('DB_PASSWORD')
cmd=[str(MYSQLBIN/'mysqldump.exe'),'--no-defaults','--host=127.0.0.1','--port=10011','--user='+setting('DB_USER'),'--single-transaction','--no-tablespaces','--result-file='+str(BASE/'before.sql'),setting('DB_NAME')]
run('before')
r=subprocess.run(cmd,env=environment,capture_output=True)
if r.returncode:raise RuntimeError('Local database backup failed; installation not attempted')
target=LOCAL/'wp-content/plugins/lfar-instagram'
if target.exists():shutil.copytree(target,BASE/'previous-plugin',dirs_exist_ok=True)
shutil.copytree(ROOT/'plugins/lfar-instagram',target,dirs_exist_ok=True)
shutil.copy2(ROOT/'wordpress-exports/happy-tails-delivery/lfar-happy-tails-0.2.6.zip',BASE/'previous-theme-0.2.6.zip')
run('activate');run('verify')
