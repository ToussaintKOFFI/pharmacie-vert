-- Met à jour les modèles de paiement simulé et de vérification SMTP déjà personnalisés en base.
-- Les messages restent fidèles au statut réel : une simulation ne confirme aucun paiement.

UPDATE email_templates
SET sujet = 'Votre commande {{numero_commande}} est enregistrée',
    contenu_texte = CONCAT(
      'Bonjour {{prenom}},', CHAR(10), CHAR(10),
      'Nous avons bien enregistré votre commande {{numero_commande}} pour un montant de {{montant}}.',
      CHAR(10), CHAR(10),
      'Le règlement n’est pas encore confirmé par notre prestataire. Vous pouvez consulter le statut de votre commande ici : {{lien_commande}}. Dès que nous recevrons la confirmation du prestataire, nous vous adresserons un courriel de confirmation de paiement.',
      CHAR(10), CHAR(10),
      'Si vous avez déjà effectué un paiement et que son statut ne change pas, vérifiez d’abord le suivi de la commande avant de recommencer le règlement. Pour toute question, indiquez votre numéro de commande à notre équipe.',
      CHAR(10), CHAR(10),
      'La Pharmacie Verte'
    ),
    updated_at = CURRENT_TIMESTAMP
WHERE template_key = 'paiement_simule_confirme'
  AND (
    LOWER(sujet) LIKE '%simulation%'
    OR LOWER(contenu_texte) LIKE '%simulation%'
    OR LOWER(contenu_texte) LIKE '%environnement de recette%'
    OR LOWER(contenu_texte) LIKE '%aucun paiement réel%'
  );

UPDATE email_templates
SET sujet = 'Vérification de l’envoi des e-mails · La Pharmacie Verte',
    contenu_texte = CONCAT(
      'Bonjour {{administrateur}},', CHAR(10), CHAR(10),
      'Un message de vérification vient d’être transmis à cette adresse à votre demande.',
      CHAR(10), CHAR(10),
      'Destinataire : {{email}}', CHAR(10), CHAR(10),
      'L’acceptation par le serveur SMTP confirme la prise en charge de l’envoi. Elle ne garantit pas l’arrivée en boîte de réception. Si le message n’apparaît pas, vérifiez les courriers indésirables ainsi que les réglages du domaine expéditeur.',
      CHAR(10), CHAR(10),
      'Aucune réponse n’est nécessaire.', CHAR(10), CHAR(10),
      'L’équipe de La Pharmacie Verte'
    ),
    updated_at = CURRENT_TIMESTAMP
WHERE template_key = 'test_smtp'
  AND (
    LOCATE('[Test]', sujet) > 0
    OR LOWER(contenu_texte) LIKE '%message de test%'
    OR LOWER(contenu_texte) LIKE '%serveur smtp configuré%'
  );
