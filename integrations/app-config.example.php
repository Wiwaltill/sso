<?php
// Für jede App eine eigene private Kopie anlegen und den jeweiligen Provider verwenden.
return [
    'portal_path' => '/absoluter/pfad/zum/sso-repository',
    'issuer' => 'https://dein-tenant.eu.auth0.com/',
    'client_id' => '',
    'client_secret' => '',
    'groups_claim' => 'https://github.com/Wiwaltill/sso/claims/portal_groups',
    'redirect_uri' => 'https://stromplaner.example.org/sso',
    'required_group' => 'stromplaner', // In Production Cloud: production-cloud
    'accounts' => [
        // Auth0 User ID / OIDC-Subject => lokale Benutzer-ID
        // 'auth0|beispiel' => 42,
    ],
];
