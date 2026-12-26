# Verbindliche Hinweise für Agenten neuer Portal-Tools

Für SAML-Anmeldung und die verbindliche SSO-Pflicht gekoppelter Tools gilt zusätzlich der [SAML-Leitfaden](saml.md). Das Portal benötigt dafür PHP 8.3+; zuerst das Portal, danach die Unter-Tools aktualisieren.

Dieses Dokument bündelt die Vorgaben des Betreibers für neue Anwendungen im Produktionsportal-Verbund. Es gilt für die Umsetzung einer neuen Integration; es behauptet nicht, dass jede ältere Anwendung bereits jeden Punkt erfüllt. Bestehende Konten, Daten und Kopplungen müssen erhalten bleiben.

## Zuerst lesen und prüfen

1. Im Zielprojekt `AGENTS.md`, README, jüngste Commits, Branch und Arbeitsbaum prüfen. Vorhandene Benutzeränderungen erhalten.
2. Diesen Leitfaden, den [Integrationsablauf](README.md) und den [API-Vertrag v1](portal-api-v1.md) lesen. Maßgeblich für das Portal sind insbesondere [connected-api.php](../src/connected-api.php), [connected-services.php](../src/connected-services.php) und [auth.php](../src/auth.php).
3. Die aktuelle Implementierung der passenden Referenz-App prüfen. Ein alter Screenshot, Patch oder Übergabetext ersetzt keinen Codeabgleich. Widersprüche benennen; den API-Vertrag nicht eigenmächtig erweitern.
4. Änderungen im beauftragten Zielprojekt umsetzen. Änderungen am SSO oder anderen Tools nur im ausdrücklich beauftragten Umfang. Eine neue App darf keine Anpassung anderer Installationen voraussetzen.

Interne technische Vorbilder und Vergleiche mit externen Projekten oder Organisationen ohne ausdrücklichen Veröffentlichungswunsch nicht in öffentliche Dateien, Commit-/PR-Texte oder Release-Notizen aufnehmen. Die Bitte, sich an einer Lösung zu orientieren, erlaubt keine öffentliche Nennung dieser Referenz. Abläufe anhand der eigenen Implementierung neutral beschreiben; notwendige Angaben zu tatsächlichen Abhängigkeiten, Protokollen, unterstützten Integrationen und Lizenzen erhalten.

## Referenzen im bestehenden Verbund

| Projekt | Besonders relevante Stellen |
| --- | --- |
| [Produktionsportal](https://github.com/Wiwaltill/sso) | `src/connected-api.php`, `src/connected-services.php`, `public/index.php`, `src/portal-updater/` |
| [Stromplaner](https://github.com/Wiwaltill/power-planner) | `app/portal-sso.php`, `app/header.php`, `app/portal-updater/` |
| [Production Cloud](https://github.com/Wiwaltill/production-cloud) | `app/portal-sso.php`, `app/portal-views.php`, `app/views.php`, `app/portal-updater/` |
| [vCard CMS](https://github.com/Wiwaltill/vCard-CMS) | `public/includes/portal-sso.php`, `public/includes/header.php`, `public/includes/portal-updater/` |
| [Tourlabel Creator](https://github.com/Wiwaltill/Tourlabel-Creator) | `app/Portal.php`, `app/portal-sync.php`, `app/auth.php`, `app/layout.php`, `app/portal-updater/` |
| [Rider Generator](https://github.com/Wiwaltill/rider-generator) | `app/Portal.php`, `app/sso.php`, `app/portal-connection.php`, `app/saml/`, `app/layout.php`, `app/updater.php` |

Die visuelle Referenz ist CrewDispo, insbesondere Header, Darstellung und Corporate Design. Die benötigten aktuellen Referenzquellen müssen zugänglich sein; keine Details anhand alter Screenshots erfinden und keine feste Verzeichnisanordnung voraussetzen. Gemeinsam verwendete Dateien werden im Zielprojekt gebündelt, nicht zur Laufzeit aus einem anderen Entwicklungsprojekt eingebunden.

## 1. Kopplung vollständig über die Oberflächen

- Neue Apps verwenden SAML für die Anmeldung gemäß [SAML-Leitfaden](saml.md) und die versionierte HTTPS-API für die ergänzenden Portal-Funktionen. Das bisherige API-Anmeldeprotokoll bleibt für ältere Clients kompatibel, ist aber keine Vorlage für die neue Anmeldung. Das Portal ist kein OAuth-/OIDC-Angebot. Alte lokale Adapter und `production-cloud.patch` sind keine Vorlage für neue Integrationen.
- Im Adminbereich der App gibt es „Portal verbinden“ mit der [geführten Einrichtung](guided-pairing.md), die nur die Portal-Adresse abfragt. **Portal-Adresse, Dienst-ID und Kopplungsschlüssel** bleiben als manuelle Alternative erreichbar. Verbindung prüfen, speichern, bearbeiten, Schlüssel ersetzen und deaktivieren müssen über die Oberfläche möglich sein. Vorhandene Einstellungen bei Fehlern erhalten; gespeicherte Geheimnisse nicht erneut ausgeben.
- Keine gemeinsamen Serverpfade, kopierten Konfigurationsdateien oder direkten Zugriffe auf Portal-SQLite verlangen. Jedes Tool bleibt selbstständig installierbar und kann ohne SSO lokal betrieben werden.
- Die eigene absolute HTTPS-Rücksprungadresse anzeigen. Standard: Startadresse plus `/portal-login`; Unterpfade unterstützen. Andere Rücksprungadressen müssen zur Registrierung im Portal passen und dürfen keine Queryparameter enthalten.
- Discovery verwenden, vorhandene Portal-URL-Parameter erhalten und `version`, `issuer`, `client_id` und `redirect_uri` prüfen. Erst eine bestätigte Verbindung als erfolgreich anzeigen. Keine produktiven Domains fest einbauen. Dokumentation, Leitfäden, Konfigurationsbeispiele und Testdaten verwenden ausschließlich reservierte Beispiel-Domains wie `portal.example.org`, `cards.example.org` oder `example.test`, keine persönlichen Betreiber-Domains. Private absolute Entwicklungspfade durch neutrale Checkout-Platzhalter ersetzen. Anwendungstypen über registrierte Kennungen erkennen, nicht über die Domain einer einzelnen Installation.
- Kopplungsschlüssel ausschließlich im privaten Backend speichern. Zertifikatsprüfung, begrenzte HTTP-Zeitlimits und die Bindung an die konfigurierte Portalinstanz sind erforderlich. Authentifizierten Requests keine Redirects folgen lassen. Kopplungsschlüssel, Verifier und Tickets niemals in URLs oder Browser-Speicher schreiben. Den vom Protokoll vorgesehenen Callback mit `code` und `state` unmittelbar verarbeiten und die Parameter aus der Browseradresse entfernen. Keine dieser vertraulichen Angaben protokollieren.

## 2. Freigaben, Konten und Rollen

- **Kopplung ist keine Kontofreigabe.** Auch ein Portaladmin braucht eine persönliche Freigabe. Fehlende Freigaben verständlich anzeigen; keine automatische Freigabe aller Konten einbauen.
- Freigaben werden im Portal verwaltet: unter **Team → Freigegebene Konten**, beim Anlegen/Bearbeiten eines Kontos sowie direkt beim Anlegen/Bearbeiten eines Dienstes. Alle Oberflächen verwenden dieselben Freigaben. Kein zweites unabhängiges Freigabesystem in der App nachbauen.
- Auch zusätzliche Links ohne SSO sind persönlich freigegeben. Diese Freigabe steuert die Sichtbarkeit im Portal, nicht den Zugriffsschutz einer fremden Zielseite.
- Portalidentität dauerhaft als Paar **`(iss, sub)`** speichern; `sub` bleibt ein String. Weder Benutzername noch E-Mail oder Anzeigename sind stabile Kontoschlüssel. Bestehende lokale Konten nicht aufgrund gleicher Namen oder E-Mail-Adressen automatisch zusammenführen.
- Zuordnung oder kontrolliertes Provisionieren über die Oberfläche ermöglichen. Neue Konten erhalten zunächst minimale App-Rechte. Bestehende Konten und lokale Rollen bei Migration und erneuter Kopplung erhalten.
- Freigabeentzug, Kontodeaktivierung und Dienstlöschung kontrolliert behandeln. Für neue Integrationen den Freigabestatus spätestens beim nächsten geschützten Request nach 60 Sekunden erneut prüfen und unberechtigte SSO-Sitzungen beenden; keine Produktionsdaten oder lokalen Konten automatisch löschen. Auch den Portal-Logout über die an die Portalsitzung gebundenen Services-Tickets prüfen und die lokale SSO-Sitzung beenden. Allgemeine Kontenlisten ersetzen diese Prüfung nicht. Sichtbare Seiten verwenden den gemeinsamen 30-Sekunden-Hintergrundcheck; versteckte Tabs pollen nicht.
- Optional verwaltet das Portal Rollen ausdrücklich **pro Nutzer und Dienst** und überträgt sie als `urn:roles` in der signierten SAML-Assertion. Katalog, Opt-in, leere/fehlende Attribute, explizite App-Zuordnung und Rollenentzug richten sich nach dem [Rollenvertrag](saml.md#zentrale-rollen-pro-nutzer-und-dienst). Bestehende lokale Rollen nicht ungefragt ersetzen; Portaladministratoren erhalten keine automatische Dienstrolle.
- Die App verantwortet ihre Fachrollen. `is_admin` ist ein authentifiziertes zusätzliches Accounts-Feld, keine pauschale Anweisung, Portaladmins in jeder App hochzustufen. Eine zentrale Adminübernahme muss zur ausdrücklich beauftragten Rollenregel passen. Das vCard CMS besitzt dafür eine eigene Umsetzung einschließlich Rücknahme und Sitzungsprüfung; diese Sonderregel nicht ungeprüft auf neue Tools übertragen.
- Eigene Konten und den letzten aktiven Administrator gegen versehentlichen Entzug/Löschen schützen. Für Apps mit ausdrücklich gewünschtem zentralem Adminzwang gibt es `require_admin=1`; Aktivierung und Fehlermeldung gemäß Vertrag behandeln.

## 3. Anmeldung, lokale Nutzung und Sitzungen

- Optionale Assertion-Verschlüsselung wird pro Dienst mit dessen öffentlichem SP-Zertifikat eingerichtet, gemäß [Verschlüsselungsvertrag](saml.md#optionale-verschlüsselung-der-assertions). Private SP-Schlüssel bleiben ausschließlich im SP. Antwort und entschlüsselte Assertion weiterhin vollständig validieren; eine verpflichtende Verschlüsselung darf nicht durch einen Klartext-Rückfall umgangen werden. Bestehende Dienste werden nicht automatisch umgestellt.
- SAML-Request, RelayState, Vertrauensdaten und Antwortprüfung nach [SAML-Leitfaden](saml.md) implementieren. Nur bei ausdrücklich beauftragter Pflege eines älteren Clients dessen State-/Verifier-/Code-Ablauf exakt nach API-Vertrag behandeln. Ausstehende Loginversuche getrennt, kurzlebig und serverseitig speichern; State vor dem Austausch prüfen und verbrauchen. Einmalcodes nicht blind erneut einlösen.
- Eine neue lokale Sitzung erst nach gültigem Exchange, geprüftem Issuer und aktivem zugeordnetem Konto eröffnen. Sitzungs-ID erneuern; Cookies mit passenden Secure-, HttpOnly- und SameSite-Einstellungen verwenden. Passwortprüfung und Begrenzung der Anmeldeversuche bleiben auch lokal wirksam.
- Bei SSO-aktivierter App führt der normale geschützte Einstieg zum Portal. Bei aktiver Kopplung sind lokale Passwortanmeldungen einschließlich `local=1` und vorhandene lokale Sitzungen gesperrt. Bei Ausfall keine automatische lokale Freigabe. Ohne aktive Kopplung bleibt der eigenständige lokale Betrieb erhalten.
- Die lokale Anmeldung akzeptiert **Benutzername oder E-Mail-Adresse**. Wo bisher nur eine Kennung existiert, eine passende Einstellung ergänzen: optionaler eindeutiger lokaler Benutzername im Profil oder eine separate Admin-E-Mail beim Einzeladmin. Keine Benutzernamen aus E-Mail-Adressen erraten. Öffentliche Kontakt-E-Mail und Admin-Anmeldeadresse nicht gleichsetzen.
- Bestehende Kennungen bleiben gültig; geänderte Kennungen müssen sofort wirksam werden. Groß-/Kleinschreibung für E-Mail-Adressen ignorieren. Unterschiedliche Kennungen desselben Kontos dürfen eine kontobezogene Anmeldebegrenzung nicht umgehen.
- Alle Passwortfelder bekommen ein **dezentes Bootstrap-Augen-Icon rechts im Feld**, zum Anzeigen und Verbergen. Auch Einrichtung, Profil, Passwortvergabe und dynamische Dialoge erfassen. Kein separater sichtbarer Browserbutton unter dem Feld. CSS lokal und mit der Content Security Policy kompatibel einbinden; Passwortwerte nicht verändern oder speichern.
- „Angemeldet bleiben“ muss widerrufbar und zeitlich begrenzt sein. Vorhandene Verfahren erhalten; keine unbegrenzte Sitzung als Ersatz einführen. Portal und App haben getrennte Sitzungen; die Portaloption wirkt nicht automatisch auf die App.
- Nach Timeout und erneuter Anmeldung zur **vorherigen lokalen Seite einschließlich relevanter Auswahl/Abschnitt** zurückkehren. Das Ziel vor dem SSO-Start serverseitig merken und ausschließlich interne erlaubte Ziele akzeptieren. Keine frei übergebene externe Rücksprung-URL und keine automatische Wiederholung alter POST-Anfragen.
- Bei SSO-Konten Profil und Passwortverwaltung klar dem Portal zuordnen. Einladung und Passwort-Reset nicht mit konkurrierenden lokalen Passwortabläufen für dieselbe Portalidentität vermischen.

## 4. Firmenauftritt und gemeinsame Navigation

| Bereich | Vorgabe |
| --- | --- |
| Browser-Titel | **`Seite · Toolname · Firmenname`**, ohne eigenen Seitentitel **`Toolname · Firmenname`**. Firma immer zuletzt; leere Bestandteile und doppelte Toolnamen weglassen. Auch Anmeldung, Einrichtung und Passwortseiten prüfen. |
| Favicon | Eigenes passendes Tool-Symbol im Browser-Tab, mit Bootstrap-Symbolsprache; Cache-Erneuerung berücksichtigen. |
| Header | CrewDispo und aktuelle Portal-Tools als Referenz. Logo/Marke, Fachnavigation, Dienste, Darstellung, Profil und rollenabhängige Verwaltung. Verwaltung rechts; im SSO insbesondere System rechts. Keine doppelte Team-Verknüpfung auf der Systemseite. |
| Mobil | Einheitlicher Bootstrap-`list`-Burger, Navigation unter **1200 px** eingeklappt. Logo/gekürzter Markenname und Burger bleiben in einer Zeile. Tastatur, `aria-expanded`, Fokus und nachgeladene Header berücksichtigen. Keine horizontalen Überläufe. |
| Darstellung | **System, Hell, Dunkel**, mit Bootstrap-Originalsymbolen **`circle-half`, `sun`, `moon-stars`**. Persönliche Wahl berücksichtigen. Seitenhintergrund folgt dem Modus. |
| Farben und Logo | Firmenname, Logo, Hauptfarbe, Headerfarbe und Standarddarstellung aus `connection.branding`. Angaben validieren und Texte escapen. Header-Kontrast und Hauptfarbe auch für Buttons, Fokus, aktive Zustände und Updater übernehmen. Letzte gültige Darstellung darf einen vorübergehenden Abruffehler überbrücken. |
| Icons | Ausschließlich Bootstrap Icons. Bootstrap, benötigtes JavaScript und Icon-Assets lokal bündeln; keine neue CDN-Abhängigkeit einführen. Außerhalb des Headers möglichst ausgefüllte Varianten; im Header die gemeinsame bisherige Symbolsprache erhalten. Keine abweichenden Emoji-/Iconbibliotheken. |
| Dienste | Die vom API gelieferte persönliche Dienstliste verwenden, Reihenfolge unverändert erhalten. Den eigenen Dienst nicht zusätzlich einfügen. Link und Symbolkennung prüfen; die gegen die konfigurierte Portal-Adresse geprüfte `launch_url` für die gemeinsame Weiterleitungsseite bevorzugen, gemäß API-Vertrag. Neue Tabs mit `noopener noreferrer`. Keine ungefilterte globale Liste oder fest eingebauten Favoriten. |
| Profil | Name und Profilbild aus der Portalidentität passend darstellen; bei Begrüßung vorhandenen Vor- und Nachnamen verwenden, sonst sinnvollen Fallback. Kein erfundenes Profilbild oder leerer Platzhalterbruch. |

Lokale Firmenauftritt-Einstellungen bei einer Kopplung erhalten. Die Oberfläche muss klar zeigen, ob das Portaldesign übernommen wird; eine Deaktivierung darf die zuvor gespeicherte lokale Gestaltung nicht zerstören. Eigene Farbwahldialoge orientieren sich an CrewDispo: Hex-Wert, Regler, Vorschläge und Kontrastvorschau.

Die Header-Marke zeigt links Firmenlogo und Firmenname, eine feine senkrechte Trennlinie und anschließend App-Logo und App-Name. Unter 768 px entfällt nur der ausgeschriebene Firmenname; beide Logos, die Trennlinie und der App-Name bleiben sichtbar. Fehlende Firmenlogos erhalten einen neutralen Platzhalter. Vorhandene Headerhöhe und zentrale Farben beibehalten. Die Vorgabe „Firma zuletzt“ betrifft weiterhin den **Browser-Titel**.

Für Dienste-Menü und privates Profilbild die ticketgeschützten Endpunkte verwenden. `services_ticket` und `services_expires` aus Exchange bleiben im Backend. Bei Ablauf neue Portalanmeldung anfordern; weder Kopplungsschlüssel noch die Profil-API als Ersatz für ein fehlendes Benutzerticket verwenden.

Die [verbindlichen Regeln für Dienste-Menüs](header-menus.md) enthalten das Bootstrap-Beispiel und die Browser-Abnahme. Für neue Tools gelten insbesondere: inhaltsabhängige Breite von 20 bis höchstens 40 rem, zusätzlich auf die Bildschirmbreite minus 2 rem begrenzt; lesbare Textumbrüche und vollständig zugängliche Namen; ungestauchte Icons an der ersten Zeile. Keine seitlichen Überläufe, abgeschnittenen Texte oder horizontalen Scrollbalken. Allgemeine mobile Dropdown-Regeln und alte Desktop-Offsets dürfen diese Grenzen nicht aushebeln.

## 5. Bedienung und Meldungen

- Verwaltungsaktionen asynchron ausführen. Speichern oder Testaktionen dürfen weder andere ungespeicherte Formulare noch Datei-Auswahlen leeren. Während einer Anfrage Mehrfachausführung verhindern; Fehler und erneutes Versuchen verständlich behandeln.
- Erfolg, Warnung und Fehler als schließbare schwebende Meldungen im CrewDispo-Look anzeigen, auch über geöffneten Dialogen. Keine ausschließliche Meldung weit oben am Seitenrand. Dauerhaft benötigte Hinweise oder einmalige Kopplungsdaten bleiben beim betreffenden Bereich sichtbar.
- Teamseiten zeigen zuerst **Konten**, danach **Rollen**, zuletzt **Lokaler Zugang** ausschließlich ohne aktives SSO. Rolle, Aktiv-Status und Speichern stehen direkt in kompakten Kontenzeilen, auch mobil. Diese Felder nicht in Bearbeiten-Popups verschieben. App-spezifische Zuordnungen bleiben erhalten.
- Bei aktivem SSO lokale Konten ausblenden, deren Anmeldung sowie Anlegen und Bearbeiten auch serverseitig sperren. Lokale Daten und Kennwörter für den eigenständigen Betrieb erhalten. Explizit verknüpfte Bestandskonten gelten als SSO-Konten. Der letzte erreichbare aktive Administrator muss erhalten bleiben; ein gesperrtes lokales Konto zählt nicht als SSO-Administrator.
- **Profil** ist ein direkter Header-Link, kein Kontomenü. Profilseiten verwenden dieselbe Identitätskarte mit Name, Benutzername/E-Mail, Bild beziehungsweise Initiale und Rolle. Bei SSO folgt die gemeinsame Kontoverwaltung mit direktem Link zur Profilseite des Portals; keine konkurrierenden lokalen Passwort- oder Profildialoge. Fehlende Portalangaben nicht durch Daten eines lokalen Administrators ersetzen.
- Weitere Anlege-/Bearbeitungsdialoge verwenden das Portaldesign. Löschen und Updateinstallation erst nach eigener Bestätigung im gleichen Design; kein `window.confirm`, `alert` oder Fehler-Toast als Ersatz für eine Bestätigungsabfrage.
- Dezente Hover-, Dialog- und Seitenübergänge; `prefers-reduced-motion` beachten. Animationen dürfen weder Bedienung blockieren noch Fehler verbergen.
- Wenn die App selbst E-Mails versendet: HTML im Firmenlook mit Textalternative, persönlicher Ansprache, Zweck, nächsten Schritten und Gültigkeit. Einladungen führen zur eigenen Passwortvergabe; keine Passwörter per E-Mail. Versandfehler müssen bearbeitbar sein.

## 6. Gemeinsamer Footer und Updater

- Den aktuellen gemeinsamen Footer aus [footer.php](../src/portal-updater/footer.php) lokal im Zielprojekt bündeln. Keine Laufzeitabhängigkeit zu einem anderen Checkout einbauen.
- **Eine Zeile**, mit dezenter oberer Trennlinie, `bg-body`, kleiner sekundärer Schrift und Abstand wie in der Vorlage. Copyright: **`© aktuelle Jahreszahl TiLL Esser · Toolname`**; GitHub verlinkt auf das jeweilige Projekt. Für berechtigte Admins zusätzlich **Updates**.
- Unter 576 px entfallen der zusätzliche Toolname und die sichtbaren Linktexte; GitHub-/Update-Symbole bleiben mit zugänglicher Beschriftung erhalten. Kein Umbruch in zwei Footerzeilen und kein horizontaler Scrollbalken. Im Druck ausblenden.
- Keine separate Versions-/„Aktuell“-Anzeige und keine Release-Abfrage im Footer. Versionsstand und Prüfung gehören auf die Update-Seite.
- Den gemeinsamen, lokal gebündelten [Updater-Kern](../src/portal-updater) mit einem passenden Adapter für Webroot, private Pfade, Manifest und feste Repositorykennung verwenden. Erforderliche Dateien sowie geschützte Konfiguration, Datenbanken, Uploads und Backups konkret festlegen und testen.
- Nur veröffentlichte stabile GitHub-Releases anbieten. Installation nur nach ausdrücklicher Bestätigung in der App; privaten Code-Backup-/Wiederherstellungsablauf beibehalten. Eine Code-Rücksetzung setzt keine Datenbankmigration zurück.
- Alte Updater, doppelte Footer und überholte Statusanzeigen beim Ersatz entfernen. Bestehende Nutzdaten und schützenswerte Alt-Backups dabei erhalten. Keine funktionslosen `/updater`-Seiten oder konkurrierenden Updatewege hinterlassen.

## 7. Optionale API-Funktionen gezielt einsetzen

| Funktion | Wann und wie |
| --- | --- |
| `launch_uri` | Bei öffentlicher Startseite kann die Kachel zum geschützten Einstieg führen. Nur vom Vertrag erlaubte Ziele registrieren und Bestätigung prüfen. Keine beliebigen internen URLs als zulässig voraussetzen. |
| `profile` / Profildaten in `accounts` | Nur für beauftragte Übernahme, etwa unveröffentlichte vCard-Entwürfe. Profil-API benötigt kein Benutzerticket, aber authentifizierten Dienst und aktive Freigabe. Bilder validieren; bestehende Inhalte und manuelle Änderungen nicht automatisch überschreiben oder veröffentlichen. |
| `is_admin` / `require_admin` | Nur gemäß vereinbarter Rollenregel. Authentifizierte Daten, Rücknahme, letzte Adminfreigabe und erneute Sitzungsprüfung berücksichtigen; keine Rechte aus Browserparametern ableiten. |
| `notify_uri` / `notify_token` | Für schnellere Berechtigungssynchronisation. Herkunft und Event-ID prüfen, wiederholte Zustellung akzeptieren; vor eigener API-Rückfrage mit 202 antworten. Nachricht ist nur ein Hinweis, maßgebliche Daten erneut authentifiziert abrufen. Eine regelmäßige Sitzungsprüfung bleibt notwendig. |

Details, zulässige Pfade, Felder, Zeitgrenzen und Fehlermeldungen stehen ausschließlich im [API-Vertrag](portal-api-v1.md). Keine app-spezifische Sondermigration, insbesondere `application_id=vcard-cms`, für ein anderes Tool übernehmen.

## 8. Abnahme vor Abschluss

- [ ] Neue und bestehende Installation einschließlich Unterpfad; Kopplung, Bearbeitung, falscher Schlüssel, Rotation und Deaktivierung über Oberflächen geprüft.
- [ ] Portaladmin ohne Freigabe abgewiesen; aktive freigegebene Konten zugelassen; deaktivierte Konten und entzogene Freigaben bei Sitzungsprüfung behandelt.
- [ ] Fehlende Zuordnung, minimale Rollen, keine automatische Kontenverschmelzung und Schutz des letzten Admins geprüft.
- [ ] State, Verifier, abgelaufener/verbrauchter Code, parallele Anmeldungen und Portal-Ausfall geprüft; sensible Werte tauchen nicht in Ausgaben/Logs auf.
- [ ] Lokale Anmeldung mit beiden Kennungen, bestehendem Konto, falschem Passwort, Namenskonflikt und deaktiviertem Konto geprüft. SSO-Konto lässt sich nicht über einen lokalen Passwortpfad übernehmen.
- [ ] Passwort-Auge in allen Formularen und nachgeladenen Dialogen geprüft; Rückkehr nach Timeout führt zur vorherigen internen Seite.
- [ ] Browser-Titel, Favicon, Logo, Farben, Kontrast, System/Hell/Dunkel, Dienste-Reihenfolge und Profilbild geprüft, einschließlich fehlender Daten und Ticketablauf.
- [ ] Header und einzeiliger Footer bei **320, 393, 768 und 1440 px**, Burger, offene Untermenüs, Tastatur und Hell/Dunkel im Browser geprüft. Kein Überlauf; Styles funktionieren mit der tatsächlichen CSP und nach Cache-Erneuerung.
- [ ] Dienste-Menü gemäß [Menü-Abnahme](header-menus.md#verbindliche-browser-abnahme) geprüft: lange Wortgruppen und Einzelwörter, Icon-Ausrichtung, kein horizontaler Überlauf, offene Menüs beim Wechsel über die 1200-px-Grenze sowie Escape/Fokus-Rückgabe.
- [ ] Asynchrone Aktionen erhalten andere Eingaben; Meldungen und Bestätigungsdialoge passen zum Portaldesign.
- [ ] Updater verwendet das richtige Repository und schützt Laufzeitdaten; alte UI-/Updater-Wege sind entfernt.
- [ ] Angemessene Tests ausgeführt; Einschränkungen und bereits vorhandene Fehler konkret benannt. Vor dem Push GitHub abgleichen, Commit pushen und veröffentlichten SHA bestätigen.

## 9. Git und Release-Freigabe

Normale Aufträge enden nach Prüfung, Tests, Commit und Push. **Nur der Benutzer entscheidet, wann ein Release für den Updater freigegeben wird. Ohne ausdrücklichen Release-Auftrag keine Versionsänderung, keinen Tag und kein GitHub-Release erstellen – auch keinen Entwurf.** Ein Push auf `main` ist keine Freigabe.

Beim ausdrücklichen Release-Auftrag Manifest, Tag und stabiles Release aufeinander abstimmen und prüfen, dass der Updater genau diesen veröffentlichten Stand erkennt. Entwürfe und Vorabversionen sind keine installierbaren stabilen Releases.

## Kurzer Startauftrag zum Weitergeben

> Binde dieses Tool an das Produktionsportal an. Lies zuerst die aktuelle README und AGENTS.md beider Projekte sowie `integrations/AGENT-HANDOFF.md`, `integrations/README.md`, `integrations/header-menus.md` sowie `integrations/portal-api-v1.md` und `integrations/saml.md` im SSO-Repository. Prüfe den tatsächlichen Code und bestehende Konten. Setze Kopplung, Freigaben, lokale/SSO-Anmeldung, Firmenauftritt, Navigation, einzeiligen Footer und gemeinsamen Updater nach diesen Vorgaben um. Arbeite nur im beauftragten Projekt. Prüfe insbesondere mobile Darstellung, lange Dienste-Menütexte, Timeout-Rückkehr und den Erhalt ungespeicherter Eingaben. Teste, committe und pushe nach GitHub-Abgleich. Erstelle ohne meinen ausdrücklichen Release-Auftrag weder Versionsänderungen noch Tags oder Releases.

Für Weiterleitung und die beiden Abmeldeaktionen **Erneut anmelden** / **Überall abmelden** gelten die [SAML-Vorgaben](saml.md#weiterleitung-und-abmelden). Die zentrale Bestätigung benötigt einen gültigen Portal-CSRF-Token; die zugehörigen Tool-Tickets werden widerrufen. Externe Teilnehmer benötigen eingerichtetes SAML Single Logout; fehlende Bestätigungen werden ausgewiesen. Andere Geräte bleiben bei normalem Logout erhalten.

Für FTP-Uploads und automatische Altdatei-Bereinigung gelten die [verbindlichen Regeln für Programmdateiverzeichnisse und Schutzpfade](background-cleanup.md). Vor jedem Commit muss das jeweilige Dateiverzeichnis aktuell sein; unbekannte Betreiberdateien bleiben unangetastet und Befunde privat.

Updater und Hintergrundbereinigung: [private Speicher und Performance-Regeln](background-cleanup.md#privater-speicher-und-verzögerte-anlage) beachten. Keine automatischen Geschwisterordner, keine Verzeichnisanlage bei rein lesenden Zugriffen, keine periodischen Vollscans unveränderter Programmstände.
