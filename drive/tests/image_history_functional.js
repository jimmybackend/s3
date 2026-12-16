'use strict';
const assert=require('node:assert/strict');
const {ArcadeCloudImageHistory:H}=require('../image-editor/image-history.js');
class FakeCanvas{
 constructor(){this.width=2;this.height=2;this.value=0;}
 getContext(){return {getImageData:()=>({value:this.value}),putImageData:p=>{this.value=p.value;}};}
}
const e={width:2,height:2,base:new FakeCanvas(),annotations:new FakeCanvas()};
const h=new H(e,128,3);
h.begin('stroke','annotations');e.annotations.value=1;h.commit();
h.begin('photo','base');e.base.value=2;h.commit();
assert.equal(h.undo(),true);assert.equal(e.base.value,0);assert.equal(e.annotations.value,1);
assert.equal(h.undo(),true);assert.equal(e.annotations.value,0);
assert.equal(h.redo(),true);assert.equal(e.annotations.value,1);
h.begin('rotate','both');e.width=1;e.height=4;e.base.width=1;e.base.height=4;e.annotations.width=1;e.annotations.height=4;h.commit();
assert.equal(h.future.length,0);assert.equal(h.undo(),true);assert.equal(e.width,2);assert.equal(e.height,2);
assert.equal(h.redo(),true);assert.equal(e.height,4);
h.begin('cancel','base');h.cancel();assert.equal(h.pending,null);
for(let i=0;i<10;i++){h.begin('stroke','annotations');h.commit();}
assert(h.bytes()<=128);assert(h.past.length<=3);
h.clear();assert.equal(h.bytes(),0);assert.equal(h.undo(),false);
assert.throws(()=>new H(e,8).begin('large','both'));
console.log('Image history functional test passed.');
