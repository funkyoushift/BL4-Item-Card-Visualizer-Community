'use strict';
const path=require('node:path'),fs=require('node:fs');
const resources=path.join(path.dirname(process.execPath),'resources');
const service=require(path.join(resources,'app.asar','offline_card_service.js'));
const [profile,gameRoot]=process.argv.slice(2);
(async()=>{
  const root=service.runtimeRoot(true,resources);
  if(!root)throw Error('Incomplete Windows portable');
  const importer=service.importerFor(root,{
    app:{getPath(k){if(k!=='userData')throw Error('Unexpected profile request');return profile}},
    gameRoot:async()=>gameRoot
  });
  const local=await importer.prepare();
  if(!local.startsWith(profile+path.sep)||!fs.existsSync(path.join(local,'local.json')))throw Error('Unexpected import target');
  console.log('MSBT_LOCAL='+local);
})().catch(e=>{console.error(e.stack);process.exitCode=1});
