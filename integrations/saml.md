# SAML 2.0 im Produktionsportal

Das Portal bietet zusätzlich zur Portal-API einen SAML-Identity-Provider. Stromplaner, Production Cloud, vCard CMS, Tourlabel Creator und Rider Generator verwenden SAML für neue Anmeldungen. Die Portal-Anmeldung selbst bleibt der zentrale Passwortzugang. Bestehende Konten, Portal-IDs, Rollen und persönliche Freigaben werden übernommen.

## Voraussetzungen und Reihenfolge

1. Zuerst das Portal aktualisieren: Für SAML benötigt es **PHP 8.3+, OpenSSL, DOM und zlib**. Die bisherige Portal-API bleibt verfügbar. Ein Portal unter PHP 8.2 bietet keine SAML-Anmeldung an.
2. Danach die Unter-Tools aktualisieren. Sie benötigen für SAML **PHP 8.2+, OpenSSL, DOM, zlib und cURL**. Die Bibliotheken werden lokal mitgeliefert; Composer auf dem Webserver ist nicht erforderlich.
3. Die bisherigen Kopplungsdaten und Kontozuordnungen bleiben gültig. Aktive Kopplungen verwenden beim nächsten Login automatisch SAML. Zuerst mit einem freigegebenen Portaladministrator prüfen, dass sein bisheriges Tool-Konto und seine Fachrechte richtig zugeordnet sind.
4. Bei aktiver Kopplung sind lokale Passwortanmeldungen, `local=1` und bereits eröffnete lokale Sitzungen der Unter-Tools gesperrt. Ein Portalausfall schaltet sie nicht automatisch wieder frei. Ungekoppelte beziehungsweise bewusst deaktivierte Kopplungen behalten den eigenständigen lokalen Betrieb und ihre vorhandenen Passwortdaten.

Ein Commit auf `main` ist kein Update-Release. Versionsnummern und Releases werden nur nach ausdrücklicher Freigabe geändert.

## Externe SAML-Anwendungen

Unter **System → Dienste koppeln → SSO-Dienst hinzufügen → SAML für externe Anwendungen** die Metadaten-Adresse eintragen oder XML einfügen und **Metadaten laden und prüfen** wählen. Entity-ID und verfügbare HTTPS-ACS-Adressen mit HTTP-POST werden als Vorschau übernommen; bei mehreren ACS-Adressen die passende auswählen. Name, Startadresse und persönliche Freigaben ergänzen und erst nach Prüfung speichern. Der reine SAML-Modus benötigt keinen Portal-API-Schlüssel und nimmt keine Portal-API-Aufrufe an. Metadaten ändern bestehende Dienste erst beim ausdrücklichen Speichern; öffentliche SP-Zertifikate werden nicht als neue Vertrauensregel für Requests aktiviert.

Für eine manuelle Einrichtung einen Dienst mit seiner Startadresse anlegen. Unter **Abweichende Rücksprungadresse** die genaue HTTPS-ACS-URL des Service Providers eintragen; Antwortbindung ist HTTP-POST. Unter **SAML für externe Anwendungen** dessen Entity-ID (HTTPS oder URN) hinterlegen. Ohne eigene Angabe verwendet das Portal `urn:production-portal:service:` gefolgt von der Dienst-ID. Verschiedene Dienste dürfen dieselbe ACS-URL verwenden, ihre Entity-IDs müssen eindeutig sein.

Unter **System → Dienste koppeln** werden IdP Entity-ID, SSO-Adresse und das öffentliche X.509-Signaturzertifikat im PEM-Format direkt mit Kopierbuttons angezeigt. Nach einem bestätigten Zertifikatswechsel aktualisieren sich die angezeigten Werte. Der private Schlüssel wird nicht ausgegeben.

Die IdP-Metadaten sind über den Link in der Dienstverwaltung erreichbar, beispielsweise `https://portal.example.org/index.php?saml=metadata`. Sie enthalten Entity-ID, Signaturzertifikat und den HTTP-Redirect-Anmeldeendpunkt. Der Service Provider muss die Metadaten über einen vertrauenswürdigen Weg übernehmen und das Zertifikat fest konfigurieren. Die Portal-Adresse einschließlich vorhandener Basisparameter ist die IdP-Entity-ID.

Danach die gewünschten Portalkonten persönlich für den Dienst freigeben. Auch Administratoren brauchen eine Freigabe. Die SAML-NameID ist die stabile Portal-Konto-ID als String mit Format `persistent`. Eine externe Anwendung muss Konten anhand von **IdP-Entity-ID und NameID** zuordnen. Keine automatische Zusammenführung nach E-Mail oder Benutzername. Attribute sind `username`, `name`, `email`, `first_name` und `last_name`. Optional überträgt das Portal dienstbezogene Rollen als `urn:roles`; die Zielanwendung bildet diese ausdrücklich auf ihre Fachrollen ab (siehe unten).

Unterstützt werden SP-initiierte HTTP-Redirect-AuthnRequests und signierte HTTP-POST-Antworten einschließlich signierter Assertions. Die ACS-Adresse muss exakt registriert sein. Reine externe SAML-Dienste dürfen vollständige HTTPS-ACS-Adressen einschließlich fester URL-Parameter und Unterpfade verwenden, beispielsweise `https://wordpress.example.org/wp-login.php?saml_acs` oder `https://service.example.org/acs?handler=saml&tenant=example`. Metadaten-Import und Speicherung erhalten diese Adressen unverändert; Anmeldeanfragen mit geänderten, zusätzlichen, fehlenden oder umgeordneten Parametern werden abgewiesen. Es gibt keine anwendungsspezifische Freigabeliste. API-Kopplungen bleiben parameterfrei. Nicht angeboten werden IdP-initiierte Anmeldungen ohne vorausgehenden Request, Artifact-/SOAP-Bindings und SAML Single Logout. Portal-Logout beendet daher weiterhin keine bereits eröffneten App-Sitzungen. SAML-Anfragen dürfen unsigniert sein; die Gegenstelle muss Portalantwort und Assertion gegen das konfigurierte Zertifikat prüfen. Anwendungen, die andere Bindings oder zusätzliche Protokollfunktionen zwingend benötigen, sind damit nicht automatisch kompatibel.

## Optionale Verschlüsselung der Assertions

Wie beim allgemeinen SP-Zertifikatsmodell von [SchulIT/idp](https://github.com/SchulIT/idp) wird das öffentliche Zertifikat pro Dienst hinterlegt. Unter **System → Dienste koppeln → Dienst bearbeiten → SAML-Assertion verschlüsseln** das öffentliche **SP-Verschlüsselungszertifikat** im PEM-Format eintragen und **Assertions für diesen Dienst verschlüsseln** aktivieren. Das ist das Zertifikat der Zielanwendung, nicht das IdP-Signaturzertifikat des Portals. Der zugehörige private Schlüssel bleibt ausschließlich in der Zielanwendung; das Portal nimmt keine privaten Schlüssel entgegen.

Der Metadaten-Import bietet X.509-Zertifikate aus `KeyDescriptor use="encryption"` sowie ohne `use` an. Reine Signaturzertifikate (`use="signing"`) werden nicht automatisch als Verschlüsselungszertifikat übernommen. Bei mehreren Zertifikaten anhand des SHA-256-Fingerabdrucks und der Gültigkeit die richtige Version auswählen; aktuell gültige Kandidaten stehen zuerst. Die Vorschau aktiviert oder speichert die Verschlüsselung nicht automatisch. Abgelaufene beziehungsweise noch nicht gültige Zertifikate sind in der Vorschau gekennzeichnet und können nicht zur aktiven Verschlüsselung gespeichert werden. Zertifikat und SP-Entity-ID vor dem Speichern über einen vertrauenswürdigen Weg prüfen; Metadaten sind keine automatisch vertrauenswürdige Quelle.

Das Portal signiert zunächst die Assertion, verschlüsselt die vollständige signierte Assertion mit **AES-256-GCM** und einem frischen Sitzungsschlüssel und verpackt diesen Schlüssel mit **RSA-OAEP (`rsa-oaep-mgf1p`)** für den SP. Anschließend wird die gesamte Antwort einschließlich `EncryptedAssertion` signiert. Verwendet werden die lokal gebündelten SAML2-/XMLSecLibs-Bibliotheken. Benötigt wird ein aktuell gültiges öffentliches RSA-Zertifikat mit 2048 bis 8192 Bit; enthält es eine Key-Usage-Einschränkung, muss diese Key Encipherment erlauben. Die SP-Bibliothek muss diese XML-Encryption-Verfahren unterstützen. Es gibt keinen automatischen Rückfall auf unverschlüsselte Assertions bei einem Zertifikats- oder Verschlüsselungsfehler.

Bestehende Dienste bleiben unverändert und senden weiterhin signierte, unverschlüsselte Assertions, bis die Verschlüsselung für diesen Dienst ausdrücklich aktiviert wird. Dienst-ID, Kopplungsschlüssel, Konten, Freigaben, NameID und Attribute einschließlich `urn:roles` bleiben erhalten. Bereits geöffnete ältere Verwaltungsformulare verändern die Verschlüsselungseinstellung nicht. Schlüsselrotation der Portal-API und Rotation des IdP-Signaturzertifikats ersetzen das SP-Zertifikat nicht. Ein bewusster Wechsel des SP-Zertifikats erfolgt über die Dienstverwaltung; der passende private Schlüssel muss im SP vorliegen. Die Deaktivierung kann das öffentliche Zertifikat für eine spätere Aktivierung erhalten.

**WordPress:** Zuerst ein SP-Schlüsselpaar im SAML-Plugin konfigurieren und die Metadaten mit dem öffentlichen Verschlüsselungszertifikat neu erzeugen. Diese im Portal beim bestehenden Dienst laden, das richtige Zertifikat auswählen, Verschlüsselung anhaken und speichern. Die SAML-Anmeldung zunächst bei ausgeschaltetem **Reject Unencrypted Assertions** testen. Nach erfolgreicher Anmeldung die Option in WordPress aktivieren und erneut testen; eine bestehende Administratorsitzung während der Umstellung geöffnet lassen. Die komplette Antwort und die entschlüsselte Assertion müssen weiterhin signaturgeprüft werden.

`tests/saml-encryption.php` prüft mit einem unabhängigen OneLogin-SP-Toolkit signierte und verschlüsselte Antworten bei erzwungener Assertion-Verschlüsselung einschließlich stabiler Identität und Rollen. `tests/saml-encryption-browser.cjs` prüft Zertifikatsauswahl, ausdrückliches Speichern, Fehlerfälle, ungespeicherte Eingaben und mobile Darstellung.

## Zentrale Rollen pro Nutzer und Dienst

Unter **System → Dienste koppeln → Dienst bearbeiten → Dienstrollen (SAML)** über **Rolle hinzufügen** eine Rolle anlegen und einen verständlichen Namen eingeben, beispielsweise „Redaktion“. Die Oberfläche erzeugt eine eindeutige SAML-Kennung, zum Beispiel `ROLE_REDAKTION`. Vor dem ersten Speichern kann sie unter **SAML-Kennung** angepasst werden, etwa an eine bereits vorhandene Zuordnung in der Zielanwendung. Gespeicherte Kennungen bleiben unverändert; der sichtbare Rollenname kann bearbeitet werden. Höchstens 50 Rollen pro Dienst sind möglich. Kennungen sind bis zu 128 Zeichen lang und bestehen aus Buchstaben, Zahlen, Punkt, Unterstrich, Doppelpunkt oder Bindestrich; das erste Zeichen ist ein Buchstabe oder eine Zahl.

Die Rollen mit dem Dienst speichern, danach unter **Konten und Rollen zuweisen** die gewünschten Konten freigeben und deren Rollen anhaken. Alternativ unter **Team → Freigegebene Konten** oder beim Anlegen/Bearbeiten eines Kontos zuweisen. Die Rollen stehen direkt unter dem jeweiligen Konto beziehungsweise Dienst. Alle drei Oberflächen bearbeiten dieselben Zuweisungen. Mehrere Rollen je Konto sind möglich. Rollen allein erteilen keine Dienstfreigabe. Die globale Portal-Administratorrolle ist unabhängig und wird nicht automatisch übertragen. Links ohne SSO erhalten keine SAML-Rollen.

**Rolle entfernen** entfernt eine ungenutzte Rolle beim Speichern. Bei bestehenden Zuweisungen zeigt die Oberfläche deren Anzahl und sperrt das Entfernen. Zuerst diese Zuweisungen aufheben und speichern. Vorhandene Rollen aus dem früheren Textkatalog werden automatisch in der Rollenliste dargestellt; Kennungen und Zuweisungen bleiben erhalten.

Die Checkbox **Zentrale Rollen als urn:roles übertragen** aktiviert die Übertragung ausschließlich für diesen Dienst. Bestehende Dienste beginnen ohne diese Übertragung; Konten, bisherige App-Rollen, IDs, Kopplungsschlüssel und Freigaben werden nicht migriert oder überschrieben. Das Deaktivieren erhält Katalog und Zuweisungen. Eine Rolle mit bestehenden Zuweisungen kann erst entfernt werden, wenn diese Zuweisungen zuvor gespeichert entfernt wurden. Freigabeentzug entfernt die betroffenen Rollenzuweisungen, damit sie bei einer späteren Freigabe nicht unbemerkt zurückkehren. Inaktive Konten behalten ihre gespeicherten Zuweisungen, dürfen sich aber nicht anmelden.

Bei aktivierter Übertragung enthält die **signierte Assertion** ein Attribut mit `Name="urn:roles"` und je zugewiesener Kennung einen `AttributeValue`. Ohne zugewiesene Rolle wird das Attribut mit leerer Werteliste gesendet. Bei deaktivierter Übertragung fehlt es vollständig. Groß-/Kleinschreibung der Werte ist relevant. Die Portal-API v1 und ihr Feld `is_admin` ändern sich dadurch nicht.

Die Zielanwendung muss die Rollenübernahme ausdrücklich implementieren beziehungsweise konfigurieren: nur Werte aus einer vollständig geprüften SAML-Antwort des konfigurierten IdP verwenden; ausschließlich bekannte Kennungen auf lokale Rollen abbilden; unbekannte Werte niemals als Administratorrechte interpretieren. Eine leere Werteliste bedeutet bei aktivierter Verwaltung keine zugewiesenen Dienstrollen. Fehlendes Attribut bedeutet, dass die zentrale Übertragung deaktiviert ist; eine Anwendung darf daraus keine automatische lokale Rollenänderung ableiten. Vorhandene Kontozuordnungen und unabhängige lokale Rollen erhalten; eine gewünschte Übernahme und Rücknahme zentral verwalteter Rollen ausdrücklich festlegen. Bestehende Portal-Tools werten das neue Attribut ohne zusätzliche Anpassung nicht automatisch aus.

Für das OneLogin-WordPress-Plugin lautet die Attributzuordnung **Role: `urn:roles`**. Bei der Zuordnung zu WordPress-Rollen genau die im Dienstkatalog vergebenen Kennungen eintragen. Das Portal legt keine WordPress-spezifischen Rollen fest. Wenn WordPress vorhandene Rollen beibehält, werden alte Rechte beim Entzug nicht automatisch entfernt: die Optionen zur Beibehaltung bestehender Rollen, zur Rücksetzung ohne passende Zuordnung und die Standardrolle bewusst konfigurieren. Erst mit einem Testkonto prüfen, bevor bestehende Administratorrechte zentral übernommen werden.

Änderungen werden bei der nächsten SAML-Anmeldung übertragen. Bestehende Sitzungen in externen Anwendungen werden dadurch nicht sofort geändert oder beendet; die Anwendung verantwortet Rollenabgleich und Sitzungsentzug. Das Abschalten der Übertragung setzt bereits übernommene App-Rollen nicht zurück.

## Portal-Tools und ergänzende API

Der authentifizierte Connection-Aufruf liefert unter `saml` die Felder `entity_id`, `sso_url`, `metadata_url`, `certificate`, `sp_entity_id` und `acs_url`. Nicht verfügbare SAML-Unterstützung liefert `null`. Die Tools beziehen diese Angaben serverseitig über ihre bestehende HTTPS-Kopplung. Sie prüfen Portalinstanz, Dienst-ID und ACS-Adresse, bevor sie eine SAML-Anmeldung beginnen. Ein Anmeldeversuch behält seine eigenen Vertrauensdaten; neue Konfiguration ersetzt diese nicht mitten im Versuch.

Jeder Versuch speichert Request-ID, zufälligen RelayState, Kopplungsbindung, Ablauf und internes Rücksprungziel ausschließlich serverseitig. Mehrere ausstehende Versuche werden getrennt gespeichert. Die Antwort muss zum begonnenen Versuch gehören; keine unaufgeforderten Responses akzeptieren. Vor Eröffnung einer Sitzung wird zusätzlich die aktuelle Kopplung und persönliche Freigabe geprüft. Sitzungs-ID nach erfolgreicher Anmeldung erneuern. Die HTTP-POST-Brücke läuft **vor** `session_start`, damit SameSite=Lax-Cookies durch den fremden POST nicht ersetzt werden. Sie setzt keine Sitzung und übernimmt keine Identität; die eigentliche Prüfung erfolgt beim anschließenden gleichseitigen POST.

Dienste-Menüs, Avatare, Branding und Kontenabgleich verwenden weiterhin die Portal-API. Die Assertion enthält dazu `portal_api_code`, einen einmaligen, 60 Sekunden gültigen Code. Das Backend tauscht ihn mit `client_id`, `X-Portal-Key`, `sub` und `code` an `POST ?api=v1/saml-session` gegen die bisherige Identitätsantwort und das backendseitige Dienste-Ticket. Das Ticket selbst steht nicht im Browser-XML. Externe SAML-Anwendungen können dieses zusätzliche Attribut ignorieren. Freigabeentzug, Deaktivierung und Schlüsselwechsel werden weiterhin berücksichtigt.

## Zertifikate und Betrieb

Der IdP erzeugt seinen Signaturschlüssel pro Installation und speichert ihn privat in der bestehenden Portal-SQLite-Datei. Datenbank und private Backups entsprechend schützen; niemals in Git übernehmen. Die Dienstverwaltung zeigt das Ablaufdatum und warnt 30 Tage vorher. **SAML-Zertifikat ersetzen** verlangt eine Bestätigung im Portaldesign. Externe Anwendungen müssen anschließend die neuen Metadaten übernehmen; laufende Anmeldungen neu starten. Portal-Tools beziehen das neue Zertifikat bei ihrem nächsten Anmeldestart über die authentifizierte Verbindung.

Als technische Referenz wurde [SchulIT/idp](https://github.com/SchulIT/idp) geprüft: Datenbankregistrierung von Service Providern, feste ACS-Adressen, Fortsetzen ausstehender Logins und Zertifikatsprüfung. Dessen Symfony-/LightSAML-Stack wird nicht in die bestehende Anwendung kopiert. Das Portal verwendet SimpleSAMLphp SAML2; die Unter-Tools verwenden das OneLogin PHP-SAML Toolkit. Versionen und Abhängigkeiten stehen in den jeweiligen lokal gebündelten `saml/composer.lock`-Dateien, die Lizenzen liegen bei den Bibliotheken.

## Prüfung

`tests/saml.php` im Portal erzeugt in einem übergebenen privaten temporären Testordner den IdP und synthetische Antworten. Dasselbe Testskript in jedem Unter-Tool erzeugt Requests und prüft Antworten mit dessen eigener Bibliothek. Reihenfolge mit PHP 8.3+:

```sh
php tests/saml.php "$FIXTURE_DIR" init
# Im Checkout des zu prüfenden Unter-Tools:
php tests/saml.php "$FIXTURE_DIR" begin
# Im Portal-Checkout:
php tests/saml.php "$FIXTURE_DIR" issue
# Im Unter-Tool:
php tests/saml.php "$FIXTURE_DIR" verify
```

`FIXTURE_DIR` ist ein neu angelegter privater temporärer Ordner; keine Produktionskonfiguration verwenden. Der Tourlabel Creator bietet zusätzlich `SSO_ROOT` für `tests/portal_integration.php`. Geprüft werden Identitätserhalt, Signaturen, Aussteller, Audience, Zieladresse, Request-Zuordnung, Ablauf, parallele Versuche, Einmalverwendung und Freigabeprüfung. Vor produktivem Betrieb zusätzlich die konkreten Webserver-Routen, Sitzungscookies, Konto-/Adminzuordnungen und externen Service Provider prüfen.

## Weiterleitung und Abmelden

Die SAML-Übergabeseite übernimmt Firmenname, Logo, Farben und Darstellungsmodus des Portals. Sie sendet die Antwort automatisch an die registrierte ACS-Adresse. Ein dauerhaft sichtbarer Button **Weiter** erlaubt denselben POST auch ohne automatische Weiterleitung. Keine künstliche Wartezeit und keine Änderung der Identitäts- oder Freigabeprüfung.

Nach dem Abmelden zeigen gekoppelte Tools dieselben Aktionen: **Erneut anmelden** startet einen neuen SP-initiierten SAML-Versuch, **Überall abmelden** öffnet die zentrale Portal-Adresse mit `page=logout`. Bestehende Basisparameter der konfigurierten Portal-Adresse bleiben erhalten. Keine Betreiber-Domain fest einbauen und keine Rücksprungadresse aus Browserparametern übernehmen.

`GET ?page=logout` zeigt eine Bestätigung und verändert keine Anmeldung. Erst ein gleichseitiger POST mit gültigem Portal-CSRF-Token beendet die zentrale Sitzung und den Remember-me-Zugang auf diesem Gerät. Ist die Portalsitzung bereits beendet, erscheint direkt die Abmeldebestätigung. Der erneute Einstieg erfolgt über einen ausdrücklich gewählten Anmeldelink. Dies entspricht der Trennung bei SchulIT; es ist kein SAML Single Logout und beendet nicht sofort bereits offene Sitzungen anderer Anwendungen oder anderer Geräte. Die Oberfläche benennt diese Grenze ausdrücklich. Ohne aktive Kopplung bleiben lokale Anmeldung und Passwortdaten erhalten; ein zentraler Abmeldelink wird dann nicht angezeigt.
