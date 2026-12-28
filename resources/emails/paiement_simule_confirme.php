<?php

declare(strict_types=1);

return [
    'subject' => 'Votre commande {{numero_commande}} est enregistrée',
    'body' => "Bonjour {{prenom}},\n\nNous avons bien enregistré votre commande {{numero_commande}} pour un montant de {{montant}}.\n\nLe règlement n’est pas encore confirmé par notre prestataire. Vous pouvez consulter le statut de votre commande ici : {{lien_commande}}. Dès que nous recevrons la confirmation du prestataire, nous vous adresserons un courriel de confirmation de paiement.\n\nSi vous avez déjà effectué un paiement et que son statut ne change pas, vérifiez d’abord le suivi de la commande avant de recommencer le règlement. Pour toute question, indiquez votre numéro de commande à notre équipe.\n\nLa Pharmacie Verte",
];
