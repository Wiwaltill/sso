# Produktionsportal

Browser-SSO für Stromplaner und Production Cloud. Authentik übernimmt die zentrale Anmeldung. Das Portal zeigt die für das Konto freigegebenen Apps. Die vorhandenen Rollen, Produktionsfreigaben und Daten liegen in den jeweiligen Apps.

## Voraussetzungen

- Eine Authentik-Instanz mit HTTPS. Für Selbstbetrieb siehe [Authentik mit Docker Compose](https://docs.goauthentik.io/install-config/install/docker-compose/).
- PHP 8.2 oder neuer mit cURL und Composer für das Portal und die App-Anbindung.
- HTTPS für alle drei Web-Anwendungen. Jede App benötigt eine lokal lesbare Kopie dieses Repositorys inklusive `vendor/`. Teilen sich die Apps einen Server, können sie dieselbe Kopie verwenden.
- Das öffentliche Dokumentenverzeichnis des Portals ist `public/`. SSO-Konfigurationen und Client-Secrets liegen außerhalb der öffentlichen Verzeichnisse.

## 1. Authentik einrichten

Drei Anwendungen mit jeweils einem vertraulichen OAuth2/OIDC-Provider und einer eigenen Client-ID mit Secret anlegen. Authorization Code mit PKCE (S256) verwenden und einen asymmetrischen Signaturschlüssel auswählen. Für jeden Provider den anwendungsspezifischen Issuer und als Subject die Benutzer-UUID einstellen. Die Issuer-Adressen samt abschließendem Schrägstrich aus der jeweiligen Discovery-Antwort übernehmen.

| Anwendung und Slug | Beispiel für die exakte Redirect-URI |
| --- | --- |
| Portal · `portal` | `https://portal.example.org/index.php?action=login` |
| Stromplaner · `stromplaner` | `https://stromplaner.example.org/sso` |
| Production Cloud · `production-cloud` | `https://cloud.example.org/index.php?page=sso` |

Bei Installationen unter einem Unterpfad gehört dieser in die Redirect-URI und in den Kachellink. Im Stromplaner setzt `/sso` dessen bestehende Apache-Rewrite-Regeln voraus.

Die Gruppen `stromplaner` und `production-cloud` anlegen und die jeweilige Gruppe an die entsprechende Anwendung binden. Damit prüft Authentik den App-Zugriff auch bei direktem Aufruf. Den Zugang zum Portal den vorgesehenen Benutzern in Authentik freigeben. Für den Portal-Provider zusätzlich zu `openid` und `profile` ein OAuth2-Scope-Mapping mit dem Scope-Namen `portal_access` anlegen und die Ausgabe der Claims im ID-Token aktivieren. Ausdruck für das Mapping:

```python
return {
    "portal_groups": [
        name for name in ("stromplaner", "production-cloud")
        if ak_is_group_member(request.user, name=name)
    ]
}
```

[Authentik-Dokumentation zum OAuth2/OIDC-Provider](https://docs.goauthentik.io/add-secure-apps/providers/oauth2/)

## 2. Portal bereitstellen

```sh
composer install --no-dev
composer audit --no-dev
cp config.example.php config.local.php
```

In `config.local.php` den Portal-Provider und die Start-URLs der Apps eintragen. Das Webhosting soll ausschließlich Dateien aus `public/` ausliefern.

## 3. Apps anbinden

Die Integrationen liegen als Git-Patches für die bestehenden App-Repositorys bereit. Im jeweiligen Repository zuerst `git apply --check` und dann `git apply` mit dem passenden Patch ausführen.

| App | Patch | Eintrag in der bestehenden lokalen App-Konfiguration |
| --- | --- | --- |
| Stromplaner | `integrations/stromplaner.patch` | In `config/config.php` ergänzen: `define('PORTAL_SSO_CONFIG', '/privater/pfad/stromplaner-sso.php');` |
| Production Cloud | `integrations/production-cloud.patch` | In das Array in `config.local.php` ergänzen: `'portal_sso_config' => '/privater/pfad/production-cloud-sso.php',` |

Für jede App eine private Kopie von `integrations/app-config.example.php` erstellen. Dort den lokalen Pfad zum Portalcode mit installierten Composer-Abhängigkeiten, den Issuer, Client-ID, Secret und die jeweilige Redirect-URI eintragen. In `accounts` die UUID aus dem Authentik-Benutzerkonto mit der ID aus der lokalen Tabelle `users` verknüpfen. Ein aktives lokales Konto und die Authentik-Freigabe sind beide erforderlich. E-Mail-Adressen werden nicht zur Kontoverknüpfung verwendet.

Beide Apps bieten bei aktivierter Konfiguration den zentralen Login zusätzlich zum Passwort-Login an. Eine App kann durch Entfernen ihres Konfigurationseintrags wieder auf den bisherigen Login zurückgestellt werden.

## Abnahme auf einer Testinstanz

1. Zwei vorhandene Benutzerkonten zuordnen. Ein Konto erhält beide App-Gruppen, das andere nur eine.
2. Im privaten Browserfenster am Portal anmelden und beide freigegebenen Apps öffnen. Für die zweite App genügt die bestehende Authentik-Sitzung. Lokale Rollen und Produktionsfreigaben prüfen.
3. Das Konto mit einer Gruppe testen. Im Portal erscheint nur eine Kachel. Beim direkten Aufruf des anderen App-SSO-Einstiegs verweigert Authentik die Anmeldung.
4. Eine gültige Authentik-Anmeldung ohne lokale Zuordnung und eine Zuordnung zu einem deaktivierten App-Konto testen. Beide Fälle müssen den App-Login verweigern.
5. Den Passwort-Login und die Abmeldung in jeder App testen. Die Portal-Abmeldung beendet die Portal-Sitzung. App-Sitzungen und die zentrale Authentik-Sitzung werden jeweils separat beendet.
