'use strict';
/** Bounded in-memory raster history. Snapshots are owned by the history. */
class ArcadeCloudImageHistory {
  constructor(engine, budget=192*1024*1024, maxEntries=20){
    this.engine=engine;this.budget=budget;this.maxEntries=maxEntries;
    this.past=[];this.future=[];this.pending=null;
  }
  bytes(){return [...this.past,...this.future,...(this.pending?[this.pending]:[])].reduce((n,s)=>n+s.bytes,0);}
  clear(){this.past=[];this.future=[];this.pending=null;}
  capture(label,kind){
    const e=this.engine,w=e.width,h=e.height;
    const names=kind==='both'?['base','annotations']:[kind];
    const bytes=w*h*4*names.length;
    if(!w||!h||bytes>this.budget)return null;
    const pixels={};
    for(const name of names){
      const ctx=e[name].getContext('2d');
      if(!ctx)throw new Error('No se pudo capturar el historial.');
      pixels[name]=ctx.getImageData(0,0,w,h);
    }
    return {label,kind,w,h,bytes,pixels};
  }
  reserve(bytes){
    while(this.past.length&&this.bytes()+bytes>this.budget)this.past.shift();
    while(this.future.length&&this.bytes()+bytes>this.budget)this.future.shift();
    return this.bytes()+bytes<=this.budget;
  }
  begin(label,kind){
    if(this.pending)throw new Error('Hay una operación en curso.');
    const bytes=this.engine.width*this.engine.height*4*(kind==='both'?2:1);
    if(!this.reserve(bytes))throw new Error('Memoria insuficiente para deshacer esta operación.');
    this.pending=this.capture(label,kind);
    if(!this.pending)throw new Error('No se pudo registrar la operación.');
  }
  commit(){
    if(!this.pending)return;
    this.future=[];this.past.push(this.pending);this.pending=null;
    while(this.past.length>this.maxEntries)this.past.shift();
  }
  cancel(){this.pending=null;}
  restore(s){
    const e=this.engine;
    if(s.kind==='both'){
      for(const name of ['base','annotations']){e[name].width=s.w;e[name].height=s.h;}
      e.width=s.w;e.height=s.h;
    }else if(e.width!==s.w||e.height!==s.h)throw new Error('Dimensiones de historial incompatibles.');
    for(const [name,pixels] of Object.entries(s.pixels))e[name].getContext('2d').putImageData(pixels,0,0);
  }
  step(undo){
    if(this.pending)return false;
    const from=undo?this.past:this.future,to=undo?this.future:this.past;
    const target=from[from.length-1];
    if(!target)return false;
    const bytes=this.engine.width*this.engine.height*4*(target.kind==='both'?2:1);
    // The target must remain available until restoration succeeds.
    if(bytes+target.bytes>this.budget)throw new Error('Memoria insuficiente para recuperar este estado.');
    while(this.bytes()+bytes>this.budget){
      if(from.length>1)from.shift();
      else if(to.length)to.shift();
      else throw new Error('Memoria insuficiente para el historial.');
    }
    const inverse=this.capture(target.label,target.kind);
    if(!inverse)return false;
    this.restore(target);from.pop();to.push(inverse);
    return true;
  }
  undo(){return this.step(true);}
  redo(){return this.step(false);}
}
if(typeof module!=='undefined')module.exports={ArcadeCloudImageHistory};
if(typeof window!=='undefined')window.ArcadeCloudImageHistory=ArcadeCloudImageHistory;
