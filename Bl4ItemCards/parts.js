'use strict'
function showParts(item,card){
 const host=document.querySelector('#parts')
 host.replaceChildren()
 function add(parent,tag,text){
  const el=document.createElement(tag)
  if(text!=null)el.textContent=text
  parent.append(el)
  return el
 }
 const slots=item.classModPassives?.bonuses?.filter(b=>b.emptyCoordinate)||[]
 if(slots.length){
  const info=add(host,'details')
  add(info,'summary','Empty skill-tree coordinates · '+slots.length)
  add(info,'p','These slots have no assigned skill. Points are recorded in the serial. Gameplay effects are unverified.')
  for(const b of slots){
   const sources=new Set(b.sourceParts.map(s=>s.toLowerCase()))
   const parts=item.parts.filter(p=>p.candidates?.some(c=>sources.has(c.key.toLowerCase())))
   add(info,'p',parts.map(p=>'{'+p.block+'}').join(' ')+' · '+b.sourceParts.join(', ')+' · '+b.key+' · '+b.points+' pt')
  }
 }
 const serial=add(host,'details')
 add(serial,'summary','Item parts · '+item.parts.length)
 add(serial,'small','These modifiers are inputs to the calculation. Their combined effect depends on stacking and active modes.')
 const inherited=add(host,'details')
 add(inherited,'summary','Inherited and implicit sources · '+item.inherited.length)
 const inputs=new Map()
 for(const input of item.modifierInputs){
  if(!inputs.has(input.origin))inputs.set(input.origin,[])
  inputs.get(input.origin).push(input)
 }
 const all=[...item.parts,...item.inherited]
 card.parts.forEach((part,index)=>{
  const source=all[index], local=index<item.parts.length
  const panel=add(local?serial:inherited,'details')
  const label=part.kind||String(part.label).replace(/^part_/i,'').replaceAll('_',' ')
  add(panel,'summary',(local?(index+1)+'. ':'')+label+(part.repeated?' · repeated':'')+(source.origin==null?' · unresolved':''))
  add(panel,'small',part.detail)
  if(!part.rows.length&&source.origin!=null)add(panel,'p','No modifier or description resolved for this source.')
  for(const row of part.rows){
   const line=add(panel,'p')
   add(line,'strong',row.label+'  ')
   add(line,'span',row.text)
   if(row.context)add(line,'small',' · '+row.context)
   if(row.label==='Description'&&row.detail)add(line,'small',' · '+row.detail)
  }
  const advanced=add(panel,'details')
  add(advanced,'summary','Advanced evidence')
  advanced.addEventListener('toggle',()=>{
   if(!advanced.open||advanced.querySelector('pre'))return
   add(advanced,'pre',JSON.stringify({source,inputs:inputs.get(source.origin)||[],references:part.rows.map(r=>r.detail).filter(Boolean)},null,2))
  })
 })
}
