class VideoStudioTextEditor {
  constructor() {
    this.canvas = document.getElementById('text-preview');
    if (!this.canvas) return;
    this.ctx = this.canvas.getContext('2d');
    if (!this.ctx) return;
    this.fields = Object.fromEntries(['value','font','size','color','outline','x','y','bold','italic','mode','start','end','background','entry','exit','animationSeconds'].map(key=>[key,document.getElementById('text-'+key)]));
    for (const field of Object.values(this.fields)) field.addEventListener('input',()=>this.draw());
    this.canvas.addEventListener('pointerdown',event=>{
      const r=this.canvas.getBoundingClientRect();
      if(!r.width||!r.height)return;
      this.fields.x.value=String(Math.round(Math.max(0,Math.min(100,(event.clientX-r.left)/r.width*100))));
      this.fields.y.value=String(Math.round(Math.max(0,Math.min(100,(event.clientY-r.top)/r.height*100))));
      this.draw();
    });
    this.layers=[]; this.selected=-1;
    document.getElementById('text-add').addEventListener('click',()=>this.commit(false));
    document.getElementById('text-update').addEventListener('click',()=>this.commit(true));
    document.getElementById('text-reset').addEventListener('click',()=>{this.selected=-1;this.fields.value.value='';this.list();this.draw();});
    this.list();this.draw();
  }
  getLayers(){return this.layers.map(layer=>({...layer}));}
  setLayers(layers){this.layers=Array.isArray(layers)?layers.map(layer=>({...layer})):[];this.selected=-1;this.fields.value.value='';this.list();this.draw();}
  changed(){this.list();document.dispatchEvent(new Event('video-studio:texts-changed'));}
  commit(update){
    const t=this.value(), status=document.getElementById('text-status');
    if(!t.text.trim()||t.end-t.start<0.1-1e-8||t.animationSeconds*((t.entry!=='none'?1:0)+(t.exit!=='none'?1:0))>t.end-t.start+1e-8){status.textContent='Revisa texto, tiempos y duración de animaciones.';return;}
    if(update&&this.selected>=0)this.layers[this.selected]=t;
    else {if(this.layers.length>=20){status.textContent='Máximo 20 capas.';return;}this.layers.push(t);this.selected=this.layers.length-1;}
    status.textContent='Capa aplicada al proyecto.';this.changed();
  }
  list(){
    const host=document.getElementById('text-layers');host.replaceChildren();
    document.getElementById('text-update').disabled=this.selected<0;
    this.layers.forEach((layer,i)=>{
      const row=document.createElement('div');row.className='tools';
      const label=document.createElement('span');label.textContent=(i+1)+'. '+(layer.mode==='curtain'?'Cortina':'Sobre video')+' '+layer.start+'–'+layer.end+' s: '+layer.text.slice(0,60);
      const edit=document.createElement('button');edit.type='button';edit.textContent='Editar';edit.addEventListener('click',()=>{this.selected=i;for(const [k,f] of Object.entries(this.fields)){const v=layer[k==='value'?'text':k];if(f.type==='checkbox')f.checked=!!v;else if(v!==undefined)f.value=String(v);}this.list();this.draw();});
      const remove=document.createElement('button');remove.type='button';remove.textContent='Quitar';remove.addEventListener('click',()=>{this.layers.splice(i,1);this.selected=-1;this.changed();});
      row.append(label,edit,remove);host.append(row);
    });
  }
  value() {
    const f=this.fields;
    const limit=(value,min,max,fallback)=>Number.isFinite(Number(value))&&value!==''?Math.max(min,Math.min(max,Number(value))):fallback;
    return {text:f.value.value,mode:f.mode.value,start:limit(f.start.value,0,599.9,0),end:limit(f.end.value,0.1,600,3),background:f.background.value,font:f.font.value,size:limit(f.size.value,2,15,6),color:f.color.value,outline:f.outline.value,x:limit(f.x.value,0,100,50),y:limit(f.y.value,0,100,50),bold:f.bold.checked,italic:f.italic.checked,entry:f.entry.value,exit:f.exit.value,animationSeconds:limit(f.animationSeconds.value,0.1,2,0.5)};
  }
  draw() {
    const c=this.ctx,w=this.canvas.width,h=this.canvas.height,t=this.value();
    c.clearRect(0,0,w,h);c.fillStyle=t.mode==='curtain'?t.background:'#101827';c.fillRect(0,0,w,h);
    c.strokeStyle='#475569';c.strokeRect(w*.05,h*.05,w*.9,h*.9);
    const families={sans:'sans-serif',serif:'serif',mono:'monospace'};
    const size=h*t.size/100;
    c.font=(t.italic?'italic ':'')+(t.bold?'bold ':'')+size+'px '+(families[t.font]||families.sans);
    c.textAlign='center';c.textBaseline='middle';c.lineJoin='round';
    c.fillStyle=t.color;c.strokeStyle=t.outline;c.lineWidth=Math.max(1,size*.08);
    const lines=t.text.split('\n'),lineHeight=size*1.2;
    lines.forEach((line,i)=>{
      const x=w*t.x/100,y=h*t.y/100+(i-(lines.length-1)/2)*lineHeight;
      if(line){c.strokeText(line,x,y,w*.9);c.fillText(line,x,y,w*.9);}
    });
  }
}
window.videoStudioTextEditor=new VideoStudioTextEditor();
