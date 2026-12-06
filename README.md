# Produktionsportal

Browser-SSO für Stromplaner und Production Cloud. Auth0 übernimmt die zentrale Anmeldung. Das Portal zeigt die für das Konto freigegebenen Apps. Die vorhandenen Rollen, Produktionsfreigaben und Daten liegen in den jeweiligen Apps.

## Ein Hetzner-Webhosting-Paket

Portal, Stromplaner und Production Cloud laufen im selben Webhosting-Paket. Die Beispiele verwenden drei HTTPS-Subdomains mit eigenen Zielverzeichnissen auf demselben Webspace. Bestehende App-Adressen können bleiben. Ein separater, gehosteter Auth0-Tenant stellt per OpenID Connect die Anmeldeseite bereit.

Für alle drei Anwendungen wird PHP 8.2 oder neuer mit cURL und OpenSSL benötigt. Die Auth0-Anbindung liegt im Projektcode und kann direkt per SFTP hochgeladen werden.

## 1. Zentralen Login einrichten

In **einem** Auth0-Tenant drei Anwendungen vom Typ **Regular Web Application** anlegen. Jede Anwendung erhält eine eigene Client-ID und ein eigenes Secret. Alle drei erhalten dieselbe Datenbank-Connection für die Benutzer und denselben OIDC-Issuer, beispielsweise `https://dein-tenant.eu.auth0.com/`. Die PHP-Anwendungen verwenden Authorization Code mit PKCE (S256). In den Anwendungseinstellungen RS256 als Signaturalgorithmus und Client Secret (Post) zur Anmeldung am Token-Endpunkt verwenden.

| Auth0-Anwendung | Beispiel für die exakte Allowed Callback URL |
| --- | --- |
| Produktionsportal | `https://portal.example.org/index.php?action=login` |
| Stromplaner | `https://stromplaner.example.org/sso` |
| Production Cloud | `https://cloud.example.org/index.php?page=sso` |

Bei Installationen unter einem Unterpfad gehört dieser in die Callback-URL und in den Kachellink. Im Stromplaner setzt `/sso` dessen bestehende Apache-Rewrite-Regeln voraus.

Die Datei `integrations/auth0/post-login.js` als Custom Action im Login-Flow hinterlegen, die drei Action-Secrets `PORTAL_CLIENT_ID`, `STROMPLANER_CLIENT_ID` und `PRODUCTION_CLOUD_CLIENT_ID` mit den jeweiligen **Client-IDs** befüllen, die Action deployen und dem Login-Flow hinzufügen. Die Action prüft die Freigabe auch bei direkt geöffneten App-Links und schreibt sie in einen signierten ID-Token-Claim. [Auth0-Dokumentation zu ID-Token-Claims](https://support.auth0.com/center/s/article/Set-ID-token-claims-using-actions)

Die Freigaben als Administrator im `app_metadata` des jeweiligen Auth0-Benutzers pflegen. Beispiel für beide Anwendungen:

```json
{"production_apps": ["stromplaner", "production-cloud"]}
```

## 2. Portal bereitstellen

1. Das Projekt auf den Webspace hochladen. In konsoleH als Zielverzeichnis der Portal-Domain den Ordner `public/` wählen. Das darüberliegende Portalverzeichnis mit `src/` und der späteren Konfiguration bleibt privat.
2. In konsoleH vorübergehend den [Verzeichnisschutz](https://docs.hetzner.com/de/managed/webserver/webserver-configuration-konsoleh/) für `public/` aktivieren. Die Portal-Domain per HTTPS öffnen und im Browser mit dem dafür gewählten Benutzernamen und Passwort anmelden.
3. Der Web-Assistent prüft die Voraussetzungen und zeigt die Callback-URL an. Issuer, Client-ID und Secret des Portal-Clients sowie beide SSO-Adressen eintragen und speichern.
4. Der Assistent schreibt `config.local.php` mit Dateirechten `0600`. Sobald die Konfiguration existiert, führt `install.php` zurück zum Portal. Jetzt den vorübergehenden Verzeichnisschutz wieder entfernen und die zentrale Anmeldung testen.

Eine vorhandene Portal-Installation kann weiterhin über ihre private `config.local.php` verwaltet werden. Beide Apps können dieselbe Portal-Installation verwenden. Die App-Patches und die lokalen Kontozuordnungen werden separat eingerichtet, wie im nächsten Abschnitt beschrieben.

## 3. Apps anbinden

Die Integrationen liegen als Git-Patches für die bestehenden App-Repositorys bereit. Im jeweiligen Repository zuerst `git apply --check` und dann `git apply` mit dem passenden Patch ausführen.

| App | Patch | Eintrag in der bestehenden lokalen App-Konfiguration |
| --- | --- | --- |
| Stromplaner | `integrations/stromplaner.patch` | In `config/config.php` ergänzen: `define('PORTAL_SSO_CONFIG', '/privater/pfad/stromplaner-sso.php');` |
| Production Cloud | `integrations/production-cloud.patch` | In das Array in `config.local.php` ergänzen: `'portal_sso_config' => '/privater/pfad/production-cloud-sso.php',` |

Für jede App eine private Kopie von `integrations/app-config.example.php` erstellen. Dort den lokalen Pfad zum Portalcode, den Issuer, Client-ID, Secret und die jeweilige Redirect-URI eintragen. In `accounts` die Auth0-User-ID (OIDC-Subject, z. B. `auth0|…`) mit der ID aus der lokalen Tabelle `users` verknüpfen. Ein aktives lokales Konto und die Auth0-Freigabe sind beide erforderlich. E-Mail-Adressen werden nicht zur Kontoverknüpfung verwendet.

Beide Apps bieten bei aktivierter Konfiguration den zentralen Login zusätzlich zum Passwort-Login an. Eine App kann durch Entfernen ihres Konfigurationseintrags wieder auf den bisherigen Login zurückgestellt werden.

## Abnahme auf einer Testinstanz

1. Zwei vorhandene Benutzerkonten zuordnen. Ein Konto erhält beide App-Gruppen, das andere nur eine.
2. Im privaten Browserfenster am Portal anmelden und beide freigegebenen Apps öffnen. Für die zweite App genügt die bestehende Auth0-Sitzung. Lokale Rollen und Produktionsfreigaben prüfen.
3. Das Konto mit einer Gruppe testen. Im Portal erscheint nur eine Kachel. Beim direkten Aufruf des anderen App-SSO-Einstiegs verweigert Auth0 die Anmeldung.
4. Eine gültige Auth0-Anmeldung ohne lokale Zuordnung und eine Zuordnung zu einem deaktivierten App-Konto testen. Beide Fälle müssen den App-Login verweigern.
5. Den Passwort-Login und die Abmeldung in jeder App testen. Die Portal-Abmeldung beendet die Portal-Sitzung. App-Sitzungen und die zentrale Auth0-Sitzung werden jeweils separat beendet.
