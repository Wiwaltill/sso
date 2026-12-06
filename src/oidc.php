<?php
declare(strict_types=1);

namespace ProductionPortal;

function httpsUrl(string $url): string
{
    $parts = parse_url($url);
    if (!filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https'
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
        throw new \RuntimeException('Eine gültige HTTPS-Adresse ist erforderlich.');
    }
    return $url;
}

function encodeBase64Url(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function decodeBase64Url(string $value): string
{
    if (!preg_match('/^[A-Za-z0-9_-]+$/D', $value)) {
        throw new \UnexpectedValueException('Ungültiger Tokenabschnitt.');
    }
    $decoded = base64_decode(strtr($value, '-_', '+/'), true);
    if ($decoded === false || encodeBase64Url($decoded) !== $value) {
        throw new \UnexpectedValueException('Ungültiger Tokenabschnitt.');
    }
    return $decoded;
}

function providerJson(string $url, ?array $form = null): object
{
    $response = '';
    $curl = curl_init(httpsUrl($url));
    curl_setopt_array($curl, [
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => $form === null
            ? ['Accept: application/json']
            : ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_WRITEFUNCTION => static function ($handle, string $part) use (&$response): int {
            if (strlen($response) + strlen($part) > 262144) {
                return 0;
            }
            $response .= $part;
            return strlen($part);
        },
    ]);
    if ($form !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($form, '', '&', PHP_QUERY_RFC3986));
    }
    if (!curl_exec($curl) || curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200) {
        throw new \RuntimeException('Auth0-Endpunkt nicht erreichbar oder Anfrage abgelehnt.');
    }
    return parseJsonObject($response);
}

function parseJsonObject(string $json): object
{
    $value = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
    if (!is_object($value)) {
        throw new \UnexpectedValueException('Ungültige JSON-Antwort.');
    }
    return $value;
}

function verifyIdentityToken(string $token, array $expected, object $jwks): object
{
    $segments = explode('.', $token);
    if (count($segments) !== 3 || strlen($token) > 32768) {
        throw new \UnexpectedValueException('Ungültiges ID-Token.');
    }

    [$encodedHeader, $encodedClaims, $encodedSignature] = $segments;
    $header = parseJsonObject(decodeBase64Url($encodedHeader));
    if (($header->alg ?? null) !== 'RS256' || !is_string($header->kid ?? null)
        || isset($header->crit) || isset($header->b64)) {
        throw new \UnexpectedValueException('Unerwarteter Token-Signaturalgorithmus.');
    }
    $signature = decodeBase64Url($encodedSignature);
    $keys = is_array($jwks->keys ?? null) ? $jwks->keys : [];
    $verified = false;
    foreach ($keys as $key) {
        if (($key->kid ?? null) !== $header->kid || ($key->kty ?? null) !== 'RSA'
            || ($key->use ?? 'sig') !== 'sig' || ($key->alg ?? 'RS256') !== 'RS256') {
            continue;
        }
        // Auth0 includes the public signing certificate as the first entry in x5c.
        $cert = is_array($key->x5c ?? null) ? ($key->x5c[0] ?? null) : null;
        if (!is_string($cert) || !preg_match('~^[A-Za-z0-9+/]+={0,2}$~D', $cert)) {
            continue;
        }
        $pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split($cert, 64, "\n") . "-----END CERTIFICATE-----\n";
        $publicKey = openssl_pkey_get_public($pem);
        if ($publicKey !== false && openssl_verify(
            $encodedHeader . '.' . $encodedClaims,
            $signature,
            $publicKey,
            OPENSSL_ALGO_SHA256
        ) === 1) {
            $verified = true;
            break;
        }
    }
    if (!$verified) {
        throw new \UnexpectedValueException('Die Token-Signatur konnte nicht bestätigt werden.');
    }

    $claims = parseJsonObject(decodeBase64Url($encodedClaims));
    $audience = $claims->aud ?? null;
    $audience = is_string($audience) ? [$audience] : $audience;
    $now = time();
    if (($claims->iss ?? null) !== $expected['issuer']
        || !is_array($audience) || !in_array($expected['client_id'], $audience, true)
        || ((count($audience) > 1 || isset($claims->azp)) && ($claims->azp ?? null) !== $expected['client_id'])
        || !is_int($claims->exp ?? null) || $claims->exp <= $now
        || !is_int($claims->iat ?? null) || $claims->iat > $now + 60
        || (isset($claims->nbf) && (!is_int($claims->nbf) || $claims->nbf > $now + 60))
        || !is_string($claims->nonce ?? null) || !hash_equals($expected['nonce'], $claims->nonce)
        || !is_string($claims->sub ?? null) || $claims->sub === '') {
        throw new \UnexpectedValueException('Die zentrale Identität konnte nicht bestätigt werden.');
    }
    return $claims;
}

function identity(array $config): object
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        throw new \DomainException('Diese Anmeldeseite erwartet einen Browseraufruf.', 405);
    }

    $issuer = rtrim(httpsUrl($config['issuer']), '/') . '/';
    $issuerParts = parse_url($issuer);
    $callback = httpsUrl($config['redirect_uri']);
    if (($issuerParts['path'] ?? '/') !== '/' || isset($issuerParts['query'])
        || empty($config['client_id']) || empty($config['client_secret'])) {
        throw new \RuntimeException('Die Auth0-Konfiguration ist unvollständig.');
    }

    $pending = 'production_portal_oidc_pending';
    if (!array_intersect(['code', 'state', 'error'], array_keys($_GET))) {
        $transaction = [
            'started' => time(),
            'state' => bin2hex(random_bytes(32)),
            'nonce' => bin2hex(random_bytes(32)),
            'verifier' => encodeBase64Url(random_bytes(48)),
        ];
        $_SESSION[$pending] = $transaction;
        $query = http_build_query([
            'client_id' => $config['client_id'],
            'redirect_uri' => $callback,
            'response_type' => 'code',
            'scope' => implode(' ', $config['scopes'] ?? ['openid']),
            'state' => $transaction['state'],
            'nonce' => $transaction['nonce'],
            'code_challenge' => encodeBase64Url(hash('sha256', $transaction['verifier'], true)),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
        header('Location: ' . $issuer . 'authorize?' . $query, true, 303);
        exit;
    }

    $transaction = $_SESSION[$pending] ?? null;
    unset($_SESSION[$pending]);
    if ($transaction === null || $transaction['started'] < time() - 600
        || !is_string($_GET['state'] ?? null) || !hash_equals($transaction['state'], $_GET['state'])
        || isset($_GET['error']) || !is_string($_GET['code'] ?? null) || $_GET['code'] === ''
        || strlen($_GET['code']) > 4096) {
        throw new \DomainException('Die Anmeldung wurde abgebrochen, abgelehnt oder ist abgelaufen. Bitte erneut starten.', 403);
    }
    try {
        $tokens = providerJson($issuer . 'oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'redirect_uri' => $callback,
            'code' => $_GET['code'],
            'code_verifier' => $transaction['verifier'],
        ]);
        if (!is_string($tokens->id_token ?? null)) {
            throw new \UnexpectedValueException('Auth0 hat kein ID-Token geliefert.');
        }

        return verifyIdentityToken($tokens->id_token, [
            'issuer' => $issuer,
            'client_id' => $config['client_id'],
            'nonce' => $transaction['nonce'],
        ], providerJson($issuer . '.well-known/jwks.json'));
    } catch (\RuntimeException | \JsonException $exception) {
        throw new \DomainException('Die zentrale Anmeldung konnte nicht bestätigt werden. Bitte erneut starten.', 403, $exception);
    }
}

function accessGroups(object $claims, array $config): array
{
    $claim = $config['groups_claim'] ?? 'portal_groups';
    $groups = $claims->{$claim} ?? null;
    return is_array($groups) ? $groups : [];
}

function linkedUserId(array $config): int
{
    $claims = identity($config);
    if (isset($config['required_group']) && !in_array($config['required_group'], accessGroups($claims, $config), true)) {
        throw new \DomainException('Für dieses Konto ist die Anwendung nicht freigeschaltet.', 403);
    }
    $id = $config['accounts'][$claims->sub] ?? null;
    if (!is_int($id) || $id < 1) {
        throw new \DomainException('Für dieses Konto ist kein lokaler Zugang verknüpft.', 403);
    }
    return $id;
}

function takeReturnPath(array $config): ?string
{
    $target = $_SESSION['portal_sso_return'] ?? null;
    unset($_SESSION['portal_sso_return']);
    if (!is_string($target) || !str_starts_with($target, '/') || str_starts_with($target, '//')
        || str_contains($target, "\\") || preg_match('/[\x00-\x20\x7f]/', $target)) {
        return null;
    }
    $base = dirname(parse_url($config['redirect_uri'], PHP_URL_PATH));
    return str_starts_with($target, rtrim($base, '/') . '/') ? $target : null;
}
