'use strict';
const assert=require('node:assert/strict');
const {ArcadeCloudImageExport}=require('../image-editor/image-export.js');
async function run(){
 const calls=[];let actualMime='image/png';
 const canvas={width:0,height:0,getContext:()=>({fillRect:()=>calls.push('white'),drawImage:x=>calls.push(x)}),toBlob:cb=>cb({type:actualMime,size:100})};
 const base={ownerDocument:{createElement:()=>canvas}},annotations={};
 const exp=new ArcadeCloudImageExport({width:30,height:40,base,annotations});
 await exp.compose('image/png',1,true);assert.deepEqual(calls,[base,annotations]);assert.equal(canvas.width,1);
 calls.length=0;actualMime='image/jpeg';
 await exp.compose('image/jpeg',0.95,false);assert.deepEqual(calls,['white',base]);
 await assert.rejects(exp.compose('image/webp',1),/compatible/);
 await assert.rejects(exp.compose('image/svg+xml',1),/Formato/);
 await assert.rejects(exp.compose('image/png',0),/calidad/);
 console.log('Image export functional test passed.');
}
run().catch(e=>{console.error(e);process.exitCode=1;});
