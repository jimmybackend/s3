'use strict';
/** One editable draft, committed explicitly to the existing annotation layer. */
class ArcadeCloudImageShapes {
  constructor(engine){this.engine=engine;this.draft=null;}
  configure(settings){
    const s={...settings};
    if(!['line','arrow','rectangle','square','ellipse','circle','text'].includes(s.type))throw new Error('Figura inválida.');
    if(![s.x,s.y,s.width,s.height,s.strokeWidth,s.opacity,s.fontSize].every(Number.isFinite))throw new Error('Valores inválidos.');
    if(!this.engine.width||s.x<0||s.y<0||s.width<1||s.height<1||s.strokeWidth<1||s.strokeWidth>200||s.opacity<0.01||s.opacity>1||s.fontSize<8||s.fontSize>256)throw new Error('Dimensiones o estilo inválidos.');
    if(['square','circle'].includes(s.type))s.height=s.width;
    if(s.x+s.width>this.engine.width||s.y+s.height>this.engine.height)throw new Error('La figura debe quedar dentro de la imagen.');
    if(!/^#[0-9a-f]{6}$/i.test(s.stroke)||!/^#[0-9a-f]{6}$/i.test(s.fill))throw new Error('Color inválido.');
    if(typeof s.text!=='string'||s.text.length>500||!['sans-serif','serif','monospace'].includes(s.font))throw new Error('Texto inválido.');
    if(s.type==='text'&&!s.text.trim())throw new Error('Escribe el texto.');
    this.draft=s;return {...s};
  }
  move(x,y){if(!this.draft)return null;return this.configure({...this.draft,x,y});}
  cancel(){this.draft=null;}
  paint(ctx,s=this.draft){
    if(!s||!ctx)return false;
    const {x,y,width:w,height:h}=s;
    ctx.save();
    try{
      ctx.globalCompositeOperation='source-over';ctx.globalAlpha=s.opacity;
      ctx.strokeStyle=s.stroke;ctx.fillStyle=s.fill;ctx.lineWidth=s.strokeWidth;ctx.lineCap='round';ctx.lineJoin='round';
      ctx.beginPath();ctx.rect(x,y,w,h);ctx.clip();ctx.beginPath();
      if(s.type==='text'){
        ctx.font=s.fontSize+'px '+s.font;ctx.textBaseline='top';ctx.fillStyle=s.stroke;
        ctx.fillText(s.text,x,y,w);
      }else if(s.type==='line'||s.type==='arrow'){
        ctx.moveTo(x,y);ctx.lineTo(x+w,y+h);
        if(s.type==='arrow'){
          const angle=Math.atan2(h,w), length=Math.min(Math.hypot(w,h)/3,Math.max(12,s.strokeWidth*3));
          for(const offset of [-Math.PI/6,Math.PI/6]){
            ctx.moveTo(x+w,y+h);ctx.lineTo(x+w-length*Math.cos(angle+offset),y+h-length*Math.sin(angle+offset));
          }
        }
        ctx.stroke();
      }else{
        if(s.type==='circle'||s.type==='ellipse')ctx.ellipse(x+w/2,y+h/2,w/2,h/2,0,0,2*Math.PI);
        else ctx.rect(x,y,w,h);
        if(s.filled)ctx.fill();ctx.stroke();
      }
      return true;
    }finally{ctx.restore();}
  }
  commit(){
    if(!this.draft)return false;
    const ctx=this.engine.annotationContext();
    if(!this.paint(ctx))return false;
    this.cancel();return true;
  }
}
if(typeof module!=='undefined')module.exports={ArcadeCloudImageShapes};
if(typeof window!=='undefined')window.ArcadeCloudImageShapes=ArcadeCloudImageShapes;
