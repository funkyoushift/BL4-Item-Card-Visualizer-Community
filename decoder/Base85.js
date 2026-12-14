const CHARSET='0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz!#$%&()*+-;<=>?@^_`{/}~'
const flip=Array.from({length:256},(_,i)=>parseInt(i.toString(2).padStart(8,'0').split('').reverse().join(''),2))
function encode(data){
 let out='@U'
 for(let i=0;i<data.length;i+=4){
  let n=0,word=''
  for(let j=0;j<4;j++)n=n*256+flip[data[i+j]??0]
  for(let j=0;j<5;j++){word=CHARSET[n%85]+word;n=Math.floor(n/85)}
  out+=word.slice(0,Math.min(5,data.length-i+1))
 }
 return out
}
function decode(code){
 if(!code.startsWith('@U'))throw Error('Expected @U')
 const out=[]
 for(let i=2;i<code.length;i+=5){
  let n=0
  for(const c of code.slice(i,i+5).padEnd(5,'~')){
   const k=CHARSET.indexOf(c);if(k<0)throw Error('alphabet');n=n*85+k
  }
  for(let j=0;j<Math.min(4,code.length-i-1);j++)out.push(flip[n>>>(24-8*j)&255])
 }
 return Buffer.from(out)
}
module.exports={encode,decode,CHARSET}
