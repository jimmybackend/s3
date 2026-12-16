'use strict';
const assert = require('node:assert/strict');
const { ArcadeCloudImageCanvas } = require('../image-editor/image-canvas.js');
class FakeCanvas {
  constructor() { this.width=1; this.height=1; this.draws=[]; }
  getContext() { return { drawImage: (...args) => this.draws.push(args) }; }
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
engine.release();
assert.equal(base.width,1); assert.equal(overlay.height,1); assert.equal(engine.point(10,20),null);
console.log('Image Canvas functional test passed.');
