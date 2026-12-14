"""Read-only comparison of the curated allowlist to an explicit revision."""
import subprocess as sp,json,sys,hashlib
from pathlib import Path
root=Path(__file__).resolve().parent
manifest=json.loads((root/'baseline.json').read_bytes())
def git(*args):return sp.check_output(['git','-C',sys.argv[1],*args])
sha=git('rev-parse','--verify','--end-of-options',sys.argv[2]+'^{commit}').decode().strip()
print('Review',manifest['commit'],sha)
for name,old in manifest['source'].items():
 try:new=hashlib.sha256(git('show',sha+':'+name)).hexdigest()
 except sp.CalledProcessError:print('Removed or unavailable',name);continue
 if old!=new:print(name,new,'local overlay' if hashlib.sha256((root/name).read_bytes()).hexdigest()!=old else 'unchanged locally')
