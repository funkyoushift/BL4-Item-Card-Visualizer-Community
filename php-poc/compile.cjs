// Local compiler. Build a new immutable snapshot, never update one in place.
const fs=require('fs'), crypto=require('crypto'),z=require('zlib'),{DatabaseSync}=require('node:sqlite')
const root='../installed-evidence/',dest=process.argv[2]||'private/v5/game-data.sqlite'
if(fs.existsSync(dest))throw Error('Choose a new output path')
const db=new DatabaseSync(dest),sha=x=>crypto.createHash('sha256').update(x).digest('hex')
db.exec('PRAGMA user_version=5; BEGIN')
function table(name,fields){
 db.exec('CREATE TABLE '+name+'('+fields+')')
 const q=db.prepare('INSERT INTO '+name+' VALUES('+fields.split(',').map(()=>'?').join(',')+')')
 return (...args)=>q.run(...args)
}
const source=table('sources','file TEXT PRIMARY KEY,digest TEXT,archive BLOB')
const node=table('definitions','id INTEGER PRIMARY KEY,file TEXT,layer INTEGER,namespace TEXT,record_no INTEGER,entry_no INTEGER,child_no INTEGER,owner TEXT,name TEXT,operation TEXT,typed TEXT')
const cell=table('cells','id INTEGER,row_name TEXT,col TEXT,typed TEXT')
const ref=table('refs','id INTEGER,field TEXT,target TEXT')
const loc=table('localized','id INTEGER,field TEXT,token TEXT')
const lookup=table('lookup','kind TEXT,term TEXT,name TEXT,id INTEGER,layer INTEGER,rank INTEGER,parent TEXT,comp TEXT')
const meta=table('metadata','version TEXT')
const value=x=>x?.__type&&Object.hasOwn(x,'value')?x.value:x
function plain(x){if(!x||typeof x!=='object')return x;if(value(x)!==x)return plain(value(x));return Array.isArray(x)?x.map(plain):Object.fromEntries(Object.entries(x).map(([k,v])=>[k,plain(v)]))}
function scan(id,x,path=''){
 if(typeof x==='string'){
 if(/^[\w_]+'.*'$/.test(x))ref(id,path,x)
 if(x.startsWith('NexusSerialized,'))loc(id,path,x)
 }else if(x&&typeof x==='object')for(const k of Object.keys(x))scan(id,x[k],path+'/'+k.replaceAll('~','~0').replaceAll('/','~1'))
}
const template=table('templates','name TEXT,payload TEXT')
const def=table('part_data','id INTEGER PRIMARY KEY,payload TEXT')
const fallback=table('implicit_parts','name TEXT,id INTEGER')
function visit(x){if(!x||typeof x!=='object')return;if(typeof x.inv_aspect==='string')template("inv_aspect'"+x.inv_aspect.toLowerCase()+"'",JSON.stringify(x));for(const v of Object.values(x))visit(v)}
db.exec('CREATE INDEX tmpl ON templates(name);CREATE INDEX implicit_name ON implicit_parts(name)')
const ui=require('./ui-index.cjs')(table,db);const formulas=require('./formula-index.cjs')(table,db,sha);const files=['','naming-strategy-installed/','progress-parser/output/json/'].flatMap(dir=>fs.readdirSync(root+dir).filter(n=>(!dir.startsWith('progress')||/^Nexus-Data-(itempool|progress_graph|skilltrees_data|uitooltipdata)/.test(n))&&/^Nexus-Data-.*[046]\.json$/.test(n)).sort().map(n=>dir+n))
files.push('fmodel-gear-struct-defaults.json')
let id=0
const roots=new Map(),parts=[],hashes=[]
for(const file of files){
 const bytes=fs.readFileSync(root+file),digest=sha(bytes)
 hashes.push([file,digest]);source(file,digest,z.deflateSync(bytes,{level:2}))
 const data=JSON.parse(bytes),layer=Number(file.at(-6))
 if(file.startsWith('Nexus-Data-Resident'))visit(plain(data));ui(file,data,plain);formulas(file,data,plain);if(file.startsWith('fmodel')){for(const [k,v] of Object.entries(data))node(++id,file,null,'defaults',0,0,-1,'',k,null,JSON.stringify(v));continue}
 for(const [ns,group] of Object.entries(data))for(const [r,record] of (group.records||[]).entries())for(const [e,entry] of (record.entries||[]).entries()){
 const owners=Object.keys(entry).filter(k=>!k.startsWith('__'))
 for(const owner of owners){
 const add=(name,typed,child,op)=>{
 node(++id,file,layer,ns,r,e,child,owner,name,op??null,JSON.stringify(typed));scan(id,typed)
 if(ns==='gbx_ue_data_table')for(const row of value(value(typed)?.data)||[]){
 const fields=value(row)
 for(const [col,v] of Object.entries(value(fields?.row_value)||{}))cell(id,value(fields.row_name)??null,col,JSON.stringify(v))
 }
 if(ns!=='inv')return
 const x=plain(typed),s=x?.serialindex
 if(x&&typeof x==='object')def(id,JSON.stringify(x))
 if(child>=0&&owner==='classmod'&&x?.stat_group1&&!s)fallback(name.toLowerCase(),id)
 if(child<0){
 if(s?._scope==='Root'&&s._category==='inv_type'){roots.set(name,String(s.index));lookup('root',String(s.index),name,id,layer,0,null,null)}
 if(s?._scope==='Root'&&typeof x.inv==='string')lookup('inventory',"inv'"+x.inv.toLowerCase()+"'",sha(JSON.stringify(x)),id,layer,0,x.basetype??null,x.inv)
 }else{
 if(s?._scope==='Sub'&&s._category==='inv_type')parts.push([owner,s.index,name,id,layer,x.inv_comp??null,x.basecomposition??null])
 if(op!=='delete'&&(value(entry[owner])||op==='set')&&typeof x?.inv_comp==='string')
 lookup('composition',"inv'"+owner.toLowerCase()+'.'+x.inv_comp.toLowerCase()+"'",sha(JSON.stringify(x)),id,layer,value(entry[owner])?0:1,x.basecomposition??null,x.inv_comp)
 }
 }
 add(owner,entry[owner],-1,entry.__op)
 for(const [i,dep] of (value(entry.__dep_entries)||[]).entries())for(const [name,v] of Object.entries(value(dep)))if(!name.startsWith('__'))add(name,v,i,value(dep).__op)
 }
 }
}
for(const [owner,n,key,i,l,c,p] of parts)if(roots.has(owner))lookup('part',roots.get(owner)+':'+n,key,i,l,0,p,c)
const skills=table('skill_nodes','identity TEXT PRIMARY KEY,node TEXT,presentation TEXT')
const {indexSkillNodes,indexSkillPresentation}=require('../class-mod-passives.cjs')
const nodes=indexSkillNodes(root),labels=indexSkillPresentation(root)
for(const key of new Set([...nodes.keys(),...labels.keys()]))skills(key,JSON.stringify(nodes.get(key)??null),JSON.stringify(labels.get(key)??null))
meta(sha(JSON.stringify([5,hashes,sha(fs.readFileSync('../class-mod-passives.cjs'))])))
db.exec('CREATE INDEX by_lookup ON lookup(kind,term,rank); CREATE INDEX by_name ON definitions(namespace,name COLLATE NOCASE,layer);CREATE INDEX by_cell ON cells(id,row_name COLLATE NOCASE,col COLLATE NOCASE);CREATE INDEX by_ref ON refs(id);CREATE INDEX by_token ON localized(id);COMMIT')
for(const {file,digest,archive} of db.prepare('SELECT * FROM sources').iterate())if(sha(z.inflateSync(archive))!==digest)throw Error(file)
for(const t of ['sources','definitions','refs','cells','localized','lookup'])console.log(t,db.prepare('SELECT COUNT(*) n FROM '+t).get().n)
console.log(db.prepare('PRAGMA integrity_check').get(),fs.statSync(dest).size)
db.close()



