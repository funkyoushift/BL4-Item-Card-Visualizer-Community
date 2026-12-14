module.exports=(table,db)=>{
 const add=table('ui_records','ref TEXT,payload TEXT')
 db.exec('CREATE INDEX ui_ref ON ui_records(ref)')
 function scan(x){
  if(!x||typeof x!=='object')return
  for(const ns of ['ui_stat','attribute','firmware','inv_name_part']){
   if(typeof x[ns]==='string')add(ns+"'"+x[ns].toLowerCase()+"'",JSON.stringify(x))
  }
  for(const child of Object.values(x))scan(child)
 }
 return (file,data,plain)=>{if(/^Nexus-Data-(inv_name_part|attribute|ui_stat|firmware|gbx_ue_data_table)[046]\.json$/.test(file))scan(plain(data))}
}
