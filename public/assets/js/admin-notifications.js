(() => {
    'use strict';

    const root = document.querySelector('[data-admin-notifications]');
    const toastStack = document.querySelector('[data-admin-toast-stack]');
    if (!root || !toastStack) return;

    const countNode = root.querySelector('[data-notification-count]');
    const listNode = root.querySelector('[data-notification-list]');
    const actionUrl = root.dataset.actionUrl;
    const settingsUrl = root.dataset.settingsUrl;
    const csrf = root.dataset.csrf || '';
    const seen = new Set();
    let cursor = Number.parseInt(root.dataset.cursor || '0', 10) || 0;
    let delay = 8000;
    let timer = null;
    let soundQueue = [];
    let soundPlaying = false;
    let polling = false;

    const categories = {
        commandes: 'bag-check',
        stocks: 'box-seam',
        paiements: 'credit-card',
        academie: 'mortarboard',
        messages: 'chat-dots',
        newsletter: 'envelope-paper',
        securite: 'shield-lock',
    };

    const secureAdminUrl = (value) => {
        try {
            const url = new URL(value || '/admin', window.location.origin);
            const adminPath = new URL(root.dataset.adminBase || '/admin', window.location.origin).pathname.replace(/\/$/, '');
            const prefix = adminPath.endsWith('/admin') ? adminPath.slice(0, -6) : '';
            let path = url.pathname;
            if (path.startsWith('/admin/')) path = prefix + path;
            const allowed = path === adminPath || path.startsWith(`${adminPath}/`);
            return url.origin === window.location.origin && allowed ? `${path}${url.search}${url.hash}` : adminPath;
        } catch (_) {
            return root.dataset.adminBase || '/admin';
        }
    };

    const setCount = (count) => {
        const value = Math.max(0, Number.parseInt(count, 10) || 0);
        if (countNode) {
            countNode.textContent = value > 99 ? '99+' : String(value);
            countNode.hidden = value === 0;
        }
        root.querySelector('summary')?.setAttribute('aria-label', `Notifications, ${value} non lue${value === 1 ? '' : 's'}`);
        const headingCount = root.querySelector('[data-notification-heading-count]');
        if (headingCount) headingCount.textContent = `${value} non lue${value === 1 ? '' : 's'}`;
    };

    const selectedSound = (notification) => {
        const type = notification.type || notification.donnees?.type || '';
        if (notification.categorie === 'commandes') return 'commande';
        if (type === 'rupture_stock' || notification.priorite === 'urgente') return 'alerte';
        if (notification.categorie === 'paiements') return type.includes('confirme') ? 'paiement' : 'important';
        if (notification.categorie === 'messages') return 'message';
        return 'important';
    };

    const notificationDetails = (item) => {
        const data = item.donnees || {};
        if (item.categorie === 'commandes') {
            return [data.numero, data.client, data.montant ? `${data.montant} ${data.devise || 'XOF'}` : '', data.statut]
                .filter(Boolean).join(' · ');
        }
        if (item.categorie === 'stocks') {
            return [data.reference, `Stock : ${data.quantite ?? 0}`, `Seuil : ${data.seuil ?? 0}`].filter(Boolean).join(' · ');
        }
        if (item.categorie === 'paiements') {
            const amount = Number(data.montant);
            return [data.numero, Number.isFinite(amount) && amount > 0 ? `${amount.toLocaleString('fr-FR')} ${data.devise || 'XOF'}` : ''].filter(Boolean).join(' · ');
        }
        if (item.categorie === 'academie') return [data.formation, data.evaluation, data.apprenant, data.evenement].filter(Boolean).join(' · ');
        if (item.categorie === 'messages') return [data.reference, data.sujet, data.nom].filter(Boolean).join(' · ');
        if (item.categorie === 'securite') return data.evenement || '';
        return '';
    };

    const secureProductImage = (value) => {
        if (typeof value !== 'string' || value.length > 500) return null;
        try {
            const adminPath = new URL(root.dataset.adminBase || '/admin', window.location.origin).pathname.replace(/\/$/, '');
            const prefix = adminPath.endsWith('/admin') ? adminPath.slice(0, -6) : '';
            const url = new URL(value, window.location.origin);
            if (url.origin !== window.location.origin) return null;
            let path = url.pathname;
            if (path.startsWith('/uploads/produits/')) path = prefix + path;
            return path.startsWith(`${prefix}/uploads/produits/`) ? `${path}${url.search}` : null;
        } catch (_) {
            return null;
        }
    };

    const playNextSound = () => {
        if (soundPlaying || soundQueue.length === 0) return;
        soundPlaying = true;
        const {name, volume} = soundQueue.shift();
        const audio = new Audio(`${root.dataset.audioBase}/${name}.wav`);
        audio.volume = Math.max(0, Math.min(1, volume / 100));
        const finish = () => {
            soundPlaying = false;
            playNextSound();
        };
        audio.addEventListener('ended', finish, {once: true});
        audio.addEventListener('error', () => {
            soundPlaying = false;
            soundQueue = [];
            status('Le fichier sonore est indisponible. Les notifications visuelles restent actives.');
        }, {once: true});
        audio.play().catch(() => {
            soundPlaying = false;
            soundQueue = [];
            status('Le navigateur bloque le son. Utilisez « Activer les notifications sonores » puis réessayez.');
        });
    };

    const queueSound = (name, volume = Number.parseInt(root.dataset.volume || '70', 10)) => {
        soundQueue.push({name, volume});
        playNextSound();
    };

    const status = (message) => {
        const node = document.querySelector('[data-notification-settings-status]');
        if (node) node.textContent = message;
    };

    const postForm = async (url, formData) => {
        const response = await fetch(url, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        return response.json();
    };

    const action = async (id, actionName) => {
        const data = new FormData();
        data.set('_jeton_csrf', csrf);
        data.set('id', String(id));
        data.set('action', actionName);
        return postForm(actionUrl, data);
    };

    const createMenuItem = (item) => {
        const article = document.createElement('article');
        article.className = `admin-notification-item-row${item.priorite === 'urgente' ? ' is-urgent' : ''}`;
        article.dataset.notificationId = String(item.id);
        const link = document.createElement('a');
        link.href = secureAdminUrl(item.url_interne);
        const icon = document.createElement('i');
        icon.className = `bi bi-${categories[item.categorie] || 'bell'}`;
        icon.setAttribute('aria-hidden', 'true');
        const copy = document.createElement('span');
        const title = document.createElement('strong');
        title.textContent = item.titre || 'Notification';
        const message = document.createElement('span');
        message.textContent = item.message || '';
        const time = document.createElement('small');
        time.textContent = item.created_at || '';
        copy.append(title, message, time);
        link.append(icon, copy);
        article.append(link);

        const markRead = document.createElement('button');
        markRead.type = 'button';
        markRead.textContent = 'Marquer comme lue';
        markRead.addEventListener('click', async () => {
            try {
                const result = await action(item.id, 'lire');
                article.remove();
                setCount(result.non_lues);
            } catch (_) {
                status('Cette notification n’a pas pu être mise à jour. Réessayez.');
            }
        });
        article.append(markRead);
        return article;
    };

    const showToast = (item, preview = false) => {
        const toast = document.createElement('article');
        toast.className = `admin-toast priority-${item.priorite || 'ordinaire'}`;
        toast.setAttribute('role', 'status');
        const icon = document.createElement('span');
        icon.className = 'admin-toast-icon';
        const image = secureProductImage(item.donnees?.image);
        if (image) {
            const productImage = document.createElement('img');
            productImage.src = image;
            productImage.alt = item.donnees?.produit || '';
            icon.append(productImage);
        } else {
            icon.innerHTML = `<i class="bi bi-${categories[item.categorie] || 'bell'}" aria-hidden="true"></i>`;
        }
        const copy = document.createElement('div');
        copy.className = 'admin-toast-copy';
        const title = document.createElement('strong');
        title.textContent = item.titre || 'Notification';
        const message = document.createElement('span');
        message.textContent = item.message || '';
        const time = document.createElement('time');
        time.textContent = item.created_at || 'À l’instant';
        copy.append(title, message, time);
        const details = notificationDetails(item);
        if (details) {
            const summary = document.createElement('small');
            summary.className = 'admin-toast-details';
            summary.textContent = details;
            copy.append(summary);
        }
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'admin-toast-close';
        close.setAttribute('aria-label', 'Fermer la notification');
        close.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
        toast.append(icon, copy);
        const href = secureAdminUrl(item.url_interne);
        if (!preview && href !== '/admin') {
            const link = document.createElement('a');
            link.href = href;
            link.className = 'admin-toast-action';
            link.textContent = 'Voir les détails';
            toast.append(link);
        }
        toast.append(close);
        toastStack.prepend(toast);
        while (toastStack.children.length > 5) toastStack.lastElementChild?.remove();
        root.classList.add('has-new-notification');
        window.clearTimeout(root._notificationPulseTimer);
        root._notificationPulseTimer = window.setTimeout(() => root.classList.remove('has-new-notification'), 1800);
        const dismiss = () => {
            if (window.gsap) {
                window.gsap.to(toast, {x: 36, opacity: 0, duration: 0.2, onComplete: () => toast.remove()});
            } else {
                toast.classList.add('is-leaving');
                window.setTimeout(() => toast.remove(), 220);
            }
        };
        let remaining = 7500;
        let started = Date.now();
        let timeout = window.setTimeout(dismiss, remaining);
        const pause = () => {
            window.clearTimeout(timeout);
            remaining -= Date.now() - started;
        };
        const resume = () => {
            started = Date.now();
            timeout = window.setTimeout(dismiss, Math.max(1000, remaining));
        };
        toast.addEventListener('mouseenter', pause);
        toast.addEventListener('focusin', pause);
        toast.addEventListener('mouseleave', resume);
        toast.addEventListener('focusout', resume);
        close.addEventListener('click', dismiss);
        if (window.gsap) window.gsap.fromTo(toast, {x: 36, opacity: 0}, {x: 0, opacity: 1, duration: 0.32, ease: 'power2.out'});
    };

    const receive = (item) => {
        if (!item || seen.has(String(item.id))) return;
        seen.add(String(item.id));
        if (Number(item.id) > cursor) cursor = Number(item.id);
        if (listNode) {
            const empty = listNode.querySelector('p');
            if (empty) empty.remove();
            listNode.prepend(createMenuItem(item));
        }
        if (root.dataset.active !== '1') return;
        showToast(item);
        if (root.dataset.sounds === '1') queueSound(selectedSound(item));
        if (root.dataset.natives === '1' && 'Notification' in window && Notification.permission === 'granted') {
            const nativeNotification = new Notification('La Pharmacie Verte', {
                body: `${item.titre}: ${item.message}`,
                tag: `pv-${item.id}`,
                renotify: false,
            });
            nativeNotification.onclick = () => {
                window.focus();
                window.location.assign(secureAdminUrl(item.url_interne));
                nativeNotification.close();
            };
        }
    };

    const poll = async () => {
        if (polling) return;
        polling = true;
        window.clearTimeout(timer);
        try {
            const url = new URL(root.dataset.fluxUrl, window.location.origin);
            url.searchParams.set('apres', String(cursor));
            const response = await fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const data = await response.json();
            (Array.isArray(data.notifications) ? data.notifications : []).forEach(receive);
            setCount(data.non_lues);
            root.dataset.cursor = String(cursor);
            delay = document.hidden ? 30000 : 8000;
        } catch (_) {
            delay = Math.min(Math.max(delay * 2, 8000), 60000);
        } finally {
            polling = false;
            timer = window.setTimeout(poll, document.hidden ? Math.max(30000, delay) : delay);
        }
    };

    const saveSettings = async () => {
        const form = document.querySelector('[data-notification-settings-form]');
        if (!form) throw new Error('Formulaire de préférences introuvable.');
        const data = new FormData(form);
        data.set('_jeton_csrf', csrf);
        await postForm(settingsUrl, data);
        root.dataset.active = form.elements.namedItem('actif')?.checked ? '1' : '0';
        root.dataset.sounds = form.elements.namedItem('sons')?.checked ? '1' : '0';
        root.dataset.volume = form.elements.namedItem('volume')?.value || '70';
        root.dataset.natives = form.elements.namedItem('natives')?.checked ? '1' : '0';
    };

    document.querySelector('[data-notification-enable-sound]')?.addEventListener('click', async () => {
        const form = document.querySelector('[data-notification-settings-form]');
        const toggle = form?.querySelector('[data-notification-sound-toggle]');
        if (toggle) toggle.checked = true;
        root.dataset.sounds = '1';
        queueSound('commande');
        try {
            await saveSettings();
            status('Sons activés et préférence enregistrée.');
        } catch (_) {
            status('Le son est activé pour cet onglet, mais la préférence n’a pas pu être enregistrée.');
        }
    });

    document.querySelector('[data-notification-test-sound]')?.addEventListener('click', () => queueSound('message'));
    document.querySelector('[data-notification-volume]')?.addEventListener('input', (event) => {
        const output = document.querySelector('[data-notification-volume-output]');
        if (output) output.textContent = `${event.currentTarget.value} %`;
        root.dataset.volume = event.currentTarget.value;
    });

    document.querySelector('[data-notification-enable-native]')?.addEventListener('click', async () => {
        if (!('Notification' in window)) {
            status('Ce navigateur ne prend pas en charge les notifications natives. Le centre interne reste actif.');
            return;
        }
        const permission = await Notification.requestPermission();
        const toggle = document.querySelector('[data-notification-native-toggle]');
        if (toggle) toggle.checked = permission === 'granted';
        root.dataset.natives = permission === 'granted' ? '1' : '0';
        try {
            await saveSettings();
            status(permission === 'granted'
                ? 'Notifications du navigateur autorisées.'
                : 'Permission refusée. Les notifications internes restent actives.');
        } catch (_) {
            status('La préférence native n’a pas pu être enregistrée. Les notifications internes restent actives.');
        }
    });

    document.querySelector('[data-notification-test-native]')?.addEventListener('click', () => {
        showToast({titre: 'Test de notification', message: 'Les alertes visuelles de cette administration sont disponibles.', categorie: 'commandes'}, true);
        if ('Notification' in window && Notification.permission === 'granted' && root.dataset.natives === '1') {
            new Notification('La Pharmacie Verte', {body: 'Test des notifications du navigateur.'});
        } else {
            status('Aucune permission native active; le test visuel interne a été affiché.');
        }
    });

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            delay = 8000;
            poll();
        }
    });

    poll();
})();
