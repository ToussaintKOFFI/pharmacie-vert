(() => {
    const champs = {
        nom_destinataire: ['nom_destinataire', 'nom'],
        telephone: ['telephone'],
        pays: ['pays'],
        ville: ['ville'],
        commune: ['commune'],
        quartier: ['quartier'],
        adresse: ['adresse', 'adresse_complete'],
        code_postal: ['code_postal'],
        latitude: ['latitude'],
        longitude: ['longitude'],
        google_place_id: ['google_place_id'],
    };

    document.addEventListener('click', (event) => {
        const bouton = event.target.closest('[data-utiliser-position]');
        if (!bouton) return;
        const form = bouton.closest('form');
        if (!form || !navigator.geolocation) {
            const retour = form?.querySelector('[data-position-feedback]');
            if (retour) retour.textContent = 'La géolocalisation n’est pas disponible dans ce navigateur.';
            return;
        }
        const retour = form.querySelector('[data-position-feedback]');
        const contenuOriginal = bouton.innerHTML;
        const lienCarte = form.querySelector('[data-position-map]');
        const ouvrirCarte = (latitude, longitude, url = '') => {
            if (!lienCarte) return;
            lienCarte.href = url || `https://www.google.com/maps?q=${encodeURIComponent(`${latitude},${longitude}`)}`;
            lienCarte.hidden = false;
        };
        bouton.disabled = true;
        bouton.textContent = 'Recherche de la position…';
        if (retour) {
            retour.textContent = 'Autorisez la position pour préremplir votre adresse. Aucune position n’est demandée sans cette action.';
            retour.setAttribute('role', 'status');
        }
        navigator.geolocation.getCurrentPosition(async (position) => {
            const lat = position.coords.latitude;
            const lng = position.coords.longitude;
            const payload = new FormData();
            const csrf = form.querySelector('[name="_jeton_csrf"]')?.value || '';
            payload.set('_jeton_csrf', csrf);
            payload.set('latitude', String(lat));
            payload.set('longitude', String(lng));
            try {
                const reponse = await fetch(bouton.dataset.geocodageUrl, {
                    method: 'POST',
                    body: payload,
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const donnees = await reponse.json();
                const champsAdresse = donnees.adresse || {};
                Object.entries(champs).forEach(([cle, noms]) => {
                    const cleResultat = cle === 'adresse'
                        ? (champsAdresse.adresse_complete ? 'adresse_complete' : cle)
                        : cle;
                    const valeur = cle === 'latitude' ? lat
                        : cle === 'longitude' ? lng
                            : champsAdresse[cleResultat];
                    if (valeur === undefined || valeur === null || valeur === '') return;
                    const champ = noms.map((nom) => form.elements.namedItem(nom)).find(Boolean);
                    if (champ) champ.value = String(valeur);
                });
                if (retour) {
                    retour.textContent = donnees.succes
                        ? `Adresse retrouvée${champsAdresse.ville ? ` à ${champsAdresse.ville}` : ''}. Vérifiez-la avant de continuer.`
                        : `${donnees.erreur || 'La position est mémorisée.'} Saisissez ou vérifiez les informations manuellement.`;
                }
                ouvrirCarte(lat, lng, champsAdresse.google_maps_url || '');
            } catch {
                if (retour) retour.textContent = 'Position mémorisée. Le service d’adresse est indisponible; complétez les champs manuellement.';
                const latChamp = form.elements.namedItem('latitude');
                const lngChamp = form.elements.namedItem('longitude');
                if (latChamp) latChamp.value = String(lat);
                if (lngChamp) lngChamp.value = String(lng);
                ouvrirCarte(lat, lng);
            } finally {
                bouton.disabled = false;
                bouton.innerHTML = contenuOriginal;
            }
        }, (erreur) => {
            if (retour) retour.textContent = erreur.code === 1
                ? 'Le navigateur a refusé l’accès à votre position. Autorisez la localisation pour ce site dans les paramètres du navigateur, puis réessayez.'
                : 'Position indisponible. Vérifiez les réglages de localisation puis réessayez.';
            bouton.disabled = false;
            bouton.innerHTML = contenuOriginal;
        }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 });
    });
})();
