const S=require('../decoder/Serial'),B=require('../decoder/Base85'),project=require('./project.cjs'),{decode}=require('../server.cjs')
module.exports=function inspect(input){
 if(input.length>16384)throw Error('size')
 let text=input
 if(input.startsWith('@U')){
  if(input.length>4096)throw Error('size')
  const b=B.decode(input),[s]=S.deserialize(b)
  if(!s||B.encode(S.serialize(s))!==input)throw Error('noncanonical')
  text=s.toString()
 }
 const record=project(text)
 const model=decode(record.projection)
 return {...model,decoded:text,grammar:{...record,input,scope:'card only'}}
}
