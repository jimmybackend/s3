/* ArcadeCloud Office / noVNC:
 * Recibir sonido de KDE sin botones flotantes ni tonos de prueba.
 * Autoplay audible solo cuando el navegador lo autorice; si Chrome
 * requiere un gesto, el primer clic/tecla dentro del escritorio inicia
 * el canal automáticamente, sin pedir al usuario pulsar "Activar sonido".
 * No alterar la política del navegador ni iniciar varios streams.
 */
(() => {
  'use strict';
  if (window.__arcadecloudAudioInstalled) return;
  window.__arcadecloudAudioInstalled = true;

  class OfficeAudioPlayer {
    constructor() {
      try {
        this.parent = window.parent !== window ? window.parent : null;
      } catch (_) {
        this.parent = null;
      }

      this.playing = false;
      this.closed = false;
      this.lastError = '';
      this.phase = 'starting';
      this.attempt = 0;
      this.lastRetryMs = 0;
    }

    hideLegacyControls() {
      // Compatibilidad con el gateway PHP anterior, que todavía ofrece
      // controles diagnósticos. Ocultarlos cuando noVNC tome el audio.
      if (this.parent) {
        try {
          const host = this.parent.document;
          const idle = host.getElementById('officeIdleStatus');
          if (idle) {
            idle.style.right = '12px';
            idle.style.bottom = '12px';
          }
          const prior = host.getElementById('officeAudioToggle');
          if (prior) {
            if (prior.getAttribute('aria-pressed') === 'true') prior.click();
            prior.style.display = 'none';
          }
          const test = host.getElementById('officeAudioTest');
          if (test) test.style.display = 'none';
          const priorPlayer = host.querySelector('.office-audio-player');
          if (priorPlayer) priorPlayer.style.display = 'none';
        } catch (_) {
          // Fallback independiente si se usa noVNC en otro origen.
        }
      }
    }

    mount() {
      this.hideLegacyControls();

      const audio = new Audio();
      this.audio = audio;
      audio.preload = 'none';
      audio.autoplay = false;
      audio.muted = false;
      audio.volume = 1;
      audio.setAttribute('aria-hidden', 'true');
      audio.style.display = 'none';
      document.body.appendChild(audio);

      // Diagnóstico local en DevTools, sin tokens ni cabeceras de sesión.
      // Se consulta desde la consola del iframe como:
      // window.__arcadecloudAudioDiagnostics()
      window.__arcadecloudAudioDiagnostics = () => ({
        phase: this.phase,
        paused: audio.paused,
        muted: audio.muted,
        volume: audio.volume,
        readyState: audio.readyState,
        networkState: audio.networkState,
        currentTime: Math.round(audio.currentTime || 0),
        errorCode: audio.error ? audio.error.code : 0,
        lastError: this.lastError
      });
      // Permitimos consultar el diagnóstico desde la consola de la página
      // Office exterior sin tener que seleccionar manualmente el iframe.
      if (this.parent) {
        try {
          this.parent.__arcadecloudOfficeAudioDiagnostics =
            window.__arcadecloudAudioDiagnostics;
        } catch (_) { /* cross-origin: no exponer estado */ }
      }

      audio.addEventListener('playing', () => {
        if (this.closed) return;
        this.playing = true;
        this.phase = 'playing';
        this.lastError = '';
      });
      audio.addEventListener('waiting', () => {
        if (!this.closed && !this.playing) this.phase = 'buffering';
      });
      audio.addEventListener('stalled', () => {
        if (!this.closed) this.phase = 'network-stalled';
      });
      audio.addEventListener('error', () => {
        if (this.closed) return;
        this.playing = false;
        this.phase = 'stream-error';
        this.lastError = 'MediaError-' + (audio.error ? audio.error.code : 0);
        console.warn('[ArcadeCloud Office] Falló el audio remoto: ' + this.lastError);
      });
      audio.addEventListener('ended', () => {
        this.playing = false;
        this.phase = 'ended';
        audio.removeAttribute('src');
      });
      audio.addEventListener('pause', () => {
        if (!this.closed && this.playing) {
          this.playing = false;
          this.phase = 'paused';
        }
      });

      const retryAfterGesture = () => this.tryStart(true);

      // El ratón/tap/teclado son acciones normales dentro de noVNC; no
      // muestran botones extra y respetan el bloqueo autoplay de Chrome.
      document.addEventListener('pointerdown', retryAfterGesture, {capture: true});
      document.addEventListener('keydown', retryAfterGesture, {capture: true});
      if (this.parent) {
        try {
          this.parent.document.addEventListener('pointerdown', retryAfterGesture, {capture: true});
          this.parent.document.addEventListener('keydown', retryAfterGesture, {capture: true});
        } catch (_) { /* noVNC abierto desde otro origen */ }
      }

      document.addEventListener('visibilitychange', () => {
        if (!document.hidden && !this.playing && !this.closed) this.tryStart(false);
      });
      window.addEventListener('pagehide', () => {
        this.closed = true;
        this.phase = 'closed';
        audio.pause();
        audio.removeAttribute('src');
        audio.load();
      }, {once: true});

      // En sitios autorizados comienza automáticamente. En Chrome con
      // bloqueo autoplay comienza al primer clic/tecla, incluso si el
      // intento inicial de play() quedó esperando indefinidamente.
      this.tryStart(false);
    }

    tryStart(fromGesture) {
      const audio = this.audio;
      if (this.closed || this.playing) return;
      const now = Date.now();
      if (fromGesture && now - this.lastRetryMs < 900) return;
      if (fromGesture) this.lastRetryMs = now;

      // IMPORTANTE: volver a llamar play() aunque la petición automática
      // anterior esté pendiente. Chrome puede mantener esa promesa esperando
      // datos y antes 'starting=true' impedía aprovechar el primer clic.
      const thisAttempt = ++this.attempt;
      if (!audio.hasAttribute('src') || audio.error) {
        audio.removeAttribute('src');
        audio.src = '/__office_audio?session=' + Date.now();
      }
      audio.muted = false;
      audio.volume = 1;
      this.phase = fromGesture ? 'gesture-request' : 'autoplay-request';
      let request;
      try {
        request = audio.play(); // síncrono dentro del gesto real
      } catch (error) {
        if (thisAttempt === this.attempt) {
          this.phase = 'play-error';
          this.lastError = error && error.name ? error.name : 'play-error';
        }
        return;
      }
      if (!request || typeof request.then !== 'function') return;
      request.then(() => {
        if (this.closed) return;
        this.playing = true;
        this.phase = 'playing';
        this.lastError = '';
      }).catch((error) => {
        // Una promesa antigua puede fallar DESPUÉS de un clic legítimo.
        // No detener el flujo que esté arrancando la petición más reciente.
        if (this.closed || thisAttempt !== this.attempt) return;
        this.playing = false;
        this.lastError = (error && error.name) || 'media-error';
        this.phase = this.lastError === 'NotAllowedError' ? 'awaiting-gesture' : 'failed';
        if (this.phase !== 'awaiting-gesture') {
          console.warn('[ArcadeCloud Office] Audio noVNC: ' + this.lastError);
        }
        // En un bloqueo de autoplay no abrir capturas MP3 innecesarias.
        // La siguiente interacción puede iniciar un src nuevo.
        audio.pause();
        audio.removeAttribute('src');
        audio.load();
      });
    }
  }

  const boot = () => new OfficeAudioPlayer().mount();
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot, {once: true});
  } else {
    boot();
  }
})();
