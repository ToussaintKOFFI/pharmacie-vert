(() => {
    'use strict';

    const contenu = document.querySelector('.client-dashboard-content');
    const navigation = document.querySelector('.client-dashboard-nav');
    const tableauDeBord = document.querySelector('.client-dashboard-shell');
    if (!(contenu instanceof HTMLElement) || !(navigation instanceof HTMLElement)
        || !(tableauDeBord instanceof HTMLElement)) {
        return;
    }

    document.querySelectorAll('img[data-profile-image]').forEach((image) => {
        if (!(image instanceof HTMLImageElement)) return;
        const afficherInitiale = () => {
            image.classList.add('is-failed');
            image.nextElementSibling?.classList.add('is-visible');
        };
        image.addEventListener('error', afficherInitiale, { once: true });
        if (image.complete && image.naturalWidth === 0) afficherInitiale();
    });

    const titre = contenu.querySelector('.client-dashboard-heading h1');
    const description = contenu.querySelector('.client-dashboard-heading>div>p:last-child');
    const titreInitial = titre?.textContent?.trim() || 'Tableau de bord';
    const descriptionInitiale = description?.textContent?.trim() || '';
    const descriptions = {
        'mes-commandes': 'Consultez le suivi et les documents de vos commandes.',
        'mes-formations': 'Retrouvez les formations auxquelles vous êtes inscrit.',
        'mes-rendez-vous': 'Consultez vos rendez-vous et vos inscriptions.',
        'mon-profil': 'Gérez vos informations personnelles.',
        'securite-et-connexion': 'Gérez vos moyens de connexion et la sécurité de votre compte.',
        'mes-avis': 'Retrouvez les avis déposés sur vos achats.',
    };

    const defilerVersDashboard = () => {
        if (window.matchMedia('(max-width: 760px)').matches) {
            const hauteurEntete = document.querySelector('.site-header')?.getBoundingClientRect().height || 0;
            const position = window.scrollY + tableauDeBord.getBoundingClientRect().top - hauteurEntete - 12;
            window.scrollTo({ top: Math.max(0, position), behavior: 'smooth' });
            return;
        }
        tableauDeBord.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    const restaurerContenu = () => {
        contenu.querySelectorAll('[data-dashboard-view-hidden]').forEach((element) => {
            element.hidden = false;
            delete element.dataset.dashboardViewHidden;
        });
    };

    const actualiserNavigation = (identifiant) => {
        navigation.querySelectorAll('a[href^="#"]').forEach((lien) => {
            const actif = lien.hash === `#${identifiant}`;
            lien.classList.toggle('is-active', actif);
            if (actif) {
                lien.setAttribute('aria-current', 'page');
            } else {
                lien.removeAttribute('aria-current');
            }
        });
        navigation.querySelector('.is-active')?.scrollIntoView({
            behavior: 'smooth',
            block: 'nearest',
            inline: 'nearest',
        });
    };

    const afficherVue = (identifiant, defiler = false) => {
        restaurerContenu();
        actualiserNavigation(identifiant);

        if (identifiant === 'client-dashboard') {
            if (titre) titre.textContent = titreInitial;
            if (description) description.textContent = descriptionInitiale;
            if (defiler) defilerVersDashboard();
            return;
        }

        const cible = document.getElementById(identifiant);
        if (!(cible instanceof HTMLElement) || !contenu.contains(cible)) {
            return;
        }

        let element = cible;
        while (element !== contenu) {
            const parent = element.parentElement;
            if (!parent) break;

            Array.from(parent.children).forEach((voisin) => {
                if (voisin === element
                    || voisin.contains(cible)
                    || (parent === contenu && voisin.matches('.client-dashboard-heading, .client-dashboard-feedback, #mon-profil'))) {
                    return;
                }
                voisin.hidden = true;
                voisin.dataset.dashboardViewHidden = 'true';
            });
            element = parent;
        }

        const lienMenu = Array.from(navigation.querySelectorAll('a[href^="#"]'))
            .find((lien) => lien.hash === `#${identifiant}`);
        const titreVue = lienMenu?.textContent?.trim() || cible.querySelector('h2')?.textContent?.trim();
        if (titre && titreVue) titre.textContent = titreVue;
        if (description) description.textContent = descriptions[identifiant] || '';
        if (defiler) defilerVersDashboard();
    };

    document.querySelectorAll('a[href^="#"]').forEach((lien) => {
        const identifiant = lien.hash.slice(1);
        const cible = document.getElementById(identifiant);
        if (!identifiant || !(cible instanceof HTMLElement) || !contenu.contains(cible)) {
            return;
        }

        lien.addEventListener('click', (evenement) => {
            evenement.preventDefault();
            if (window.location.hash !== `#${identifiant}`) {
                window.history.pushState(null, '', `#${identifiant}`);
            }
            afficherVue(identifiant, true);
        });
    });

    const afficherDepuisUrl = () => {
        const identifiant = window.location.hash.slice(1) || 'client-dashboard';
        afficherVue(identifiant, window.location.hash !== '');
    };

    window.addEventListener('popstate', afficherDepuisUrl);
    window.addEventListener('hashchange', afficherDepuisUrl);
    afficherDepuisUrl();
})();
