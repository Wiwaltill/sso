# Hintergrundbereinigung nach Datei-Uploads

Das Portal und die fünf angebundenen Tools bringen ein eigenes Programmdateiverzeichnis mit. Es wird aus den versionierten, zum Commit gehörenden Programmdateien erzeugt, enthält relative Pfade, Größen und Prüfsummen und benötigt zur Laufzeit weder Git noch GitHub-Zugriff. Produktversionen und Release-Freigaben werden dadurch nicht verändert. Reine Projektunterlagen im Wurzelverzeichnis wie README, LICENSE und AGENTS sowie die Integrationsleitfäden sind keine Voraussetzung für einen vollständigen Programm-Upload.

## Betrieb

Beim Upload mit FileZilla auch die Dateien im jeweiligen `portal-updater`-Verzeichnis übertragen. Dazu gehört `program-files.php`; diese Datei beendet direkte HTTP-Aufrufe mit 404 und gibt ihren Inhalt nicht aus.

Die Anwendung startet bei normalen GET-Aufrufen kleine Arbeitspakete nach der Antwort. Unter PHP-FPM wird die Browserantwort zuvor abgeschlossen. Ohne PHP-FPM läuft ein begrenztes Paket am Request-Ende. Es gibt keine sichtbaren Meldungen und keine Änderungen an Formularen. Ohne Seitenaufrufe gibt es auch keine Hintergrundarbeit.

Vor einer Bereinigung muss der vollständige verwaltete Programmstand exakt zum mitgelieferten Dateiverzeichnis passen. Große Dateien werden in Blöcken geprüft. Fehlende, teilweise übertragene oder abweichende Dateien verhindern die Bereinigung. Nach dem ersten vollständigen Prüfdurchlauf folgen mindestens drei Minuten Ruhe und ein zweiter vollständiger Durchlauf. Änderungen am bereits geprüften Bestand starten die Prüfung neu. Es wird der Programmstand geprüft, nicht die FTP-Verbindung überwacht; private Konfiguration und Nutzdaten sind ausdrücklich kein Teil dieser Soll-Liste.

Nur historische, nachweislich eigene Programmdateien, die in der neuen Fassung fehlen und unverändert vorliegen, dürfen aus der Installation entfernt werden. Die Historie im Dateiverzeichnis und die letzte vollständig geprüfte Installation liefern diese Zuordnung auch beim Überspringen von Versionen. Neuere Änderungen an einem Löschkandidaten verlängern zunächst die Ruhephase. Die Bereinigung erfolgt einmal pro erkanntem Programmstand.

Der Code wird atomar in eine private Quarantäne verschoben und dort nochmals geprüft. Sie liegt neben dem bisherigen Updaterstatus unter `cleanup/quarantine/`, außerhalb des konfigurierten und des tatsächlich gemeldeten Webroots. Das private `quarantine.json` ordnet die Sicherungsdateien ihren ursprünglichen relativen Pfaden zu. Es gibt keine automatische Löschung dieser Sicherungen. Vorhandene unmarkierte Statusordner werden nicht übernommen. Fehlen sichere private Schreibrechte oder geeignete Umbenennungsmöglichkeiten auf demselben Dateisystem, bleibt die Quelldatei erhalten. Bei einer konkurrierenden Ersetzung wird nach Möglichkeit ohne Überschreiben einer neuen Datei zurückverschoben.

Konfiguration, Datenbanken, Uploads, private Speicher, Backups, Server-Konfiguration und weitere anwendungsspezifische Datenbereiche sind geschützt. Symlinks werden nicht verfolgt und mehrfach verlinkte Dateien nicht verschoben. Laufende beziehungsweise unterbrochene Updater-Vorgänge sperren die Hintergrundbereinigung über dieselbe private Sperrdatei.

Unbekannte oder lokal veränderte Dateien werden ausschließlich mit relativem Namen und Statuscode in der begrenzten privaten `cleanup/inventory.json` erfasst. Unbekannte Verzeichnisse werden nicht rekursiv durchsucht; Dateiinhalte werden nicht protokolliert. Der Prüffortschritt liegt in `cleanup/progress.json`. Diese Dateien und die Quarantäne gehören niemals ins Repository oder in einen öffentlichen Diagnose-Endpunkt. Wiederholte Anfragen werden gedrosselt; nach Abschluss erfolgt eine erneute Bestandsaufnahme erst nach mehreren Stunden.

Bei der ersten Installation dieses Mechanismus wird eine Ausgangsbasis aufgebaut. Alte Dateien ohne nachweisbare Zuordnung werden dabei nur protokolliert. Ein bloßer Dateiname oder die Vermutung, eine Datei sei alt, ist keine Löschfreigabe.

## Entwicklung

Neue Programmdateien zuerst gezielt in den Git-Index aufnehmen. Anschließend den lokalen Builder im jeweiligen Projekt ausführen:

| Projekt | Kommando |
| --- | --- |
| Produktionsportal | `php src/portal-updater/build-manifest.php` |
| Stromplaner | `php inc/portal-updater/build-manifest.php` |
| Production Cloud | `php app/portal-updater/build-manifest.php` |
| Tourlabel Creator | `php app/portal-updater/build-manifest.php` |
| vCard CMS | `php public/includes/portal-updater/build-manifest.php` |
| Rider Generator | `php app/portal-updater/build-manifest.php` |

Das erzeugte `program-files.php` ebenfalls committen. `--check` prüft ohne Änderungen, ob das Verzeichnis zum aktuellen Checkout passt. Der Builder verwendet nur Git-indexierte Dateien innerhalb der freigegebenen Programmbereiche; unversionierte Betreiberdateien werden nicht als verwalteter Code übernommen.

Nach jeder weiteren Änderung einer erfassten Datei erneut erzeugen – auch nach Versionsmanifest- und Release-Vorbereitungen. Es werden keine Versionsnummern automatisch erhöht und keine Tags oder Releases erstellt. Die anwendungsspezifische `cleanup-policy.php` legt Programmbereiche und zusätzliche Schutzpfade fest. Schutzpfade nicht für eine vermeintlich gründlichere Bereinigung abschwächen.

`tests/cleanup.php` prüft Upload-Vollständigkeit, Ruhephase, parallele Änderungen, begrenzte Pakete, historische Zuordnung, Quarantäne beziehungsweise konservative Wiederherstellung, Schutzpfade, Symlinks und Sperren. `tests/cleanup-builder.py` prüft indexierte Quellen, veraltete Verzeichnisse, übersprungene Fassungen und die stille HTTP-Ausführung. Die Portal-CI prüft auch die lokal gebündelten Kopien und Dateiverzeichnisse der anderen Tools.
