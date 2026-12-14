const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path')
const S=require('./decoder/Serial'),B=require('./decoder/Base85')
const runtime=process.argv[2]&&path.resolve(process.argv[2])
const project=runtime&&require(runtime+'/grammar/project.cjs')
const rows=[0,1,15,16,127,128,129,255,256,257,4095,4096,65535,65536,2147483647].map(v=>({t:'7, 0, 1, '+v+'|| {65535:65535} {1:[0 1 1 '+v+']}|'}))
rows.push({t:'"demo", 0, "gs", 50| "wb", 6|| "demo.", "a" "a"| "shared.", "b"|'},{t:'12, 0, 2, 7|| {2} {2} {3:4}|'})
rows.push({t:'28, 0, "EchoLogDef", "synthetic_01"|'},{t:'1, 0, 1, 2|| '+Array(257).fill('{3}').join(' ')+'|'})
if(process.argv[3])rows.push(...JSON.parse(fs.readFileSync(process.argv[3])))
const php=require('node:child_process').spawnSync(process.env.PHP_BIN||'php',[__dirname+'/codec-test.php',...runtime?[runtime]:[]],{input:JSON.stringify(rows),encoding:'utf8',maxBuffer:32e6})
assert.equal(php.status,0,php.stderr)
const results=php.stdout.trim().split(/\r?\n/).map(l=>JSON.parse(l))
let accepted=0,rejected=0,alternate=0,terminal=0
for(const [i,row] of rows.entries()){
 const s=new S()
 if(row.error&&!row.serial){assert.equal(results[i],null);assert.throws(()=>{s.fromString(row.t);S.serialize(s)});rejected++;continue}
 s.fromString(row.t)
 const code=B.encode(S.serialize(s)),bytes=B.decode(row.serial??code),[d]=S.deserialize(bytes)
 assert.equal(B.encode(bytes),row.serial??code)
 if(row.serial&&code!==row.serial)alternate++
 if(s.getBlocks().length!==d.getBlocks().length){
   assert.deepEqual(d.getBlocks().join(' ').replace(/( ?[|])+$/,''),s.getBlocks().join(' ').replace(/( ?[|])+$/,''))
   assert.ok(s.getBlocks().slice(d.getBlocks().length).every(v=>v==='|'))
   terminal++
 }else
 assert.deepEqual(d.getBlocks(),s.getBlocks())

 let projection=null
 if(project)try{projection=project(d.toString()).projection;accepted++}catch{}
 if('projection' in row)assert.equal(projection,row.projection??null)
 assert.deepEqual(results[i],[code,d.getBlocks(),projection,bytes.toString('hex')])
}
for(let n=1;n<=64;n++){
 const bytes=Buffer.from(Array.from({length:n},(_,i)=>(i*67+n)%256))
 assert.deepEqual(B.decode(B.encode(bytes)),bytes)
}
for(const invalid of ['{65536}','2147483648','"π"','{1:a}'])assert.throws(()=>{let s=new S();s.fromString(invalid);S.serialize(s)})
console.log({cases:rows.length,accepted,rejected,alternate,terminal})

const checks=[]
function check(bits,expected){
 const hex=Buffer.from(('0010000'+bits+'0000000').match(/.{8}/g).map(b=>parseInt(b,2))).toString('hex')
 const [d]=S.deserialize(Buffer.from(hex,'hex'))
 assert.deepEqual(d?.getBlocks()??null,expected)
 checks.push([hex,expected])
}
check('1100000000',['0','|'])
check('100'+'11111'.repeat(4)+'00',null)
for(const n of [0,1,7,15,16,255,65535]){
 const low=v=>v.toString(2).padStart(4,'0').split('').reverse().join('')
 const small=v=>low(v%16)+(v>15?'1'+small(v>>4):'0')
 for(const tail of ['','01','10000000','110100001','0000']){
  const extra=tail==='01'?[',']:tail.startsWith('1')?[tail[1]==='1'?'1':'0']:[]
  for(const suffix of ['010','011','000'])check('101'+small(n)+suffix+tail+'00',suffix==='010'?['{'+n+'}',...extra,'|']:null)
 }
}
const probe=require('node:child_process').spawnSync(process.env.PHP_BIN||'php',[__dirname+'/boundaries.php'],{input:JSON.stringify(checks.map(x=>x[0])),encoding:'utf8'})
assert.equal(probe.status,0,probe.stderr)
assert.deepEqual(probe.stdout.trim().split(/\r?\n/).map(x=>JSON.parse(x)),checks.map(x=>x[1]))
console.log('Binary controls',checks.length)
