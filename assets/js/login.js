/**
 * Premium login page behavior: show/hide password, inline validation,
 * and a submit-loading state. The server remains the authority — this
 * only improves UX, it never replaces backend validation.
 */
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('loginForm');
    if (!form) return;

    const toggleBtn = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');
    if (toggleBtn && passwordInput) {
        toggleBtn.addEventListener('click', function () {
            const isHidden = passwordInput.type === 'password';
            passwordInput.type = isHidden ? 'text' : 'password';
            toggleBtn.querySelector('i').className = isHidden ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
            toggleBtn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        });
    }

    const fields = {
        username: document.getElementById('username'),
        password: passwordInput,
    };

    function validateField(field) {
        const valid = field.value.trim() !== '';
        field.classList.toggle('is-invalid', !valid);
        field.classList.toggle('is-valid', valid);
        return valid;
    }

    Object.values(fields).forEach(field => {
        if (!field) return;
        field.addEventListener('blur', () => validateField(field));
        field.addEventListener('input', () => {
            if (field.classList.contains('is-invalid')) validateField(field);
        });
    });

    form.addEventListener('submit', function (ev) {
        const allValid = Object.values(fields).every(f => !f || validateField(f));
        if (!allValid) {
            ev.preventDefault();
            return;
        }
        const btn = document.getElementById('submitBtn');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span> Logging in...';
        }
    });
});
