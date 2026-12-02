"""Read-only public release preflight for the explicitly supplied LFAR hosting target.

Does not log in, submit forms, execute updates, or read PHP/configuration source.
Results and fetched public files stay under ignored wordpress-exports/.
"""
from pathlib import Path
from concurrent.futures import ThreadPoolExecutor
from html.parser import HTMLParser
from urllib.request import Request, urlopen
from urllib.error import HTTPError
import json, re, hashlib, datetime, zipfile

ROOT=Path(__file__).resolve().parents[2]
OUT=ROOT/'wordpress-exports/hosted-events-preflight'
ORIGIN='https://mediumorchid-crocodile-944465.hostingersite.com'
HEADER_KEYS={'server','cache-control','age','x-litespeed-cache','x-hcdn-cache-status','x-cache','x-powered-by','etag','last-modified','content-type'}
OUT.mkdir(exist_ok=True)

def fetch(path):
    url=ORIGIN+path
    try:
        with urlopen(Request(url,headers={'User-Agent':'LFAR-readonly-release-check/1.0'}),timeout=30) as response:
            body=response.read(8*1024*1024+1)
            if len(body)>8*1024*1024: raise RuntimeError('Public response exceeded audit size bound')
            return {'status':response.status,'url':response.url,'headers':{k.lower():v for k,v in response.headers.items() if k.lower() in HEADER_KEYS},'body':body}
    except HTTPError as error:
        return {'status':error.code,'url':url,'headers':{k.lower():v for k,v in error.headers.items() if k.lower() in HEADER_KEYS},'body':b''}
    except Exception as error:
        return {'status':None,'url':url,'error':str(error),'body':b''}

class VisibleText(HTMLParser):
    def __init__(self):super().__init__(convert_charrefs=True);self.skip=0;self.parts=[]
    def handle_starttag(self,tag,attrs):
        if tag in {'script','style','svg'}:self.skip+=1
    def handle_endtag(self,tag):
        if tag in {'script','style','svg'}:self.skip=max(0,self.skip-1)
    def handle_data(self,data):
        if not self.skip:self.parts.append(data)
def visible(html):
    parser=VisibleText();parser.feed(html)
    return ' '.join(' '.join(parser.parts).split())
def normalize_generated_forms(html):
    html=re.sub(r'ff_form_instance_(\d+)_\d+',r'ff_form_instance_\1_N',html)
    html=re.sub(r'(<input[^>]*name="_wp_http_referer"[^>]*value=")[^"]*(")',r'\1[request path]\2',html)
    html=re.sub(r'(<label for="ff_\d+_item_sf" aria-label=")[^"]*(">\s*)[^<]*(</label>)',r'\1[generated]\2[generated]\3',html)
    html=re.sub(r'((?:id|for|aria-labelledby|aria-describedby)=)([\"\x27])(?:ff_|label_ff_|input_radio|input_checkbox|checkbox_)[^\"\x27]*\2',r'\1\2[generated ID]\2',html)
    return re.sub(r'_[a-f0-9]{32}(?=[\"\x27])','_[generated hash]',html)
def details(result):return {k:v for k,v in result.items() if k!='body'}
def sha(data):return hashlib.sha256(data).hexdigest()

def main():
    report={'observed_utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'origin':ORIGIN,'scope':'Unauthenticated public GETs only','pages':{},'assets':{},'rest':{}}
    pages=['','events/','adopt/','about/','get-involved/','contact/','donate/']
    paths=['/'+page for page in pages]+['/wp-json/','/wp-json/wp/v2/pages?per_page=100&_fields=id,slug,modified,modified_gmt,status,link,template,title,content']
    with ThreadPoolExecutor(max_workers=4) as pool: responses=list(pool.map(fetch,paths))
    for path,result in zip(paths,responses):
        if path.startswith('/wp-json/'):
            report['rest'][path]=details(result)
            if result['status']==200:
                data=json.loads(result['body']);(OUT/('rest-index.json' if path=='/wp-json/' else 'rest-pages.json')).write_text(json.dumps(data,indent=2),encoding='utf-8')
                if path=='/wp-json/':
                    report['rest_summary']={key:data.get(key) for key in ['name','url','home','gmt_offset','timezone_string','namespaces']}
                    report['existing_lfar_routes']=[key for key in data.get('routes',{}) if key.startswith('/lfar/')]
                else:
                    for page in data:
                        slug=page['slug'];html=page.get('content',{}).get('rendered','')
                        summary={key:page.get(key) for key in ['id','modified','modified_gmt','status','link','template']}
                        summary.update({'rendered_bytes':len(html.encode('utf-8')),'rendered_sha256':sha(html.encode('utf-8'))})
                        prior=ROOT/'wordpress-exports/events-setup-audit'/('hosted-'+slug+'.html')
                        if prior.exists():
                            before=prior.read_text(encoding='utf-8-sig')
                            summary['prior_rendered_text_identical']=visible(before)==visible(html)
                            summary['prior_rendered_html_identical']=before==html
                            summary['identical_after_generated_form_normalization']=normalize_generated_forms(before)==normalize_generated_forms(html)
                            (OUT/(slug+'-visible-before.txt')).write_text(visible(before),encoding='utf-8')
                            (OUT/(slug+'-visible-now.txt')).write_text(visible(html),encoding='utf-8')
                        report.setdefault('page_metadata',{})[slug]=summary
                        (OUT/(slug+'-content.html')).write_text(html,encoding='utf-8')
        else:
            slug=path.strip('/') or 'home';html=result['body'].decode('utf-8',errors='replace')
            report['pages'][slug]=details(result)
            report['pages'][slug]['bytes']=len(result['body'])
            report['pages'][slug]['wordpress_versions']=re.findall(r'WordPress ([0-9.]+)',html)
            report['pages'][slug]['fluentforms_versions']=sorted(set(re.findall(r'fluentform/[^\"\s<>]+?ver=([0-9.]+)',html)))
            report['pages'][slug]['php_error_marker']=any(marker in html for marker in ['There has been a critical error','Fatal error:','Uncaught Error:'])
            (OUT/(slug+'.html')).write_bytes(result['body'])
    with zipfile.ZipFile(ROOT/'wordpress-exports/happy-tails-delivery/lfar-happy-tails-0.2.6.zip') as old, zipfile.ZipFile(ROOT/'wordpress-exports/events-delivery/lfar-events-theme-0.3.0.zip') as new:
        names=[name for name in old.namelist() if not name.endswith('/') and Path(name).suffix!='.php']
        asset_paths=['/wp-content/themes/'+name for name in names]
        with ThreadPoolExecutor(max_workers=4) as pool: assets=list(pool.map(fetch,asset_paths))
        for name,path,result in zip(names,asset_paths,assets):
            rel=name.removeprefix('lfar/');item=details(result);item['bytes']=len(result['body'])
            if result['status']==200:
                remote=result['body'];item['sha256']=sha(remote)
                item['matches_hosted_026_package']=remote==old.read(name)
                item['matches_events_030_package']=remote==new.read(name)
                dest=OUT/'theme-public'/rel;dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(remote)
                if rel=='style.css':item['advertised_version']=re.search(r'^Version:\s*(.+)$',remote.decode('utf-8'),re.M).group(1)
            report['assets'][rel]=item
    report['repeat_events_response']=details(fetch('/events/'))
    (OUT/'audit.json').write_text(json.dumps(report,indent=2),encoding='utf-8')
    print(json.dumps({'observed_utc':report['observed_utc'],'pages':{slug:{'status':p['status'],'PHP':p.get('headers',{}).get('x-powered-by'),'cache':p.get('headers',{}).get('x-hcdn-cache-status'),'WP':p['wordpress_versions'],'fluentforms':p['fluentforms_versions'],'error':p['php_error_marker']} for slug,p in report['pages'].items()},'site_metadata':report.get('rest_summary'),'page_metadata':report.get('page_metadata'),'existing_lfar_routes':report.get('existing_lfar_routes'),'assets_checked':len(report['assets']),'assets_different_from_baseline':{name:p for name,p in report['assets'].items() if p.get('matches_hosted_026_package') is False},'assets_unavailable':{name:p['status'] for name,p in report['assets'].items() if p['status']!=200},'style':report['assets'].get('style.css'),'repeat_events_headers':report['repeat_events_response']},indent=2))

if __name__=='__main__':main()
