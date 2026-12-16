"""Pass the path to a built runtime and a local JSON array of seven serials."""
import base64,subprocess as sp,json,sys,os,time,urllib.request as u,socket
from pathlib import Path
root=Path(sys.argv[1]).resolve()
cases=json.loads(Path(sys.argv[2]).read_bytes())
if not isinstance(cases,list) or len(cases)<7 or not __debug__:raise SystemExit('Provide seven or more serials and enable assertions')
with socket.socket() as sk:
 sk.bind(('127.0.0.1',0))
 host='127.0.0.1:'+str(sk.getsockname()[1])
node=sp.Popen(['node','--permission','--allow-fs-read='+str(root),'server.cjs'],cwd=root,stdout=sp.PIPE)
try:
 addr=node.stdout.readline().decode().split()[-1]
 assert addr.startswith('http://127.0.0.1:')
 server=sp.Popen([os.getenv('PHP_BIN','php'),'-d','open_basedir='+str(root),'-d','memory_limit=128M','-S',host,'router.php'],cwd=root)
 try:
  base='http://127.0.0.1:'+host.split(':')[1]
  for _ in range(60):
   try:u.urlopen(base,timeout=2).close();break
   except OSError:time.sleep(.1)
  def post(url,data):
   with u.urlopen(u.Request(url,data,{'Content-Type':'application/json'}),timeout=60) as r:return r.read()
  def api(fmt,**kw):return post(base+'/api.php?format='+fmt,json.dumps(dict(serial=s,**kw)).encode())
  types=set()
  for index,s in enumerate(cases):
   js=json.loads(post(addr+'/decode',s.encode()))
   ph=json.loads(api('json'))
   assert js['level']==ph['level'] and js['identity']['type']==ph['identity']['type']
   types.add(js['identity']['type'])
   for mode in ['native','extended']:
    for scale in (1,2):
     opts=dict(presentation=mode,scale=scale)
     png=api('png',**opts)
     assert png[:4]==b'\x89PNG' and int.from_bytes(png[16:20],'big')==850*scale
     assert base64.b64decode(json.loads(api('base64',**opts))['base64'])==png
     if index==0:
      partner=api('png',watermark='funk',**opts)
      assert partner[:24]==png[:24] and partner!=png
      assert api('png',watermark='mattmab',**opts)==png
      encoded=api('base64',watermark='FUNK',**opts)
      assert base64.b64decode(json.loads(encoded)['base64'])==partner
    for width in (546,850):
     data=api('webp',presentation=mode,width=width)
     j=data.index(b'VP8L')
     assert (int.from_bytes(data[j+9:j+13],'little')&16383)+1==width
     if index==0:
      partner=api('webp',presentation=mode,width=width,watermark='funk')
      j=partner.index(b'VP8L')
      assert partner!=data and (int.from_bytes(partner[j+9:j+13],'little')&16383)+1==width
  print(types)
  assert {'classmod','enhancement','grenade_gadget','heavy_weapon_gadget','repair_kit'}<=types and any(t.startswith('weapon_') for t in types) and any(t.endswith('_shield') for t in types)
 finally:server.terminate();server.wait()
finally:node.terminate();node.wait()

