require('./env.cjs')
const {decode:evaluate}=require('./server.cjs'),Serial=require('./decoder/Serial'),B=require('./decoder/Base85')
function encode(t){const s=new Serial();s.fromString(t);return B.encode(Serial.serialize(s))}
function parse(serial){if(serial.length>16384||serial.length<4||serial.length%5===3)throw Error('length')
 const bytes=B.decode(serial)
 if(B.encode(bytes)!==serial)throw Error('base85')
 const [s]=Serial.deserialize(bytes);if(!s)throw Error('Invalid serial');return {serial,hex:bytes.toString('hex'),text:s.toString(),tokens:s.getBlocks()}}
module.exports={evaluate,encode,parse,batch:xs=>xs.map(s=>evaluate(s))}
if(require.main===module)require('node:readline').createInterface({input:process.stdin}).on('line',s=>{
 try{console.log(JSON.stringify(evaluate(s)))}catch{console.log('{"error":"Invalid serial"}')}
})
