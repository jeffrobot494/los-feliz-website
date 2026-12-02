"""Build reviewable installable ZIPs; allowlist source trees, verify the prior hosted package baseline."""
from pathlib import Path
import zipfile,hashlib,json

ROOT=Path(__file__).resolve().parents[2]
OUT=ROOT/'wordpress-exports/events-delivery'
OUT.mkdir(exist_ok=True)
BASELINE=ROOT/'wordpress-exports/happy-tails-delivery/lfar-happy-tails-0.2.6.zip'
changed={'functions.php','inc/instagram.php','patterns/page-events.php','style.css'}
with zipfile.ZipFile(BASELINE) as previous:
    old={name.removeprefix('lfar/'):previous.read(name) for name in previous.namelist() if not name.endswith('/')}
for name,data in old.items():
    path=ROOT/'theme/lfar'/name
    if name not in changed and path.read_bytes()!=data:
        raise RuntimeError('Unintended change against packaged hosted baseline: '+name)
if len(old)!=84: raise RuntimeError('Unexpected prior package baseline')

manifests={}
def package(filename,source,prefix):
    files=sorted(path for path in source.rglob('*') if path.is_file())
    manifest=[]
    with zipfile.ZipFile(OUT/filename,'w',zipfile.ZIP_DEFLATED) as archive:
        for path in files:
            rel=path.relative_to(source)
            if any(part.startswith('.') or part in {'node_modules','fixtures','tests'} for part in rel.parts):raise RuntimeError('Unexpected package path: '+str(rel))
            data=path.read_bytes()
            if path.suffix.lower() in {'.sql','.log','.zip'}:raise RuntimeError('Private/runtime artifact in source package')
            if path.suffix.lower() in {'.php','.js','.json','.css','.html'}:
                text=data.decode('utf-8')
                if '[Development fixture]' in text or 'test-sentinel-token' in text:raise RuntimeError('Fixture content in package')
                if 'EA' in text:
                    import re
                    if re.search(r'EA[A-Za-z0-9]{35,}',text):raise RuntimeError('Potential credential in package')
            archive.write(path,prefix+'/'+rel.as_posix())
            manifest.append({'path':prefix+'/'+rel.as_posix(),'bytes':len(data),'sha256':hashlib.sha256(data).hexdigest()})
    with zipfile.ZipFile(OUT/filename) as archive:
        if archive.testzip():raise RuntimeError('Corrupt archive')
        if len(archive.namelist())!=len(manifest):raise RuntimeError('ZIP file count mismatch')
    manifests[filename]={'sha256':hashlib.sha256((OUT/filename).read_bytes()).hexdigest(),'files':manifest}

package('lfar-events-theme-0.3.0.zip',ROOT/'theme/lfar','lfar')
package('lfar-instagram-1.0.0.zip',ROOT/'plugins/lfar-instagram','lfar-instagram')
helper=OUT/'helper-source/lfar-events-page-update'
helper.mkdir(parents=True,exist_ok=True)
(helper/'lfar-events-page-update.php').write_bytes((ROOT/'tools/events/lfar-events-page-update.php').read_bytes())
package('lfar-events-page-update-1.0.0.zip',helper,'lfar-events-page-update')
(OUT/'MANIFEST.json').write_text(json.dumps(manifests,indent=2),encoding='utf-8')
(OUT/'SHA256SUMS.txt').write_text(''.join(value['sha256']+'  '+name+'\n' for name,value in manifests.items()),encoding='utf-8')
print('Verified all 84 prior theme files; only the four intended existing files differ.')
for name,value in manifests.items():print(name+': '+str(len(value['files']))+' files; '+value['sha256'])
