"""Build a theme ZIP from the hosted snapshot, overlaying only Happy Tails changes.

The archive and extracted database remain private under wordpress-exports/.
No SQL, user records, access tokens, or migration backups enter the deliverables.
"""
from pathlib import Path, PurePosixPath
import hashlib
import json
import re
import shutil
import struct
import zipfile

SOURCE = Path(__file__).parent
REPO = SOURCE.resolve().parents[1]
ARCHIVE = REPO / 'wordpress-exports/mediumorchid-crocodile-944465-hostingersite-com-20261119-053712-1gbe6dmk4ex2.wpress'
PRIVATE = REPO / 'wordpress-exports/happy-tails-build'
OUT = REPO / 'wordpress-exports/happy-tails-delivery'
FILES = [
    'patterns/page-home.php', 'patterns/page-adopt.php', 'inc/instagram.php',
    'assets/js/adopt.js', 'assets/js/instagram.js', 'assets/css/home.css',
    'assets/css/adopt.css', 'assets/css/adjust.css',
]


def entries():
    with ARCHIVE.open('rb') as stream:
        while header := stream.read(4377):
            if len(header) != 4377:
                raise ValueError('Truncated archive header')
            name, size, date, parent, crc = struct.unpack('255s14s12s4088s8s', header)
            name = name.rstrip(b'\0').decode()
            if not name:
                break
            size = int(size.rstrip(b'\0'))
            parent = parent.rstrip(b'\0').decode()
            path = PurePosixPath(name if parent == '.' else parent + '/' + name)
            if path.is_absolute() or '..' in path.parts or ':' in str(path):
                raise ValueError('Unsafe archive path')
            offset = stream.tell()
            if size < 0 or offset + size > ARCHIVE.stat().st_size:
                raise ValueError('Invalid archive entry length')
            yield str(path), size, offset
            stream.seek(offset + size)


def read_entry(stream, item):
    path, size, offset = item
    stream.seek(offset)
    data = stream.read(size)
    if len(data) != size:
        raise ValueError(f'Incomplete entry: {path}')
    return data


def rewrite(text):
    def rename(match):
        old = match.group(0)
        suffix = re.search(r'tales?$', old, re.I).group(0)
        new = 'tails' if len(suffix) == 5 else 'tail'
        if suffix.isupper():
            new = new.upper()
        elif suffix[0].isupper():
            new = new.capitalize()
        return old[:-len(suffix)] + new
    text = re.sub(r'\bhappy[ _-]?tales?\b', rename, text, flags=re.I)
    text = text.replace('tales-btn', 'tails-btn').replace('tales-note', 'tails-note')
    text = text.replace('talesBtn', 'tailsBtn')
    # instagram.js uses a local variable named tales, independent of HTML classes.
    text = re.sub(r'\btales\b', 'tails', text)
    return text


def zip_folder(folder, target):
    with zipfile.ZipFile(target, 'w', zipfile.ZIP_DEFLATED) as archive:
        for path in sorted(folder.rglob('*')):
            if path.is_file():
                archive.write(path, path.relative_to(folder.parent).as_posix())


def build():
    PRIVATE.mkdir(parents=True, exist_ok=True)
    OUT.mkdir(parents=True, exist_ok=True)
    baseline = PRIVATE / 'original/lfar'
    updated = PRIVATE / 'updated/lfar'
    baseline.mkdir(parents=True, exist_ok=True)
    index = list(entries())
    with ARCHIVE.open('rb') as stream:
        for item in index:
            path = item[0]
            if path.startswith('themes/lfar/'):
                target = baseline / path.removeprefix('themes/lfar/')
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes(read_entry(stream, item))
            elif path == 'database.sql':
                (PRIVATE / 'database.sql').write_bytes(read_entry(stream, item))
    shutil.copytree(baseline, updated, dirs_exist_ok=True)
    for rel in FILES:
        original = (baseline / rel).read_bytes().decode('utf-8')
        text = rewrite(original)
        if rel == 'patterns/page-home.php':
            old = '<!-- wp:group {"className":"row"} -->\n<div class="wp-block-group row"><!-- wp:group {"className":"sec-image order-img lfar-anim-fade-down"} -->'
            # Work on LF in memory, then retain the source's newline style.
            eol = '\r\n' if '\r\n' in text else '\n'
            text = text.replace('\r\n', '\n')
            if text.count(old) != 1:
                raise ValueError('Expected exactly one featured-story row')
            text = text.replace(old, old.replace('"row"', '"row lfar-featured-story"').replace('wp-block-group row"', 'wp-block-group row lfar-featured-story"'))
            text = text.replace('\n', eol)
        elif rel == 'inc/instagram.php':
            text = text.replace("'site'     => 'happytails happytails'", "'site'     => 'happytails'")
            text = text.replace("'Happy tail'", "'Happy Tail'")
            old = "false !== strpos( $class, ' row ' ) && false !== strpos( $html, 'Read more Happy Tails' )"
            if text.count(old) != 1:
                raise ValueError('Expected one homepage text-dependent condition')
            text = text.replace(old, "false !== strpos( $class, ' lfar-featured-story ' )")
            text = text.replace("// Featured Happy Tail.", "// Identify the featured story by its block class, independent of editable copy.")
            text = text.replace("return '<div class=\"wp-block-group row\"><div", "return '<div class=\"wp-block-group row lfar-featured-story\"><div")
        (updated / rel).write_bytes(text.encode('utf-8'))
        (REPO / 'theme/lfar' / rel).write_bytes(text.encode('utf-8'))
    style = (baseline / 'style.css').read_bytes().decode('utf-8')
    style = re.sub(r'(?m)^Version: .+$', 'Version: 0.2.6', style)
    (updated / 'style.css').write_bytes(style.encode())
    (REPO / 'theme/lfar/style.css').write_bytes(style.encode())
    manifest = {
        'theme': 'lfar', 'version': '0.2.6',
        'files': {rel: hashlib.sha256((updated / rel).read_bytes()).hexdigest() for rel in FILES + ['style.css']},
    }
    plugin = PRIVATE / 'plugin/lfar-happy-tails-update'
    plugin.mkdir(parents=True, exist_ok=True)
    shutil.copyfile(SOURCE / 'lfar-happy-tails-update.php', plugin / 'lfar-happy-tails-update.php')
    (plugin / 'theme-manifest.json').write_text(json.dumps(manifest, indent=2) + '\n', encoding='utf-8')
    zip_folder(updated, OUT / 'lfar-happy-tails-0.2.6.zip')
    zip_folder(baseline, OUT / 'lfar-original-before-happy-tails.zip')
    zip_folder(plugin, OUT / 'lfar-happy-tails-update.zip')
    plugin_version = re.search(r'^ \* Version: ([0-9.]+)$', (SOURCE / 'lfar-happy-tails-update.php').read_text(), re.M).group(1)
    shutil.copyfile(OUT / 'lfar-happy-tails-update.zip', OUT / f'lfar-happy-tails-update-{plugin_version}.zip')
    shutil.copyfile(SOURCE / 'UPLOAD-INSTRUCTIONS.md', OUT / 'UPLOAD-INSTRUCTIONS.md')
    hashes = {p.name: hashlib.sha256(p.read_bytes()).hexdigest() for p in sorted(OUT.glob('*.zip'))}
    (OUT / 'SHA256SUMS.json').write_text(json.dumps(hashes, indent=2) + '\n')
    changed = [str(p.relative_to(updated)) for p in sorted(updated.rglob('*')) if p.is_file() and p.read_bytes() != (baseline / p.relative_to(updated)).read_bytes()]
    print(json.dumps({'delivery': str(OUT), 'theme_files': len(list(updated.rglob('*.*'))), 'changed_files': changed, 'archives': hashes}, indent=2))


if __name__ == '__main__':
    build()
