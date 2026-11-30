<?php

return [
    'sent' => 'Hemos enviado un código de verificación.',
    'verified' => 'Código aceptado.',
    'matched' => 'El código coincide.',
    'empty' => 'No se encontró ningún código.',
    'mismatch' => 'El código no coincide.',
    'throttled' => 'Demasiados intentos. Inténtalo más tarde.',
    'expired' => 'Código caducado.',
    'device_mismatch' => 'Abre este enlace en el navegador donde solicitaste el código, o introduce allí el código del mensaje.',
    'confirm_required' => 'Se requiere confirmación con un código de verificación.',
    'sms' => ':code es tu código de verificación de :app.',
    'mail' => [
        'subject' => 'Tu código de verificación de :app',
        'heading' => 'Código de verificación',
        'intro' => 'Usa este código para confirmar tu solicitud:',
        'expires' => 'El código es válido hasta :time.',
        'button' => 'Confirmar',
        'ignore' => 'Si no fuiste tú, ignora este mensaje.',
    ],
    'ui' => [
        'link_title' => 'Confirma tu solicitud',
        'link_intro' => 'Pulsa el botón para confirmar.',
        'link_button' => 'Confirmar',
        'confirm_title' => 'Introduce tu código',
        'confirm_intro' => 'Te hemos enviado un código de verificación. Introdúcelo para continuar.',
        'code_label' => 'Código de verificación',
        'submit' => 'Continuar',
        'resend' => 'Enviar un código nuevo',
        'resend_in' => 'Código nuevo en :seconds s',
    ],
];
