export function initLogin() {
    const password = document.getElementById('password');
    const toggle = document.getElementById('togglePassword');

    if (!password || !toggle) return;

    toggle.addEventListener('click', () => {
        const isPassword = password.type === 'password';

        password.type = isPassword ? 'text' : 'password';

        toggle.classList.toggle('fa-eye', !isPassword);
        toggle.classList.toggle('fa-eye-slash', isPassword);
    });
}

const form = document.getElementById('loginForm');

if (form) {
    const errorBox = document.getElementById('login-error');
    const errorMessage = errorBox?.querySelector('span');

    form.addEventListener('submit', function (event) {
        const usernameId = form
            .querySelector('[name="username_id"]')
            .value.trim();

        const password = form
            .querySelector('[name="password"]')
            .value;
    });

    form.addEventListener('input', () => {
        if (errorBox) errorBox.style.display = 'none';
    });
}