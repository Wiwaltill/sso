# Produktionsportal

Selbst gehostete Browser-Anmeldung für Stromplaner und Production Cloud. Jeder Betreiber installiert seine eigene Portalinstanz. Das Portal speichert Konten, Passwort-Hashes und App-Freigaben in einer privaten SQLite-Datei. Die Rollen und Produktionsdaten bleiben in den jeweiligen Apps.

## Voraussetzungen

- PHP 8.2 oder neuer mit PDO SQLite und SQLite ab 3.35.
- HTTPS für alle drei Anwendungen. Eigene Subdomains oder Unterpfade sind möglich.
- Portal und Apps laufen auf demselben Webspace. Die PHP-Prozesse der Apps müssen auf den privaten Portalcode und auf die SQLite-Datenbank zugreifen können. Die Einlösung eines Anmeldecodes benötigt Schreibzugriff auf SQLite.

## 1. Portal installieren

1. Lade das Repository per SFTP hoch. Lege in Hetzner konsoleH den Ordner `public/` als Zielverzeichnis der Portal-Domain fest. Das übergeordnete Verzeichnis mit `src/`, der Konfiguration und SQLite muss außerhalb des öffentlich erreichbaren Verzeichnisses liegen.
2. Öffne die Portal-Adresse über HTTPS. Schließe die Einrichtung direkt ab. Bis zum ersten Speichern kann jeder Besucher den Assistenten aufrufen und das erste Administratorkonto anlegen.
3. Lege im Assistenten deinen Administrator an und setze die Portal- und App-Adressen. Verwende die tatsächlich erreichbaren HTTPS-Adressen inklusive etwaiger Unterpfade.

| Feld | Beispiel |
| --- | --- |
| HTTPS-Adresse des Portals | `https://portal.example.org/index.php` |
| Stromplaner | `https://stromplaner.example.org/sso` |
| Production Cloud | `https://cloud.example.org/index.php?page=sso` |

Der Assistent legt `config.local.php` und `portal.sqlite` privat ab. Beide Dateien gehören zur Datensicherung. Beim Stromplaner setzt `/sso` die vorhandenen Apache-Rewrite-Regeln voraus.

## 2. Apps anbinden

**Stromplaner:** Unter **System → Dienste → Stromplaner** die im Stromplaner angezeigte Rücksprungadresse speichern und einen **Kopplungsschlüssel erzeugen**. Unter **Stromplaner → Einstellungen → Single Sign-on** die öffentliche HTTPS-Adresse des Produktionsportals und den Schlüssel eintragen, Konten zuordnen und SSO aktivieren. Beide Apps können auf unterschiedlichen Servern laufen. Der bisherige Patch- und Dateiablauf betrifft ältere Stromplaner-Versionen.

1. Für Production Cloud oder ältere Stromplaner-Versionen führe im jeweiligen App-Repository `git apply --check /pfad/zum/patch` und anschließend `git apply /pfad/zum/patch` aus. Lade die geänderten Dateien auf den Webspace.
2. Erstelle für jede App eine private Kopie von `integrations/app-config.example.php`. Setze `portal_path` auf den absoluten Pfad zum Portalverzeichnis oberhalb von `public/` und `app` auf die Kennung aus der Tabelle.
3. Ergänze den jeweiligen Verweis in der vorhandenen App-Konfiguration.

| App | Patch | Kennung | Verweis |
| --- | --- | --- | --- |
| Stromplaner | `integrations/stromplaner.patch` | `stromplaner` | In `config/config.php` ergänzen: `define('PORTAL_SSO_CONFIG', '/privater/pfad/stromplaner-sso.php');` |
| Production Cloud | `integrations/production-cloud.patch` | `production-cloud` | In das Array in `config.local.php` eintragen: `'portal_sso_config' => '/privater/pfad/production-cloud-sso.php',` |

## 3. Portal als Administrator verwalten

- **System → Corporate Design** verwaltet Firmenname, Logo, Hauptfarbe, Headerfarbe und die Standarddarstellung. Die Vorschau zeigt Änderungen vor dem Speichern. Angemeldete Benutzer können im Header eine eigene Darstellung für ihren Browser wählen.
- **System → Dienste** verwaltet Namen, Beschreibungen und Startadressen der SSO-Anwendungen. Entfernte Dienste verschwinden aus dem Portal. Pro Dienst kann ein Font-Awesome-Symbol gewählt werden. Die Rücksprungadresse des Stromplaners ist hier editierbar. Production Cloud verwendet weiterhin die Adresse aus der privaten `config.local.php`. Zusätzliche HTTPS-Dienste lassen sich hier für alle angemeldeten Benutzer hinzufügen, bearbeiten und entfernen. Ein Dienst braucht eine eigene SSO-Integration, damit er die Portalanmeldung verwenden kann.
- **Team** verwaltet Benutzer und ihre SSO-Freigaben. Unter **Profil** können angemeldete Benutzer ihren Namen und ihr Profilbild bearbeiten und ihr Passwort ändern.

Beim Update einer bestehenden Installation genügen die aktualisierten Portaldateien. Beim nächsten Aufruf legt das Portal die Tabellen für Design, Logo und Dienste in der vorhandenen `portal.sqlite` an. Bootstrap wird lokal ausgeliefert.

## 4. Benutzer freischalten

Lege die Benutzer nach der Anmeldung als Administrator unter **Team** an und wähle ihre Apps. Übernimm die angezeigte Portal-ID als Schlüssel unter `accounts` in der jeweiligen App-Konfiguration. Der Wert ist die ID des bestehenden aktiven Kontos in der App-Tabelle `users`. Beispielsweise ordnet `7 => 42` das Portal-Konto 7 dem lokalen App-Konto 42 zu. Für Änderungen an App-Freigaben oder ein neues Passwort kannst du das Portalkonto erneut öffnen.

Teste in einem privaten Browserfenster den Login am Portal und beide freigegebenen Apps. Die zweite App sollte ohne erneute Passworteingabe öffnen. Prüfe mit einem Konto mit nur einer Freigabe den direkten SSO-Einstieg zur anderen App und teste den Fall einer fehlenden oder inaktiven lokalen Kontozuordnung. Der Passwort-Login der Apps bleibt verfügbar. Die Abmeldung am Portal beendet seine Sitzung. Bereits bestehende App-Sitzungen werden in den Apps separat beendet.

## Von einer Auth0-Konfiguration wechseln

Sichere die alte private `config.local.php` und verschiebe sie aus dem Portalverzeichnis, bevor du den neuen Assistenten startest. Lege deine Portalkonten lokal an und ersetze die bisherigen App-Konfigurationen durch Kopien der neuen Vorlage. Wenn die Apps bereits mit den früheren Patches eingerichtet wurden, ändere in beiden App-Einstiegspunkten den Include von `/src/oidc.php` auf `/src/local.php`. Ordne anschließend die neuen numerischen Portal-IDs den vorhandenen App-Konten zu.
