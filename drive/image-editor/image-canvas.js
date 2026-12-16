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
