<?php

return [
    'sent' => 'Nous avons envoyé un code de vérification.',
    'verified' => 'Code accepté.',
    'matched' => 'Code correct.',
    'empty' => 'Aucun code trouvé.',
    'mismatch' => 'Le code ne correspond pas.',
    'throttled' => 'Trop de tentatives. Réessaie plus tard.',
    'expired' => 'Code expiré.',
    'device_mismatch' => 'Ouvre ce lien dans le navigateur où tu as demandé le code, ou saisis-y le code du message.',
    'confirm_required' => 'Une confirmation par code de vérification est requise.',
    'sms' => ':code est ton code de vérification :app.',
    'mail' => [
        'subject' => 'Ton code de vérification :app',
        'heading' => 'Code de vérification',
        'intro' => 'Utilise ce code pour confirmer ta demande :',
        'expires' => 'Le code est valable jusqu’au :time.',
        'button' => 'Confirmer',
        'ignore' => 'Si ce n’était pas toi, ignore ce message.',
    ],
    'ui' => [
        'link_title' => 'Confirme ta demande',
        'link_intro' => 'Appuie sur le bouton pour confirmer.',
        'link_button' => 'Confirmer',
        'confirm_title' => 'Saisis ton code',
        'confirm_intro' => 'Nous t\'avons envoyé un code de vérification. Saisis-le pour continuer.',
        'code_label' => 'Code de vérification',
        'submit' => 'Continuer',
        'resend' => 'Envoyer un nouveau code',
        'resend_in' => 'Nouveau code dans :seconds s',
    ],
];
