# Produktionsportal

Geplante Vorhaben und vorgemerkte Wünsche stehen in der [Roadmap](ROADMAP.md).

Für SAML-Anmeldung und die verbindliche SSO-Pflicht gekoppelter Tools gilt zusätzlich der [SAML-Leitfaden](integrations/saml.md). Das Portal benötigt dafür PHP 8.3+; zuerst das Portal, danach die Unter-Tools aktualisieren.

Selbst gehostete Browser-Anmeldung für Production Cloud. Jeder Betreiber installiert seine eigene Portalinstanz. Das Portal speichert Konten, Passwort-Hashes und App-Freigaben in einer privaten SQLite-Datei. Die Produktionsdaten und lokalen Rollen bleiben in den jeweiligen Apps. Optional lassen sich [dienstbezogene Rollen zentral verwalten und per SAML übertragen](integrations/saml.md#zentrale-rollen-pro-nutzer-und-dienst); die App muss deren Übernahme ausdrücklich unterstützen.

## Integration weiterer Anwendungen

Für neue Tools und beauftragte Fremdagenten gelten die [verbindlichen Integrations- und Gestaltungsvorgaben samt Abnahmeliste](integrations/AGENT-HANDOFF.md). Sie enthalten auch einen kurzen Startauftrag zum Weitergeben.

Der [Integrationsleitfaden](integrations/README.md) beschreibt Einrichtung, Anmeldung, Kontozuordnung, Branding und Abnahme neuer Apps. Der [API-Vertrag v1](integrations/portal-api-v1.md) ist die verbindliche Schnittstellenreferenz. Neue HTTPS-API-Dienste benötigen keine gemeinsamen Serverpfade oder direkten Datenbankzugriff. Die folgenden lokalen Adapterhinweise betreffen die ältere Production-Cloud-Anbindung.

## Voraussetzungen

- PHP 8.2 oder neuer mit PDO SQLite und SQLite ab 3.35.
- HTTPS für das Portal und Production Cloud. Eigene Subdomains oder Unterpfade sind möglich.
- Neue HTTPS-API-Integrationen können auf getrennten Servern betrieben werden und benötigen weder gemeinsame Dateien noch direkten Portal-Datenbankzugriff. Nur der unten beschriebene historische lokale Adapter setzt gemeinsame Serverpfade und Schreibzugriff auf Portal-SQLite voraus.

## 1. Portal installieren

1. Lade das Repository per SFTP hoch. Lege in Hetzner konsoleH den Ordner `public/` als Zielverzeichnis der Portal-Domain fest. Das übergeordnete Verzeichnis mit `src/`, der Konfiguration und SQLite muss außerhalb des öffentlich erreichbaren Verzeichnisses liegen.
2. Öffne die Portal-Adresse über HTTPS. Schließe die Einrichtung direkt ab. Bis zum ersten Speichern kann jeder Besucher den Assistenten aufrufen und das erste Administratorkonto anlegen.
3. Lege im Assistenten deinen Administrator an und setze die Portal- und App-Adressen. Verwende die tatsächlich erreichbaren HTTPS-Adressen inklusive etwaiger Unterpfade.

| Feld | Beispiel |
| --- | --- |
| HTTPS-Adresse des Portals | `https://portal.example.org/index.php` |
| Production Cloud | `https://cloud.example.org/index.php?page=sso` |

Der Assistent legt `config.local.php` und `portal.sqlite` privat ab. Beide Dateien gehören zur Datensicherung.

## 2. Apps anbinden

**Neue Dienste:** Unter **System → Dienste koppeln** kannst du kompatible Anwendungen über ihre HTTPS-Rücksprungadresse anbinden und Kopplungsdaten erzeugen. Die Konten für gekoppelte Dienste gibst du unter **Team → Freigegebene Konten** frei. Das Protokoll für Anmeldung und Personalisierung ist in der [API-Referenz](integrations/portal-api-v1.md) beschrieben.


**Nur für den historischen lokalen Production-Cloud-Adapter:** Die folgenden Patch- und Dateipfad-Schritte sind keine Einrichtungsvorgabe für neue HTTPS-API-Dienste.

1. Führe im jeweiligen App-Repository `git apply --check /pfad/zum/patch` und anschließend `git apply /pfad/zum/patch` aus. Lade die geänderten Dateien auf den Webspace.
2. Erstelle für jede App eine private Kopie von `integrations/app-config.example.php`. Setze `portal_path` auf den absoluten Pfad zum Portalverzeichnis oberhalb von `public/` und `app` auf die Kennung aus der Tabelle.
3. Ergänze den jeweiligen Verweis in der vorhandenen App-Konfiguration.

| App | Patch | Kennung | Verweis |
| --- | --- | --- | --- |
| Production Cloud | `integrations/production-cloud.patch` | `production-cloud` | In das Array in `config.local.php` eintragen: `'portal_sso_config' => '/privater/pfad/production-cloud-sso.php',` |

## 3. Portal als Administrator verwalten

- **System → Corporate Design** verwaltet Firmenname, Logo, Hauptfarbe, Headerfarbe und die Standarddarstellung. Die Vorschau zeigt Änderungen vor dem Speichern. Angemeldete Benutzer können im Header eine eigene Darstellung für ihren Browser wählen.
- **System → Dienste** verwaltet Namen, Beschreibungen und Startadressen der SSO-Anwendungen. Entfernte Dienste verschwinden aus dem Portal. Pro Dienst kann ein Bootstrap-Icon gewählt werden. Production Cloud verwendet die Rücksprungadresse aus der privaten `config.local.php`. Zusätzliche HTTPS-Dienste lassen sich hier hinzufügen, bearbeiten und entfernen; sichtbar werden sie erst nach persönlicher Freigabe unter Team. Ein Dienst braucht eine eigene SSO-Integration, damit er die Portalanmeldung verwenden kann.
- **Team** verwaltet Benutzer und ihre SSO-Freigaben. Unter **Profil** können angemeldete Benutzer ihren Namen und ihr Profilbild bearbeiten und ihr Passwort ändern.

Beim Update einer bestehenden Installation genügen die aktualisierten Portaldateien. Beim nächsten Aufruf legt das Portal die Tabellen für Design, Logo und Dienste in der vorhandenen `portal.sqlite` an. Bootstrap wird lokal ausgeliefert.

## 4. Benutzer freischalten

Lege die Benutzer nach der Anmeldung als Administrator unter **Team** an und wähle ihre Apps. Bei neuen HTTPS-API-Diensten erfolgt die Zuordnung oder kontrollierte Provisionierung in der Oberfläche der App anhand `(iss, sub)`, ohne gemeinsame Konfigurationsdateien.

**Nur beim historischen lokalen Adapter:** Übernimm die angezeigte Portal-ID als Schlüssel unter `accounts` in der jeweiligen App-Konfiguration. Der Wert ist die ID des bestehenden aktiven Kontos in der App-Tabelle `users`. Beispielsweise ordnet `7 => 42` das Portal-Konto 7 dem lokalen App-Konto 42 zu. App-Freigaben verwaltest du weiterhin unter Team. Passwörter vergeben die Benutzer selbst über den per E-Mail versendeten Einmal-Link.

Teste in einem privaten Browserfenster den Login am Portal und die freigegebene App ohne erneute Passworteingabe. Prüfe den Fall einer fehlenden oder inaktiven lokalen Kontozuordnung. Der Passwort-Login der Apps ist bei aktiver Kopplung gesperrt; ohne aktive Kopplung bleibt er verfügbar. Die Abmeldung am Portal beendet seine Sitzung. Bereits bestehende App-Sitzungen werden in den Apps separat beendet.

## Von einer Auth0-Konfiguration wechseln

Sichere die alte private `config.local.php` und verschiebe sie aus dem Portalverzeichnis, bevor du den neuen Assistenten startest. Lege deine Portalkonten lokal an und ersetze die bisherigen App-Konfigurationen durch Kopien der neuen Vorlage. Wenn die Apps bereits mit den früheren Patches eingerichtet wurden, ändere in beiden App-Einstiegspunkten den Include von `/src/oidc.php` auf `/src/local.php`. Ordne anschließend die neuen numerischen Portal-IDs den vorhandenen App-Konten zu.

## Anmeldung und Sitzungsablauf

Für die Anmeldung kannst du wahlweise deinen **Benutzernamen oder die im Profil hinterlegte E-Mail-Adresse** verwenden. Bei E-Mail-Adressen spielt Groß- und Kleinschreibung keine Rolle. Konten ohne E-Mail-Adresse können sich weiterhin mit ihrem Benutzernamen anmelden. Das gilt auch beim Einstieg aus einem gekoppelten Dienst über SSO.

Mit **Angemeldet bleiben (30 Tage)** bleibt die Anmeldung in diesem Browser auch nach einem Browserneustart erhalten. Das Portal speichert dafür einen zufälligen Token in einem Secure-/HttpOnly-/SameSite-Cookie und nur dessen Hash mit Ablaufzeit und Passwortbindung in der privaten SQLite-Datenbank. Ohne diese Auswahl endet die Portalsitzung weiterhin nach 30 Minuten. Abmelden widerruft den Token dieses Browsers; Passwortänderungen machen bestehende Tokens ungültig. Bei Deaktivierung über Team werden die dauerhaften Anmeldungen des Kontos entfernt. Bestehende Installationen erhalten die zusätzliche Tabelle automatisch.

Nach einem Sitzungsablauf zeigt eine angeforderte Portalseite die Anmeldung. Nach erfolgreicher Anmeldung wird dieselbe Seite mit ihrer Auswahl und dem Abschnitt (z. B. `?page=system#design`) geöffnet. Nicht gespeicherte Formulare werden nicht automatisch erneut abgeschickt. Für Unterseiten in gekoppelten Anwendungen muss die jeweilige Anwendung ihr eigenes Rücksprungziel beim Start des SSO-Logins in ihrer Sitzung erhalten; der API-Vertrag bleibt unverändert.

Authentifizierungs-Regressionsprüfungen: `php tests/auth.php` (PHP 8.2+ mit PDO SQLite).

Alle Oberflächensymbole stammen aus lokal ausgelieferten Bootstrap Icons (1.11.3). Bestehende Dienstsymbol-Kennungen bleiben erhalten und werden auf passende Bootstrap-Glyphen abgebildet.

## Zusätzliche Anmeldung und Geräte

Unter **Profil → Zwei-Faktor-Anmeldung** lassen sich eine Authenticator-App (TOTP) und bis zu zehn Passkeys beziehungsweise Sicherheitsschlüssel einrichten. Die Einrichtung wird mit dem aktuellen Passwort bestätigt. Für TOTP den angezeigten QR-Code scannen oder den Schlüssel manuell in der Authenticator-App hinterlegen und den ersten sechsstelligen Code bestätigen. Start und Aktivierung funktionieren mit JavaScript asynchron ohne Seitenneuladen. Der QR-Code wird lokal im Browser erzeugt; Schlüssel und QR-Inhalt werden an keinen externen QR-Dienst übermittelt. Ohne JavaScript bleibt die manuelle Einrichtung möglich. Passkeys benötigen HTTPS, JavaScript und einen unterstützten Browser mit Gerätebestätigung. Neue Passkeys erlauben über **Mit Passkey anmelden** auch die direkte Anmeldung ohne Benutzername oder Passwort. Ältere, nicht auffindbare Sicherheitsschlüssel müssen für die direkte Anmeldung gegebenenfalls neu registriert werden. Nach einem Passwort werden ausschließlich Authenticator- oder Wiederherstellungscodes akzeptiert; Passkeys erscheinen dort nicht mehr. Die Liste zeigt Gerät, Browser, Betriebssystem, Anwendung und Zeitpunkt der Registrierung. Synchronisierte Passkeys können auch auf weiteren Geräten verfügbar sein; alte Einträge ohne Registrierungsangaben werden entsprechend gekennzeichnet.

Bei aktiviertem zusätzlichem Anmeldeschutz folgt nach dem Passwort die Bestätigung per Authenticator- oder Wiederherstellungscode, bevor Dienste geöffnet oder Anmeldecodes ausgegeben werden. Wer nur einen Passkey eingerichtet hat, verwendet in diesem Ablauf einen Wiederherstellungscode oder meldet sich direkt mit dem Passkey an. Einmalige Wiederherstellungscodes werden bei der Einrichtung angezeigt und müssen außerhalb des Portals sicher aufbewahrt werden. Die einmalig angezeigten Codes lassen sich direkt als TXT herunterladen; die Datei wird lokal im Browser erzeugt. Neue Codes ersetzen die bisherigen. Eine Passwortzurücksetzung entfernt die zweite Prüfung nicht. Für Änderungen an Passkeys, das Entfernen des Authenticators und neue Wiederherstellungscodes genügt im angemeldeten Profil die Bestätigung des aktuellen Passworts. Bei der erstmaligen Authenticator-Einrichtung bleibt der erste Code zum Prüfen der Verbindung erforderlich. Bei Änderungen der Faktoren werden andere Portalsitzungen und dauerhafte Anmeldungen widerrufen.

Die Übersicht zeigt das eigene Profil, kompakte Dienstkacheln und **aktive Portalsitzungen** mit Gerät, Browser, Betriebssystem und Anmeldezeit. Eine einzelne Sitzung oder alle anderen Sitzungen lassen sich abmelden; ihre dauerhaften Anmeldungen werden ebenfalls widerrufen. Die zugehörigen Sitzungsberechtigungen unserer Tools werden ebenfalls widerrufen. Sichtbare Tool-Seiten prüfen dies alle 30 Sekunden und beim Zurückwechseln; geschützte Requests verwenden höchstens 60 Sekunden alte Bestätigungen. Unabhängige Anmeldungen auf anderen Geräten bleiben bestehen. Externe Dienste werden bei normaler Portalabmeldung über konfiguriertes SAML Single Logout einbezogen; Einzelwiderruf in der Geräteübersicht erreicht externe Dienste ohne Browser-Abmeldeablauf nicht. Die aktuelle Sitzung ist ausdrücklich gekennzeichnet.

Die zusätzliche Prüfung ist für bestehende Konten zunächst ausgeschaltet. Bestehende Konten, Freigaben, Identitäten und Kopplungen bleiben erhalten. Die Tabellen werden automatisch angelegt; eine SSO-Neukopplung ist nicht erforderlich.

## E-Mail, Einladungen und Passwort vergessen

1. Unter **Profil** die eigene E-Mail-Adresse hinterlegen. Zum Ändern der Adresse ist das aktuelle Passwort erforderlich. Bestehende Konten behalten ihre IDs, Passwörter und Freigaben; fehlende E-Mail-Adressen verhindern die bisherige Anmeldung nicht.
2. Unter **System → E-Mail** SMTP-Server, Port, Verschlüsselung, Benutzername, Passwort und Absender eintragen. Unterstützt sind STARTTLS (typisch 587) und direktes TLS (typisch 465), jeweils mit Zertifikatsprüfung. PHP benötigt OpenSSL und ausgehenden Zugriff zum SMTP-Server. Ein leeres Passwortfeld behält das gespeicherte Geheimnis bei. **Testmail an meine Profiladresse senden** prüft die gespeicherten Einstellungen.
3. Unter **Team** ein Konto mit Benutzername, Vor-/Nachname und eindeutiger E-Mail-Adresse anlegen. Ein aktives neues Konto erhält automatisch eine Einladung zur eigenen Passwortvergabe, gültig für 24 Stunden. Administratoren vergeben hier kein Passwort mehr. Ohne eingerichteten SMTP-Versand können keine neuen Konten angelegt werden.
4. Bei Versandfehlern bleibt das Konto erhalten. Nach Korrektur der Einstellungen unter Team **Passwort zurücksetzen** verwenden. Dieser Button sendet die Zurücksetzungs-Mail mit einer Stunde Gültigkeit statt einer Willkommensmail. Das gilt auch für abgelaufene Einladungen oder später aktivierte Konten.
5. **Passwort vergessen?** an der Anmeldung versendet einen Link mit einer Stunde Gültigkeit. Die Antwort verrät nicht, ob eine Adresse vorhanden oder ein Konto aktiv ist. Anfragen sind pro IP und Adresse begrenzt. Bestehende Konten ohne E-Mail müssen ihre Adresse zuerst im Profil oder durch einen Administrator unter Team hinterlegen lassen.

Links sind einmalig verwendbar; das Portal speichert nur Token-Hashes. Änderungen der Adresse oder des Passworts entwerten alte Links. Nach der Passwortvergabe werden weitere Links, dauerhafte Anmeldungen und offene SSO-Anmeldecodes des Kontos gelöscht. Bestehende Portalsitzungen werden beim nächsten Zugriff über die Passwortbindung ungültig. Bereits eröffnete Sitzungen in externen Apps verwalten diese selbst.

SMTP-Zugangsdaten liegen ausschließlich in der privaten `portal.sqlite`; Datenbank und Backups entsprechend schützen. Das Portal liefert PHPMailer lokal unter `src/vendor/phpmailer` mit (Version und Quelle in `VERSION`, Lizenz in `LICENSE`), ein Composer-Aufruf auf dem Server ist nicht erforderlich. Aktive, freigegebene Konten stellen gekoppelten Diensten ihre Profildaten einschließlich E-Mail über die authentifizierten Accounts-/Profil-Endpunkte bereit; Umfang und Zugriff regelt der [aktuelle API-Vertrag](integrations/portal-api-v1.md).

Zusätzliche Regressionstests: `php tests/email.php`. Die Tests prüfen Migration, Adressvalidierung, Ablauf und Einmalverwendung, Widerruf, Versandfehler und Begrenzung ohne echte E-Mails zu versenden. Nach dem Hochladen aller neuen Dateien die SMTP-Einrichtung und Testmail auf der eigenen Installation durchführen.

## Asynchrone Formulare

Verwaltungs-, Profil- und Passwortformulare senden Änderungen ohne vollständiges Neuladen und zeigen den Status als schwebende Benachrichtigung wie in CrewDispo. Bei Fehlern bleiben die Eingaben erhalten; Mehrfachklicks während einer laufenden Anfrage werden abgefangen. Nach Änderungen an Konten, Freigaben oder Diensten werden die Ansichten aktualisiert, während andere offene Formulare ihre Eingaben und Dateiauswahl behalten. Anmeldung und Abmeldung führen nach erfolgreicher Verarbeitung zur Zielseite.

Die SMTP-Testmail nutzt die Werte im selben Einstellungsformular, einschließlich eines neu eingegebenen Passworts. Sie speichert diese Werte nicht automatisch. Erst **E-Mail-Einstellungen speichern** übernimmt sie dauerhaft. Während SMTP sendet, wird die PHP-Sitzungssperre freigegeben, damit andere Portal-Anfragen weiterlaufen können. Zugangsdaten bleiben im Formular und werden nicht im Browser-Speicher abgelegt.

Async-Regressionstests mit einer separat installierten Happy-DOM-Testumgebung: `node tests/async-forms.mjs /pfad/zu/node_modules/happy-dom/lib/index.js`. Happy DOM wird für den Produktivbetrieb nicht benötigt.

## Benachrichtigungen und E-Mail-Gestaltung

Erfolgsmeldungen, Warnungen und Fehler erscheinen als schließbare Toasts mittig über der Seite. Die Anzeigedauer beträgt je nach Typ 3,5 bis 7 Sekunden und pausiert bei Maus- oder Tastaturfokus. Die Meldungen sind auch über geöffneten Kontodialogen sichtbar. Dauerhafte Informationen wie einmalig angezeigte Kopplungsdaten bleiben in ihrem jeweiligen Bereich erhalten.

Einladungen, Passwortzurücksetzungen und Testmails werden als HTML im Corporate Design mit passender Textalternative versendet. Firmenname und Farben kommen aus System → Corporate Design; ein hinterlegtes Logo wird eingebettet. Einladungen enthalten eine persönliche Ansprache, eine Einführung in das Portal, die Zugangsdaten ohne Passwort, die nächsten Schritte und den zeitlich begrenzten Link zur Passwortvergabe. Es werden keine Passwörter per E-Mail verschickt.

Toast-Regressionstest mit derselben separaten Happy-DOM-Testumgebung: `node tests/toast.mjs /pfad/zu/node_modules/happy-dom/lib/index.js`.

Unter **Team → Löschen** können Administratoren andere Konten nach einer Sicherheitsabfrage im Portaldesign entfernen. Das eigene Konto und der letzte aktive Administrator sind geschützt. Profil, E-Mail, Dienstfreigaben, Anmeldelinks und offene Codes werden entfernt; eine anonymisierte, inaktive Zeile reserviert die bisherige Portal-ID dauerhaft. Konten und Produktionsdaten in externen Tools werden nicht gelöscht.

## Einheitlicher Portal-Updater

Dieses Tool verwendet denselben lokal gebündelten Updater-Kern wie Produktionsportal, Stromplaner, Production Cloud, vCard CMS und Tourlabel Creator. Einmalig alle neuen Programmdateien hochladen; danach den Updater über **Updates** öffnen. Es werden ausschließlich veröffentlichte stabile GitHub-Releases aus dem eigenen festen Projekt-Repository verwendet. Ein Push auf `main` allein stellt kein installierbares Release bereit.

- **Auf Updates prüfen** lädt Release, stabile Versionsnummer, Hinweise und den zum Tag gehörenden Commit. Eine Installation lädt ausschließlich das ZIP dieses geprüften Commits. Hat sich das Release zwischen Prüfung und Installation geändert, ist eine erneute Prüfung nötig.
- **Release installieren** fragt im Portaldesign nach Bestätigung, prüft ZIP-Pfade, Größen, erforderliche Programmdateien, PHP-Mindestversion und Versionsdatei. Vor dem Austausch wird der betroffene alte Code privat gesichert. Konfiguration, Datenbanken, Uploads und lokale Backups werden nicht aus dem Release übernommen.
- Bei Schreibfehlern wird der alte Code automatisch wiederhergestellt. Ein abgebrochener Updatevorgang sperrt die normalen Seiten; Anmeldung und Updater bleiben für die Wiederherstellung erreichbar. **Vorherigen Code wiederherstellen** setzt nur den letzten beziehungsweise unterbrochenen Code-Schritt zurück, niemals Nutzdaten oder Datenbankänderungen. Code-Backups lassen sich herunterladen. Ältere Stromplaner-Backups im bisherigen Format bleiben im privaten Backup-Ordner zur manuellen Wiederherstellung erhalten.
- Versionsprüfung und Statusanzeigen funktionieren asynchron mit Meldungen und Fortschrittsanzeige. Nach Installation oder Wiederherstellung wird die Updateansicht neu geladen, damit sie den tatsächlich installierten Code verwendet. Keine Installation oder Hintergrundaktualisierung ohne ausdrückliche Bestätigung.

Voraussetzungen: PHP 8.2+, ZipArchive, HTTPS-Zugriff auf GitHub (cURL oder HTTPS-Streams) und Schreibrechte für Programmdateien und den privaten Update-Ordner. Zertifikatsprüfung bleibt aktiv. Vor produktiven Updates zusätzlich Datenbank und Nutzdaten mit dem eigenen Backup-Verfahren sichern. Beim vCard CMS wird weiterhin die vorhandene Datensicherung vor dem Codeaustausch erstellt. Neue Datenbankmigrationen werden durch eine Code-Rücksetzung nicht rückgängig gemacht.

Release-Erstellung: Die Versionsnummer im Manifest muss dem stabilen Tag entsprechen (`1.2`, `v1.2.0` und `1.2.0` werden zu `1.2.0` normalisiert). Produktionsportal, Stromplaner und Production Cloud verwenden `portal-version.json`; vCard CMS verwendet weiter `public/includes/version.json`. Ein Release muss den gemeinsamen Kern inklusive Browserdatei sowie alle app-spezifischen Einstiegspunkte enthalten. Private Laufzeitdateien gehören niemals in das Release. Die neuen Manifeste starten beim vorhandenen Stromplaner-Stand 2.0.0, bei SSO und Production Cloud als Updater-Basis bei 1.0.0; sie erklären keinen älteren, noch nicht gebündelten GitHub-Stand automatisch zum installierbaren Update.

Private Status- und Backup-Pfade liegen innerhalb des jeweiligen Projekts außerhalb von `public/`: Produktionsportal und Stromplaner standardmäßig `.portal-updater/`; Production Cloud im privaten projektinternen `storage` oder andernfalls `.portal-updater/` im Projektstamm; Tourlabel Creator und Rider Generator `storage/.portal-updater/`; vCard CMS im privaten `data/`-Ordner. Keine automatischen Geschwisterordner anlegen. Statusdateien und Backups nicht öffentlich ausliefern und bei manueller Aktualisierung erhalten.

Footer und Updates verwenden gemeinsame Vorlagen in `portal-updater/`: Copyright, GitHub und für Admins Updates. Der Footer führt keine Release-Abfragen durch und zeigt keine ungeprüfte „Aktuell“-Plakette. Die Versionsanzeige steht ausschließlich auf der Update-Seite. Der alte vCard-Updater wurde entfernt; beim ersten Update wird seine Datei ebenfalls mitgesichert und gelöscht.

Unter **System → Dienste → Reihenfolge** sortieren Admins alle Dienste gemeinsam per Ziehen oder mit den Pfeilen und speichern asynchron. Dashboard, Dienste-Menü und API-Dienstlisten verwenden dieselbe Reihenfolge und weiterhin die bestehenden Kontofreigaben. Neue Dienste werden hinten ergänzt. Bei parallel geänderter Dienstliste muss die Sortieransicht neu geladen werden. Tests: `php tests/service-order.php` und `node tests/service-order.mjs /pfad/zu/node_modules/happy-dom/lib/index.js`.

Auch **Dienste ohne SSO** werden unter **Team → Freigegebene Konten** persönlich freigegeben, ebenso beim Anlegen oder Bearbeiten eines Kontos. Neue Links ohne ausgewählte Konten sind für niemanden sichtbar, einschließlich Admins. Dashboard, Dienste-Menü und API berücksichtigen diese Freigaben. Beim ersten Update erhalten bestehende Link-Dienste einmalig Freigaben für alle bisher aktiven Konten; neue Konten erben sie nicht. Die Freigabe steuert die Sichtbarkeit im Portal, nicht den Zugriffsschutz der externen Zielseite. Test: `php tests/link-access.php`.

Beim **Hinzufügen** eines Link- oder gekoppelten SSO-Dienstes lassen sich aktive Konten direkt auswählen. Dienst und erste Freigaben werden gemeinsam gespeichert; eine ungültige Auswahl legt keinen Dienst an. Ohne Auswahl ist der Dienst zunächst für niemanden sichtbar. Auch beim Bearbeiten eines Dienstes ist die bestehende Auswahl vorausgewählt und kann direkt zusammen mit den Dienstdaten gespeichert werden. Team bleibt eine weitere Möglichkeit zur Freigabeverwaltung. Test: `php tests/service-create-access.php`.

**Release-Freigabe:** Der Benutzer entscheidet, wann eine Version für den Updater veröffentlicht wird. Normale Änderungen werden geprüft, committet und gepusht; ohne ausdrücklichen Release-Auftrag bleibt die Versionsnummer unverändert und es werden keine Tags oder GitHub-Releases erstellt. Auch ein Release-Entwurf darf nur im Rahmen eines ausdrücklichen Release-Auftrags vorbereitet werden; erst die Veröffentlichung als **stabiles Release** gibt es für den Updater frei. Entwürfe und Vorabversionen werden vom Updater nicht angeboten; ein Push auf `main` allein ebenfalls nicht.

## Suchmaschinen

Alle öffentlichen PHP-Einstiege senden `X-Robots-Tag: noindex, nofollow`, einschließlich Anmeldung, Einrichtung, Passwortseiten, API und dynamischer Bilder. Der Header wird vor möglichen Weiterleitungen, Fehlern und Wartungsantworten gesetzt. Suchmaschinen, die diese Anweisung beachten, sollen diese Antworten nicht indexieren oder ihren Links folgen.

Die URLs werden nicht zusätzlich per `robots.txt` für den Abruf gesperrt: Suchmaschinen müssen den Header lesen können. Bereits indexierte URLs verschwinden erst nach erneutem Crawlen; serverseitige Regeln dürfen den Header nicht entfernen. Dies ersetzt keine Anmeldung oder Zugriffskontrolle.

## Automatische Bereinigung nach Uploads

Nach einem vollständig übertragenen und zweimal geprüften Programmstand läuft eine gedrosselte Hintergrundbereinigung. Nachweislich veralteter, unveränderter Programmcode wird außerhalb des Webroots gesichert; Nutzdaten und Konfiguration bleiben geschützt. Unbekannte Dateien werden nur privat protokolliert. Beim ersten Durchlauf entsteht zunächst die Ausgangsbasis. Das mitgelieferte `src/portal-updater/program-files.php` beim Upload mit übertragen. [Betrieb und Entwicklungsregeln](integrations/background-cleanup.md).

## Geführte Dienstkopplung

Kompatible Tools lassen sich über ihre Startadresse erkennen oder direkt im Tool mit der Portal-Adresse verbinden. Die Bestätigung erfolgt durch einen Portaladministrator; Schlüssel werden serverseitig eingerichtet. Neue Verbindungen bleiben bis zur Prüfung der Kontenzuordnungen und Aktivierung im Tool inaktiv. Bestehende Kopplungen und persönliche Freigaben bleiben erhalten. Externe SAML-Dienste können ihre Metadaten per HTTPS-Adresse oder XML-Vorschau importieren. [Ablauf und Integrationsvertrag](integrations/guided-pairing.md).
