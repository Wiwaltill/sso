# Eine Anwendung an das Produktionsportal anbinden

Für SAML-Anmeldung und die verbindliche SSO-Pflicht gekoppelter Tools gilt zusätzlich der [SAML-Leitfaden](saml.md). Das Portal benötigt dafür PHP 8.3+; zuerst das Portal, danach die Unter-Tools aktualisieren.

Diese Anleitung beschreibt den technischen Einstieg für Entwickler weiterer Apps. Für beauftragte Agenten sind zuerst die [verbindlichen Betreiber- und Abnahmevorgaben](AGENT-HANDOFF.md) zu lesen. Der [API-Vertrag v1](portal-api-v1.md) beschreibt die verbindlichen Felder und Endpunkte. Maßgebliche Portalimplementierung: `src/connected-api.php` und `src/connected-services.php`.

## Zwei bestehende Integrationswege

Stromplaner steht für die Kopplung eines eigenständigen Dienstes über die Oberfläche: Bei `https://power.example.org/` wird standardmäßig `https://power.example.org/portal-login` als Rücksprungadresse verwendet. Neue Apps sollen denselben HTTPS-API-Weg verwenden. Sie benötigen weder Portaldateien noch Zugriff auf dessen SQLite-Datenbank.

Die mitgelieferte Production-Cloud-Integration (`production-cloud.patch` und `app-config.example.php`) dokumentiert den älteren lokalen Adapter. Sie benötigt gemeinsame Serverpfade und eine Kontenzuordnung in privater Konfiguration. Diese Dateien sind keine Vorlage für eine neue API-Integration. Die Trennung bleibt gleich: Das Portal bestätigt die Identität und Freigabe; die App verwaltet ihre Konten, Rollen, Produktionsdaten und Sitzungen.

## Oberfläche der Anwendung

Implementiere einen nur für Administratoren zugänglichen Bereich „Portal verbinden“ mit der [geführten Einrichtung](guided-pairing.md). Unsere Tools benötigen dafür nur die Portal-Adresse. Die manuelle Einrichtung mit Portal-Adresse, Dienst-ID und Kopplungsschlüssel bleibt für ältere Installationen, Schlüsselrotation und besondere Konfigurationen verfügbar. Keine gespeicherten Geheimnisse erneut ausgeben.

1. Im Portal unter **System → Dienste koppeln** die Startadresse eines kompatiblen Tools erkennen lassen und dessen Einrichtung öffnen; alternativ direkt im Tool unter **Portal verbinden** beginnen.
2. Die App prüft die Portal-Discovery und öffnet die Bestätigung in einem neuen Tab. Ein Portaladministrator prüft die Zieladressen und wählt bei einem neuen Dienst die freigegebenen Konten. Bestehende Dienste werden ohne Änderung ihrer Dienst-ID, bisherigen Schlüssel oder Freigaben wiederverwendet.
3. Nach der Rückkehr übernimmt das Tool die Verbindung über einen einmaligen, an seinen serverseitigen Verifier gebundenen Austausch. Danach seine vorhandene `connection`-Prüfung einschließlich Issuer, Dienst-ID, Rücksprungadresse und SAML-Vertrauen ausführen. Neue Verbindungen zunächst inaktiv speichern, Kontenzuordnungen und App-Adminrechte prüfen und erst danach SSO einschalten.
4. Kontofreigaben werden im Portal erteilt: unter **Team → Freigegebene Konten**, bei der Kontoverwaltung oder direkt beim Anlegen/Bearbeiten eines Dienstes. Auch Administratoren brauchen eine Freigabe. Die Kopplung selbst erteilt keine.

Externe SAML-Dienste nutzen den Metadaten-Import in der Dienstverwaltung und benötigen keinen Portal-API-Schlüssel. Details und Grenzen stehen im [SAML-Leitfaden](saml.md).

## Anmeldung implementieren

Neue Tools verwenden den [SAML-Ablauf](saml.md): Die authentifizierte Connection bestätigt die IdP-Vertrauensdaten, die eigene Entity-ID und ACS-Adresse. Eine gepflegte SAML-SP-Bibliothek erzeugt den Request und prüft die Antwort einschließlich Signaturen, Aussteller, Audience, Empfänger, Request-ID und Ablauf. Die bestehende Kontozuordnung bleibt `(iss, sub)`; `sub` stammt aus der persistenten NameID. Den einmaligen `portal_api_code` anschließend serverseitig an `saml-session` einlösen, um das backendseitige Dienste-Ticket zu erhalten. Vor Eröffnung einer Sitzung die bestätigte Identität und aktive Kontozuordnung prüfen. Bei aktiver Kopplung keine lokale Passwortanmeldung oder automatische lokale Rückfallfreigabe anbieten.

### Ältere Clients: API-Anmeldung zur Kompatibilität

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

Eröffne eine lokale Sitzung nur für ein zugeordnetes aktives App-Konto und erneuere dabei die Sitzungs-ID. Eine fehlende Zuordnung benötigt einen geregelten Zuordnungs- oder Provisionierungsablauf. Verknüpfe bestehende Konten nicht allein aufgrund gleicher Namen. Die App entscheidet selbst über Rollen; eine Portalfreigabe allein verleiht keine Administratorrechte in der App. Eine ausdrücklich vereinbarte zentrale Adminübernahme über das authentifizierte Accounts-Feld `is_admin` ist eine separate Rollenregel, beispielsweise im vCard CMS; sie muss auch Rollenentzug und Sitzungsprüfung behandeln.

## Optionale zentrale Dienstrollen

Das Portal kann pro Nutzer und Dienst mehrere Rollen als `urn:roles` übertragen. Rollenkatalog und Übertragung werden pro Dienst ausdrücklich aktiviert; vorhandene Dienste und lokale Rollen bleiben zunächst unverändert. Die App muss die signierten Werte bewusst auf ihre eigenen Rollen abbilden und auch Entzug beziehungsweise leere Zuweisungen behandeln. Der vollständige [Rollenvertrag](saml.md#zentrale-rollen-pro-nutzer-und-dienst) ist verbindlich. Die Portal-Adminrolle `is_admin` ist davon unabhängig.

## Konten, Branding und gemeinsame Navigation

- **Konten:** `accounts` liefert ausschließlich aktive, für diesen Dienst freigegebene Portalkonten mit `sub`, `name`, `username`, `is_admin`, `first_name`, `last_name`, `email` und `avatar_available`. Damit kann die App eine Auswahl zur Zuordnung oder kontrolliertes Provisionieren anbieten. Lokale Daten bei entzogener Freigabe nicht automatisch löschen.
- **Branding:** `connection` liefert Firmenname, Farben, Darstellungspräferenz und Logo-Adresse. Text escapen, Farben und Darstellungswerte validieren. Logo ohne Schlüssel laden. Bei vorübergehenden Fehlern kann die letzte gültige Darstellung erhalten bleiben.
- **Dienste-Menü:** `services` benötigt zusätzlich `sub` und `ticket`. Das Ticket stammt als `services_ticket` aus `saml-session` (bei älteren Clients `exchange`); `services_expires` ist seine Ablaufzeit als Unix-Zeit. Der aktuelle Code setzt acht Stunden. Das Ergebnis enthält `name`, `url`, die optionale `launch_url` für die gemeinsame Weiterleitungsseite und gegebenenfalls `icon`; der anfragende gekoppelte Dienst ist ausgeschlossen. Links und Symbolkennungen vor der Darstellung validieren. Im Menü die geprüfte `launch_url` gemäß [API-Vertrag](portal-api-v1.md#dienstwechsel-über-die-portal-weiterleitungsseite) bevorzugen.
- **Profilbild:** `avatar` nutzt dasselbe Ticket und liefert `avatar: null` oder ein Objekt mit MIME-`type` und Base64-`data`. Unterstützt sind PNG, JPEG und WebP, bis 5 MiB vor Base64-Kodierung. Daten und Größe beim Empfang prüfen.

Tickets und Schlüssel bleiben im Backend. Bei Ticketablauf ist für ein neues Ticket eine erneute Portalanmeldung erforderlich. Services und Avatar prüfen die aktive Identität und Freigabe bei jedem Abruf. Schlüsselrotation und Dienstlöschung machen offene Codes ungültig. Eine Portalabmeldung widerruft die Tickets dieser Portalsitzung. Apps prüfen diese über `services` spätestens beim nächsten geschützten Request nach 60 Sekunden und zusätzlich über den gemeinsamen Hintergrundcheck sichtbarer Seiten. Externe SAML-Abmeldung und Migration sind im [SAML-Leitfaden](saml.md#zentrale-saml-abmeldung) beschrieben.

### Einheitliche Dienste-Menüs

Für die Umsetzung gelten die [verbindlichen Menüregeln mit Bootstrap-Beispiel und Browser-Abnahme](header-menus.md): inhaltsabhängige Breite mit 20-rem-Referenz und 40-rem-Obergrenze, auf schmalen Bildschirmen zusätzlich begrenzt; Textumbrüche statt abgeschnittener Namen oder horizontalen Scrollens; Icons an der ersten Zeile und ein eigener schrumpfbarer Textbereich mit `dir="auto"`. Positionierung, offene Menüs beim Größenwechsel, Tastatur und reduzierte Bewegung müssen zur vorhandenen Header-Steuerung passen.

Die Menüprüfung umfasst lange Wortgruppen und überlange Einzelwörter von 320 bis 1440 px, einschließlich des 1200-px-Breakpoints, Hell/Dunkel und mobiler Emulation. Keine persönlichen Domains, Instanzadressen oder absoluten Rechnerpfade in Beispiele und Testdaten übernehmen.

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
3. SAML-Signaturen, Aussteller, Audience, Empfänger, Request-Zuordnung und Ablauf prüfen; parallele Versuche getrennt behandeln. Bei älteren API-Clients zusätzlich State, Verifier und Einmalcodes prüfen.
4. Kontoidentität bei Namensänderung erhalten. Fehlende und inaktive lokale Zuordnungen kontrolliert behandeln.
5. Branding, Dienste-Menü und Profilbild einschließlich fehlendem Bild und abgelaufenem Ticket prüfen.
   Für das Dienste-Menü zusätzlich die [Browser-Abnahme für lange Einträge und Bildschirmgrenzen](header-menus.md#verbindliche-browser-abnahme) ausführen.
6. Freigabeentzug, Kontodeaktivierung, Schlüsselrotation, Dienstlöschung und Portal-Ausfall prüfen. Bestehende lokale Sitzungen entsprechend der eigenen Sitzungsregeln behandeln.

Änderungen an diesem Protokoll müssen mit dem API-Vertrag und bestehenden Installationen abgeglichen werden. Eine Integration ist erst vollständig, wenn Einrichtung, Rotation und Kontozuordnung ohne gemeinsame Serverpfade möglich sind.

## Gemeinsame Oberfläche, Footer und Updater

Die verbindlichen Vorgaben zu Browser-Titeln, Favicon, Bootstrap-Icons, Branding, Burger-Menü, Darstellungsschalter, Passwort-Auge, asynchroner Bedienung und Dialogen stehen in der [Agentenübergabe](AGENT-HANDOFF.md). Die Browser-Titel enden mit dem Firmennamen; mobile Navigation ist unter 1200 px eingeklappt.

Produktionsportal, Stromplaner, Production Cloud, vCard CMS und Tourlabel Creator verwenden den gemeinsamen lokal gebündelten Footer aus [`src/portal-updater/footer.php`](../src/portal-updater/footer.php): eine Zeile mit Copyright und aktueller Jahreszahl, GitHub und für Admins Updates. Unter 576 px entfallen Toolname und sichtbare Linktexte; zugänglich beschriftete Symbole bleiben erhalten. Hintergrund und Farben folgen dem Darstellungsmodus; im Druck wird der Footer ausgeblendet. Keine zusätzliche Versions- oder „Aktuell“-Anzeige im Footer.

Neue Tools übernehmen den gemeinsamen Updater mit passendem Repository und Schutz der lokalen Laufzeitdaten. **Ohne ausdrücklichen Release-Auftrag keine Versionsänderungen, Tags oder GitHub-Releases, auch keine Entwürfe.** Commit und Push sind keine Release-Freigabe. Details und Abnahmeliste: [Agentenübergabe](AGENT-HANDOFF.md#6-gemeinsamer-footer-und-updater).
