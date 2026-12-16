'use strict';
const assert=require('node:assert/strict');
const {ArcadeCloudImageShapes}=require('../image-editor/image-shapes.js');
class FakeContext {
 constructor(){this.log=[];}
 save(){}restore(){}beginPath(){}clip(){}rect(){}ellipse(){}moveTo(){}lineTo(){}
 stroke(){this.log.push('stroke');}fill(){this.log.push('fill');}fillText(text){this.log.push(text);}
}
const ctx=new FakeContext();
const shapes=new ArcadeCloudImageShapes({width:300,height:200,annotationContext:()=>ctx});
const style={type:'rectangle',x:10,y:20,width:80,height:60,stroke:'#123456',fill:'#abcdef',filled:true,strokeWidth:3,opacity:1,text:'Hola',font:'sans-serif',fontSize:24};
shapes.configure(style);assert.equal(ctx.log.length,0);
shapes.move(20,30);assert.equal(shapes.draft.x,20);
assert.equal(shapes.commit(),true);assert.deepEqual(ctx.log,['fill','stroke']);
assert.equal(shapes.commit(),false);
assert.equal(shapes.configure({...style,type:'circle'}).height,80);
shapes.cancel();assert.equal(shapes.draft,null);
assert.throws(()=>shapes.configure({...style,x:290}));
assert.throws(()=>shapes.configure({...style,type:'text',text:''}));
shapes.configure({...style,type:'text'});shapes.commit();assert.equal(ctx.log.at(-1),'Hola');
console.log('Image shapes functional test passed.');
