/* Load the editor only when its native desktop window opens. */
class VideoStudioDesktop {
  constructor() {
  document.addEventListener('arcadeos:window-opened', event => {
    if (event.detail?.app !== 'videoStudio') return;
    const host = document.querySelector('#videoStudioWindow [data-video-studio-host]');
    if (!host || host.querySelector('iframe')) return;
    const frame = document.createElement('iframe');
    frame.title = 'ArcadeCloud Video Studio';
    frame.referrerPolicy = 'no-referrer';
    frame.src = 'video-studio/index.php';
    host.append(frame);
  });
  document.addEventListener('arcadeos:window-closed', event => {
    if (event.detail?.app !== 'videoStudio') return;
    const frame = document.querySelector('#videoStudioWindow iframe');
    // Preserve the unsaved timeline in memory; pause playback on close.
    try { frame?.contentDocument?.querySelectorAll('video,audio').forEach(media => media.pause()); void frame?.contentWindow?.flushVideoStudioProject?.(); } catch (_) {}
  });
  }
}
new VideoStudioDesktop();
