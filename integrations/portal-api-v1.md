# Produktionsportal API v1

Die Schnittstelle ist für Webanwendungen mit eigenem Backend gedacht. Eine Anwendung setzt die Integration einmal um. Danach richten Administratoren jede Verbindung über die Oberflächen ein. Die API hat ein eigenes Protokoll und ist kein OAuth- oder OpenID-Connect-Anbieter.

Die praktische Umsetzung und Abnahme beschreibt der [Integrationsleitfaden](README.md). Dieser API-Vertrag ist die verbindliche Referenz für Version 1; Beispiele ersetzen ihn nicht.

## Verbindung in der Oberfläche einrichten

1. Im Portal unter **System → Dienste koppeln → SSO-Dienst hinzufügen** den Namen und die HTTPS-Startadresse der Anwendung hinterlegen. Standardmäßig hängt das Portal `/portal-login` an die Startadresse an und lässt etwaige URL-Parameter weg. Bei einer anderen Rücksprungroute die von der Anwendung angezeigte HTTPS-Rücksprungadresse unter **Abweichende Rücksprungadresse** eintragen. Rücksprungadressen dürfen keine URL-Parameter enthalten.
2. Unter **Team → Freigegebene Konten** die gewünschten Portalkonten für den Dienst freigeben.
3. Die angezeigte Portal-Adresse, Dienst-ID und den Kopplungsschlüssel in die SSO-Einstellungen der Anwendung übernehmen. Die Anwendung prüft die Verbindung serverseitig und vergleicht die zurückgegebene Rücksprungadresse mit ihrem eigenen Endpunkt.
4. Die Anwendung ordnet die Portalidentität `(iss, sub)` einem eigenen Konto zu. Rollen und Rechte innerhalb der Anwendung verwaltet die Anwendung selbst.

Die Anwendung speichert den Kopplungsschlüssel serverseitig im bestehenden Geheimnisspeicher. Schlüssel stehen nie in URLs und gehen nie an Browser oder Logs. Die Anwendung prüft HTTPS-Zertifikate und sendet den Schlüssel nur an die konfigurierte Portalinstanz. Sie folgt bei authentifizierten Anfragen keinen Redirects.

## Endpunkte

Portal-Adresse im Beispiel ist `https://portal.example.org/index.php`. Antworten sind JSON und sollen nicht zwischengespeichert werden.

| Anfrage | Zweck |
| --- | --- |
| `GET ?api=v1` | Liefert `version`, `issuer`, `authorization_endpoint`, `connection_endpoint` `exchange_endpoint`, `accounts_endpoint`, `services_endpoint` und `avatar_endpoint`. |
| `POST ?api=v1/connection` | Prüft die Kopplung und liefert `version`, `issuer`, `client_id`, `redirect_uri` und `branding`. |
| `GET ?client_id=…&state=…&challenge=…` | Browser-Weiterleitung zur Portalanmeldung. |
| `POST ?api=v1/exchange` | Tauscht einen einmaligen Code gegen `iss`, `sub` und den Anzeigenamen `name` und `username`. |
| `POST ?api=v1/accounts` | Liefert `issuer`, `client_id` und die aktiven, für diesen Dienst freigegebenen `accounts` mit `sub`, `name` und `username`. |

| `POST ?api=v1/services` | Liefert mit `sub` und dem zeitlich begrenzten `ticket` aus dem Codeaustausch die für das Konto sichtbaren Dienste. |
| `POST ?api=v1/avatar` | Liefert mit demselben `sub` und `ticket` das eigene Profilbild unter `avatar` als `type` und Base64-`data`, oder `null`. Die Antwort enthält zusätzlich `issuer`, `client_id` und `sub`. |

Für die POST-Anfragen sendet das Backend den Kopplungsschlüssel im Header `X-Portal-Key` und die Dienst-ID als `client_id` im Body (`application/x-www-form-urlencoded`). Prüfung und Codeaustausch erfolgen über HTTPS. Ein ungültiger Schlüssel oder gelöschter Dienst liefert HTTP 401 mit `invalid_client`. Ein ungültiger, abgelaufener oder bereits eingelöster Code liefert HTTP 400 mit `invalid_grant`.

Der Dienstewähler verwendet `services_ticket` aus dem Codeaustausch ausschließlich serverseitig. `services_expires` gibt den Ablaufzeitpunkt als Unix-Zeit an. Die API prüft bei jedem Abruf die Freigabe und das aktive Portalkonto erneut.

## Anmeldung

1. Die Anwendung erzeugt für jeden Login einen unabhängigen `state` und `verifier` aus jeweils 32 kryptografisch zufälligen Bytes. Beide Werte werden als 64 kleingeschriebene Hex-Zeichen kodiert. Die Anwendung speichert sie in der Browsersitzung mit einem kurzen Ablaufdatum, höchstens zehn Minuten.
2. Die Anwendung leitet den Browser zum Autorisierungsendpunkt weiter und sendet `client_id`, `state` und `challenge`. Die Challenge ist der kleingeschriebene Hex-SHA-256 des **Textwerts** von `verifier`.
3. Das Portal prüft die Kontofreigabe und leitet den Browser ausschließlich an die hinterlegte Rücksprungadresse weiter. Es hängt `code` und `state` an. Der Code läuft nach 60 Sekunden ab.
4. Die Anwendung prüft den zurückgegebenen `state` gegen die eigene Sitzung und verbraucht den ausstehenden Login. Anschließend sendet ihr Backend `code` und den ursprünglichen `verifier` zusammen mit den Kopplungsdaten an den Exchange-Endpunkt.
5. Die Anwendung prüft `iss` gegen die konfigurierte Portal-Adresse, löst `(iss, sub)` gegen ihre Kontozuordnung auf und eröffnet eine neue lokale Sitzung für das zugeordnete aktive Konto. Fehlende Zuordnungen führen zu einem Fehler. `sub` ist ein String und innerhalb einer Portalinstanz eine stabile Konto-ID.

Freigaben werden bei Ausgabe und Einlösung des Codes geprüft. Das Ersetzen des Schlüssels und das Entfernen eines Dienstes machen seine offenen Codes ungültig. Bereits eröffnete lokale Sitzungen verwaltet die jeweilige Anwendung.

## Personalisierung

Der Connection-Endpunkt liefert unter `branding` den Firmennamen (`company_name`), die Haupt- und Headerfarbe (`primary_color`, `header_color`), die Darstellungspräferenz (`theme` mit `system`, `light` oder `dark`) und die absolute HTTPS-Adresse des Logos (`logo_url` oder `null`). Die Anwendung kann die Werte bei der Kopplung und später regelmäßig abrufen. Sie behandelt Firmennamen als Text, validiert Farben als sechsstellige Hex-Werte und lädt das Logo ohne Kopplungsschlüssel von der Portalinstanz. Vorübergehende Abruffehler können mit der zuletzt gültigen Personalisierung überbrückt werden.
