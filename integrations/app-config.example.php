<?php
// Für jede App eine eigene private Kopie anlegen und den jeweiligen Provider verwenden.
return [
    'portal_path' => '/absoluter/pfad/zum/sso-repository',
    'issuer' => 'https://login.example.org/application/o/stromplaner/',
    'client_id' => '',
    'client_secret' => '',
    'redirect_uri' => 'https://stromplaner.example.org/sso',
    'accounts' => [
        // Authentik-Subject (UUID) => lokale Benutzer-ID
        // '00000000-0000-0000-0000-000000000000' => 42,
    ],
];
