<?php
declare(strict_types=1);

namespace ProductionPortal;

use Jumbojett\OpenIDConnectClient;

function httpsUrl(string $url): string
{
    $parts = parse_url($url);
    if (!filter_var($url, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https'
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
        throw new \RuntimeException('Eine gültige HTTPS-Adresse ist erforderlich.');
    }
    return $url;
}

function identity(array $config): object
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        throw new \DomainException('Diese Anmeldeseite erwartet einen Browseraufruf.', 405);
    }

    $issuer = httpsUrl($config['issuer']);
    $callback = httpsUrl($config['redirect_uri']);
    if (empty($config['client_id']) || empty($config['client_secret'])) {
        throw new \RuntimeException('OIDC-Zugangsdaten fehlen.');
    }

    // The dependency reads callback parameters via $_REQUEST. Limit these to GET.
    $_REQUEST = $_GET;
    $pending = 'production_portal_oidc_pending';
    if (array_intersect(['code', 'state', 'error'], array_keys($_GET))) {
        $started = $_SESSION[$pending] ?? 0;
        unset($_SESSION[$pending]);
        if ($started < time() - 600 || isset($_GET['error'])
            || !is_string($_GET['code'] ?? null) || !is_string($_GET['state'] ?? null)) {
            throw new \DomainException('Die Anmeldung wurde abgebrochen, abgelehnt oder ist abgelaufen. Bitte erneut starten.', 403);
        }
    } else {
        $_SESSION[$pending] = time();
    }

    require_once dirname(__DIR__) . '/vendor/autoload.php';
    $oidc = new OpenIDConnectClient($issuer, $config['client_id'], $config['client_secret']);
    $oidc->setRedirectURL($callback);
    $oidc->setCodeChallengeMethod('S256');
    $oidc->setTimeout(10);
    $oidc->addScope($config['scopes'] ?? ['openid']);
    try {
        if (!$oidc->authenticate()) {
            throw new \RuntimeException('OIDC-Anmeldung wurde nicht abgeschlossen.');
        }
    } catch (\Jumbojett\OpenIDConnectClientException $e) {
        unset($_SESSION[$pending]);
        throw new \DomainException('Die zentrale Anmeldung konnte nicht bestätigt werden. Bitte erneut starten.', 403, $e);
    }
    $claims = $oidc->getVerifiedClaims();
    if (($claims->iss ?? null) !== $issuer || !is_string($claims->sub ?? null) || $claims->sub === '') {
        throw new \DomainException('Die zentrale Identität konnte nicht bestätigt werden.', 403);
    }
    return $claims;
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
    // Accept only paths on this origin and within this application.
    if (!is_string($target) || !str_starts_with($target, '/') || str_starts_with($target, '//')
        || str_contains($target, "\\") || preg_match('/[\x00-\x20\x7f]/', $target)) {
        return null;
    }
    $base = dirname(parse_url($config['redirect_uri'], PHP_URL_PATH));
    return str_starts_with($target, rtrim($base, '/') . '/') ? $target : null;
}
