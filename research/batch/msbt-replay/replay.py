"""Private PR6 replay. Use a fresh local work directory. No network requests."""
from pathlib import Path
import argparse, hashlib, json, os, subprocess, zipfile, re, time, sys
from concurrent.futures import ThreadPoolExecutor

BASE=Path(__file__).resolve().parent
ZIP='87d2fef6b9e74498f23bbdc9e17c618739158ddc03af919ff573acfb7aa3a3db'
RUNTIME='6072b212eede7483cace4905db15ca5df16859a038a05d5a2cca10a5d230be47'
ROOT='MSBT-Portable-v2.47.1-win-x64'
SUB=Path('lab/live-26007962/sparse-display')
def require(value,reason):
    if not value: raise RuntimeError(reason)
def sha(file):
    with file.open('rb') as stream: return hashlib.file_digest(stream,'sha256').hexdigest()
def encode(row):return json.dumps(row,ensure_ascii=False,separators=(',',':')).encode()
def verify(base):
    manifest=base/'runtime.json'
    require(sha(manifest)==RUNTIME,'Wrong engine revision')
    files=json.loads(manifest.read_bytes())['files']
    for file,digest in files.items():
        require(sha(base/file)==digest,'Wrong package file '+file)
    print('Engine files verified:',len(files),flush=True)
def pins(root):
    src=(root/'msbt_engine.cjs').read_text('utf8')
    pairs=re.findall(r"\['([^']+\.cjs)','([0-9a-f]{64})'\]",src.split('function bindCollector(){')[1].split('];')[0])
    require(len(pairs)==6,'Unexpected observer guard')
    for rel,digest in pairs: require(sha(root/rel)==digest,'Observer mismatch '+rel)
    print('Observer pins verified:',len(pairs),flush=True)
def main():
    cli=argparse.ArgumentParser()
    cli.add_argument('--portable',type=Path,required=True)
    cli.add_argument('--work',type=Path,required=True)
    cli.add_argument('--game',type=Path)
    cli.add_argument('--pr6',type=Path)
    cli.add_argument('--batch',choices=('holdout','nested','third','10k'),default='holdout')
    cli.add_argument('--workers',type=int,choices=range(1,5),default=1)
    cli.add_argument('--limit',type=int)
    cli.add_argument('--verify-only',action='store_true')
    cli.add_argument('--isolated',action='store_true')
    args=cli.parse_args()
    require(os.name=='nt' and sys.version_info>=(3,11),'Windows Python 3.11+ required')
    require(sha(args.portable)==ZIP,'Wrong portable ZIP')
    work=args.work.resolve()
    work.mkdir(parents=True,exist_ok=True)
    require(not any(work.iterdir()),'Choose an empty work directory')
    with zipfile.ZipFile(args.portable) as z: z.extractall(work)
    app=work/ROOT
    package=app/'resources/card-engine'
    verify(package)
    pins(package/SUB)
    if args.verify_only:return
    require(args.pr6 and args.game and args.game.is_dir(),'Supply --pr6 and --game')
    if args.batch=='10k':
        folder=args.pr6/'10k'
        items=json.loads((folder/'pool.json').read_bytes())
        hashes={int(i):s for i,s in (line.split() for line in (folder/'expected.hashes').read_text().splitlines())}
        baseline=None
    else:
        rows=[json.loads(line) for line in (args.pr6/'batches'/(args.batch+'.jsonl')).read_bytes().splitlines() if line]
        items=[r['serial'] for r in rows]
        baseline=[r['row'] for r in rows]
        hashes={i:hashlib.sha256(encode(row)).hexdigest() for i,row in enumerate(baseline)}
    require(len(items)==(10000 if baseline is None else 250) and set(hashes)==set(range(len(items))),'Incomplete fixtures')
    if args.limit is not None:
        require(args.limit>0,'Limit must be positive')
        items=items[:args.limit]
    exe=app/'MattsSDKBoostingTools.exe'
    env={k:v for k,v in os.environ.items() if not k.upper().startswith(('ELECTRON_','MSBT_','NODE_','PYTHON','PHP','BL4_'))}
    env['PATH']=os.path.join(os.environ['SystemRoot'],'System32')+';'+os.environ['SystemRoot']
    profile=work/'profile'
    profile.mkdir()
    start=time.monotonic()
    setup=subprocess.run([exe,BASE/'prepare.cjs',profile,args.game.resolve()],cwd=work,env=dict(env,ELECTRON_RUN_AS_NODE='1'),stdout=subprocess.PIPE,check=True,timeout=900)
    location=next(x[11:] for x in setup.stdout.decode().splitlines() if x.startswith('MSBT_LOCAL='))
    local=Path(location)
    root=local/SUB
    pins(root)
    print('Local preparation seconds:',round(time.monotonic()-start,3),flush=True)
    env.update(MSBT_DESKTOP_WORKERS='1',MSBT_TABLES='1',MSBT_LATE='1',MSBT_SESSION='0',PHP_INI_SCAN_DIR='',
               MSBT_CARD_ELECTRON=str(exe),MSBT_CARD_ART=str(local/'product/electron_poc/offline_card_art.js'))
    if args.isolated:env['MSBT_ISOLATE_SHIELDS']='1'
    def worker(index):
        options=dict(env,MSBT_CARD_DB=str(work/('reference-%d.sqlite'%index)))
        cmd=[app/'resources/python/python.exe','-I','-B','-X','utf8','-c',
             "import os,runpy,sys;sys.path.insert(0,os.getcwd());runpy.run_module('msbt_session',run_name='__main__')"]
        batches=list(range(8*index,len(items),8*args.workers))
        if not batches:return []
        requests=[{'preload':True}]+[items[i:i+8] for i in batches]
        proc=subprocess.run(cmd,input=b''.join(encode(x)+b'\n' for x in requests),stdout=subprocess.PIPE,
                            env=options,cwd=root,check=True,timeout=3600)
        lines=proc.stdout.splitlines()
        require(len(lines)==len(requests) and json.loads(lines[0])['ready'],'Incomplete worker output')
        results=[]
        for i,line in zip(batches,lines[1:],strict=True):
            batch=json.loads(line)
            require(len(batch)==len(items[i:i+8]),'Batch size mismatch')
            for j,row in enumerate(batch,i):
                require(row['sha']==hashlib.sha256(items[j].encode()).hexdigest() and 'art' in row,'Identity or artwork missing')
                results.append((j,row))
        return results
    start=time.monotonic()
    with ThreadPoolExecutor(args.workers) as pool:
        output=dict(pair for group in pool.map(worker,range(args.workers)) for pair in group)
    require(set(output)==set(range(len(items))),'Missing or duplicate indices')
    changes=[]
    with (work/'rows.jsonl').open('wb') as out:
        for i in range(len(items)):
            row=output[i]
            out.write(encode(row)+b'\n')
            digest=hashlib.sha256(encode(row)).hexdigest()
            if digest!=hashes[i]:
                fields=None if baseline is None else [k for k in sorted(row.keys()|baseline[i].keys()) if k not in row or k not in baseline[i] or encode(row[k])!=encode(baseline[i][k])]
                changes.append(dict(index=i,expected=hashes[i],actual=digest,changedTopLevel=fields))
    report=dict(batch=args.batch,workers=args.workers,isolated=args.isolated,count=len(items),different=len(changes),
                seconds=round(time.monotonic()-start,3),changes=changes)
    (work/'report.json').write_text(json.dumps(report,indent=2),encoding='utf8')
    print('Rows:',len(items),'Different:',len(changes),'See report.json and rows.jsonl in the private work directory.')
    if changes:sys.exit(2)
if __name__=='__main__':main()
