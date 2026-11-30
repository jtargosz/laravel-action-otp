<?php

return [
    'sent' => 'We hebben een verificatiecode verstuurd.',
    'verified' => 'Code geaccepteerd.',
    'matched' => 'Code komt overeen.',
    'empty' => 'Geen code gevonden.',
    'mismatch' => 'Code komt niet overeen.',
    'throttled' => 'Te veel pogingen. Probeer het later opnieuw.',
    'expired' => 'Code verlopen.',
    'device_mismatch' => 'Open deze link in de browser waarin je de code hebt aangevraagd, of voer daar de code uit het bericht in.',
    'confirm_required' => 'Bevestiging met een verificatiecode is vereist.',
    'sms' => ':code is je verificatiecode voor :app.',
    'mail' => [
        'subject' => 'Je verificatiecode voor :app',
        'heading' => 'Verificatiecode',
        'intro' => 'Gebruik deze code om je verzoek te bevestigen:',
        'expires' => 'De code is geldig tot :time.',
        'button' => 'Bevestigen',
        'ignore' => 'Heb je dit niet aangevraagd? Negeer dan dit bericht.',
    ],
    'ui' => [
        'link_title' => 'Bevestig je verzoek',
        'link_intro' => 'Klik op de knop om te bevestigen.',
        'link_button' => 'Bevestigen',
        'confirm_title' => 'Voer je code in',
        'confirm_intro' => 'We hebben je een verificatiecode gestuurd. Voer die in om verder te gaan.',
        'code_label' => 'Verificatiecode',
        'submit' => 'Doorgaan',
        'resend' => 'Nieuwe code sturen',
        'resend_in' => 'Nieuwe code over :seconds s',
    ],
];
