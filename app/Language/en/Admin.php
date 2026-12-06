<?php

/**
 * Admin language strings
 * English
 */

return [
    // Login page
    'login_title'           => 'Sign In',
    'username_label'        => 'Username',
    'username_placeholder'  => 'Enter your username',
    'password_label'        => 'Password',
    'password_placeholder'  => 'Enter your password',
    'login_button'          => 'Sign In',
    'demo_credentials_text' => 'Use <strong>admin</strong> / <strong>admin</strong> to sign in to the demo',
    'invalid_credentials'   => 'Invalid username or password',
    'tfa_title' => 'Two-step verification',
    'tfa_prompt' => 'Enter the 6-digit code from your authenticator app, or one of your recovery codes.',
    'tfa_code_label' => 'Code',
    'tfa_verify_button' => 'Verify',
    'tfa_back' => 'Back to sign in',
    'tfa_code_invalid' => 'The code is not valid or was already used.',
    'tfa_locked'       => 'Too many wrong codes. For security, wait 15 minutes before trying again.',
    'tfa_code_required' => 'This account uses two-step verification: send the code in the "codigo" field.',
    'tfa_migrate' => 'Run "php spark migrate" to enable two-step verification.',
    'tfa_setup_expired' => 'The setup expired; start again.',
    'tfa_required_by_group' => 'Your group requires two-step verification; it cannot be turned off.',
    'tfa_wrong_password' => 'The password is not correct.',
    'tfa_enabled' => 'On',
    'tfa_disabled' => 'Off',
    'tfa_enable' => 'Turn on',
    'tfa_disable' => 'Turn off',
    'tfa_description' => 'Besides your password, signing in will ask for a code from your phone (Google Authenticator, Microsoft Authenticator, Authy, 1Password...).',
    'tfa_required_notice' => 'Your group requires two-step verification. Turn it on to keep using the system.',
    'tfa_scan' => '1. Scan the QR code with your authenticator app, or type this key:',
    'tfa_confirm' => '2. Enter the code the app shows to confirm.',
    'tfa_confirm_button' => 'Confirm and turn on',
    'tfa_recovery_title' => 'Save your recovery codes',
    'tfa_recovery_text' => 'Each code works once if you lose your phone. They will not be shown again.',
    'tfa_recovery_left' => 'Recovery codes left: {0}',
    'tfa_disable_prompt' => 'To turn it off, enter your password and a current code.',
    'tfa_password_label' => 'Password',
    'tfa_reset_action' => 'Remove two-step verification',
];
