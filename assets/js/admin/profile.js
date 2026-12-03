import { appUrl } from '../shared/app-url.js';
import { notify } from './notifications.js';

export function initProfile() {
    const modal = document.getElementById('profileModal');
    const trigger = document.getElementById('profileTrigger');
    const close = document.getElementById('btnCloseProfileModal');
    const openPassword = document.getElementById('btnOpenChangePassword');
    const passwordModal = document.getElementById('changePasswordModal');
    const closePassword = document.getElementById('btnCloseChangePassword');
    const passwordForm = document.getElementById('changePasswordForm');
    const passwordEndpoint = passwordForm?.dataset.endpoint || appUrl('api/user/admin/change-password.php');
    const passwordMessage = document.getElementById('changePasswordMessage');
    const passwordButton = document.getElementById('btnChangePassword');

    if (!modal || !trigger) return;

    function closeModal() {
        modal.classList.remove('show');
        modal.setAttribute('aria-hidden', 'true');
        if (!passwordModal?.classList.contains('show')) {
            document.body.classList.remove('profile-modal-open');
        }
    }

    function openModal() {
        modal.classList.add('show');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('profile-modal-open');
        close?.focus();
    }

    function openPasswordModal() {
        passwordModal?.classList.add('show');
        passwordModal?.setAttribute('aria-hidden', 'false');
        document.body.classList.add('profile-modal-open');
        document.getElementById('currentPassword')?.focus();
    }

    function closePasswordModal() {
        passwordModal?.classList.remove('show');
        passwordModal?.setAttribute('aria-hidden', 'true');
        if (!modal.classList.contains('show')) {
            document.body.classList.remove('profile-modal-open');
        }
        openPassword?.focus();
    }

    trigger.addEventListener('click', openModal);

    close?.addEventListener('click', closeModal);
    openPassword?.addEventListener('click', openPasswordModal);
    closePassword?.addEventListener('click', closePasswordModal);

    modal.addEventListener('click', event => {
        if (event.target === modal) closeModal();
    });

    passwordModal?.addEventListener('click', event => {
        if (event.target === passwordModal) closePasswordModal();
    });

    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        if (passwordModal?.classList.contains('show')) closePasswordModal();
        else if (modal.classList.contains('show')) closeModal();
    });

    passwordModal?.querySelectorAll('[data-password-toggle]').forEach(button => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.dataset.passwordToggle);
            const icon = button.querySelector('i');
            if (!input || !icon) return;

            const showPassword = input.type === 'password';
            input.type = showPassword ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(showPassword));
            button.setAttribute('aria-label', `${showPassword ? 'Sembunyikan' : 'Tampilkan'} ${input.labels?.[0]?.textContent.toLowerCase() ?? 'kata sandi'}`);
            button.title = showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi';
            icon.classList.toggle('fa-eye', !showPassword);
            icon.classList.toggle('fa-eye-slash', showPassword);
        });
    });

    passwordForm?.addEventListener('submit', async event => {
        event.preventDefault();
        if (!passwordForm.reportValidity()) return;

        const formData = new FormData(passwordForm);
        const newPassword = formData.get('new_password');
        if (newPassword !== formData.get('confirm_password')) {
            passwordMessage.textContent = 'Konfirmasi kata sandi baru tidak cocok.';
            passwordMessage.classList.remove('is-success');
            passwordMessage.classList.add('is-error');
            return;
        }

        passwordButton.disabled = true;
        passwordMessage.textContent = 'Menyimpan kata sandi...';
        passwordMessage.classList.remove('is-error', 'is-success');

        try {
            const response = await fetch(passwordEndpoint, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            });
            const result = await response.json();

            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Kata sandi tidak dapat diubah.');
            }

            passwordForm.reset();
            passwordModal.querySelectorAll('[data-password-toggle]').forEach(button => {
                const input = document.getElementById(button.dataset.passwordToggle);
                const icon = button.querySelector('i');
                if (input) input.type = 'password';
                button.setAttribute('aria-pressed', 'false');
                button.title = 'Tampilkan kata sandi';
                if (icon) {
                    icon.classList.add('fa-eye');
                    icon.classList.remove('fa-eye-slash');
                }
            });
            passwordMessage.textContent = result.message;
            passwordMessage.classList.add('is-success');
            notify('Kata sandi berhasil diubah', 'Kata sandi akun Anda berhasil diperbarui.', 'success');
        } catch (error) {
            passwordMessage.textContent = error.message || 'Terjadi kesalahan. Coba lagi.';
            passwordMessage.classList.add('is-error');
        } finally {
            passwordButton.disabled = false;
        }
    });
}