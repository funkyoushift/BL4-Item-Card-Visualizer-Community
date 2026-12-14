const path=require('node:path');
const ui=path.join(__dirname,'.runtime/Content/uiresources');
process.env.BL4_UI_ROOT ??= ui;
process.env.BL4_SHARED_UI_ROOT ??= ui;
process.env.BL4_CORPO_UI_ROOT ??= path.join(ui,'corpo_hacker_icons/Passives');
