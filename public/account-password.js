const form = document.getElementById('account-form');
const password = form.elements.namedItem('password');
const rules = document.getElementById('account-password-rules');
const ruleItems = rules.querySelectorAll('[data-password-rule]');
const encoder = new TextEncoder();

function updateRequirements() {
    const value = password.value;
    const checks = {
        minLength: [...value].length >= Number(rules.dataset.minLength),
        mixedCase: /\p{Lu}/u.test(value) && /\p{Ll}/u.test(value),
        letters: /\p{L}/u.test(value),
        numbers: /\p{N}/u.test(value),
        symbols: /[\p{Z}\p{S}\p{P}]/u.test(value),
        maxBytes: encoder.encode(value).length <= Number(rules.dataset.maxBytes) && !value.includes('\0'),
    };

    for (const item of ruleItems) {
        const met = String(value !== '' && checks[item.dataset.passwordRule]);
        if (item.dataset.met === met) continue;

        item.dataset.met = met;
        item.querySelector('[data-password-marker]').textContent = met === 'true' ? '✓' : '○';
        item.querySelector('[data-password-status]').textContent = met === 'true' ? 'Cumplido' : 'Pendiente';
    }
}

for (const button of form.querySelectorAll('[data-password-toggle]')) {
    const input = document.getElementById(button.getAttribute('aria-controls'));
    button.addEventListener('click', () => {
        const revealed = input.type === 'password';
        input.type = revealed ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(revealed));
    });
    button.hidden = false;
}

password.addEventListener('input', updateRequirements);
password.addEventListener('change', updateRequirements);
window.addEventListener('pageshow', updateRequirements);
updateRequirements();
