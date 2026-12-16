'use strict';
/** Draw exclusively on the annotation buffer, in image pixel coordinates. */
class ArcadeCloudImageDrawing {
  constructor(engine) { this.engine=engine; this.stroke=null; }
  begin(point, settings) {
    if (this.stroke || !this.engine.width || !point || !['pencil','eraser','marker'].includes(settings.tool)) return false;
    const {x,y}=point;
    if (!Number.isFinite(x)||!Number.isFinite(y)||x<0||y<0||x>=this.engine.width||y>=this.engine.height) return false;
    const width=Number(settings.width), opacity=Number(settings.opacity);
    if (!Number.isFinite(width)||width<1||width>200||!Number.isFinite(opacity)||opacity<0.01||opacity>1||!/^#[0-9a-f]{6}$/i.test(settings.color)) return false;
    this.stroke={point:{x,y},tool:settings.tool,width,opacity:settings.tool==='marker'?Math.min(0.35,opacity):opacity,color:settings.color};
    this.paint(point,true);
    return true;
  }
  paint(point,dot=false) {
    if (!this.stroke || !point || !Number.isFinite(point.x)||!Number.isFinite(point.y)) return;
    const s=this.stroke, ctx=this.engine.annotationContext();
    if (!ctx) {this.end();return;}
    const x=Math.max(-s.width,Math.min(this.engine.width+s.width,point.x));
    const y=Math.max(-s.width,Math.min(this.engine.height+s.width,point.y));
    ctx.save();
    try {
      ctx.globalCompositeOperation=s.tool==='eraser'?'destination-out':'source-over';
      ctx.globalAlpha=s.opacity;
      ctx.strokeStyle=ctx.fillStyle=s.color;
      ctx.lineWidth=s.width;ctx.lineCap='round';ctx.lineJoin='round';
      ctx.beginPath();
      if(dot){ctx.arc(x,y,s.width/2,0,Math.PI*2);ctx.fill();}
      else if(x!==s.point.x||y!==s.point.y){ctx.moveTo(s.point.x,s.point.y);ctx.lineTo(x,y);ctx.stroke();}
    } finally {ctx.restore();}
    s.point={x,y};
  }
  end(){this.stroke=null;}
}
if(typeof module!=='undefined') module.exports={ArcadeCloudImageDrawing};
if(typeof window!=='undefined') window.ArcadeCloudImageDrawing=ArcadeCloudImageDrawing;
