module.exports=function create(table,db,sha){
 const addTable=table('formula_tables','ref TEXT,variant TEXT,struct TEXT')
 const addRow=table('formula_rows','variant TEXT,name TEXT,fields TEXT')
 const addAttr=table('formula_attributes','ref TEXT,payload TEXT,parent TEXT')
 const addDefault=table('struct_defaults','name TEXT,payload TEXT')
 db.exec('CREATE INDEX ft ON formula_tables(ref);CREATE INDEX fr ON formula_rows(variant,name);CREATE INDEX fa ON formula_attributes(ref)')
 const seen=new Set()
 function scan(x){
  if(!x||typeof x!=='object')return
  if(typeof x.gbx_ue_data_table==='string'&&Array.isArray(x.data)){
   const variant=sha(JSON.stringify({rows:x.data,rowStruct:x.row_struct}))
   addTable("gbx_ue_data_table'"+x.gbx_ue_data_table.toLowerCase()+"'",variant,x.row_struct??null)
   if(!seen.has(variant)){
    seen.add(variant)
    for(const row of x.data)addRow(variant,row.row_name?.toLowerCase()??null,JSON.stringify(row.row_value||{}))
   }
  }
  if(typeof x.attribute==='string'&&(x.value?.structtype||x.parent&&(x.value?.expression||x.value?.attributeinit)))
    addAttr("attribute'"+x.attribute.toLowerCase()+"'",JSON.stringify(x.value),x.value.structtype?null:x.parent)
  for(const v of Object.values(x))scan(v)
 }
 return (name,x,plain)=>{
 if(name==='fmodel-gear-struct-defaults.json')for(const r of x.records)addDefault(r.struct,JSON.stringify(r))
 if(/^Nexus-Data-(gbx_ue_data_table|attribute)[046]\.json$/.test(name))scan(plain(x))
 }
}
