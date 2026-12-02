"""Make an isolated, loopback-only WordPress test copy. Never connect to Local/Hostinger DBs."""
from pathlib import Path
import os
import shutil
import subprocess
import time

BASE = Path(r'C:\Users\jeffr\Documents\los-feliz-website\wordpress-exports\happy-tails-build')
DB = BASE / 'test-db'
WP = BASE / 'test-site'
LOCAL = Path(r'C:\Users\jeffr\Local Sites\los-feliz-animal-rescue\app\public')
BIN = Path(r'C:\Users\jeffr\AppData\Roaming\Local\lightning-services\mariadb-10.11.18+0\bin\win32\bin')
PORT = '33817'
ARGS = [str(BIN / 'mysql.exe'), '--no-defaults', '--host=127.0.0.1', '--port=' + PORT, '--user=root', '--default-character-set=utf8mb4']


def command(sql):
    return subprocess.run(ARGS + ['--batch', '--execute=' + sql], check=True, capture_output=True)


def setup():
    BASE.mkdir(parents=True, exist_ok=True)
    if not DB.exists():
        subprocess.run([str(BIN / 'mariadb-install-db.exe'), '--datadir=' + str(DB), '--port=' + PORT, '--silent'], check=True, capture_output=True)
    try:
        command('SELECT 1;')
    except subprocess.CalledProcessError:
        proc = subprocess.Popen([str(BIN / 'mysqld.exe'), '--defaults-file=' + str(DB / 'my.ini'), '--bind-address=127.0.0.1', '--port=' + PORT, '--skip-name-resolve', '--innodb-buffer-pool-size=32M'], creationflags=subprocess.CREATE_NO_WINDOW, stdout=(BASE / 'test-db.stdout.log').open('wb'), stderr=(BASE / 'test-db.stderr.log').open('wb'))
        (BASE / 'test-db.pid').write_text(str(proc.pid))
    for _ in range(100):
        try:
            command('SELECT 1;')
            break
        except subprocess.CalledProcessError:
            time.sleep(0.2)
    else:
        raise RuntimeError('Isolated database did not start; inspect private test logs')
    datadir = command('SELECT @@datadir;').stdout.decode().splitlines()[-1].replace('\\\\', '/')
    if Path(datadir).resolve() != DB.resolve():
        raise RuntimeError('The test port belongs to another database; stopping without changing it')
    command('CREATE DATABASE IF NOT EXISTS lfar_happy_tails_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;')
    with (BASE / 'database.sql').open('rb') as sql:
        result = subprocess.run(ARGS + ['lfar_happy_tails_test'], stdin=sql, capture_output=True)
        if result.returncode:
            (BASE / 'test-import-error.log').write_bytes(result.stderr)
            raise RuntimeError('Snapshot import failed; inspect private test-import-error.log')
    command("USE lfar_happy_tails_test; UPDATE SERVMASK_PREFIX_options SET option_value='a:0:{}' WHERE option_name IN ('active_plugins','cron'); UPDATE SERVMASK_PREFIX_options SET option_value='http://127.0.0.1:33818' WHERE option_name IN ('home','siteurl'); UPDATE SERVMASK_PREFIX_options SET option_value='' WHERE option_name='lfar_ig_token'; UPDATE SERVMASK_PREFIX_options SET option_value='lfar' WHERE option_name IN ('template','stylesheet');")
    WP.mkdir(parents=True, exist_ok=True)
    for name in ('wp-admin', 'wp-includes'):
        shutil.copytree(LOCAL / name, WP / name, dirs_exist_ok=True)
    for item in LOCAL.glob('*.php'):
        if item.name not in ('wp-config.php', 'wp-config-sample.php'):
            shutil.copyfile(item, WP / item.name)
    shutil.copytree(BASE / 'updated/lfar', WP / 'wp-content/themes/lfar', dirs_exist_ok=True)
    mu = WP / 'wp-content/mu-plugins'
    mu.mkdir(parents=True, exist_ok=True)
    (mu / 'isolated-test.php').write_text("<?php\nadd_filter('pre_http_request', function () { return new WP_Error('isolated_test', 'Outbound HTTP disabled in isolated test.'); }, PHP_INT_MAX);\n", encoding='utf-8')
    config = """<?php
define('DB_NAME', 'lfar_happy_tails_test');
define('DB_USER', 'root');
define('DB_PASSWORD', '');
define('DB_HOST', '127.0.0.1:33817');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
$table_prefix = 'SERVMASK_PREFIX_';
define('DISABLE_WP_CRON', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
define('WP_ENVIRONMENT_TYPE', 'local');
define('WP_DEBUG', true);
define('WP_DEBUG_DISPLAY', false);
define('WP_DEBUG_LOG', true);
define('WP_POST_REVISIONS', true);
define('AUTH_KEY', 'isolated-happy-tails-test-only');
define('SECURE_AUTH_KEY', 'isolated-happy-tails-test-only');
define('LOGGED_IN_KEY', 'isolated-happy-tails-test-only');
define('NONCE_KEY', 'isolated-happy-tails-test-only');
define('AUTH_SALT', 'isolated-happy-tails-test-only');
define('SECURE_AUTH_SALT', 'isolated-happy-tails-test-only');
define('LOGGED_IN_SALT', 'isolated-happy-tails-test-only');
define('NONCE_SALT', 'isolated-happy-tails-test-only');
if (!defined('ABSPATH')) { define('ABSPATH', __DIR__ . '/'); }
require_once ABSPATH . 'wp-settings.php';
"""
    (WP / 'wp-config.php').write_text(config, encoding='utf-8')
    print('Isolated WordPress test copy ready; database is loopback-only on port ' + PORT + '.')


if __name__ == '__main__':
    setup()
