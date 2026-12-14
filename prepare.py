"""Collect matching exports without altering the source trees."""
import sys,json,hashlib,shutil
from pathlib import Path
repo=Path(__file__).resolve().parent
out=Path(sys.argv[1]).resolve()
targets=json.loads((repo/'baseline.json').read_bytes())['inputs']
targets.update({'art/'+k:v for k,v in json.loads((repo/'art-index.json').read_bytes()).items()})
by_name={}
for name,h in targets.items():
 by_name.setdefault(Path(name).name.lower(),[]).append((name,h))
if out.exists():raise SystemExit('Use an empty new path')
for folder in sys.argv[2:]:
 for file in Path(folder).rglob('*'):
  entries=by_name.get(file.name.lower())
  if not entries or not file.is_file():continue
  data=file.read_bytes()
  variants=[data]
  if file.suffix.lower()=='.json':
   lf=data.replace(b'\r\n',b'\n')
   variants.extend([lf,lf.replace(b'\n',b'\r\n')])
  for chunk in variants:
   key=hashlib.sha256(chunk).hexdigest()
   for name,h in entries:
    if h==key and name in targets:
     dest=out/name
     dest.parent.mkdir(parents=True,exist_ok=True)
     dest.write_bytes(chunk)
     del targets[name]
if targets:raise SystemExit('Missing or changed files (place manually before building)\n'+'\n'.join(targets))
