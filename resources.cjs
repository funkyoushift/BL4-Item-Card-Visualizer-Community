// Run in the assembled runtime after unpacking UI resources.
const fs=require('node:fs'),path=require('node:path')
require('./env.cjs')
const uiRoot=process.env.BL4_UI_ROOT,sharedRoot=uiRoot,firmwareIcons=new Map(),markupIcons=new Map(),rogueIcons=new Map()
const source=fs.readFileSync('server.cjs','utf8')
const begin=source.indexOf("  for (const key of ['frtn'"),end=source.indexOf('  const server = http.createServer',begin)
if(begin<0||end<begin)throw Error('Review CSS parser boundaries')
const result=require('node:vm').runInNewContext(source.slice(begin,end)+'\n;({markupIcons:Object.fromEntries(markupIcons),markupTints:Object.fromEntries(markupTints),firmware:Object.fromEntries(firmwareIcons),raidBadge})',{fs,path,uiRoot,sharedRoot,firmwareIcons,markupIcons,rogueIcons})
const text=fs.readFileSync('card-identity.cjs','utf8')
const labels=require('node:vm').runInNewContext(text.split('function cardIdentity')[0]+';({typeLabels,manufacturerLabels})')
labels.typeLabels.weapon_sm='SMG'
labels.typeLabels.heavy_weapon_gadget='Heavy Ordnance'
delete labels.typeLabels.weapon_ai_custombase
fs.writeFileSync('Bl4ItemCards/private/card-maps.json',JSON.stringify({...result,...labels}))
