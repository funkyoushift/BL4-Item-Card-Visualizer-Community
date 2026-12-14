'use strict';
// A separate data directory keeps synthetic definitions out of the runtime.
const fs=require('node:fs'), path=require('node:path'), assert=require('node:assert/strict');
const S=require('../../decoder/Serial'), B=require('../../decoder/Base85');
const root=path.resolve(__dirname,'../..');
const dir=fs.mkdtempSync(path.join(require('node:os').tmpdir(),'grammar-'));
const cases=[];
const add=(text,expected,valid=true)=>cases.push({text,expected,valid});
const h='"lab", 0, "gs", 7|| ', local='7, 0, 1, 7|| ';
const test=(parts,expected)=>add(h+parts+'|',expected?local+expected+'|':null);
test('".comp_a" ".body" ".body"','{2} {3} {3}');
test('"lab.", "comp_a" "body"| "pool.", "boost"| "lab.", "body"','{2} {3} {8:4} {3}');
test('"lab.body" "pool.boost" "lab.body"','{3} {8:4} {3}');
test('"lab.", "body" {3} {8:[4 4]} "body"','{3} {8:[4 4]} {3}');
test('".body"| "pool.", "boost"','{3}');
test('".body" "pool.", "boost"','{3} {8:4}');
test('"lab.", "body"| "body"',null);
test('"lab.", "pool.boost"',null);
test('".body" ".comp_a"','{3} {2}');
test('"lab.comp_a" "lab.body" "lab.comp_a"','{2} {3}');
test('".unknown"',null);
test('{8:[4]} ".comp_a"',null);
add(local+'{3} ".body"|',local+'{3}|');
add(local+'{3} {8:4} {3}|',local+'{3} {8:4} {3}|');
add('"lab", 0, "GS", 2| 1, 7|| ".body"|',local+'{3}|');
add('"lab", 0, "wb", 6|| ".body"|','7, 0, 1, 1|| {3}|');
add('"lab", 0, "id", 2| 8, 7|| ".body"|',null);
add('"lab", 0, "mystery", 7|| ".body"|',null);
add('28, 0, "LogKey", "demo_01"|',null);
for(const n of [0,15,16,65535,65536,2147483647]){
 const parts='{8:[1 '+n+' 1]}|';
 add('"lab", 0, "gs", 7| "ts", '+n+'|| '+parts,local+parts);
}
for(const text of ['2147483648','{65536}','{1:[2147483648]}'])add(text,null,false);
const keys=['gs','ts','dc','lk','id','bb','ws','wb'];
for(let mask=0;mask<256;mask++){
 const fields=keys.map((k,i)=>(mask&(1<<i)?'"'+k+'"':[1,5,6,7,8,10,2,3][i])+', '+(i+7));
 add('"lab", 0, '+fields.join('| ')+'|| ".body"|',local+'{3}|');
}
try {
 for(const ext of ['php','cjs'])fs.copyFileSync(path.join(root,'grammar','project.'+ext),path.join(dir,'project.'+ext));
 fs.writeFileSync(path.join(dir,'names.json'),JSON.stringify({7:'lab',8:'pool','7:2':'comp_a','7:3':'body','8:4':'boost'}));
 const project=require(path.join(dir,'project.cjs'));
 const run=require('node:child_process').spawnSync(process.env.PHP_BIN||'php',[path.join(__dirname,'check.php'),dir],
    {input:JSON.stringify(cases.map(x=>x.text)),encoding:'utf8'});
 assert.equal(run.status,0,run.stderr);
 const php=run.stdout.trim().split(/\r?\n/).map(JSON.parse);
 assert.equal(php.length,cases.length);
 for(const [i,{text,expected,valid}] of cases.entries()){
   let code=null,decoded=null,p=null;
   const encode=()=>{const s=new S();s.fromString(text);return B.encode(S.serialize(s))};
   if(valid){
     code=encode();
     decoded=S.deserialize(B.decode(code))[0].getBlocks();
     if(text.includes('2147483647')||text.includes('65536'))assert.ok(decoded.join(' ').includes(text.includes('65536')?'65536':'2147483647'));
   }else assert.throws(encode);
   if(expected===null)assert.throws(()=>project(text),Error,text);
   else {p=project(text);assert.equal(p.source,text);assert.equal(p.projection,expected,text)}
   assert.deepEqual([code,decoded,p],php[i],text);
 }
 console.log(cases.length,'synthetic cases passed');
} finally {fs.rmSync(dir,{recursive:true,force:true})}
