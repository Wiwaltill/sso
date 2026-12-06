<?php
return [
    'issuer' => 'https://dein-tenant.eu.auth0.com/',
    'client_id' => '',
    'client_secret' => '',
    'groups_claim' => 'https://github.com/Wiwaltill/sso/claims/portal_groups',
    'redirect_uri' => 'https://portal.example.org/index.php?action=login',
    'scopes' => ['openid', 'profile'],
    'apps' => [
        'stromplaner' => [
            'url' => 'https://stromplaner.example.org/sso',
            'group' => 'stromplaner',
        ],
        'production-cloud' => [
            'url' => 'https://cloud.example.org/index.php?page=sso',
            'group' => 'production-cloud',
        ],
    ],
];
