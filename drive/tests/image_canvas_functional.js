'use strict';
const assert = require('node:assert/strict');
const { ArcadeCloudImageCanvas } = require('../image-editor/image-canvas.js');
class FakeCanvas {
  constructor() { this.width=1; this.height=1; this.draws=[]; this.ops=[]; this.ownerDocument={createElement:()=>new FakeCanvas()}; }
  getContext() { return { fillRect: (...args)=>this.ops.push(['fillRect',...args]), drawImage: (...args) => this.draws.push(args), translate: (...args)=>this.ops.push(['translate',...args]), rotate: (...args)=>this.ops.push(['rotate',...args]), scale: (...args)=>this.ops.push(['scale',...args]) }; }
  getBoundingClientRect() { return {left:10,top:20,width:200,height:150}; }
}
const base=new FakeCanvas(), overlay=new FakeCanvas(), engine=new ArcadeCloudImageCanvas(base,overlay);
const image={naturalWidth:4000,naturalHeight:3000};
engine.load(image);
assert.equal(base.width,4000); assert.equal(overlay.height,3000);
assert.deepEqual(base.draws[0],[image,0,0,4000,3000]);
assert.equal(overlay.draws.length,0);
assert.deepEqual(engine.point(110,95),{x:2000,y:1500});
assert.equal(ArcadeCloudImageCanvas.dimensionsAllowed(4001,3000),false);
assert.equal(ArcadeCloudImageCanvas.dimensionsAllowed(9000,1),false);
assert.equal(ArcadeCloudImageCanvas.dimensionsAllowed(0,10),false);
assert.throws(()=>engine.load({naturalWidth:8000,naturalHeight:8000}));
assert.deepEqual(ArcadeCloudImageCanvas.rotationSize(400,300,90),{width:300,height:400,radians:Math.PI/2});
assert.equal(ArcadeCloudImageCanvas.rotationSize(400,300,45).width,495);
engine.load({naturalWidth:400,naturalHeight:300});
engine.rotate(90);
assert.equal(engine.width,300); assert.equal(engine.height,400);
assert.equal(base.width,overlay.width); assert.equal(base.height,overlay.height);
engine.mirror(true); engine.mirror(false);
assert.equal(engine.width,300);
assert.throws(()=>engine.crop(290,0,20,20));
engine.crop(10,20,100,200);
assert.equal(engine.width,100); assert.equal(overlay.height,200);
engine.resize(200,100);
assert.equal(engine.width,200); assert.equal(base.height,100);
assert.throws(()=>engine.resize(8193,1));
assert.equal(engine.width,200);
engine.release();
assert.equal(base.width,1); assert.equal(overlay.height,1); assert.equal(engine.point(10,20),null);
engine.blank(1024,768);assert.equal(engine.width,1024);assert.equal(engine.height,768);assert.deepEqual(base.ops.at(-1),['fillRect',0,0,1024,768]);assert.throws(()=>engine.blank(9000,1));
console.log('Image Canvas functional test passed.');
