'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const root = path.resolve(__dirname, '..');
const render = view => execFileSync('php', [path.join(__dirname, 'system_panel_fixture.php'), view], {env:{...process.env, ARCADECLOUD_ISOLATED_TEST:'1'}, encoding:'utf8'});
const views = {about:render('about'), moderation:render('moderation'), ec2:render('ec2')};

async function verifyStartMenu(browser, superAdmin) {
 const source=fs.readFileSync(path.join(root,'so.php'),'utf8');
 const windows=['appsWindow','systemToolsWindow','linksWindow'].map(id=>
  source.match(new RegExp('<section [^>]+id="'+id+'"[\\s\\S]*?</section>'))[0]
 ).join('');
 const start=source.match(/<div class="os-launcher" id="osLauncher"[\s\S]*?\n  <\/div>/)[0];
 const template=(windows+start).replaceAll('\\ArcadeCloud\\Drive\\RecycleBin\\RecycleBinService::enabled()', '$recycleBinEnabled');
 const flags='<?php $isSuperAdmin='+(superAdmin?'true':'false')+'; $canViewPersonalTools=$isSuperAdmin; $officeViewerReady=$isSuperAdmin; $recycleBinEnabled=$isSuperAdmin; $e=fn($value)=>$value; $userAvatarUrl=""; $userInitials="JD"; $userAlias="fixture"; ?>';
 const html=execFileSync('php',[],{input:flags+template,encoding:'utf8'});

 const page=await browser.newPage({viewport:{width:360,height:640}});
 try {
  await page.setContent('<button id="osStart" aria-expanded="false">Inicio</button>'+html.replaceAll('src="office-viewer/assets/document.svg"',''));
  for(const file of ['desktop-shell.js','so.js']) {
   const script=fs.readFileSync(path.join(root,'js',file),'utf8');
   const bootstrap=file==='so.js'?'\nwindow.ArcadeCloudOsShell =':'\nif (typeof module';
   await page.addScriptTag({content:script.slice(0,script.lastIndexOf(bootstrap))});
  }
  await page.evaluate(()=>{
   new ArcadeCloudDesktopShell(window,document).buildStartSubmenus();
   new ArcadeCloudOsShell(window,document).bindStartMenu();
  });
  await page.getByRole('button',{name:'Inicio',exact:true}).click();
  const launcher=page.locator('#osLauncher');
  const rootEntries=await launcher.locator(':scope > button, :scope > a, :scope > details > summary').allTextContents();
  assert.deepEqual(rootEntries.map(text=>text.trim()),['Nodo','Datos','Buscar',...(superAdmin?['Papelera']:[]),'Aplicaciones','Sistema','Correo','Drive 3D','Acerca de','Cerrar sesión']);

  await launcher.getByText('Aplicaciones',{exact:true}).click();
  const apps=launcher.locator('[data-start-submenu="appsWindow"]');
  assert.equal(await apps.getByRole('button',{name:'Gestor de archivos comprimidos',exact:true}).getAttribute('data-zip-manager-open'),'');
  assert.equal(await apps.getByRole('button',{name:'Office Viewer',exact:true}).count(),superAdmin?1:0);
  assert.equal(await apps.getByRole('button',{name:'Papelera',exact:true}).count(),superAdmin?1:0);
  const links=apps.locator('details');
  await links.locator('summary').click();
  assert.equal(await links.getByRole('link',{name:'Subir archivos',exact:true}).getAttribute('href'),'up.php');
  await links.getByRole('link',{name:'Subir archivos',exact:true}).press('Escape');
  assert.equal(await links.getAttribute('open'),null);

  await launcher.getByText('Sistema',{exact:true}).click();
  assert.equal(await apps.isVisible(),false);
  const system=launcher.locator('[data-start-submenu="systemToolsWindow"]');
  assert.equal(await system.getByRole('link',{name:'Actividad y costos',exact:true}).getAttribute('href'),'activity_costs.php');
  assert.equal(await system.getByRole('link',{name:'Gestión EC2',exact:true}).count(),superAdmin?1:0);
  assert.equal(await system.getByRole('link',{name:'Drive Clásico',exact:true}).count(),superAdmin?1:0);
 } finally {await page.close();}
}

async function verifyFileContextEditors(browser) {
 const source=fs.readFileSync(path.join(root,'so.php'),'utf8');
 const menu=source.match(/<div class="os-file-context" id="fileContextMenu"[\s\S]*?\n  <\/div>/)[0].replace(/<\?[\s\S]*?\?>/g,'');
 const page=await browser.newPage({viewport:{width:360,height:640}});
 try {
  await page.setContent(menu+
   '<button class="os-file-entry" id="image" data-image="1" data-file-id="17" data-ext="jpg" data-mime="image/jpeg" data-key="Data/foto.jpg" data-open-url="/foto">Foto</button>'+
   '<button class="os-file-entry" id="text" data-file-id="18" data-ext="txt" data-mime="text/plain" data-key="Data/nota.txt" data-open-url="/nota" data-edit-url="/editar-nota">Nota</button>'+
   '<button class="os-file-entry" id="word" data-file-id="20" data-ext="docx" data-mime="application/zip" data-key="Data/informe.docx" data-open-url="/informe">Word</button>'+
   '<button class="os-file-entry" id="pdf" data-file-id="21" data-ext="pdf" data-mime="application/pdf" data-key="Data/manual.pdf" data-open-url="/manual">PDF</button>'+
   '<button class="os-file-entry" id="locked" data-image="1" data-locked="1" data-file-id="19" data-ext="jpg" data-mime="image/jpeg" data-key="Data/protegida.jpg" data-open-url="/protegida">Protegida</button>');
  for(const file of ['file-applications.js','so.js']) {
   const script=fs.readFileSync(path.join(root,'js',file),'utf8');
   const bootstrap=file==='so.js'?'\nwindow.ArcadeCloudOsShell =':'\nif (typeof module';
   await page.addScriptTag({content:script.slice(0,script.lastIndexOf(bootstrap))});
  }
  const formats=JSON.parse(fs.readFileSync(path.join(root,'office-viewer/formats.json'),'utf8'));
  await page.evaluate(officeFormats=>{
   const menu=document.getElementById('fileContextMenu');
   menu.dataset.officeFormats=JSON.stringify(officeFormats);
   const manager={apps:new Map(),registerApp(id,app){this.apps.set(id,app);},record(){return null;}};
   const applications=new ArcadeCloudFileApplicationService(window,document,{manager});
   applications.registerApplications();
   applications.createInstance=(app,file)=>{menu.dataset.opened=app.appId+':'+file.fileId;};
   window.ArcadeCloudFileApplications=applications;
   const shell=new ArcadeCloudOsShell(window,document);
   shell.bindFiles();
   shell.bindContextActions();
  },formats);

  const context=page.locator('#fileContextMenu');
  for(const [id,title,appId,fileId] of [
   ['image','Editor de imágenes','image-editor','17'],
   ['text','Editor de texto','text','18'],
   ['word','Office Viewer','office-viewer','20'],
   ['pdf','Visor PDF','pdf','21']
  ]) {
   const entry=page.locator('#'+id);
   await entry.click({button:'right'});
   const action=context.getByRole('button',{name:'Abrir con '+title,exact:true});
   assert.equal(await action.count(),1);
   assert.equal(await context.getByRole('button',{name:'Abrir con Office Viewer',exact:true}).count(),id==='word'?1:0);
   await action.click();
   assert.equal(await context.getAttribute('data-opened'),appId+':'+fileId);

   await context.evaluate(menu=>delete menu.dataset.opened);
   await entry.dblclick();
   assert.equal(await context.getAttribute('data-opened'),appId+':'+fileId);

   if(id==='image'||id==='text') {
    await entry.click({button:'right'});
    await context.getByRole('button',{name:'Abrir con…',exact:true}).click();
    const dialog=page.getByRole('dialog');
    assert.equal(await dialog.getByRole('button',{name:'Office Viewer',exact:true}).count(),0);
    assert.equal(await dialog.getByRole('button',{name:title,exact:true}).count(),1);
    await dialog.getByRole('button',{name:'Cancelar',exact:true}).click();
   }
  }
  await page.locator('#locked').click({button:'right'});
  assert.equal(await context.getByRole('button',{name:/^Abrir con/}).count(),0);
 } finally {await page.close();}
}

(async()=>{
 const browser = await chromium.launch({headless:true, args:['--no-sandbox']});
 try {
 await verifyStartMenu(browser, false);
 await verifyStartMenu(browser, true);
 await verifyFileContextEditors(browser);
 for (const mount of ['', '/drive']) {
 const page = await browser.newPage({viewport:{width:360,height:800}});
 const errors=[]; const posts=[]; const calls=[];
 let officeActivity=0;
 const gateway=fs.readFileSync(path.join(root,'office-gateway.php'),'utf8');
 const officeScript=gateway.slice(gateway.indexOf('(() => {\n  const frame'),gateway.indexOf('</script>',gateway.indexOf('(() => {\n  const frame'))).replace(/<\?= [\s\S]*?\?>/g,'false');
 page.on('pageerror', e=>errors.push(e.message));
 page.on('dialog', d=>d.accept());
 let ec2State='stopped', rdsState='stopped';
 await page.route('**/*', async route=>{
  const req=route.request(), url=new URL(req.url());
  if (mount && !url.pathname.startsWith(mount + '/')) return route.fulfill({status:404,body:'Escaped application mount'});
  if (mount) url.pathname=url.pathname.slice(mount.length);
  calls.push(url.pathname);
  const json = value=>route.fulfill({contentType:'application/json',body:JSON.stringify(value)});
  if(req.method()==='POST') posts.push({path:url.pathname,body:req.postData(),headers:req.headers()});
  if(url.pathname==='/__office_activity') {officeActivity++; return json({ok:true});}
  if(url.pathname==='/__office_idle') return json({ok:true,idle:{state:'running',idle_elapsed_seconds:5,idle_grace_seconds:1800}});
  if(url.pathname==='/desktop-fixture') return route.fulfill({contentType:'text/html',body:'<input id="remote" autofocus><script>document.addEventListener("pointerdown",e=>e.stopPropagation());</script>'});
  if(url.pathname==='/office-fixture') return route.fulfill({contentType:'text/html',body:`<iframe id="officeFrame" src="/desktop-fixture"></iframe><div id="officeIdleWarning" hidden></div><span id="officeIdleCount"></span><button id="officeContinue"></button><div id="officeIdleStatus"></div><script>${officeScript}</script>`});
  if(url.pathname==='/federationcloud/os-admin.php') return route.fulfill({contentType:'text/html',body:views.about});
  if(url.pathname==='/federationcloud/moderation.php') return route.fulfill({contentType:'text/html',body:views.moderation});
  if(url.pathname==='/ec2.php') {
   if(req.method()==='POST') {if(req.postData().includes('rds_action')) rdsState='available'; else ec2State='running'; return json({ok:true});}
   if(url.searchParams.get('ajax')==='status') return json({ok:true,state:ec2State,pip:'192.0.2.1',prip:'10.0.0.1',type:'c7i.xlarge',az:'us-east-1a'});
   if(url.searchParams.get('ajax')==='rds_status') return json({ok:true,status:rdsState});
   return route.fulfill({contentType:'text/html',body:views.ec2});
  }
  if(url.pathname==='/federationcloud/nodes.php') return json({ok:true,connected_nodes:2,local_node:{node_id:'acn_fixture',node_name:'Drive'},nodes:[{node_id:'acn_peer',node_name:'FastDrive',public_url:'https://'+ 'long'.repeat(40)+'.invalid'}]});
  if(url.pathname==='/federationcloud/provider-admin.php') return json({ok:true,pending:[],active:[]});
  if(url.pathname==='/server-settings.php') return json({ok:true,settings:[],helper:{}});
  if(url.pathname==='/federationcloud/moderation-api.php') return json({ok:true,reports:[{ReportId:'report-fixture',Category:'fixture',TargetType:'file',TargetId:'fixture'}],active_blocks:[{ContentId:'a'.repeat(64)}]});
  if(/^\/(css|js)\/[\w.-]+$/.test(url.pathname)) {
   let file=path.join(root,url.pathname); let body=fs.readFileSync(file,'utf8');
   if(url.pathname.endsWith('os-window-manager.js')) body=body.slice(0,body.lastIndexOf("if (typeof window !== 'undefined')"));
   return route.fulfill({contentType:url.pathname.endsWith('.css')?'text/css':'text/javascript',body});
  }
  if(url.pathname==='/so.php') return route.fulfill({contentType:'text/html',body:`<!doctype html><html><head>${['so.css','personal-tools.css','os-system-panel.css','federation-os-admin.css','federation-moderation.css'].map(x=>`<link rel="stylesheet" href="${mount}/css/${x}">`).join('')}</head><body class="arcade-os"><div id="federationToolbar"></div><div id="federationApp"></div><div id="tool" class="os-tool-body"></div><script src="${mount}/js/os-window-manager.js"></script><script src="${mount}/js/so-federation.js"></script></body></html>`});
  return route.fulfill({status:404,body:'Unexpected fixture URL'});
 });
 await page.goto('http://arcade.test'+mount+'/so.php');
 for(let repeat=0;repeat<2;repeat++){
  await page.evaluate(()=>window.ArcadeCloudOsFederation.openView('about'));
  await page.waitForFunction(()=>document.querySelector('#federationAboutNodeName')?.textContent==='Drive');
  assert.equal(await page.locator('#modalServerAdmin').evaluate(e=>e.closest('#federationApp')!==null),true,'server settings stay inside Federation');
  await page.waitForFunction(()=>!document.getElementById('modalServerAdmin')?.textContent.includes('Cargando configuración administrada…'));
  assert(calls.includes('/server-settings.php'),'admin settings loaded with preserved role');
  assert.equal(await page.locator('.os-node-card h3').first().evaluate(e=>parseFloat(getComputedStyle(e).fontSize)<18),true);
  assert.equal(await page.locator('#federationApp').evaluate(e=>e.scrollWidth<=e.clientWidth+1),true,'no mobile horizontal overflow');
  await page.locator('a[href="federationcloud/moderation.php?embed=1"]').click();
  await page.waitForSelector('[data-decision="confirm"]');
  for(const decision of ['confirm','reject']){
   await page.locator('.decision-reason').fill('fixture review reason');
   await page.locator(`[data-decision="${decision}"]`).click();
   await page.waitForFunction(()=>!document.querySelector('[data-decision="confirm"]').disabled);
  }
  await page.locator('.unblock-reason').fill('fixture revoke reason');
  await page.locator('[data-unblock]').click();
 }
 await page.evaluate(async()=>{
  const runtime={window,document};
  await ArcadeCloudDesktopRuntime.prototype.loadToolContent.call(runtime,document.getElementById('tool'),'ec2.php?surface=os');
 });
 assert.equal(await page.locator('#tbl article').count(),1);
 assert.equal(await page.locator('#rdsTbl article').count(),1);
 await page.locator('[data-action="start"]').click();
 await page.locator('#pw').fill('fixture-password');
 await page.locator('#confirm').click();
 await page.waitForFunction(()=>document.querySelector('[data-state]')?.textContent==='running');
 assert.equal(await page.locator('[data-pip]').textContent(),'192.0.2.1');
 await page.locator('[data-rds-action="start"]').click();
 await page.locator('#pw').fill('fixture-password');
 await page.locator('#confirm').click();
 await page.waitForFunction(()=>document.querySelector('[data-rds-state]')?.textContent==='available');
 assert.equal(await page.locator('#tool').evaluate(e=>e.scrollWidth<=e.clientWidth+1),true,'EC2 mobile overflow');
 assert(posts.filter(p=>p.path==='/federationcloud/moderation-api.php').length>=6,'moderation actions across repeated opens');
 assert(posts.some(p=>p.headers['x-federation-moderation-csrf']==='moderation-fixture'),'moderation CSRF preserved');
 assert.deepEqual(errors,[],'no JavaScript errors while reopening panels');
 for(const width of [320,768,1440,1920]){await page.setViewportSize({width,height:900});assert.equal(await page.locator('#tool').evaluate(e=>e.scrollWidth<=e.clientWidth+1),true,`EC2 overflow at ${width}`);}
 if (!mount) {
 await page.clock.install();
 await page.goto('http://arcade.test/office-fixture');
 await page.waitForFunction(()=>document.getElementById('officeFrame').contentDocument.getElementById('remote'));
 await page.clock.runFor(25000);
 assert.equal(officeActivity,1,'idle polling and iframe loading do not generate human activity');
 await page.frameLocator('#officeFrame').locator('#remote').click();
 await page.waitForFunction(()=>document.getElementById('officeIdleStatus').textContent.includes('Inactivo'));
 await page.clock.runFor(25000);
 assert.equal(officeActivity,2,'capture sees remote mouse activity even when desktop stops bubbling');
 await page.frameLocator('#officeFrame').locator('#remote').press('A');
 await page.clock.runFor(25000);
 assert.equal(officeActivity,3,'remote keyboard resets activity');
 await page.goto('http://arcade.test'+mount+'/so.php');
 await page.clock.runFor(60000);
 assert.equal(officeActivity,3,'leaving Office ends all activity');
 assert.deepEqual(errors,[],'no JavaScript errors in Office wrapper');
 }
 await page.close();
 console.log('System panels browser: embedded/reopen/moderation/EC2/RDS/mobile OK at '+(mount || '/'));
 }
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
