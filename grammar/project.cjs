// Explicit local projection. Never rewrite source bytes or grant legality.
const names=require('./names.json'),reverse=new Map()
for(const [id,name] of Object.entries(names)){
 const key=id.includes(':')?id.split(':')[0]+':'+name:name
 reverse.set(key,reverse.has(key)?null:id)
}
function lookup(k){const id=reverse.get(k.toLowerCase());if(!id)throw Error('unknown or ambiguous '+k);return id}
function project(text){
 if(text.length>16384||!/^[-A-Za-z0-9_".,{}\[\]: |\t\r\n]+$/.test(text))throw Error('syntax')
 const [h,p,...more]=text.trim().split(/\|\s*\|/)
 if(!p||more.length||!p.endsWith('|'))throw Error('record boundary')
 const start=h.match(/^("[\w]+"|\d+),\s*0(?:,\s*(.+))?$/)
 if(!start)throw Error('header')
 const root=start[1][0]==='"'?lookup(JSON.parse(start[1])):start[1]
 const fields=[],seen=new Set()
 let level=1
 for(const field of start[2]?.split(/\|\s*/)??[]){
  const m=field.match(/^("[\w]+"|\d+),\s*(\d+)$/)
  if(!m||+m[2]>2147483647)throw Error('field value')
  const k=m[1].replaceAll('"','').toLowerCase(),code=({gs:1,ws:2,wb:3,at:4,ts:5,dc:6,lk:7,id:8,ft:9,bb:10})[k]??+k
  if(!Number.isInteger(code)||code<1||code>10||(seen.has(code)&&![1,2,3].includes(code)))throw Error('unknown or duplicate key')
  seen.add(code);fields.push([m[1],m[2]])
  if(code===1)level=+m[2]
 }
 const parts=[],omitted=[],symbolic=start[1][0]==='"'
 let payload=p.slice(0,-1)
 const inline=payload.match(/^((?:\s*"[\w.]+")+)\s+("\w+\.",.*)$/)
 if(inline)payload=inline[1]+'|'+inline[2]
 const comma=payload.match(/^((?:\s*"\.\w+")+),(\s*"[\w.]+".*)$/)
 if(comma){omitted.push(comma[2]);payload=comma[1]}
 const segments=payload.split(/\||(?<=\})\s*(?="\w+\.",)/)
 for(let [i,segment] of segments.entries()){
  let scope=null;segment=segment.trim()
  const decl=segment.match(/^"(\w+)\.",\s*/)
  if(decl){scope=lookup(decl[1]);segment=segment.slice(decl[0].length)}
  if(!segment)throw Error('empty group')
  const tokens=segment.match(/"[\w.]*"|\{[^{}]*\}|\d+|\S/g)
  for(const [pos,token] of tokens.entries()){
   if(/^\{\d+(?::(?:\d+|\[\d+(?: \d+)*\]))?\}$/.test(token)){
    if(symbolic&&/^\{\d+\}$/.test(token)){omitted.push(token);continue}
    parts.push(token);continue
   }
   if(scope===root&&/^\d+$/.test(token)&&+token<=65535){omitted.push(token);continue}
   if(!/^"[\w.]+"$/.test(token))throw Error('part')
   let pair=JSON.parse(token).split('.'),ns=scope
   if(pair.length===2&&(!scope||(!pair[0]&&scope===root))){
    if(!pair[0]&&!symbolic){omitted.push(token);continue}
    ns=pair[0]?lookup(pair.shift()):(pair.shift(),root)
   }
   if(!ns||pair.length!==1||!pair[0])throw Error('scope')
   const id=lookup(ns+':'+pair[0])
   if(/^comp_/i.test(pair[0])&&parts.length>1&&pos===tokens.length-1&&token===tokens[0]&&tokens.every(t=>/^"\w+\.\w+"$/.test(t))){omitted.push(token);continue}
   parts.push('{'+(ns===root?id.split(':')[1]:id)+'}')
  }
  // Only an explicit relative group consumes the closing separator.
  if(!decl&&!(inline&&i===0)&&i+1<segments.length){
   if(!parts.length||!tokens.every(x=>/^"[\w.]+"$|^\{\d+\}$/.test(x)))throw Error('uncertain termination')
   omitted.push(...segments.slice(i+1));break
  }
 }
 if(!parts.length||symbolic&&/^\s*\{[^}]+:\[/.test(p)&&p.includes('".'))throw Error('unverified composition')
 if(['28','230','462'].includes(root)||!fields.length||parts.length>1024||!names[root])throw Error('bounds')
 return {source:text,fields,parts,omitted,projection:root+', 0, 1, '+level+'|| '+parts.join(' ')+'|'}
}
module.exports=project

