<?php
return [
    'subject' => 'Paiement confirmé · commande {{numero_commande}}',
    'body' => "Bonjour {{prenom}},\n\nLe paiement de votre commande {{numero_commande}} a été confirmé par le prestataire.\n\nRéférence de transaction : {{reference_transaction}}\nDate du paiement : {{date_paiement}}\nMoyen de paiement : {{moyen_paiement}}\nMontant confirmé : {{montant}}\n\nArticles commandés :\n{{articles}}\n\nConsulter le suivi de votre commande : {{lien_commande}}",
];
