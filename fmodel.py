"""Print expected FModel paths and optionally check a local Exports directory."""
from pathlib import Path
from collections import Counter
import sys,json,hashlib,csv
root=Path(__file__).resolve().parent
art=json.loads((root/'art-index.json').read_bytes())
sources={'art/'+n:h for n,h in art.items()}
sources.update({n:h for n,h in json.loads((root/'baseline.json').read_bytes())['inputs'].items() if n.endswith(('.ttf','.css','.png'))})
def location(n):
    path=n.removeprefix('art/')
    if path.startswith('dlc/'):return path
    if path.startswith('corpo_hacker_icons/'):return 'DLC/Harmonica/uiresources/'+path
    if path.startswith('skill_icons/'):return 'DLC/Cowbell/uiresources/'+path
    if path.endswith('player_class_robodealer.png'):return 'DLC/Cowbell/uiresources/portrait_icons/player_class_robodealer.png'
    if path.endswith('ico_art_item_card_class_mod.png'):return 'uiresources/_shared/assets/ico_ui_art_item_card_type/ico_art_item_card_class_mod.png'
    if path.endswith('.ttf'):return 'uiresources/_shared/fonts/'+Path(path).name
    return 'uiresources/'+path.removeprefix('ui/')
files={}
if len(sys.argv)>1:
    folder=Path(sys.argv[1])
    if not (folder/'OakGame'/'Content').is_dir():raise SystemExit('Expected Exports containing OakGame/Content')
    for f in (folder/'OakGame'/'Content').rglob('*'):
        if f.suffix.lower() in ('.css','.png','.ttf'):files[f.relative_to(folder).as_posix().lower()]=f
report=csv.writer(sys.stdout,lineterminator='\n')
report.writerow(['runtime_input','expected_export','status'])
counts=Counter()
for n,h in sources.items():
    key='OakGame/Content/'+location(n)
    p=files.get(key.lower())
    status='expected' if len(sys.argv)==1 else 'missing' if not p else 'match' if hashlib.sha256(p.read_bytes()).hexdigest()==h else 'different'
    counts[status]+=1
    report.writerow([n,key,status])
print(dict(counts),file=sys.stderr)
if counts['missing'] or counts['different']:sys.exit(1)
