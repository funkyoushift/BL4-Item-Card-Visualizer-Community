"""Assemble an offline runtime in a fresh, untracked directory."""
from pathlib import Path
import hashlib,sqlite3,json,subprocess,shutil,sys,argparse
root=Path(__file__).resolve().parent
def digest(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def verify(p,expected):
 with sqlite3.connect(p.as_uri()+'?mode=ro',uri=True) as db:
  if db.execute('pragma integrity_check').fetchall()!=[('ok',)]:raise ValueError(p)
  counts={k:db.execute(f'select count(*) from "{k}"').fetchone()[0] for k in expected}
  print(p.name,p.stat().st_size,counts)
  if counts!=expected:raise ValueError('Unexpected table counts')
  return counts
def main():
 ap=argparse.ArgumentParser()
 ap.add_argument('inputs',type=Path);ap.add_argument('output',type=Path)
 args=ap.parse_args();src=args.inputs.resolve();out=args.output.resolve()
 if out.exists():raise SystemExit('Specify a fresh output directory')
 spec=json.loads((root/'baseline.json').read_bytes())
 bad=[f for f,h in spec['inputs'].items() if not (src/f).is_file() or digest(src/f)!=h]
 if 'Bl4ItemCards/private/font-advances.json' in bad and (src/'Bl4ItemCards/private/font-advances.json').is_file():
  metrics=json.loads((src/'Bl4ItemCards/private/font-advances.json').read_bytes())
  for style in ['medium','demi','mediumitalic']:
   row=metrics[style]
   if row['sha256']!=digest(src/f'Bl4ItemCards/private/industry-{style}.ttf') or len(row['single'])!=106 or not row['pairs']:raise ValueError(style)
  print('Alternate font measurements. Requalify wraps.')
  bad.remove('Bl4ItemCards/private/font-advances.json')
  spec['inputs']['Bl4ItemCards/private/font-advances.json']=digest(src/'Bl4ItemCards/private/font-advances.json')
 for f in list(bad):
  if f.endswith('.json') and (src/f).is_file():
   data=(src/f).read_bytes()
   for fixed in [data.replace(b'\r\n',b'\n'),data.replace(b'\r\n',b'\n').replace(b'\n',b'\r\n')]:
    if hashlib.sha256(fixed).hexdigest()==spec['inputs'][f]:spec["inputs"][f]=digest(src/f);bad.remove(f);break
 if bad:raise SystemExit('Missing or changed inputs: '+', '.join(bad))
 art=src/'art'
 manifest=json.loads((root/'art-index.json').read_bytes())
 files=[art/n for n in manifest]
 for f in files:
  if not f.is_file() or digest(f)!=manifest[f.relative_to(art).as_posix()]:raise ValueError('Missing or changed artwork: '+f.name)
 if len(files)!=spec['art']['art']:raise ValueError('Art count mismatch')
 for f in files:
  if not f.resolve().is_relative_to(art) or not f.read_bytes().startswith(b'\x89PNG\r\n\x1a\n'):raise ValueError(f.name)
 out.mkdir(parents=True)
 def copy(s,t):
  t.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(s,t)
 for k in spec['runtime']:copy(root/k,out/k)
 for k in spec['inputs']:copy(src/k,out/k)
 for k in ['local.cjs','env.cjs','router.php','wire.php','Bl4ItemCards/samples.json']:copy(root/k,out/k)
 priv=out/'Bl4ItemCards/private';game=priv/'v5/game-data.sqlite';game.parent.mkdir()
 subprocess.run(['node','compile.cjs',str(game)],cwd=out/'php-poc',check=True)
 verify(game,spec['counts'])
 with sqlite3.connect(game) as db:
  dup=db.execute("select kind,term,rank,count(distinct name) from lookup group by kind,term,rank having count(distinct name)>1").fetchall()
  print('Competing names',len(dup))
  names=dict(db.execute("select term,name from lookup where kind in ('root','part') order by rank desc,id desc"))
  (out/'grammar/names.json').write_text(json.dumps(names))
  version=db.execute('select version from metadata').fetchone()[0]
 ui=out/'.runtime/Content/uiresources';dbfile=priv/'art.sqlite'
 hashes={}
 with sqlite3.connect(dbfile) as db:
  db.execute('create table art(name text primary key,bytes blob not null)')
  for f in files:
   n=f.relative_to(art).as_posix();hashes[n]=digest(f)
   db.execute('insert into art values(?,?)',(n,f.read_bytes()))
   copy(f,(ui.parent if n.lower().startswith('dlc/') else ui)/n)
 verify(dbfile,spec['art'])
 (priv/'art-version.txt').write_text(digest(dbfile))
 for f in priv.glob('*.ttf'):copy(f,ui/'_Shared/fonts'/f.name)
 shutil.copytree(out/'ui',ui,dirs_exist_ok=True)
 portrait=ui.parent/'DLC/harmonica/uiresources/corpo_hacker_icons/portrait/player_class_loveless_tooltip.png'
 if portrait.exists():copy(portrait,ui/'corpo_hacker_icons/portrait'/portrait.name)
 subprocess.run(['node','resources.cjs'],cwd=out,check=True)
 (out/'build.json').write_text(json.dumps(dict(schema=5,version=version,inputs=spec['inputs'],art=hashes,ambiguous=dup),indent=2))
if __name__=='__main__':main()
