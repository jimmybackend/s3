class VideoStudioTextEditor {
  constructor() {
    this.canvas = document.getElementById('text-preview');
    if (!this.canvas) return;
    this.ctx = this.canvas.getContext('2d');
    if (!this.ctx) return;
    this.fields = Object.fromEntries(['value','font','size','color','outline','x','y','bold','italic'].map(key=>[key,document.getElementById('text-'+key)]));
    for (const field of Object.values(this.fields)) field.addEventListener('input',()=>this.draw());
    this.canvas.addEventListener('pointerdown',event=>{
      const r=this.canvas.getBoundingClientRect();
      if(!r.width||!r.height)return;
      this.fields.x.value=String(Math.round(Math.max(0,Math.min(100,(event.clientX-r.left)/r.width*100))));
      this.fields.y.value=String(Math.round(Math.max(0,Math.min(100,(event.clientY-r.top)/r.height*100))));
      this.draw();
    });
    this.draw();
  }
  value() {
    const f=this.fields;
    const limit=(value,min,max,fallback)=>Number.isFinite(Number(value))&&value!==''?Math.max(min,Math.min(max,Number(value))):fallback;
    return {text:f.value.value,font:f.font.value,size:limit(f.size.value,2,15,6),color:f.color.value,outline:f.outline.value,x:limit(f.x.value,0,100,50),y:limit(f.y.value,0,100,50),bold:f.bold.checked,italic:f.italic.checked};
  }
  draw() {
    const c=this.ctx,w=this.canvas.width,h=this.canvas.height,t=this.value();
    c.clearRect(0,0,w,h);c.fillStyle='#101827';c.fillRect(0,0,w,h);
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
new VideoStudioTextEditor();
