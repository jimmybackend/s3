'use strict';
/** Bounded local photographic adjustments; never writes to the annotation layer. */
class ArcadeCloudImageAdjustments {
  constructor(engine){this.engine=engine;}
  static normalize(input){
    const ranges={brightness:[-100,100],contrast:[-100,100],saturation:[-100,100],temperature:[-100,100],grayscale:[0,100],sepia:[0,100],invert:[0,100],sharpness:[0,100],blur:[0,5]};
    const settings={};
    for(const [key,[min,max]] of Object.entries(ranges)){
      const value=input[key]??0;
      if(typeof value!=='number'||!Number.isFinite(value)||value<min||value>max)throw new Error('Ajuste fuera del intervalo: '+key);
      settings[key]=value;
    }
    return settings;
  }
  static color(data, settings){
    const s=settings, b=s.brightness*2.55, c=(100+s.contrast)/100, sat=1+s.saturation/100;
    const gray=s.grayscale/100, sepia=s.sepia/100, inv=s.invert/100, warm=s.temperature*0.64;
    for(let i=0;i<data.length;i+=4){
      if(data[i+3]===0)continue;
      let r=(data[i]-128)*c+128+b+warm;
      let g=(data[i+1]-128)*c+128+b;
      let bl=(data[i+2]-128)*c+128+b-warm;
      let l=0.2126*r+0.7152*g+0.0722*bl;
      r=l+(r-l)*sat;g=l+(g-l)*sat;bl=l+(bl-l)*sat;
      l=0.2126*r+0.7152*g+0.0722*bl;
      r+=(l-r)*gray;g+=(l-g)*gray;bl+=(l-bl)*gray;
      const sr=0.393*r+0.769*g+0.189*bl, sg=0.349*r+0.686*g+0.168*bl, sb=0.272*r+0.534*g+0.131*bl;
      r+=(sr-r)*sepia;g+=(sg-g)*sepia;bl+=(sb-bl)*sepia;
      data[i]=r+(255-2*r)*inv;data[i+1]=g+(255-2*g)*inv;data[i+2]=bl+(255-2*bl)*inv;
    }
  }
  static spatial(data,width,height,s){
    if(!s.sharpness&&!s.blur)return;
    const copy=new Uint8ClampedArray(data);
    const amount=s.sharpness/100, blur=s.blur/5;
    // Bounded five-point kernel. Preserve source alpha; ignore fully transparent neighbors.
    for(let y=0;y<height;y++)for(let x=0;x<width;x++){
      const p=(y*width+x)*4;
      if(!copy[p+3])continue;
      const neighbors=[x>0?p-4:p,x+1<width?p+4:p,y>0?p-width*4:p,y+1<height?p+width*4:p];
      for(let k=0;k<3;k++){
        let sum=0,weight=0;
        for(const n of neighbors){const a=copy[n+3]/255;sum+=copy[n+k]*a;weight+=a;}
        const avg=weight?sum/weight:copy[p+k];
        data[p+k]=copy[p+k]+(avg-copy[p+k])*blur+(copy[p+k]-avg)*amount;
      }
    }
  }
  render(target,settings,preview=false){
    const s=ArcadeCloudImageAdjustments.normalize(settings);
    const w=this.engine.width,h=this.engine.height;
    if(!w||!h||target===this.engine.base||target===this.engine.annotations)throw new Error('Destino no válido.');
    const scale=preview?Math.min(1,480/w,320/h):1;
    target.width=Math.max(1,Math.round(w*scale));target.height=Math.max(1,Math.round(h*scale));
    const ctx=target.getContext('2d',{alpha:true,willReadFrequently:true});
    if(!ctx)throw new Error('Canvas no disponible.');
    ctx.drawImage(this.engine.base,0,0,target.width,target.height);
    const pixels=ctx.getImageData(0,0,target.width,target.height);
    ArcadeCloudImageAdjustments.color(pixels.data,s);
    ArcadeCloudImageAdjustments.spatial(pixels.data,target.width,target.height,s);
    ctx.putImageData(pixels,0,0);
    if(preview)ctx.drawImage(this.engine.annotations,0,0,target.width,target.height);
  }
  apply(settings){
    const s=ArcadeCloudImageAdjustments.normalize(settings);
    if(!Object.values(s).some(Boolean))return false;
    // Existing pair + temporary output + pixel data + optional spatial copy.
    const bytes=this.engine.width*this.engine.height*(s.sharpness||s.blur?20:16);
    if(bytes>192*1024*1024)throw new Error('Presupuesto de memoria excedido; reduce la resolución.');
    const target=this.engine.base.ownerDocument.createElement('canvas');
    try{
      this.render(target,s);
      const ctx=this.engine.base.getContext('2d');
      if(!ctx)throw new Error('Canvas no disponible.');
      ctx.save();
      try{ctx.globalCompositeOperation='copy';ctx.drawImage(target,0,0);}finally{ctx.restore();}
      return true;
    }finally{target.width=1;target.height=1;}
  }
}
if(typeof module!=='undefined')module.exports={ArcadeCloudImageAdjustments};
if(typeof window!=='undefined')window.ArcadeCloudImageAdjustments=ArcadeCloudImageAdjustments;
