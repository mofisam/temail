<?php
// Non-secret settings only. Passwords and keys go in the .env file (copy .env.example to .env).
// The web installer writes both files for you. Anything set in .env overrides this file.
return [
    'debug'   => false,
    // Leave empty to bind licenses to the Host header; set to force a fixed domain.
    'license' => ['domain' => ''],
    'paystack' => ['currency' => 'NGN'],
];
