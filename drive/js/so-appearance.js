class ArcadeCloudOsAppearance {
  constructor(win, doc) {
    this.window = win;
    this.document = doc;
    this.remote = win.ARCADECLOUD_OS_APPEARANCE || {};
    this.nodeKey = String(this.remote.nodeKey || 'default');
    this.nativeApp = /ArcadeCloudAndroidApp\/1\b/.test(win.navigator?.userAgent || '');
    this.mobileDevice = /Android|iPhone|iPad|iPod|Mobile/i.test(win.navigator?.userAgent || '');
    this.storageKey = 'arcadecloud-os-appearance-v2:' + this.nodeKey + (this.mobileDevice ? ':android-device' : '');
    this.defaults = { theme: 'dark', wallpaper: '', wallpaperName: '', wallpaperEnabled: true, windowOpacity: 94, menuOpacity: 98, chromeOpacity: 96, windowTitlebarColor: '' };
    this.state = this.load();
  }

  init() {
    this.apply();
    this.bindRange('osWindowOpacity', 'osWindowOpacityValue', 'windowOpacity');
    this.bindRange('osMenuOpacity', 'osMenuOpacityValue', 'menuOpacity');
    this.bindRange('osChromeOpacity', 'osChromeOpacityValue', 'chromeOpacity');
    const titlebarColor = this.document.getElementById('osWindowTitlebarColor');
    titlebarColor?.addEventListener('input', () => {
      this.state.windowTitlebarColor = titlebarColor.value;
      this.apply();
      this.save();
    });
    this.document.querySelector('[data-os-reset-titlebar-color]')?.addEventListener('click', () => {
      this.state.windowTitlebarColor = '';
      this.commit('Se restauró el color de la barra de título.');
    });
    this.document.querySelectorAll('[data-os-theme]').forEach((button) => {
      button.addEventListener('click', () => {
        this.state.theme = button.dataset.osTheme === 'light' ? 'light' : 'dark';
        this.commit('Tema ' + (this.state.theme === 'light' ? 'claro' : 'oscuro') + ' activado.');
      });
    });
    this.document.querySelector('[data-os-wallpaper-choice="original"]')?.addEventListener('click', () => {
      this.state.wallpaper = '';
      this.state.wallpaperName = '';
      this.state.wallpaperEnabled = true;
      this.commit('Se restauró el fondo original.');
    });
    this.document.querySelector('[data-os-wallpaper-choice="none"]')?.addEventListener('click', () => {
      this.state.wallpaperEnabled = false;
      this.commit('Fondo de escritorio desactivado.');
    });
    this.document.querySelector('[data-os-wallpaper-choice="current"]')?.addEventListener('click', () => {
      if (!this.state.wallpaper) return;
      this.state.wallpaperEnabled = true;
      this.commit('Fondo de escritorio activado.');
    });
    this.document.querySelector('[data-os-reset-appearance]')?.addEventListener('click', () => {
      this.state = Object.assign({}, this.state, this.defaults);
      this.syncRange('osWindowOpacity', 'osWindowOpacityValue', 'windowOpacity');
      this.syncRange('osMenuOpacity', 'osMenuOpacityValue', 'menuOpacity');
      this.syncRange('osChromeOpacity', 'osChromeOpacityValue', 'chromeOpacity');
      this.commit('Se restauró la configuración de apariencia.');
    });
    return this;
  }

  load() {
    let local = {};
    try {
      const saved = JSON.parse(this.window.localStorage.getItem(this.storageKey) || '{}');
      local = saved && typeof saved === 'object' ? saved : {};
    } catch (_) {}
    // Keep mobile appearance separate in the same account/node JSON.
    const root = this.remote.preferences || {};
    const remote = this.mobileDevice ? (root.mobileAppearance || {}) : root;
    const state = Object.assign({}, this.defaults, local, remote);
    // Los datos anteriores no tenían wallpaperEnabled: una URL guardada continúa activa.
    if (!Object.prototype.hasOwnProperty.call(local, 'wallpaperEnabled') && !Object.prototype.hasOwnProperty.call(remote, 'wallpaperEnabled')) {
      state.wallpaperEnabled = true;
    }
    state.wallpaper = this.portableWallpaper(state.wallpaper);
    return state;
  }

  portableWallpaper(value) {
    if (!value) return '';
    try {
      const url = new URL(String(value), this.window.location.href);
      if (!['http:', 'https:'].includes(url.protocol)) return '';
      const allowed = [this.window.location.hostname, 'drive.esforzados.com', 'fastdrive.esforzados.com', 'mailit.click'];
      if (!allowed.includes(url.hostname) || !url.pathname.endsWith('/ver_archivo.php') || !url.searchParams.get('archivo')) return '';
      return 'ver_archivo.php?' + new URLSearchParams({ archivo: url.searchParams.get('archivo') }).toString();
    } catch (_) { return ''; }
  }

  save() {
    try { this.window.localStorage.setItem(this.storageKey, JSON.stringify(this.state)); } catch (_) {}
    this.saveRemote();
  }

  saveRemote() {
    if (!this.remote.endpoint || !this.remote.csrf) return;
    this.window.clearTimeout(this.saveTimer);
    this.saveTimer = this.window.setTimeout(() => {
      this.window.fetch(this.remote.endpoint, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.remote.csrf },
        body: JSON.stringify({ ...Object.fromEntries(Object.keys(this.defaults).map(key => [key, this.state[key]])), appearanceMode: this.mobileDevice ? 'mobile' : 'desktop' })
      }).catch(() => {});
    }, 250);
  }

  clamp(value) {
    const number = Number(value);
    return Math.max(0, Math.min(100, Number.isFinite(number) ? number : 100));
  }

  apply() {
    this.state.theme = this.state.theme === 'light' ? 'light' : 'dark';
    this.state.windowOpacity = this.clamp(this.state.windowOpacity);
    this.state.menuOpacity = this.clamp(this.state.menuOpacity);
    this.state.chromeOpacity = this.clamp(this.state.chromeOpacity);
    this.document.documentElement.style.setProperty('--os-window-opacity', String(this.state.windowOpacity / 100));
    this.document.documentElement.style.setProperty('--os-menu-opacity', String(this.state.menuOpacity / 100));
    this.document.documentElement.style.setProperty('--os-chrome-opacity', String(this.state.chromeOpacity / 100));
    this.document.documentElement.style.setProperty('--os-window-blur', Math.round(this.state.windowOpacity * .18) + 'px');
    this.document.documentElement.style.setProperty('--os-chrome-blur', Math.round(this.state.chromeOpacity * .12) + 'px');
    this.document.body.classList.toggle('os-theme-light', this.state.theme === 'light');
    this.document.body.classList.toggle('os-theme-dark', this.state.theme === 'dark');
    this.applyTitlebarColor();
    this.applyWallpaper();
    this.syncControls();
  }

  applyTitlebarColor() {
    const saved = this.state.windowTitlebarColor;
    const color = typeof saved === 'string' && saved.length === 7 && /^#[0-9a-f]{6}$/i.test(saved)
      ? saved.toLowerCase()
      : '';
    this.state.windowTitlebarColor = color;
    const input = this.document.getElementById('osWindowTitlebarColor');
    if (input) input.value = color || (this.state.theme === 'light' ? '#dcedf7' : '#122a42');

    const style = this.document.documentElement.style;
    if (!color) {
      style.removeProperty('--os-custom-titlebar-color');
      style.removeProperty('--os-custom-titlebar-text');
      style.removeProperty('--os-custom-titlebar-shadow');
      return;
    }

    const [red, green, blue] = [1, 3, 5].map((offset) => {
      const channel = parseInt(color.slice(offset, offset + 2), 16) / 255;
      return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
    });
    const luminance = 0.2126 * red + 0.7152 * green + 0.0722 * blue;
    const darkText = luminance > 0.179;
    style.setProperty('--os-custom-titlebar-color', color);
    style.setProperty('--os-custom-titlebar-text', darkText ? '#000' : '#fff');
    style.setProperty('--os-custom-titlebar-shadow', darkText ? '#fff' : '#000');
  }

  applyWallpaper() {
    const desktop = this.document.getElementById('osDesktop');
    const enabled = this.state.wallpaperEnabled !== false;
    const url = enabled ? String(this.state.wallpaper || '') : '';
    this.document.body.classList.toggle('os-wallpaper-none', !enabled);
    desktop?.classList.toggle('has-custom-wallpaper', Boolean(url));
    desktop?.style.setProperty('--os-wallpaper-image', url ? this.wallpaperCss(url) : '');
    const preview = this.document.getElementById('osAppearancePreview');
    if (preview) preview.style.backgroundImage = url ? this.wallpaperCss(url) : '';
  }

  wallpaperCss(url) {
    // Resolve against so.php before passing the URL into a CSS custom property.
    const imageUrl = new URL(url, this.window.location.href).href;
    return 'linear-gradient(rgba(2,8,15,.2),rgba(2,8,15,.2)),url("' + imageUrl + '")';
  }

  syncControls() {
    this.document.querySelectorAll('[data-os-theme]').forEach((button) => {
      const selected = button.dataset.osTheme === this.state.theme;
      button.classList.toggle('is-selected', selected);
      button.setAttribute('aria-checked', String(selected));
    });
    const current = this.document.querySelector('[data-os-wallpaper-choice="current"]');
    if (current) {
      current.hidden = !this.state.wallpaper;
      current.querySelector('span').style.backgroundImage = this.state.wallpaper ? this.wallpaperCss(String(this.state.wallpaper)) : '';
      const label = current.querySelector('[data-os-current-wallpaper]');
      if (label) label.textContent = String(this.state.wallpaperName || 'Imagen elegida');
    }
    const choice = this.state.wallpaperEnabled === false ? 'none' : (this.state.wallpaper ? 'current' : 'original');
    this.document.querySelectorAll('[data-os-wallpaper-choice]').forEach((button) => button.classList.toggle('is-selected', button.dataset.osWallpaperChoice === choice));
  }

  bindRange(inputId, outputId, property) {
    const input = this.document.getElementById(inputId);
    if (!input) return;
    this.syncRange(inputId, outputId, property);
    input.addEventListener('input', () => {
      this.state[property] = this.clamp(input.value);
      this.syncRange(inputId, outputId, property);
      this.apply(); this.save();
    });
  }

  syncRange(inputId, outputId, property) {
    const input = this.document.getElementById(inputId);
    const output = this.document.getElementById(outputId);
    if (input) input.value = String(this.state[property]);
    if (output) output.value = this.state[property] + '%';
  }

  commit(message) { this.apply(); this.save(); this.notify(message); }

  setWallpaper(url, name) {
    if (!url) return;
    const portable = this.portableWallpaper(url);
    if (!portable) return;
    this.state.wallpaper = portable;
    this.state.wallpaperName = String(name || 'Imagen');
    this.state.wallpaperEnabled = true;
    this.commit('Fondo cambiado a "' + this.state.wallpaperName + '".');
  }

  notify(message) { this.window.ArcadeCloudOsShell?.notify?.(message, 'success'); }
}

window.ArcadeCloudOsAppearance = new ArcadeCloudOsAppearance(window, document).init();
