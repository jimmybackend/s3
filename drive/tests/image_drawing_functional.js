'use strict';
const assert=require('node:assert/strict');
const {ArcadeCloudImageDrawing}=require('../image-editor/image-drawing.js');
class FakeContext {
  constructor(){this.log=[];}
  save(){} restore(){} beginPath(){} arc(){} moveTo(){} lineTo(){}
  fill(){this.log.push([this.globalCompositeOperation,this.globalAlpha,this.lineWidth]);}
  stroke(){this.fill();}
}
const ctx=new FakeContext();
const engine={width:100,height:100,annotationContext:()=>ctx};
const drawing=new ArcadeCloudImageDrawing(engine);
const settings={tool:'pencil',width:8,opacity:1,color:'#123456'};
assert.equal(drawing.begin({x:10,y:10},settings),true);
drawing.paint({x:20,y:20});drawing.end();
assert.deepEqual(ctx.log,[['source-over',1,8],['source-over',1,8]]);
assert.equal(drawing.begin({x:10,y:10},{...settings,tool:'eraser'}),true);drawing.end();
assert.deepEqual(ctx.log[2],['destination-out',1,8]);
assert.equal(drawing.begin({x:10,y:10},{...settings,tool:'marker'}),true);drawing.end();
assert.deepEqual(ctx.log[3],['source-over',0.35,8]);
assert.equal(drawing.begin({x:-1,y:10},settings),false);
assert.equal(drawing.begin({x:10,y:10},{...settings,width:201}),false);
assert.equal(drawing.begin({x:10,y:10},{...settings,opacity:0}),false);
assert.equal(drawing.begin({x:10,y:10},{...settings,tool:'pan'}),false);
console.log('Image drawing functional test passed.');
