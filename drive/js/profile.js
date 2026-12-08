(() => {
  'use strict';

  // Load only after the document finishes; a failed avatar must never delay load.
  // Image requests preserve compatibility with presigned S3 URLs without CORS.
  const avatarAttempts = new WeakMap();
  function renderOsAvatar(target, url, initials) {
    if (!target) return;
    avatarAttempts.get(target)?.();
    target.textContent = initials || 'U';
    if (!url) return;
    const image = new Image();
    let finished = false;
    let timer;
    const finish = (success) => {
      if (finished) return;
      finished = true;
      clearTimeout(timer);
      image.onload = image.onerror = null;
      avatarAttempts.delete(target);
      if (success && target.isConnected) {
        image.alt = 'Perfil';
        image.style.cssText = 'width:100%;height:100%;object-fit:cover;border-radius:inherit;';
        target.replaceChildren(image);
      } else {
        image.removeAttribute('src');
      }
    };
    avatarAttempts.set(target, () => finish(false));
    image.onload = () => finish(true);
    image.onerror = () => finish(false);
    timer = setTimeout(() => finish(false), 2000);
    image.src = url;
  }

  function initOsAvatar() {
    document.querySelectorAll('[data-os-profile-avatar]').forEach(target => {
      if (!Object.hasOwn(target.dataset, 'avatarUrl')) return;
      const url = target.dataset.avatarUrl || '';
      const initials = target.textContent.trim();
      delete target.dataset.avatarUrl;
      renderOsAvatar(target, url, initials);
    });
  }

  if (document.readyState === 'complete') setTimeout(initOsAvatar, 0);
  else window.addEventListener('load', () => setTimeout(initOsAvatar, 0), { once: true });

  class UserProfileModule {
    constructor() {
      this.modal = document.getElementById('modalUserProfile');
      if (!this.modal) return;

      this.csrf = String(this.modal.dataset.csrf || '');
      this.alert = document.getElementById('profileAlert');
      this.form = document.getElementById('profilePersonalForm');
      this.pictureInput = document.getElementById('profilePictureInput');
      this.avatarPreview = document.getElementById('profileAvatarPreview');
      this.aliasPreview = document.getElementById('profileAliasPreview');
      this.uploadButton = document.getElementById('btnUploadProfilePicture');
      this.removeButton = document.getElementById('btnRemoveProfilePicture');
      this.uploadSpinner = document.getElementById('profileUploadSpinner');
      this.uploadIcon = document.getElementById('profileUploadIcon');
      this.uploadLabel = document.getElementById('profileUploadLabel');
      this.uploadStatus = document.getElementById('profileUploadStatus');
      this.bind();
    }

    bind() {
      $('#modalUserProfile').on('show.bs.modal', () => this.load());

      this.form?.addEventListener('submit', (event) => {
        event.preventDefault();
        this.savePersonal();
      });

      this.uploadButton?.addEventListener('click', () => this.uploadAvatar());
      this.removeButton?.addEventListener('click', () => this.removeAvatar());
      document.getElementById('btnRequestPasswordCode')?.addEventListener('click', () => this.requestPasswordCode());
      document.getElementById('btnChangeProfilePassword')?.addEventListener('click', () => this.changePassword());
    }

    async load() {
      try {
        this.message('Cargando perfil…', 'info');
        const response = await fetch('profile.php', { credentials: 'same-origin' });
        const data = await this.readJson(response);
        if (!response.ok || !data.ok) throw new Error(data.error || 'No se pudo cargar el perfil.');
        this.fill(data.profile || {});
        this.hideMessage();
      } catch (error) {
        this.message(error.message || 'No se pudo cargar el perfil.', 'danger');
      }
    }

    fill(profile) {
      const map = {
        profileFirstname: 'firstname',
        profileLastname: 'lastname',
        profileCurp: 'curp',
        profileGender: 'gender',
        profileBirthdate: 'birthdate',
        profileAddress: 'address',
        profileNeighborhood: 'neighborhood',
        profilePostalcode: 'postalcode',
        profileState: 'state',
        profileCountry: 'country',
        profileHomephone: 'homephone',
        profileMobilephone: 'mobilephone',
        profileEmail: 'alias',
        profileRole: 'role',
        profileUserstatus: 'userstatus',
        profileRegistrationdate: 'registrationdate'
      };

      Object.entries(map).forEach(([id, key]) => {
        const element = document.getElementById(id);
        if (element) element.value = profile[key] == null ? '' : String(profile[key]);
      });

      this.aliasPreview.textContent = String(profile.alias || '@usuario');
      this.renderAvatar(profile);
      this.renderNavbar(profile);
    }

    renderAvatar(profile) {
      const url = String(profile.avatar_url || '');
      const initials = String(profile.initials || 'U');
      if (!this.avatarPreview) return;

      renderOsAvatar(this.avatarPreview, url, initials);
    }

    renderNavbar(profile) {
      document.querySelectorAll('[data-os-profile-avatar]').forEach(target => {
        delete target.dataset.avatarUrl;
        renderOsAvatar(target, String(profile.avatar_url || ''), String(profile.initials || 'U'));
      });
      const menu = document.getElementById('usuarioMenu');
      if (!menu) return;

      const label = menu.querySelector('.drive-user-label');
      if (label) label.textContent = String(profile.alias || '@usuario');

      const current = menu.querySelector('.drive-user-avatar');
      if (!current) return;

      const url = String(profile.avatar_url || '');
      const initials = String(profile.initials || 'U');
      let replacement;

      if (url) {
        replacement = document.createElement('img');
        replacement.src = url;
        replacement.alt = 'Perfil';
        replacement.className = 'drive-user-avatar rounded-circle mr-2';
        replacement.width = 30;
        replacement.height = 30;
        replacement.style.objectFit = 'cover';
      } else {
        replacement = document.createElement('span');
        replacement.className = 'drive-user-avatar rounded-circle mr-2 d-inline-flex align-items-center justify-content-center';
        replacement.setAttribute('aria-hidden', 'true');
        replacement.style.cssText = 'width:30px;height:30px;min-width:30px;font-size:.75rem;font-weight:700;border:2px solid rgba(255,255,255,.85);background:rgba(255,255,255,.15);letter-spacing:.02em;';
        replacement.textContent = initials;
      }

      current.replaceWith(replacement);
    }

    async savePersonal() {
      try {
        const body = new FormData(this.form);
        body.set('action', 'update_personal');
        const data = await this.post(body);
        this.fill(data.profile || {});
        this.message(data.message || 'Perfil actualizado.', 'success');
      } catch (error) {
        this.message(error.message || 'No se pudo actualizar el perfil.', 'danger');
      }
    }

    async uploadAvatar() {
      const file = this.pictureInput?.files?.[0];
      if (!file) {
        this.message('Selecciona una imagen primero.', 'warning');
        return;
      }

      this.setAvatarBusy(true, 'Subiendo fotografía…');
      this.message('Subiendo fotografía…', 'info');

      try {
        const body = new FormData();
        body.set('action', 'upload_avatar');
        body.set('profilepicture', file);
        const data = await this.post(body);
        this.pictureInput.value = '';
        this.fill(data.profile || {});
        this.setUploadStatus('Fotografía actualizada correctamente.', 'text-success');
        this.message(data.message || 'Imagen actualizada.', 'success');
      } catch (error) {
        this.setUploadStatus('No se pudo actualizar la fotografía.', 'text-danger');
        this.message(error.message || 'No se pudo cambiar la imagen.', 'danger');
      } finally {
        this.setAvatarBusy(false);
      }
    }

    async removeAvatar() {
      this.setAvatarBusy(true, 'Quitando fotografía…');

      try {
        const body = new FormData();
        body.set('action', 'remove_avatar');
        const data = await this.post(body);
        this.fill(data.profile || {});
        this.setUploadStatus('Se usarán tus iniciales.', 'text-muted');
        this.message(data.message || 'Imagen eliminada.', 'success');
      } catch (error) {
        this.setUploadStatus('No se pudo quitar la fotografía.', 'text-danger');
        this.message(error.message || 'No se pudo eliminar la imagen.', 'danger');
      } finally {
        this.setAvatarBusy(false);
      }
    }

    setAvatarBusy(busy, statusText = '') {
      if (this.uploadButton) this.uploadButton.disabled = busy;
      if (this.removeButton) this.removeButton.disabled = busy;
      if (this.pictureInput) this.pictureInput.disabled = busy;
      this.uploadSpinner?.classList.toggle('d-none', !busy);
      this.uploadIcon?.classList.toggle('d-none', busy);
      if (this.uploadLabel) this.uploadLabel.textContent = busy ? 'Procesando…' : 'Cambiar imagen';
      if (busy && statusText) this.setUploadStatus(statusText, 'text-primary');
    }

    setUploadStatus(text, className) {
      if (!this.uploadStatus) return;
      this.uploadStatus.className = `small mt-2 ${className}`;
      this.uploadStatus.textContent = text;
    }

    async requestPasswordCode() {
      try {
        const body = new FormData();
        body.set('action', 'request_password_code');
        const data = await this.post(body);
        const target = document.getElementById('passwordCodeDestination');
        if (target) target.textContent = data.message || 'Datos listos para verificar.';
        this.message(data.message || 'Datos listos para verificar.', 'success');
      } catch (error) {
        this.message(error.message || 'No se pudo enviar el código.', 'danger');
      }
    }

    async changePassword() {
      const code = document.getElementById('profileVerificationCode')?.value || '';
      const password = document.getElementById('profileNewPassword')?.value || '';
      const confirmation = document.getElementById('profileConfirmPassword')?.value || '';

      try {
        if (String(code).trim() === '') {
          throw new Error('Escribe tu código postal registrado.');
        }

        const passwordLength = Array.from(password).length;
        if (passwordLength < 1 || passwordLength > 6) {
          throw new Error('La nueva contraseña debe tener de 1 a 6 caracteres.');
        }
        if (password !== confirmation) {
          throw new Error('La confirmación de contraseña no coincide.');
        }

        const body = new FormData();
        body.set('action', 'change_password');
        body.set('verification_code', code);
        body.set('new_password', password);
        body.set('confirm_password', confirmation);
        const data = await this.post(body);

        document.getElementById('profileVerificationCode').value = '';
        document.getElementById('profileNewPassword').value = '';
        document.getElementById('profileConfirmPassword').value = '';
        document.getElementById('passwordCodeDestination').textContent = '';
        this.message(data.message || 'Contraseña actualizada.', 'success');
      } catch (error) {
        this.message(error.message || 'No se pudo cambiar la contraseña.', 'danger');
      }
    }

    async post(body) {
      const response = await fetch('profile.php', {
        method: 'POST',
        headers: { 'X-Profile-CSRF': this.csrf },
        body,
        credentials: 'same-origin'
      });
      const data = await this.readJson(response);
      if (!response.ok || !data.ok) throw new Error(data.error || 'La operación no pudo completarse.');
      return data;
    }

    async readJson(response) {
      try {
        return await response.json();
      } catch (_) {
        return { ok: false, error: 'El servidor devolvió una respuesta inválida.' };
      }
    }

    message(text, type) {
      if (!this.alert) return;
      this.alert.className = `alert alert-${type}`;
      this.alert.textContent = text;
    }

    hideMessage() {
      if (!this.alert) return;
      this.alert.className = 'alert d-none';
      this.alert.textContent = '';
    }
  }

  window.addEventListener('DOMContentLoaded', () => new UserProfileModule());
})();
