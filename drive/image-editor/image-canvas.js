'use strict';
class ArcadeCloudImageCanvas {
  static dimensionsAllowed(width, height) {
    return Number.isSafeInteger(width) && Number.isSafeInteger(height) &&
      width > 0 && height > 0 && width <= 8192 && height <= 8192 && width * height <= 12000000;
  }
  constructor(base, annotations) {
    this.base = base;
    this.annotations = annotations;
    this.width = 0;
    this.height = 0;
  }
  blank(width,height) {
    if(!ArcadeCloudImageCanvas.dimensionsAllowed(width,height))throw new Error('Dimensiones inválidas.');
    this.release();
    try{
      for(const canvas of [this.base,this.annotations]){canvas.width=width;canvas.height=height;}
      const ctx=this.base.getContext('2d',{alpha:true});
      if(!ctx||!this.annotations.getContext('2d',{alpha:true}))throw new Error('Canvas no disponible.');
      ctx.fillStyle='#ffffff';ctx.fillRect(0,0,width,height);
      this.width=width;this.height=height;
    }catch(error){this.release();throw error;}
  }
  load(image) {
    const width = image.naturalWidth, height = image.naturalHeight;
    if (!ArcadeCloudImageCanvas.dimensionsAllowed(width, height)) throw new Error('La imagen excede el límite gráfico de 12 megapíxeles u 8192 px por lado.');
    this.release();
    try {
      for (const canvas of [this.base, this.annotations]) {
        canvas.width = width;
        canvas.height = height;
      }
      const context = this.base.getContext('2d', { alpha: true });
      if (!context || !this.annotations.getContext('2d', { alpha: true })) throw new Error('Canvas no disponible.');
      context.drawImage(image, 0, 0, width, height);
      this.width = width;
      this.height = height;
    } catch (error) {
      this.release();
      throw error;
    }
  }
  static rotationSize(width, height, degrees) {
    if (!Number.isFinite(degrees)) throw new Error('Ángulo inválido.');
    const radians = (degrees % 360) * Math.PI / 180;
    const snap = value => Math.abs(value - Math.round(value)) < 1e-9 ? Math.round(value) : Math.ceil(value);
    return { width: snap(Math.abs(width * Math.cos(radians)) + Math.abs(height * Math.sin(radians))),
      height: snap(Math.abs(width * Math.sin(radians)) + Math.abs(height * Math.cos(radians))), radians };
  }
  transform(width, height, paint) {
    if (!this.width || !ArcadeCloudImageCanvas.dimensionsAllowed(width,height)) throw new Error('Dimensiones fuera del límite gráfico.');
    // Bound simultaneous backing buffers: old pair plus new pair.
    if ((this.width*this.height + width*height)*8 > 192*1024*1024) throw new Error('Presupuesto de memoria gráfica excedido.');
    const originals = [this.base,this.annotations];
    const copies = [];
    try {
      for (const source of originals) {
        const canvas = source.ownerDocument.createElement('canvas');
        copies.push(canvas);
        canvas.width=width; canvas.height=height;
        const context=canvas.getContext('2d',{alpha:true});
        if (!context) throw new Error('Canvas no disponible.');
        paint(context,source);
      }
      for (let i=0;i<originals.length;i++) {
        const canvas=originals[i];
        canvas.width=width; canvas.height=height;
        canvas.getContext('2d',{alpha:true}).drawImage(copies[i],0,0);
      }
      this.width=width; this.height=height;
    } finally {
      for (const canvas of copies) {canvas.width=1; canvas.height=1;}
    }
  }
  rotate(degrees) {
    const {width,height,radians}=ArcadeCloudImageCanvas.rotationSize(this.width,this.height,degrees);
    if (degrees%360===0) return;
    this.transform(width,height,(ctx,source)=>{
      ctx.translate(width/2,height/2); ctx.rotate(radians);
      ctx.drawImage(source,-source.width/2,-source.height/2);
    });
  }
  mirror(horizontal) {
    this.transform(this.width,this.height,(ctx,source)=>{
      ctx.translate(horizontal?source.width:0,horizontal?0:source.height);
      ctx.scale(horizontal?-1:1,horizontal?1:-1); ctx.drawImage(source,0,0);
    });
  }
  crop(x,y,width,height) {
    if (![x,y,width,height].every(Number.isSafeInteger)||x<0||y<0||width<1||height<1||x+width>this.width||y+height>this.height) throw new Error('Recorte fuera de la imagen.');
    this.transform(width,height,(ctx,source)=>ctx.drawImage(source,x,y,width,height,0,0,width,height));
  }
  resize(width,height) {
    this.transform(width,height,(ctx,source)=>{
      ctx.imageSmoothingEnabled=true; ctx.imageSmoothingQuality='high';
      ctx.drawImage(source,0,0,width,height);
    });
  }
  annotationContext() { return this.width ? this.annotations.getContext('2d') : null; }
  point(clientX, clientY) {
    const rect = this.annotations.getBoundingClientRect();
    if (!this.width || !rect.width || !rect.height) return null;
    return { x: (clientX - rect.left) * this.width / rect.width, y: (clientY - rect.top) * this.height / rect.height };
  }
  release() {
    for (const canvas of [this.base, this.annotations]) { canvas.width = 1; canvas.height = 1; }
    this.width = this.height = 0;
  }
}
if (typeof module !== 'undefined') module.exports = { ArcadeCloudImageCanvas };
if (typeof window !== 'undefined') window.ArcadeCloudImageCanvas = ArcadeCloudImageCanvas;
