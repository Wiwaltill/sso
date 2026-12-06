<?php
return [
    'issuer' => 'https://login.example.org/application/o/portal/',
    'client_id' => '',
    'client_secret' => '',
    'redirect_uri' => 'https://portal.example.org/index.php?action=login',
    'scopes' => ['openid', 'profile', 'portal_access'],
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
