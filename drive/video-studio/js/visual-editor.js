class VideoStudioVisualEditor {
  constructor(){
    this.$=id=>document.getElementById('visual-'+id);
    this.canvas=this.$('preview');this.ctx=this.canvas.getContext('2d');
    this.fields=Object.fromEntries(['mode','start','end','x','y','width','height','opacity','fit','entry','exit','animationSeconds','sourceStart','volume','background'].map(k=>[k,this.$(k)]));
    this.layers=[];this.selected=-1;this.asset=null;this.image=null;this.page=1;this.more=false;this.requestId=0;
    for(const f of Object.values(this.fields)) f.addEventListener('input',()=>this.draw());
    this.$('find').addEventListener('click',()=>{this.page=1;this.search();});
    this.$('filter').addEventListener('change',()=>{this.page=1;this.search();});
    this.$('search').addEventListener('keydown',e=>{if(e.key==='Enter'){this.page=1;this.search();}});
    this.$('prev').addEventListener('click',()=>{if(this.page>1){this.page--;this.search();}});
    this.$('next').addEventListener('click',()=>{if(this.more&&this.page<1000){this.page++;this.search();}});
    this.$('add').addEventListener('click',()=>this.commit(false));this.$('update').addEventListener('click',()=>this.commit(true));
    this.$('reset').addEventListener('click',()=>this.reset());
    this.canvas.addEventListener('pointerdown',e=>this.startDrag(e));
    this.canvas.addEventListener('pointermove',e=>this.moveDrag(e));
    for(const event of ['pointerup','pointercancel','lostpointercapture'])this.canvas.addEventListener(event,()=>{this.drag=null;});
    for(const [id,x,w] of [['left',0,50],['right',50,50],['full',0,100]])this.$(id).addEventListener('click',()=>{this.fields.x.value=x;this.fields.y.value=0;this.fields.width.value=w;this.fields.height.value=100;this.fields.fit.value='cover';this.draw();});
    this.list();this.draw();
  }
  status(text){this.$('status').textContent=text;}
  async search(){
    const id=++this.requestId;this.status('Consultando catálogo…');
    try{
      const url='catalog.php?'+new URLSearchParams({type:this.$('filter').value,q:this.$('search').value,page:String(this.page)});
      const response=await fetch(url,{credentials:'same-origin',cache:'no-store'});
      const data=await response.json();if(id!==this.requestId)return;
      if(!response.ok||data.ok!==true)throw new Error(data.error||'No se pudo consultar.');
      this.more=!!data.more;this.$('page').textContent='Página '+this.page;
      this.$('prev').disabled=this.page<=1;this.$('next').disabled=!this.more;
      const host=this.$('catalog');host.replaceChildren();
      for(const item of data.items||[]){
        if(!['image','video'].includes(item.type))continue;
        const b=document.createElement('button');b.type='button';b.textContent=(item.type==='image'?'Imagen: ':'Video: ')+item.name;
        b.addEventListener('click',()=>this.selectAsset(item));host.append(b);
      }
      this.status(host.children.length?'Selecciona un archivo.':'No hay recursos en esta página.');
    }catch(e){if(id===this.requestId)this.status(e.message);}
  }
  selectAsset(asset){
    this.asset={key:asset.key,type:asset.type,name:asset.name||asset.key,bytes:Number(asset.bytes)||0};
    this.$('selected').textContent=this.asset.name;
    this.fields.volume.disabled=asset.type!=='video';this.fields.sourceStart.disabled=asset.type!=='video';
    this.image=null;const image=new Image();
    image.onload=()=>{if(this.asset?.key===asset.key){this.image=image;this.draw();}};
    image.onerror=()=>{if(this.asset?.key===asset.key){this.image=null;this.draw();}};
    image.src='../thumb.php?'+new URLSearchParams({key:asset.key,w:'640',h:'360',fit:'contain'});
    this.draw();
  }
  value(){
    const f=this.fields;const n=k=>Math.round(Number(f[k].value)*1000)/1000;
    return {key:this.asset?.key||'',type:this.asset?.type||'image',mode:f.mode.value,start:n('start'),end:n('end'),x:n('x'),y:n('y'),width:n('width'),height:n('height'),fit:f.fit.value,opacity:n('opacity'),entry:f.entry.value,exit:f.exit.value,animationSeconds:n('animationSeconds'),sourceStart:this.asset?.type==='video'?n('sourceStart'):0,volume:this.asset?.type==='video'?n('volume'):0,background:f.background.value};
  }
  totalBytes(){return this.layers.reduce((sum,l)=>sum+(Number(l.bytes)||0),0);}
  getLayers(){return this.layers.map(({name,bytes,...layer})=>({...layer}));}
  setLayers(layers){this.layers=Array.isArray(layers)?layers.map(l=>({...l})):[];this.reset();}
  reset(){this.selected=-1;this.asset=null;this.image=null;this.$('selected').textContent='Selecciona un recurso.';this.list();this.draw();}
  commit(update){
    const v=this.value();
    if(!this.asset||Object.entries(v).some(([k,x])=>typeof x==='number'&&!Number.isFinite(x))||!Object.values(this.fields).every(f=>f.disabled||f.checkValidity())||v.end-v.start<0.1-1e-8||v.x+v.width>100.000001||v.y+v.height>100.000001||v.animationSeconds*((v.entry!=='none'?1:0)+(v.exit!=='none'?1:0))>v.end-v.start+1e-8){this.status('Revisa el recurso, los tiempos, animaciones y límites de la región.');return;}
    const candidate=this.layers.slice();const layer={...v,name:this.asset.name,bytes:this.asset.bytes};
    if(update&&this.selected>=0)candidate[this.selected]=layer;else candidate.push(layer);
    if(candidate.length>10||candidate.filter(l=>l.type==='video').length>3){this.status('Máximo 10 capas y 3 videos secundarios.');return;}
    this.layers=candidate;if(!update)this.selected=candidate.length-1;
    this.changed();this.status('Capa aplicada. Guarda el proyecto.');
  }
  changed(){this.list();document.dispatchEvent(new Event('video-studio:visuals-changed'));}
  list(){
    const host=this.$('layers');host.replaceChildren();this.$('update').disabled=this.selected<0;
    this.layers.forEach((layer,i)=>{
      const row=document.createElement('div');row.className='tools';
      const label=document.createElement('span');label.textContent=(i+1)+'. '+(layer.name||layer.key)+' · '+layer.mode+' · '+layer.start+'–'+layer.end+' s';row.append(label);
      const button=(name,action,disabled=false)=>{const b=document.createElement('button');b.type='button';b.textContent=name;b.disabled=disabled;b.addEventListener('click',action);row.append(b);};
      button('Editar',()=>{this.selected=i;for(const [k,f] of Object.entries(this.fields))if(layer[k]!==undefined)f.value=String(layer[k]);this.selectAsset(layer);this.list();});
      button('Subir',()=>this.reorder(i,-1),i===0);button('Bajar',()=>this.reorder(i,1),i===this.layers.length-1);
      button('Quitar',()=>{this.layers.splice(i,1);this.reset();this.changed();});host.append(row);
    });
  }
  reorder(i,d){const j=i+d;if(j<0||j>=this.layers.length)return;[this.layers[i],this.layers[j]]=[this.layers[j],this.layers[i]];this.reset();this.changed();}
  point(e){const r=this.canvas.getBoundingClientRect();return {x:(e.clientX-r.left)/r.width*100,y:(e.clientY-r.top)/r.height*100};}
  startDrag(e){
    if(!this.asset)return;const p=this.point(e),v=this.value();
    const resize=Math.abs(p.x-v.x-v.width)<4&&Math.abs(p.y-v.y-v.height)<6;
    if(!resize&&(p.x<v.x||p.x>v.x+v.width||p.y<v.y||p.y>v.y+v.height))return;
    this.drag={p,v,resize};this.canvas.setPointerCapture(e.pointerId);e.preventDefault();
  }
  moveDrag(e){
    if(!this.drag)return;const {p,v,resize}=this.drag,q=this.point(e),f=this.fields;
    const clamp=(n,min,max)=>Math.round(Math.max(min,Math.min(max,n))*10)/10;
    if(resize){f.width.value=String(clamp(v.width+q.x-p.x,5,100-v.x));f.height.value=String(clamp(v.height+q.y-p.y,5,100-v.y));}
    else{f.x.value=String(clamp(v.x+q.x-p.x,0,100-v.width));f.y.value=String(clamp(v.y+q.y-p.y,0,100-v.height));}
    this.draw();
  }
  draw(){
    const c=this.ctx,W=this.canvas.width,H=this.canvas.height,v=this.value();
    c.clearRect(0,0,W,H);c.fillStyle=v.mode==='curtain'?v.background:'#101827';c.fillRect(0,0,W,H);
    if(!this.asset)return;
    const x=v.x*W/100,y=v.y*H/100,w=v.width*W/100,h=v.height*H/100;
    if(![x,y,w,h].every(Number.isFinite)||w<=0||h<=0)return;
    c.save();c.beginPath();c.rect(x,y,w,h);c.clip();c.globalAlpha=Math.max(0,Math.min(1,v.opacity/100));
    if(this.image){
      const iw=this.image.naturalWidth,ih=this.image.naturalHeight;
      const factor=v.fit==='cover'?Math.max(w/iw,h/ih):Math.min(w/iw,h/ih);
      const dw=v.fit==='stretch'?w:iw*factor,dh=v.fit==='stretch'?h:ih*factor;
      c.drawImage(this.image,x+(w-dw)/2,y+(h-dh)/2,dw,dh);
    }else{c.fillStyle='#475569';c.fillRect(x,y,w,h);c.fillStyle='white';c.textAlign='center';c.font='16px sans-serif';c.fillText(this.asset.type==='video'?'Video':'Imagen',x+w/2,y+h/2,w);}
    c.restore();c.strokeStyle='#38bdf8';c.lineWidth=2;c.strokeRect(x,y,w,h);c.fillStyle='white';c.fillRect(x+w-8,y+h-8,8,8);
  }
}
window.videoStudioVisualEditor=new VideoStudioVisualEditor();
