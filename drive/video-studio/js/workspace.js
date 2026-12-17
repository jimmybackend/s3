class VideoStudioWorkspace {
  constructor() {
    this.dialogs = [...document.querySelectorAll('.studio-modal')];
    for (const button of document.querySelectorAll('[data-modal-open]')) {
      button.addEventListener('click', () => this.open(button.dataset.modalOpen));
    }
    for (const dialog of this.dialogs) {
      dialog.querySelector('[data-modal-close]').addEventListener('click', () => dialog.close());
      dialog.addEventListener('click', e => {
        if (e.target === dialog) {
          const r = dialog.getBoundingClientRect();
          if(e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) dialog.close();
        }
      });
    }
  }
  open(tool) {
    const id = ['image','pip','curtain'].includes(tool) ? (tool === 'curtain' ? 'text' : 'visual') : tool;
    const dialog = document.getElementById('modal-'+id);
    if (!dialog) return;
    for (const other of this.dialogs) if(other !== dialog && other.open) other.close();
    if (!dialog.open) dialog.showModal();
    if(tool === 'image' || tool === 'pip'){
      document.getElementById('visual-filter').value = tool === 'image' ? 'image' : 'video';
      document.getElementById('visual-find').click();
    }
    if(tool === 'curtain'){
      const mode = document.getElementById('text-mode');
      mode.value = 'curtain';mode.dispatchEvent(new Event('input'));mode.dispatchEvent(new Event('change'));
    }
    if(tool === 'music' && document.getElementById('music-catalog').hidden)document.getElementById('music-find').click();
  }
}
window.videoStudioWorkspace = new VideoStudioWorkspace();
