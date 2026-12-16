<?php
if (!defined('APP_BOOTSTRAP_LOADED')) { http_response_code(404); exit; }
?>
<button class="os-desktop-icon" type="button" data-window-open="videoStudioWindow">
  <span class="os-icon-tile"><i class="fas fa-film"></i></span><span>Video Studio</span>
</button>
<section class="os-window os-video-studio-window" id="videoStudioWindow" data-window-title="Video Studio" data-app-id="videoStudio">
  <div class="os-window-titlebar" data-window-drag-handle>
    <div class="os-window-title"><i class="fas fa-film"></i><span>ArcadeCloud Video Studio</span></div>
    <div class="os-window-controls">
      <button type="button" data-window-minimize aria-label="Minimizar"><i class="fas fa-minus"></i></button>
      <button type="button" data-window-maximize aria-label="Maximizar"><i class="far fa-square"></i></button>
      <button type="button" data-window-close aria-label="Cerrar"><i class="fas fa-xmark"></i></button>
    </div>
  </div>
  <div class="os-window-body os-video-studio-body" data-video-studio-host></div>
</section>
