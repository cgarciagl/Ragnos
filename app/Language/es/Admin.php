<?php

/**
 * Admin language strings
 * Español
 */

return [
    // Login page
    'login_title'           => 'Identifíquese',
    'username_label'        => 'Usuario',
    'username_placeholder'  => 'Ingrese su usuario',
    'password_label'        => 'Contraseña',
    'password_placeholder'  => 'Ingrese su contraseña',
    'login_button'          => 'Ingresar',
    'demo_credentials_text' => 'Use <strong>admin</strong> / <strong>admin</strong> para ingresar al demo',
    'invalid_credentials'   => 'Usuario o contraseña inválidos',
    'tfa_title' => 'Verificación en dos pasos',
    'tfa_prompt' => 'Escribe el código de 6 dígitos de tu app autenticadora, o uno de tus códigos de respaldo.',
    'tfa_code_label' => 'Código',
    'tfa_verify_button' => 'Verificar',
    'tfa_back' => 'Volver al inicio de sesión',
    'tfa_code_invalid' => 'El código no es válido o ya se usó.',
    'tfa_locked'       => 'Demasiados códigos equivocados. Por seguridad, espera 15 minutos antes de volver a intentarlo.',
    'tfa_code_required' => 'Esta cuenta usa verificación en dos pasos: envía el código en el campo "codigo".',
    'tfa_migrate' => 'Ejecuta "php spark migrate" para habilitar la verificación en dos pasos.',
    'tfa_setup_expired' => 'La activación expiró; empieza de nuevo.',
    'tfa_required_by_group' => 'Tu grupo exige la verificación en dos pasos; no se puede desactivar.',
    'tfa_wrong_password' => 'La contraseña no es correcta.',
    'tfa_enabled' => 'Activada',
    'tfa_disabled' => 'Desactivada',
    'tfa_enable' => 'Activar',
    'tfa_disable' => 'Desactivar',
    'tfa_description' => 'Además de tu contraseña, al entrar se te pedirá un código de tu teléfono (Google Authenticator, Microsoft Authenticator, Authy, 1Password...).',
    'tfa_required_notice' => 'Tu grupo exige la verificación en dos pasos. Actívala para seguir usando el sistema.',
    'tfa_scan' => '1. Escanea el código QR con tu app autenticadora, o escribe esta clave:',
    'tfa_confirm' => '2. Escribe el código que muestra la app para confirmar.',
    'tfa_confirm_button' => 'Confirmar y activar',
    'tfa_recovery_title' => 'Guarda tus códigos de respaldo',
    'tfa_recovery_text' => 'Cada código sirve una vez si pierdes el teléfono. No se volverán a mostrar.',
    'tfa_recovery_left' => 'Códigos de respaldo disponibles: {0}',
    'tfa_disable_prompt' => 'Para desactivarla, escribe tu contraseña y un código vigente.',
    'tfa_password_label' => 'Contraseña',
    'tfa_reset_action' => 'Quitar verificación en dos pasos',
];
