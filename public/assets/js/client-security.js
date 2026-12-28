(() => {
    'use strict';

    document.querySelectorAll('[data-password-toggle]').forEach((button) => {
        const input = document.getElementById(button.dataset.passwordToggle);
        if (!(input instanceof HTMLInputElement)) {
            return;
        }

        button.hidden = false;
        button.addEventListener('click', () => {
            const afficher = input.type === 'password';
            input.type = afficher ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(afficher));
            button.setAttribute(
                'aria-label',
                `${afficher ? 'Masquer' : 'Afficher'} ${button.dataset.passwordLabel || 'le mot de passe'}`
            );
            button.textContent = afficher ? 'Masquer' : 'Afficher';
        });
    });

    const champ = document.querySelector('[data-password-strength-input]');
    const jauge = document.querySelector('[data-password-strength]');
    const libelle = document.querySelector('[data-password-strength-label]');
    if (!(champ instanceof HTMLInputElement) || !(jauge instanceof HTMLElement) || !(libelle instanceof HTMLElement)) {
        return;
    }

    const textes = ['Très faible', 'Faible', 'Moyen', 'Bon', 'Robuste'];
    const actualiserRobustesse = () => {
        const motDePasse = champ.value;
        if (motDePasse === '') {
            jauge.dataset.strength = '0';
            jauge.setAttribute('aria-valuenow', '0');
            jauge.firstElementChild.style.width = '0%';
            libelle.textContent = 'Robustesse du mot de passe';
            return;
        }

        const categories = [
            /[a-z]/.test(motDePasse),
            /[A-Z]/.test(motDePasse),
            /[0-9]/.test(motDePasse),
            /[^A-Za-z0-9]/.test(motDePasse),
        ].filter(Boolean).length;
        let score = 1;
        if (motDePasse.length >= 8) score++;
        if (motDePasse.length >= 12) score++;
        if (categories >= 3) score++;
        score = Math.min(score, 4);

        jauge.dataset.strength = String(score);
        jauge.setAttribute('aria-valuenow', String(score));
        jauge.firstElementChild.style.width = `${score * 25}%`;
        libelle.textContent = `Robustesse : ${textes[score]}`;
    };

    champ.addEventListener('input', actualiserRobustesse);
    actualiserRobustesse();
})();
