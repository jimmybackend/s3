'use strict';
class ArcadeCloudImageExport {
  constructor(engine){this.engine=engine;}
  async compose(mime,quality,includeAnnotations=true){
    if(!['image/png','image/jpeg','image/webp'].includes(mime)||!Number.isFinite(quality)||quality<0.1||quality>1)throw new Error('Formato o calidad inválidos.');
    const e=this.engine;
    if(!e.width||!e.height||e.width*e.height>12000000)throw new Error('Dimensiones inválidas.');
    const canvas=e.base.ownerDocument.createElement('canvas');
    try{
      canvas.width=e.width;canvas.height=e.height;
      const ctx=canvas.getContext('2d');
      if(!ctx)throw new Error('Canvas no disponible.');
      if(mime==='image/jpeg'){ctx.fillStyle='#ffffff';ctx.fillRect(0,0,e.width,e.height);}
      ctx.drawImage(e.base,0,0);
      if(includeAnnotations)ctx.drawImage(e.annotations,0,0);
      const blob=await new Promise(resolve=>canvas.toBlob(resolve,mime,quality));
      if(!blob||blob.type!==mime||blob.size<1||blob.size>25*1024*1024)throw new Error('Exportación no compatible o superior a 25 MiB.');
      return blob;
    }finally{canvas.width=1;canvas.height=1;}
  }
}
if(typeof module!=='undefined')module.exports={ArcadeCloudImageExport};
if(typeof window!=='undefined')window.ArcadeCloudImageExport=ArcadeCloudImageExport;
