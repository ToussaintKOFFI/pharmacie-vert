(() => {
    const dialog = document.querySelector('[data-achat-modal]');
    const content = dialog?.querySelector('[data-achat-content]');
    const status = dialog?.querySelector('[data-achat-status]');
    const backButton = dialog?.querySelector('[data-achat-back]');
    if (!dialog || !content || !status) return;

    const basePath = new URL(dialog.dataset.achatBase || '/', window.location.href).pathname.replace(/\/$/, '');
    const cssLoaded = new Set(Array.from(document.querySelectorAll('link[rel="stylesheet"]'), (link) => link.href));
    let returnFocus = null;
    let routeStack = [];
    let loading = false;

    const normaliserLieu = (valeur) => (valeur || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toLocaleLowerCase('fr');

    const initialiserAdressesCheckout = (racine) => {
        racine.querySelectorAll('.checkout-form').forEach((form) => {
            const choix = Array.from(form.querySelectorAll('[data-checkout-address-choice]'));
            const nouvelleAdresse = form.querySelector('[data-nouvelle-adresse]');
            if (!choix.length || !nouvelleAdresse) return;
            const synchroniser = () => {
                const selection = choix.find((radio) => radio.checked);
                const estNouvelle = !selection || selection.value === 'nouvelle';
                nouvelleAdresse.hidden = !estNouvelle;
                const nomContact = form.elements.namedItem('nom');
                const telephoneContact = form.elements.namedItem('telephone');
                if (selection?.dataset.nom !== undefined && nomContact) {
                    nomContact.value = selection.dataset.nom;
                    nomContact.readOnly = !estNouvelle;
                }
                if (selection?.dataset.telephone !== undefined && telephoneContact) {
                    telephoneContact.value = selection.dataset.telephone;
                    telephoneContact.readOnly = !estNouvelle;
                }
                nouvelleAdresse.querySelectorAll('input,select,textarea').forEach((champ) => {
                    champ.disabled = !estNouvelle;
                    if (champ.matches('[required]')) champ.required = estNouvelle;
                });
                const listeZones = form.querySelector('[data-checkout-zone]');
                if (listeZones && selection?.value === 'nouvelle') listeZones.value = '';
                if (listeZones && selection && !estNouvelle) {
                    listeZones.value = '';
                    const pays = normaliserLieu(selection.dataset.pays);
                    const ville = normaliserLieu(selection.dataset.ville);
                    const commune = normaliserLieu(selection.dataset.commune);
                    const quartier = normaliserLieu(selection.dataset.quartier);
                    const correspondances = Array.from(listeZones.options).filter((option) => {
                        if (!option.value) return false;
                        const paysZone = normaliserLieu(option.dataset.pays);
                        const villeZone = normaliserLieu(option.dataset.ville);
                        const communeZone = normaliserLieu(option.dataset.commune);
                        const quartierZone = normaliserLieu(option.dataset.quartier);
                        return (!paysZone || paysZone === pays)
                            && (!villeZone || villeZone === ville)
                            && (!communeZone || communeZone === commune)
                            && (!quartierZone || quartierZone === quartier);
                    });
                    const precision = (option) => ['pays', 'ville', 'commune', 'quartier']
                        .reduce((score, cle) => score + (normaliserLieu(option.dataset[cle]) ? 1 : 0), 0);
                    correspondances.sort((a, b) => precision(b) - precision(a));
                    const correspondance = correspondances[0];
                    if (correspondance) listeZones.value = correspondance.value;
                }
            };
            choix.forEach((radio) => radio.addEventListener('change', synchroniser));
            synchroniser();
        });
    };
    initialiserAdressesCheckout(document);

    const routeKind = (url) => {
        const pathname = new URL(url, window.location.href).pathname.replace(/\/+$/, '') || '/';
        if (pathname.endsWith('/panier') || /\/panier\/(?:modifier|retirer|livres\/modifier|livres\/retirer)$/.test(pathname)) return 'cart';
        if (/\/commande\/paiement\/[^/]+(?:\/coupon)?$/.test(pathname)
            || /\/paiement-livre\/[^/]+$/.test(pathname)) return 'payment';
        if (pathname.includes('/commande/') || pathname.includes('/commande-livre')) return 'delivery';
        return null;
    };

    const setStage = (kind) => {
        const active = kind === 'cart' ? 1 : kind === 'payment' ? 3 : 2;
        dialog.querySelectorAll('[data-achat-step]').forEach((item) => {
            const step = Number(item.dataset.achatStep);
            item.classList.toggle('is-complete', step < active);
            if (step === active) item.setAttribute('aria-current', 'step');
            else item.removeAttribute('aria-current');
        });
    };

    const synchroniserRetour = () => {
        if (backButton) backButton.hidden = routeStack.length < 2;
    };

    const chargerStyles = (doc) => {
        doc.querySelectorAll('link[rel="stylesheet"][href]').forEach((source) => {
            const url = new URL(source.href, window.location.href);
            if (url.origin !== window.location.origin || !url.pathname.includes('/assets/css/')) return;
            if (cssLoaded.has(url.href)) return;
            const feuille = document.createElement('link');
            feuille.rel = 'stylesheet';
            feuille.href = url.href;
            feuille.dataset.achatModalStyle = 'true';
            document.head.append(feuille);
            cssLoaded.add(url.href);
        });
    };

    const initialiserImagesPanier = (racine) => {
        racine.querySelectorAll('[data-cart-image]').forEach((image) => {
            image.loading = 'eager';
            image.addEventListener('error', () => {
                image.hidden = true;
                const remplacement = image.parentElement?.querySelector('[data-cart-image-fallback]');
                if (remplacement) remplacement.hidden = false;
            }, { once: true });
            if (image.complete && image.naturalWidth === 0) image.dispatchEvent(new Event('error'));
        });
    };

    const chargerScript = (source) => new Promise((resolve) => {
        const script = document.createElement('script');
        script.src = source;
        script.onload = resolve;
        script.onerror = resolve;
        document.body.append(script);
    });

    const initialiserContenu = async (url) => {
        const path = new URL(url, window.location.href).pathname;
        if (path.endsWith('/panier')) await chargerScript(dialog.dataset.achatPanierJs);
        if (path.includes('/commande-livre')) await chargerScript(dialog.dataset.achatLivresJs);
    };

    const afficherErreur = (message) => {
        content.innerHTML = `<section class="achat-modal__error" role="alert"><strong>Cette étape n’a pas pu être chargée.</strong><span></span><button type="button" data-achat-retry>Réessayer</button></section>`;
        content.querySelector('.achat-modal__error span').textContent = message;
        content.querySelector('[data-achat-retry]').addEventListener('click', () => naviguer(routeStack.at(-1) || `${basePath}/panier`, false));
        content.removeAttribute('aria-busy');
        status.textContent = 'Erreur lors du chargement de cette étape.';
    };

    const naviguer = async (url, pousser = true) => {
        if (loading) return;
        const cible = new URL(url, window.location.href);
        if (cible.origin !== window.location.origin || !routeKind(cible.href)) {
            window.location.assign(cible.href);
            return;
        }
        loading = true;
        content.setAttribute('aria-busy', 'true');
        content.innerHTML = '<div class="achat-modal__loading"><span class="achat-modal__spinner" aria-hidden="true"></span><span>Préparation de votre commande…</span></div>';
        status.textContent = 'Chargement de l’étape de commande.';
        try {
            const response = await fetch(cible.href, {
                credentials: 'same-origin',
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const finalUrl = new URL(response.url || cible.href, window.location.href);
            const html = await response.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const main = doc.querySelector('main#contenu, main');
            if (!main || finalUrl.origin !== window.location.origin) {
                throw new Error('La réponse du serveur n’est pas une page de commande valide.');
            }
            chargerStyles(doc);
            const contenuImporte = document.importNode(main, true);
            contenuImporte.removeAttribute('id');
            if (new URL(finalUrl.href).pathname.endsWith('/panier')) initialiserImagesPanier(contenuImporte);
            content.replaceChildren(contenuImporte);
            content.removeAttribute('aria-busy');
            if (pousser) routeStack.push(finalUrl.href);
            else if (routeStack.length) routeStack[routeStack.length - 1] = finalUrl.href;
            synchroniserRetour();
            setStage(routeKind(finalUrl.href));
            const heading = content.querySelector('h1');
            status.textContent = heading?.textContent.trim() || 'Étape de commande chargée.';
            initialiserAdressesCheckout(content);
            await initialiserContenu(finalUrl.href);
            content.focus({ preventScroll: true });
            content.scrollTop = 0;
        } catch (error) {
            afficherErreur(error instanceof Error ? error.message : 'Vérifiez votre connexion puis réessayez.');
        } finally {
            loading = false;
        }
    };

    const ouvrir = (url, element) => {
        returnFocus = element || document.activeElement;
        routeStack = [];
        if (!dialog.open) dialog.showModal();
        if (backButton) backButton.hidden = true;
        naviguer(url, true);
    };

    document.addEventListener('click', (event) => {
        const cart = event.target.closest('[data-achat-modal-trigger]');
        if (cart) {
            event.preventDefault();
            ouvrir(cart.href, cart);
            return;
        }
        const lien = event.target.closest('a[href]');
        if (lien && routeKind(lien.href)) {
            event.preventDefault();
            if (dialog.open && content.contains(lien)) naviguer(lien.href);
            else if (!dialog.open) ouvrir(lien.href, lien);
            return;
        }
        if (!dialog.open) return;
        const fermer = event.target.closest('[data-achat-close]');
        if (fermer) {
            dialog.close();
            return;
        }
        if (event.target.closest('[data-achat-back]')) {
            if (routeStack.length > 1 && !loading) {
                routeStack.pop();
                naviguer(routeStack[routeStack.length - 1], false);
            }
            return;
        }
    });

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });

    dialog.addEventListener('submit', (event) => {
        const form = event.target;
        if (!form.matches('form') || !content.contains(form)) return;
        const action = form.action || window.location.href;
        if (/\/wave(?:\/|$)/i.test(new URL(action, window.location.href).pathname)) return;
        if (!routeKind(action)) return;
        event.preventDefault();
        const submitter = event.submitter;
        const body = submitter ? new FormData(form, submitter) : new FormData(form);
        loading = true;
        content.setAttribute('aria-busy', 'true');
        if (submitter) submitter.disabled = true;
        status.textContent = 'Enregistrement de vos informations.';
        fetch(action, {
            method: (form.method || 'get').toUpperCase(),
            body: (form.method || 'get').toUpperCase() === 'GET' ? undefined : body,
            credentials: 'same-origin',
            headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
        }).then(async (response) => {
            const url = response.url || action;
            const html = await response.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const main = doc.querySelector('main#contenu, main');
            if (!main || new URL(url, window.location.href).origin !== window.location.origin) {
                throw new Error('Le serveur n’a pas renvoyé l’étape attendue.');
            }
            chargerStyles(doc);
            const contenuImporte = document.importNode(main, true);
            contenuImporte.removeAttribute('id');
            if (new URL(url, window.location.href).pathname.endsWith('/panier')) initialiserImagesPanier(contenuImporte);
            content.replaceChildren(contenuImporte);
            content.removeAttribute('aria-busy');
            routeStack.push(url);
            synchroniserRetour();
            setStage(routeKind(url));
            const heading = content.querySelector('h1');
            status.textContent = heading?.textContent.trim() || 'Étape de commande mise à jour.';
            initialiserAdressesCheckout(content);
            content.focus({ preventScroll: true });
            content.scrollTop = 0;
            return initialiserContenu(url);
        }).catch((error) => afficherErreur(error instanceof Error ? error.message : 'Vérifiez les champs et réessayez.'))
            .finally(() => {
                loading = false;
                if (submitter?.isConnected) submitter.disabled = false;
            });
    });

    dialog.addEventListener('close', () => {
        content.replaceChildren();
        routeStack = [];
        synchroniserRetour();
        if (returnFocus?.isConnected) returnFocus.focus({ preventScroll: true });
        returnFocus = null;
    });

    if (routeKind(window.location.href)) ouvrir(window.location.href, null);
})();
