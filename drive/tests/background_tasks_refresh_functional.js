'use strict';
const assert=require('node:assert/strict');
const vm=require('node:vm');
const fs=require('node:fs');
const source=fs.readFileSync(require('node:path').join(__dirname,'../js/background-tasks.js'),'utf8').replace('BackgroundTaskCenter.boot();','globalThis.TaskCenterClass=BackgroundTaskCenter;');
const context={URL,CustomEvent:class {constructor(type, options){this.type=type;this.detail=options.detail;}},console:{warn(){}},setTimeout,clearTimeout};vm.createContext(context);vm.runInContext(source,context);
(async()=>{
 let requests=0,resolveResponse;let notifications=0;
 const win={location:{href:'https://fixture.invalid/so.php'},fetch:()=>{requests++;return new Promise(resolve=>resolveResponse=resolve);}};
 const center=new context.TaskCenterClass(win,{});center.tasks=[{id:'media:1',status:'running'}];center.render=()=>{};center.pruneSelection=()=>{};
 center.notify=()=>notifications++;center.refreshDriveIfRelevant=()=>{};
 const waiting=Array.from({length:25},()=>center.refresh());
 assert.equal(requests,1,'25 simultaneous polling/events must share one HTTP request');
 resolveResponse({ok:true,text:async()=>JSON.stringify({ok:true,tasks:[{id:'media:1',status:'completed'}]})});await Promise.all(waiting);
 assert.equal(notifications,1,'completion announced exactly once');assert.equal(center.tasks[0].status,'completed');
 const retry=center.refresh();assert.equal(requests,2,'new refresh available after completed request');resolveResponse({ok:false,status:503,text:async()=>'{"error":"fixture unavailable"}'});await retry;
 assert.equal(center.sourceErrors.endpoint,'fixture unavailable');
 const recovered=center.refresh();assert.equal(requests,3,'failed request releases refresh guard');resolveResponse({ok:true,text:async()=>JSON.stringify({ok:true,tasks:[]})});await recovered;
 assert.equal(center.tasks.length,0,'task deletion appears without page reload');

 const completed=Array.from({length:10},(_,i)=>({
   id:'done:'+i,kind:'sync',category:'Sincronización',title:'Tarea '+(i+1),
   status:'completed',detail:'Terminada',created_at:'2026-10-06T12:00:00Z',
   updated_at:'2026-10-06T12:01:00Z',actions:[]
 }));
 const listHtml=center.taskListHtml(completed);
 assert.match(listHtml,/Mostrando 10 tareas/,'task list exposes visible row count');
 assert.equal((listHtml.match(/class="bg-task-item"/g)||[]).length,10,'ten completed tasks render as ten visible cards');

 const originalTaskHtml=center.taskHtml.bind(center);
 center.taskHtml=(task)=>task.id==='broken' ? (()=>{throw new Error('fixture render failure');})() : originalTaskHtml(task);
 const resilient=center.taskListHtml([completed[0],{...completed[1],id:'broken'}]);
 assert.equal((resilient.match(/class="bg-task-item/g)||[]).length,2,'one malformed task cannot blank the whole list');
 assert.match(resilient,/bg-task-item-fallback/,'malformed task gets a visible fallback card');

 const publicUpload={
  id:'upload-public:fixture',control_id:'upload-task:upload-public:fixture',
  kind:'upload',status:'pending',title:'video.mp4',detail:'Subida pausada',
  actions:[{id:'cancel',label:'Cancelar subida',confirm:true}]
 };
 assert.match(center.activeTaskHtml(publicUpload),/data-bg-task-action="cancel"/,'server-only upload can be cancelled from the active card');
 assert.match(center.taskListHtml([publicUpload]),/Cancelar subida/,'server-only upload can be cancelled from filtered rows');
 assert.equal(center.removalAction(publicUpload),null,'active upload cannot be removed');
 const zombie={...publicUpload,id:'upload:stuck',control_id:'upload-task:upload:stuck',stale:true,
  record:{type:'server_json',file:'fixture.json',role:'transfer_status'},
  actions:[{id:'remove_blocked',label:'Eliminar registro bloqueado'},{id:'verify_upload',label:'Verificar archivo'}]};
 assert.match(center.activeTaskHtml(zombie),/fixture\.json/,'active card shows its real server record');
 assert.match(center.activeTaskHtml(zombie),/data-bg-task-action="remove_blocked"/,'blocked records can be removed without expanding another view');
 assert.match(center.activeTaskHtml(zombie),/data-bg-task-action="verify_upload"/,'object verification is offered on the active card');
 assert.equal(center.removalAction(zombie).action,'remove_blocked','bulk selection uses the protected cleanup action');
 const interrupted={...zombie,status:'recovery_required',progress:4};
 center.serverTasks=[interrupted];
 center.serverSummary={active:0,failed:1};
 center.mergeClientTasks();
 assert.equal(center.summary.active,0,'an interrupted direct upload is excluded from the active count');
 assert.match(center.taskListHtml([interrupted]),/data-bg-task-action="remove_blocked"/,'interrupted direct upload can be cleared from its row');
 win.ArcadeCloudUploadManager={taskSnapshots:()=>[{...interrupted,status:'running',actions:[]}]};
 center.mergeClientTasks();
 assert.equal(center.summary.active,1,'a live transfer in this tab still counts as active');
 assert.equal(center.removalAction(center.tasks[0]),null,'a live transfer in this tab retains its cleanup protection');
 delete win.ArcadeCloudUploadManager;
 center.filter='server-json';
 assert.equal(center.matchesFilter(zombie),true,'JSON inventory includes persisted records');
 assert.equal(center.matchesFilter({...zombie,record:{type:'browser'}}),false,'JSON inventory excludes browser-only snapshots');
 center.filter='all';
 assert.equal(center.removalAction({...publicUpload,status:'failed'}),null,'failed public multipart upload must cancel before deletion');
 const cancelled={...publicUpload,status:'cancelled',actions:[{id:'delete',label:'Eliminar de Tareas'}]};
 assert.match(center.taskListHtml([cancelled]),/data-bg-task-action="delete"/,'cancelled upload can be removed');
 assert.equal(center.removalAction(cancelled).controlId,publicUpload.control_id,'bulk removal uses the persisted identity');

 const local={id:'upload:single',kind:'upload',status:'running',title:'uno.txt',actions:[]};
 win.ArcadeCloudUploadManager={taskSnapshots:()=>[local]};
 center.serverTasks=[{...local,control_id:'upload-task:upload:single',actions:[{id:'delete'}]}];
 center.serverSummary={active:1,running:1,queued:0,completed_recent:0,failed:0};
 center.mergeClientTasks();
 assert.equal(center.tasks.length,1,'local and persisted upload share one row');
 assert.equal(center.summary.active,1,'one upload is counted once, not twice');
 assert.equal(center.summary.running,1);
 assert.equal(center.tasks[0].control_id,'upload-task:upload:single','merged upload retains persistent delete identity');
 local.status='completed';center.mergeClientTasks();
 assert.equal(center.summary.active,0,'fresh completion replaces stale server running count');
 assert.equal(center.summary.running,0);assert.equal(center.summary.completed_recent,1);
 win.ArcadeCloudUploadManager.taskSnapshots=()=>[local,{...local,id:'upload:other',status:'failed'}];
 center.mergeClientTasks();assert.equal(center.tasks.length,2,'distinct same-name uploads remain distinct');
 assert.equal(center.summary.failed,1);
 center.serverTasks=[];center.serverSummary={active:5,running:5};
 win.ArcadeCloudUploadManager.taskSnapshots=()=>[{...local,status:'running'}];
 center.mergeClientTasks();assert.equal(center.summary.active,6,'other aggregated server tasks are preserved');

 const events=[];
 const osCenter=new context.TaskCenterClass({ArcadeCloudDesktop:{}},{
  visibilityState:'visible',dispatchEvent:event=>events.push(event)
 });
 osCenter.notify=()=>{};
 osCenter.pendingSegments.add('media:clip');
 osCenter.tasks=[{id:'media:clip',kind:'media',status:'completed',
  metadata:{output_route:'Data2/original/',show_newest:true}}];
 osCenter.notifyTransitions(new Map());
 osCenter.notifyTransitions(new Map());
 assert.equal(events.length,1,'a segment that completes before the first poll still refreshes once');
 assert.equal(events[0].detail.route,'Data2/original/');
 assert.equal(events[0].detail.showNewest,true);
 const {ArcadeCloudDesktopRuntime}=require('../js/os-window-manager.js');
 const navigations=[];
 const windows=['Data2/original/','Data2/other/'].map(route=>({
  route,page:3,normalize:value=>value,navigate:(path,options)=>navigations.push([path,options])
 }));
 ArcadeCloudDesktopRuntime.prototype.refreshAffected.call({explorers:windows},events[0].detail);
 assert.deepEqual(navigations,[['Data2/original/',{replace:true,page:1,scroll:0}]],
  'only the output folder opens its newest page');

 console.log('Background tasks refresh/render: bounded requests, recovery and visible terminal rows OK');
})().catch(e=>{console.error(e);process.exitCode=1;});
