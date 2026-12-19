# Eine Anwendung an das Produktionsportal anbinden

Diese Anleitung ist der Einstieg für Entwickler weiterer Apps. Der [API-Vertrag v1](portal-api-v1.md) beschreibt die verbindlichen Felder und Endpunkte. Maßgebliche Portalimplementierung: `src/connected-api.php` und `src/connected-services.php`.

## Zwei bestehende Integrationswege

Stromplaner steht für die Kopplung eines eigenständigen Dienstes über die Oberfläche: Bei `https://stromplaner.example.org/` wird standardmäßig `https://stromplaner.example.org/portal-login` als Rücksprungadresse verwendet. Neue Apps sollen denselben HTTPS-API-Weg verwenden. Sie benötigen weder Portaldateien noch Zugriff auf dessen SQLite-Datenbank.

Die mitgelieferte Production-Cloud-Integration (`production-cloud.patch` und `app-config.example.php`) dokumentiert den älteren lokalen Adapter. Sie benötigt gemeinsame Serverpfade und eine Kontenzuordnung in privater Konfiguration. Diese Dateien sind keine Vorlage für eine neue API-Integration. Die Trennung bleibt gleich: Das Portal bestätigt die Identität und Freigabe; die App verwaltet ihre Konten, Rollen, Produktionsdaten und Sitzungen.

## Oberfläche der Anwendung

Implementiere einen nur für Administratoren zugänglichen Bereich „Portal verbinden“ mit Portal-Adresse, Dienst-ID und Kopplungsschlüssel. Zeige die eigene absolute HTTPS-Rücksprungadresse an, damit sie bei Bedarf im Portal eingetragen werden kann. Speichere den Schlüssel ausschließlich serverseitig im bestehenden Geheimnisspeicher. Einrichtung und spätere Schlüsselrotation müssen ohne Dateikopieren möglich sein.

1. Der Administrator legt im Portal unter **System → Dienste koppeln** den Dienst mit Startadresse an und übernimmt die drei Kopplungswerte in die App.
2. Die App lädt Discovery (`GET ?api=v1`) und prüft Version und erwarteten Issuer. Verwende die gelieferten Endpunkte und erhalte vorhandene URL-Parameter beim Aufbau von URLs. Authentifizierte Anfragen dürfen nur an die konfigurierte Portalinstanz gehen, ohne Redirects und mit Zertifikatsprüfung.
3. Die App prüft die Verbindung über `connection`. Vergleiche `issuer`, `client_id` und `redirect_uri` mit den erwarteten Werten. Speichere erst danach eine erfolgreich geprüfte Verbindung. Zeige verständliche Fehler für falsche Schlüssel und Rücksprungadressen.
4. Kontofreigaben werden ausschließlich im Portal unter **Team → Freigegebene Konten** erteilt, auch für Administratoren. Eine erfolgreiche Kopplungsprüfung erteilt keine Freigabe.

## Anmeldung implementieren

Die folgenden PHP-Zeilen zeigen nur die Erzeugung der Loginparameter; HTTP-Client, Sitzungsverwaltung und Fehlerbehandlung müssen in die App integriert werden:

```php
$state = bin2hex(random_bytes(32));
$verifier = bin2hex(random_bytes(32));
$challenge = hash('sha256', $verifier);
// state, verifier und Ablaufzeit serverseitig in der Browsersitzung speichern.
// Zum authorization_endpoint mit client_id, state und challenge weiterleiten.
```

Speichere pro ausstehendem Login eigene Werte, höchstens zehn Minuten lang. Bei der Rückkehr prüft die App `state` mit einem zeitkonstanten Vergleich gegen ihre Sitzung und verbraucht diesen Loginversuch. Fehlende, abgelaufene oder fremde Zustände dürfen keinen Codeaustausch auslösen.

Das Backend sendet `client_id`, `code` und den ursprünglichen `verifier` als Formulardaten an `exchange`, mit dem Header `X-Portal-Key`. Der einmalige Code ist nur 60 Sekunden gültig. Prüfe den HTTP-Status und die JSON-Struktur, dann `iss` gegen den konfigurierten Issuer. Identifiziere das Konto dauerhaft über das Paar `(iss, sub)`; `sub` bleibt ein String. Namen und Benutzernamen sind Anzeigeinformationen und keine stabilen Kontoschlüssel.

Eröffne eine lokale Sitzung nur für ein zugeordnetes aktives App-Konto und erneuere dabei die Sitzungs-ID. Eine fehlende Zuordnung benötigt einen geregelten Zuordnungs- oder Provisionierungsablauf. Verknüpfe bestehende Konten nicht allein aufgrund gleicher Namen. Die App entscheidet selbst über Rollen; eine Portalfreigabe verleiht keine Administratorrechte in der App.

## Konten, Branding und gemeinsame Navigation

- **Konten:** `accounts` liefert ausschließlich aktive, für diesen Dienst freigegebene Portalkonten mit `sub`, `name` und `username`. Damit kann die App eine Auswahl zur Zuordnung oder kontrolliertes Provisionieren anbieten. Lokale Daten bei entzogener Freigabe nicht automatisch löschen.
- **Branding:** `connection` liefert Firmenname, Farben, Darstellungspräferenz und Logo-Adresse. Text escapen, Farben und Darstellungswerte validieren. Logo ohne Schlüssel laden. Bei vorübergehenden Fehlern kann die letzte gültige Darstellung erhalten bleiben.
- **Dienste-Menü:** `services` benötigt zusätzlich `sub` und `ticket`. Das Ticket stammt als `services_ticket` aus `exchange`; `services_expires` ist seine Ablaufzeit als Unix-Zeit. Der aktuelle Code setzt acht Stunden. Das Ergebnis enthält `name`, `url` und gegebenenfalls `icon`; der anfragende gekoppelte Dienst ist ausgeschlossen. Links und Symbolkennungen vor der Darstellung validieren.
- **Profilbild:** `avatar` nutzt dasselbe Ticket und liefert `avatar: null` oder ein Objekt mit MIME-`type` und Base64-`data`. Unterstützt sind PNG, JPEG und WebP, bis 5 MiB vor Base64-Kodierung. Daten und Größe beim Empfang prüfen.

Tickets und Schlüssel bleiben im Backend. Bei Ticketablauf ist für ein neues Ticket eine erneute Portalanmeldung erforderlich. Services und Avatar prüfen die aktive Identität und Freigabe bei jedem Abruf. Schlüsselrotation und Dienstlöschung machen offene Codes ungültig. Eine Portalabmeldung beendet bestehende lokale App-Sitzungen nicht automatisch; die App verantwortet deren Ablauf und Abmeldung.

## Fehler und Betrieb

Zeige Verbindungsfehler im Administrationsbereich und Anmeldefehler im Loginablauf. Protokolliere weder Schlüssel noch Codes, Verifier oder Tickets. Setze HTTP-Zeitlimits; wiederhole einen fehlgeschlagenen Codeaustausch nicht blind, weil der Code bereits verbraucht sein könnte.

| Status / Fehler | Behandlung |
| --- | --- |
| 401 `invalid_client` | Dienst-ID, Schlüssel und Existenz des Dienstes prüfen; gegebenenfalls neu koppeln. |
| 400 `invalid_grant` | Neuen Login beginnen; Code ungültig, abgelaufen oder verbraucht. |
| 403 `invalid_services_ticket` | Freigabe und Konto prüfen; bei Bedarf erneut anmelden. |
| 403 `https_required` | HTTPS-Konfiguration prüfen. |
| 404 `unknown_endpoint` / 405 `method_not_allowed` | Endpunkt und HTTP-Methode anhand Discovery und Vertrag prüfen. |
| 503 `temporarily_unavailable` | Vorübergehenden Ausfall anzeigen; später erneut versuchen. |

## Abnahme einer neuen Integration

1. Verbindung allein über beide Oberflächen einrichten, einschließlich abweichender Rücksprungadresse und Portalinstallation in einem Unterpfad.
2. Ohne Kontofreigabe muss der Zugriff scheitern, auch beim Portaladmin. Mit Freigabe und aktiver Zuordnung muss die Anmeldung funktionieren.
3. Falschen State, falschen Verifier, abgelaufenen und erneut verwendeten Code ablehnen; parallele Loginversuche getrennt behandeln.
4. Kontoidentität bei Namensänderung erhalten. Fehlende und inaktive lokale Zuordnungen kontrolliert behandeln.
5. Branding, Dienste-Menü und Profilbild einschließlich fehlendem Bild und abgelaufenem Ticket prüfen.
6. Freigabeentzug, Kontodeaktivierung, Schlüsselrotation, Dienstlöschung und Portal-Ausfall prüfen. Bestehende lokale Sitzungen entsprechend der eigenen Sitzungsregeln behandeln.

Änderungen an diesem Protokoll müssen mit dem API-Vertrag und bestehenden Installationen abgeglichen werden. Eine Integration ist erst vollständig, wenn Einrichtung, Rotation und Kontozuordnung ohne gemeinsame Serverpfade möglich sind.

## Gemeinsamer Footer der Portal-Tools

Produktionsportal, Stromplaner, Production Cloud und vCard CMS verwenden denselben Footer: eine dezente obere Trennlinie, 1 rem vertikaler Abstand und einen Bootstrap-Container mit kleiner, sekundärer Schrift. Links steht „© aktuelle Jahreszahl TiLL Esser · Toolname“, rechts der GitHub-Link mit dem Bootstrap-GitHub-Symbol. Die Elemente umbrechen auf schmalen Bildschirmen; Farben folgen dem Hell-/Dunkelmodus. GitHub sowie zusätzliche Versions- und Updatehinweise stehen gemeinsam in einer Aktionsgruppe. Nur bei knappem Platz darf diese natürlich umbrechen. Der Footer bleibt transparent und übernimmt den Seitenhintergrund. Im Druck wird der Footer ausgeblendet. Es sind keine gemeinsamen Serverpfade oder Laufzeitabhängigkeiten zwischen den Tools nötig.
