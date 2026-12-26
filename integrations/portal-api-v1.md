# Produktionsportal API v1

Die Schnittstelle ist für Webanwendungen mit eigenem Backend gedacht. Eine Anwendung setzt die Integration einmal um. Danach richten Administratoren jede Verbindung über die Oberflächen ein. Die API hat ein eigenes Protokoll und ist kein OAuth- oder OpenID-Connect-Anbieter. Zusätzlich bietet das Portal [SAML 2.0](saml.md) als Anmeldeverfahren; die API bleibt für Freigaben, Konten und Personalisierung bestehen.

Die praktische Umsetzung beschreibt der [Integrationsleitfaden](README.md). Betreiberanforderungen und die vollständige Abnahme für neue Tools stehen in den [verbindlichen Agentenhinweisen](AGENT-HANDOFF.md). Dieser API-Vertrag ist die verbindliche Referenz für Version 1; Beispiele ersetzen ihn nicht.

## Verbindung in der Oberfläche einrichten

1. Im Portal unter **System → Dienste koppeln → SSO-Dienst hinzufügen** den Namen und die HTTPS-Startadresse der Anwendung hinterlegen. Standardmäßig hängt das Portal `/portal-login` an die Startadresse an und lässt etwaige URL-Parameter weg. Bei einer anderen Rücksprungroute die von der Anwendung angezeigte HTTPS-Rücksprungadresse unter **Abweichende Rücksprungadresse** eintragen. API-Rücksprungadressen dürfen keine URL-Parameter enthalten. Für reine externe SAML-Dienste können vollständige HTTPS-ACS-Adressen einschließlich fester URL-Parameter registriert werden. Diese werden beim SAML-Login exakt abgeglichen; Anfragen dürfen weder das Ziel noch seine Parameter verändern.
2. Die gewünschten Portalkonten für den Dienst freigeben: unter **Team → Freigegebene Konten**, in der Kontoverwaltung oder direkt beim Anlegen/Bearbeiten des Dienstes. Alle Wege bearbeiten dieselben Freigaben; auch Administratoren brauchen eine persönliche Freigabe.
3. Die angezeigte Portal-Adresse, Dienst-ID und den Kopplungsschlüssel in die SSO-Einstellungen der Anwendung übernehmen. Die Anwendung prüft die Verbindung serverseitig und vergleicht die zurückgegebene Rücksprungadresse mit ihrem eigenen Endpunkt.
4. Die Anwendung ordnet die Portalidentität `(iss, sub)` einem eigenen Konto zu. Rollen und Rechte innerhalb der Anwendung verwaltet die Anwendung selbst. Optional kann sie die dienstbezogenen SAML-Rollen aus `urn:roles` gemäß [SAML-Rollenvertrag](saml.md#zentrale-rollen-pro-nutzer-und-dienst) ausdrücklich übernehmen; API-Felder bleiben unverändert.

Die Anwendung speichert den Kopplungsschlüssel serverseitig im bestehenden Geheimnisspeicher. Schlüssel stehen nie in URLs und gehen nie an Browser oder Logs. Die Anwendung prüft HTTPS-Zertifikate und sendet den Schlüssel nur an die konfigurierte Portalinstanz. Sie folgt bei authentifizierten Anfragen keinen Redirects.

## Endpunkte

Portal-Adresse im Beispiel ist `https://portal.example.org/index.php`. Antworten sind JSON und sollen nicht zwischengespeichert werden.

| Anfrage | Zweck |
| --- | --- |
| `GET ?api=v1` | Liefert `version`, `issuer`, `authorization_endpoint`, `connection_endpoint`, `exchange_endpoint`, `accounts_endpoint`, `services_endpoint`, `avatar_endpoint` und `profile_endpoint`. |
| `POST ?api=v1/connection` | Prüft die Kopplung und liefert `version`, `issuer`, `client_id`, `redirect_uri` und `branding`. |
| `GET ?client_id=…&state=…&challenge=…` | Browser-Weiterleitung zur Portalanmeldung. |
| `POST ?api=v1/exchange` | Tauscht einen einmaligen Code gegen `iss`, `sub` und den Anzeigenamen `name` und `username`. |
| `POST ?api=v1/accounts` | Liefert `issuer`, `client_id` und die aktiven, für diesen Dienst freigegebenen `accounts`; zusätzliche Profil- und Rollenfelder sind unten beschrieben. |
| `POST ?api=v1/services` | Liefert mit `sub` und dem zeitlich begrenzten `ticket` aus dem Codeaustausch die für das Konto sichtbaren Dienste. |
| `POST ?api=v1/avatar` | Liefert mit demselben `sub` und `ticket` das eigene Profilbild unter `avatar` als `type` und Base64-`data`, oder `null`. Die Antwort enthält zusätzlich `issuer`, `client_id` und `sub`. |
| `POST ?api=v1/profile` | Liefert für ein aktives freigegebenes Konto Profildaten über `sub`, ohne Benutzerticket; siehe „Profildaten für Kontaktentwürfe“. |

Für die POST-Anfragen sendet das Backend den Kopplungsschlüssel im Header `X-Portal-Key` und die Dienst-ID als `client_id` im Body (`application/x-www-form-urlencoded`). Prüfung und Codeaustausch erfolgen über HTTPS. Ein ungültiger Schlüssel oder gelöschter Dienst liefert HTTP 401 mit `invalid_client`. Ein ungültiger, abgelaufener oder bereits eingelöster Code liefert HTTP 400 mit `invalid_grant`.

Der Dienstewähler verwendet `services_ticket` aus dem Codeaustausch ausschließlich serverseitig. `services_expires` gibt den Ablaufzeitpunkt als Unix-Zeit an. Die API prüft bei jedem Abruf die Freigabe, das aktive Portalkonto und die ursprüngliche Portalsitzung erneut. Tickets sind opake, serverseitig widerrufbare Berechtigungen; das Format bleibt unverändert. Portal-Logout widerruft die zugehörigen Tickets. Anwendungen prüfen ihre Sitzung über `services`, speichern erfolgreiche Antworten höchstens 60 Sekunden und beenden die lokale SSO-Sitzung bei Ablehnung. Sichtbare Seiten verwenden zusätzlich den gemeinsamen Hintergrundcheck; siehe [SAML-Abmeldung](saml.md#zentrale-saml-abmeldung).

## Anmeldung

1. Die Anwendung erzeugt für jeden Login einen unabhängigen `state` und `verifier` aus jeweils 32 kryptografisch zufälligen Bytes. Beide Werte werden als 64 kleingeschriebene Hex-Zeichen kodiert. Die Anwendung speichert sie in der Browsersitzung mit einem kurzen Ablaufdatum, höchstens zehn Minuten.
2. Die Anwendung leitet den Browser zum Autorisierungsendpunkt weiter und sendet `client_id`, `state` und `challenge`. Die Challenge ist der kleingeschriebene Hex-SHA-256 des **Textwerts** von `verifier`.
3. Das Portal prüft die Kontofreigabe und leitet den Browser ausschließlich an die hinterlegte Rücksprungadresse weiter. Es hängt `code` und `state` an. Der Code läuft nach 60 Sekunden ab.
4. Die Anwendung prüft den zurückgegebenen `state` gegen die eigene Sitzung und verbraucht den ausstehenden Login. Anschließend sendet ihr Backend `code` und den ursprünglichen `verifier` zusammen mit den Kopplungsdaten an den Exchange-Endpunkt.
5. Die Anwendung prüft `iss` gegen die konfigurierte Portal-Adresse, löst `(iss, sub)` gegen ihre Kontozuordnung auf und eröffnet eine neue lokale Sitzung für das zugeordnete aktive Konto. Fehlende Zuordnungen führen zu einem Fehler. `sub` ist ein String und innerhalb einer Portalinstanz eine stabile Konto-ID.

Freigaben werden bei Ausgabe und Einlösung des Codes geprüft. Das Ersetzen des Schlüssels und das Entfernen eines Dienstes machen seine offenen Codes ungültig. Bereits eröffnete lokale SSO-Sitzungen müssen über ihr sitzungsgebundenes Ticket erneut geprüft werden.

## Personalisierung

Der Connection-Endpunkt liefert unter `branding` den Firmennamen (`company_name`), die Haupt- und Headerfarbe (`primary_color`, `header_color`), die Darstellungspräferenz (`theme` mit `system`, `light` oder `dark`) und die absolute HTTPS-Adresse des Logos (`logo_url` oder `null`). Die Anwendung kann die Werte bei der Kopplung und später regelmäßig abrufen. Sie behandelt Firmennamen als Text, validiert Farben als sechsstellige Hex-Werte und lädt das Logo ohne Kopplungsschlüssel von der Portalinstanz. Vorübergehende Abruffehler können mit der zuletzt gültigen Personalisierung überbrückt werden.

## Profildaten für Kontaktentwürfe

`accounts` liefert zusätzlich `first_name`, `last_name`, `email` und `avatar_available` (0/1). Fehlende Profildaten bleiben leer. Discovery nennt außerdem `profile_endpoint`.

`POST ?api=v1/profile` mit `client_id`, `X-Portal-Key` und `sub` liefert `issuer`, `client_id`, `sub`, `first_name`, `last_name`, `email` und `avatar` (wie beim Avatar-Endpunkt: `type` und Base64-`data`, oder `null`). Der authentifizierte Dienst darf nur Profile aktiver, aktuell für ihn freigegebener Konten abrufen; andernfalls HTTP 403 `account_not_granted`. Ein Login-Ticket ist für diesen serverseitigen Provisionierungsabruf nicht nötig. Schlüssel dürfen deshalb ausschließlich im Backend verbleiben. Antworten sind `no-store`; Bilder sind auf 5 MiB beschränkt und werden einzeln abgerufen, nicht in der Kontoliste übertragen.

Mit einer Dienstfreigabe können gekoppelte Anwendungen diese Daten zur Erstellung eines Kontaktentwurfs übernehmen. Sie prüfen Issuer, Dienst-ID, Konto-ID, Bildtyp, Größe und Bildinhalt. Das vCard CMS übernimmt das Bild einmalig als eigenständige Mitarbeiterfoto-Kopie; Entwürfe bleiben unveröffentlicht. Vorhandene Karten und spätere manuelle Änderungen werden nicht automatisch überschrieben. Das private Kontomenü verwendet weiterhin den ticketgeschützten Avatar-Endpunkt.

## Administratorrolle

Der authentifizierte Accounts-Endpunkt liefert zusätzlich `is_admin` als Zahl 0 oder 1 aus der zentralen Benutzerverwaltung. Die Angabe gilt ausschließlich für aktive, für den anfragenden Dienst freigegebene Konten. Das vCard CMS prüft Issuer und Dienst-ID und akzeptiert nur boolesche Werte oder die Zahlen 0/1. Ein bestätigter SSO-Admin erhält vollständige CMS-Adminrechte; nach Entzug gelten wieder seine lokalen Rechte. Die Anwendung prüft Änderungen spätestens bei der nächsten Sitzungsprüfung nach 60 Sekunden und verlangt bei geänderter Rolle eine neue Anmeldung. Browserparameter oder Anzeigenamen vergeben keine Rechte.

## SSO-Einstieg über die Dienstekachel

Beim authentifizierten Connection-Aufruf kann die Anwendung optional `launch_uri` übermitteln. Zulässig sind die bereits registrierte Rücksprungadresse und der danebenliegende `/admin`-Einstieg (bei Callback `/portal-login`); andere Werte liefern HTTP 400 `invalid_launch_uri`. Das Portal speichert das Ziel separat in `portal_clients.launch_uri`, bevorzugt es für Dienstekacheln und Dienstemenüs und bestätigt es als `launch_uri` in der Antwort. Die öffentliche Basisadresse bleibt erhalten. Ohne Parameter bleibt die Startadresse unverändert. Damit können Anwendungen mit öffentlicher Startseite die Dienstekachel direkt zur geschützten Anmeldung führen, ohne die bestehende Rücksprungadresse zu ändern. Das vCard CMS registriert `/admin`. Dieser geschützte Einstieg startet bei Bedarf die SSO-Anmeldung über `/portal-login`; der Callback bleibt unverändert. Das CMS verlangt die ausdrückliche Bestätigung des registrierten Ziels.

## Letzten Administrator erhalten

Ein Client kann beim Connection-Aufruf `require_admin=1` senden. Das Portal aktiviert den Schutz nur, wenn mindestens ein aktiver zentraler Admin für diesen Dienst freigegeben ist; andernfalls HTTP 400 `admin_required`. Danach darf die Freigabeverwaltung dieses Dienstes nicht ohne einen aktiven Admin gespeichert werden. Die Prüfung und Änderung erfolgen in derselben Transaktion. Das Merkmal `portal_clients.require_admin` wird bei bestehenden Datenbanken automatisch mit dem Standardwert 0 ergänzt; Dienste ohne diese Anforderung ändern ihr Verhalten nicht.

## Änderungsbenachrichtigungen

Connection akzeptiert optional `notify_uri` und `notify_token` (64 zufällige Hex-Zeichen). Zulässig ist ausschließlich der registrierte Callback-Pfad mit `portal-sync` statt `portal-login`; die akzeptierte URI wird als `notify_uri` bestätigt. Meldungen werden dauerhaft vorgemerkt und als HTTPS-POST mit `Content-Type: application/json`, Header `X-Portal-Notify` und JSON `issuer`, `client_id`, `event` (64 Hex-Zeichen) zugestellt. Der Empfänger prüft alle Angaben und antwortet 202 auch bei einer bereits verarbeiteten Event-ID. Die Nachricht ist ausschließlich ein Änderungshinweis; aktuelle Berechtigungen müssen separat über Accounts gelesen werden. Sie enthält keine Rechte oder Profildaten. Der Empfänger muss vor einer API-Rückfrage antworten, damit ein einzelner SSO-PHP-Worker nicht blockiert wird.

Gescheiterte Meldungen bleiben vorgemerkt; erneut versucht wird nach 60 Sekunden bei weiteren Portalaufrufen oder über `php scripts/dispatch_notifications.php`. Der Dispatcher sendet höchstens drei Meldungen je Aufruf, mit gültigem HTTPS, öffentlicher IP-Prüfung, DNS-Pinning und ohne Redirects. Dienste ohne registrierten Benachrichtigungsempfänger bleiben unverändert.

### Automatische Migration von CMS-Verbindungen

Das CMS sendet bei der Connection zusätzlich `application_id=vcard-cms`. Das Portal speichert diese Kennung nach Client-Authentifizierung und setzt den danebenliegenden `/admin`-Einstieg. Bei der Initialisierung werden bestehende Verbindungen mit dieser Kennung oder eindeutigem vCard-Dienstnamen automatisch entsprechend nachgezogen. Voraussetzung ist der registrierte HTTPS-Callback `/portal-login`; Basisadresse und Callback bleiben unverändert. Andere Dienste werden nicht umgestellt. Die Migration ist idempotent. Bei individuell benannten Altverbindungen ohne Anwendungskennung wird die Kennung beim erneuten Speichern der Verbindung in der CMS-Oberfläche authentifiziert registriert. Eine feste Installationsdomain ist kein Erkennungsmerkmal.

Die Reihenfolge im `services`-Array entspricht der vom Portal-Admin gespeicherten Dienstreihenfolge. Freigabefilter und Ausschluss des aufrufenden Dienstes bleiben bestehen. Clients können die Einträge in dieser Reihenfolge darstellen; zusätzliche Sortierfelder werden nicht übertragen.

Zusätzliche Dienste ohne SSO werden im `services`-Array nur ausgegeben, wenn das betreffende aktive Portalkonto dafür persönlich freigegeben ist. Administratorstatus ersetzt diese Freigabe nicht. Ein Entzug entfernt den Link auch aus dieser Dienstliste; bestehende Formate und Reihenfolge bleiben unverändert.

## SAML-Ergänzung

Der authentifizierte Connection-Endpunkt liefert zusätzlich `saml` mit `entity_id`, `sso_url`, `slo_url`, `metadata_url`, `certificate`, `sp_entity_id` und `acs_url`, beziehungsweise `null`, wenn SAML auf dem Server nicht verfügbar ist. Die bisherigen Felder bleiben unverändert.

`POST ?api=v1/saml-session` verwendet die bestehende Dienstauthentifizierung und nimmt `sub` und `code` entgegen. Der Code stammt aus dem SAML-Attribut `portal_api_code`, ist dienst-/kontogebunden, 60 Sekunden gültig und einmal verwendbar. Die Antwort entspricht dem bisherigen erfolgreichen Exchange mit `iss`, `sub`, `name`, `username`, `services_ticket` und `services_expires`. Bei ungültigem Code gilt HTTP 400 `invalid_grant`. Die gültige SAML-Antwort muss vor diesem Aufruf unabhängig geprüft sein. Siehe [SAML-Leitfaden](saml.md).

## Geführte Kopplung

Discovery enthält zusätzlich `pairing_supported: true`. `GET portal-setup.php` eines kompatiblen Tools liefert lediglich `version: 1` und `application`; keine Laufzeitkonfiguration oder Geheimnisse. Der Portal-Assistent prüft die Kennung und leitet eine feste Einstellungsroute innerhalb der eingegebenen Tool-Adresse ab.

Die bestätigungspflichtige Einrichtung und der neue Endpunkt `POST ?api=v1/pairing` sind im [Kopplungsleitfaden](guided-pairing.md) beschrieben. Dieser Endpunkt benötigt den einmaligen `code` und den ursprünglichen serverseitigen `verifier`, keinen bestehenden Kopplungsschlüssel. Die Antwort enthält `issuer`, `client_id`, `redirect_uri` und `key_hash`. Alle bestehenden API-Endpunkte und manuellen Schlüssel bleiben kompatibel. Ein reiner externer SAML-Dienst hat `api_enabled=0` und kann diese Zusatz-API nicht verwenden.

## Dienstwechsel über die Portal-Weiterleitungsseite

`services` liefert je Eintrag zusätzlich die optionale `launch_url`: die konfigurierte Portal-Adresse, erweitert um `launch` mit einem vom Portal vergebenen Dienstschlüssel. `url` bleibt die unveränderte eigentliche Startadresse. Beispiel: `https://portal.example.org/index.php?launch=client%3Aexample`. Vorhandene Portal-Queryparameter bleiben erhalten.

Für Dienste-Menüs `launch_url` bevorzugen. Nur die exakt konfigurierte Portal-Adresse mit dem zusätzlichen Parameter `launch=(client|link|sso):Kennung` akzeptieren; keine fremden Endpunkte, weiteren Parameter oder Fragmente übernehmen. Die Kennung enthält 1–128 ASCII-Buchstaben, Ziffern, `_` oder `-`; der Doppelpunkt ist in der URL als `%3A` kodiert. Ohne dieses Feld bei älteren Portalen bleibt die validierte `url` verwendbar. Das Feld ist kein Ticket und enthält keine Zugangsdaten. Tickets und Kopplungsschlüssel bleiben ausschließlich im Backend.

Das Menü öffnet weiterhin einen neuen Tab mit `noopener noreferrer`. Dort prüft das Portal die aktuelle Anmeldung und persönliche Freigabe erneut und zeigt vor dem Aufruf der gespeicherten Startadresse seine gebrandete Weiterleitungsseite. Ohne Portalsitzung zuerst anmelden; der gewählte Dienst bleibt erhalten. Entzogene oder gelöschte Dienste werden nicht geöffnet. Zuerst das Portal, danach die Tools aktualisieren; vorhandene Menü-Caches laufen mit ihren bisherigen kurzen Fristen aus. SAML, Zieladressen, Konten und Freigaben ändern sich dadurch nicht.
