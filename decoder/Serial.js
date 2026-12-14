const bits=(v,n)=>v.toString(2).padStart(n,'0').split('').reverse().join('')
function small(v){
 if(!Number.isInteger(v)||v<0||v>65535)throw RangeError('part index')
 return bits(v%16,4)+(v<16?'0':'1'+small(v>>>4))
}
function number(v){
 if(!Number.isInteger(v)||v<0||v>2147483647)throw RangeError('number')
 const n=v.toString(2).length
 return v<=65535&&Math.ceil(n/4)*5<=5+n?'100'+small(v):'110'+bits(n,5)+bits(v,n)
}
function pack(t){
 if(t==='|')return '00'
 if(t===',')return '01'
 if(t[0]==='"'){
  const s=JSON.parse(t)
  if(/[^\x20-\x7e]/.test(s))throw Error('Expected printable ASCII')
  return '111'+small(s.length)+[...s].map(c=>bits(c.charCodeAt(0),7)).join('')
 }
 if(t[0]!=='{')return number(+t)
 const [id,v]=t.slice(1,-1).split(':')
 return '101'+small(+id)+(v===undefined?'010':v[0]==='['?'00101'+(v.match(/\d+/g)||[]).map(x=>number(+x)).join('')+'00':'1'+small(+v)+'000')
}
module.exports=class Serial{
 fromString(text){
  if(text.length>16384)throw Error('size')
  this.words=[]
  for(const m of text.matchAll(/\s+|[|,]|\d+|"(?:\\.|[^"\\])*"|\{\d+(?::(?:\d+|\[[\d ]*\]))?\}|./gs)){
   if(!m[0].trim())continue
   if(!/^[|,0-9"{]/.test(m[0])||m[0]==='{'||m[0]==='"')throw Error('syntax')
   this.words.push(m[0])
  }
 }
 getBlocks(){return this.words.slice()}
 toString(){return this.words.map((x,i)=>i&&x!==','&&x!=='|'?' '+x:x).join('')}
 static serialize(item){
  let s='0010000'+item.words.map(pack).join('')
  return Buffer.from(s.padEnd(Math.ceil(s.length/8)*8,'0').match(/.{8}/g).map(x=>parseInt(x,2)))
 }
 static deserialize(buf){
  try{
   if(buf.length>65536)throw Error('size')
   let s=Array.from(buf,x=>x.toString(2).padStart(8,'0')).join(''),p=0
   function take(n){if(p+n>s.length)throw Error('truncated');p+=n;return s.slice(p-n,p)}
   const low=n=>parseInt(take(n).split('').reverse().join('')||'0',2)
   function integer(){let v=0;for(let j=0;j<4;j++){v+=low(4)*16**j;if(take(1)==='0')return v}throw Error('integer')}

   if(take(7)!=='0010000')throw Error('magic header')
   const obj=new this();obj.words=[]
   while(s.length-p>=2){
    let tag=take(2),t
    if(tag==='00'||tag==='01')t=tag==='00'?'|':','
    else if(take(1)==='0')t=String(tag==='10'?integer():low(low(5)))
    else if(tag==='11'){
     let n=integer(),str=''
     for(let j=0;j<n;j++)str+=String.fromCharCode(low(7))
     t=JSON.stringify(str)
    }else{
     let id=integer(),suffix=''
     if(take(1)==='1'){suffix=':'+integer();if(take(3)!=='000')throw Error('terminator')}
     else{
      let kind=take(2)
      if(kind==='01'){
       if(take(2)!=='01')throw Error('list')
       const values=[]
       for(;;){let k=take(2);if(k==='00')break;if(k==='01'||take(1)!=='0')throw Error('list value');values.push(k==='10'?integer():low(low(5)))}
       suffix=':['+values.join(' ')+']'
      }else if(kind!=='10')throw Error('suffix')
     }
     t='{'+id+suffix+'}'
    }
    obj.words.push(t)
   }
   while(obj.words.at(-1)==='|'&&obj.words.at(-2)==='|')obj.words.pop()
   return [obj,null,null]
  }catch(error){return [null,null,error]}
 }
}
