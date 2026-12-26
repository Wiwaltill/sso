# Arbeitsweise

Für SAML-Anmeldung und die verbindliche SSO-Pflicht gekoppelter Tools gilt zusätzlich der [SAML-Leitfaden](integrations/saml.md). Das Portal benötigt dafür PHP 8.3+; zuerst das Portal, danach die Unter-Tools aktualisieren.

Beauftragte Änderungen prüfen, angemessen testen, committen und nach Abgleich mit GitHub pushen. Vorhandene Benutzeränderungen erhalten.

## Release-Freigabe

Der Benutzer entscheidet ausdrücklich, wann ein Release für den Updater freigegeben wird. Ohne einen konkreten Release-Auftrag keine GitHub-Releases (auch keine Entwürfe), Tags oder Versionsänderungen erstellen. Normale Entwicklungsaufträge enden nach Tests, Commit und Push; daraus folgt keine Release-Freigabe. Diese Präferenz gilt auch bei Arbeiten an den anderen Portal-Tools in dieser Zusammenarbeit.

Updater verwenden ausschließlich veröffentlichte stabile GitHub-Releases. Ein Push auf main ist keine Freigabe. Erst bei ausdrücklichem Release-Auftrag Versionsmanifest erhöhen, passenden Tag und Release erstellen und die Erkennung prüfen.

## Neue Anwendungen und SSO-Integrationen

Vor Integrationsarbeiten die [verbindlichen Hinweise für Fremdagenten](integrations/AGENT-HANDOFF.md), den [Integrationsleitfaden](integrations/README.md), die [Regeln für Dienste-Menüs](integrations/header-menus.md) und den [API-Vertrag](integrations/portal-api-v1.md) lesen. Dort stehen die Betreiberanforderungen zu Kopplung, Freigaben, Identitäten, lokaler Anmeldung, Gestaltung, mobiler Navigation, Footer, Updater und Abnahme. API-Vertrag und tatsächlichen Code prüfen; historische lokale Adapter nicht als Vorlage für neue Apps verwenden.

## Private Angaben in veröffentlichten Dateien

Keine persönlichen Betreiber-Domains, produktiven Instanzadressen, privaten absoluten Rechner-/Checkout-Pfade oder Zugangsdaten in Dokumentation, Leitfäden, Konfigurationsbeispielen oder Testdaten veröffentlichen. Beispiele verwenden reservierte Domains wie `example.org`, `example.com`, `example.net` oder `example.test`; für Dateien projektbezogene relative Pfade oder neutrale Platzhalter verwenden. Konkrete Instanzwerte gehören ausschließlich in private Laufzeitkonfiguration, die nicht versioniert wird.

Vor jedem Commit die betroffenen Dateien und den Diff gezielt auf solche Angaben prüfen. Vorhandene private Angaben entfernen statt in Negativtests oder Kommentaren erneut abzuschreiben. Anwendungsfunktionen nicht an Domains einzelner Installationen binden. Öffentliche Projekt-/Quellenlinks und beabsichtigte Urheberhinweise sind keine Instanzkonfiguration. Generische virtuelle Pfade unveränderter Drittbibliotheken sind keine privaten Rechnerpfade; keine fremden Bibliotheken dafür funktional verändern.

## Veröffentlichte Referenzen

Externe Projekte oder Organisationen, die intern als technische Vorbilder dienen, nicht ohne ausdrücklichen Veröffentlichungswunsch des Benutzers in öffentlichen Dateien als Vorbild, Vergleich oder Orientierung nennen oder verlinken. Ein Auftrag, sich technisch an einer Lösung zu orientieren, ist keine Freigabe zur Veröffentlichung dieser Referenz. Diese Vorgabe gilt auch für öffentliche Commit-Beschreibungen, PR-Texte und Release-Notizen sowie die anderen Portal-Tools in dieser Zusammenarbeit. Funktionen und Abläufe neutral anhand der eigenen Implementierung beschreiben. Notwendige Angaben zu tatsächlich eingesetzten Bibliotheken, Protokollen und unterstützten Integrationen sowie Lizenz- und Urheberhinweise erhalten.

## Programmdateiverzeichnis

Bei Änderungen an Programmdateien zuerst die zum Commit gehörenden neuen Dateien gezielt in den Git-Index aufnehmen, dann `php src/portal-updater/build-manifest.php` ausführen und das erzeugte `src/portal-updater/program-files.php` ebenfalls committen. Nach weiteren erfassten Änderungen erneut erzeugen. `--check` prüft die Aktualität. Das gilt auch bei Release-Vorbereitungen; es ist keine Release-Freigabe. Schutzpfade, unbekannte Dateien und private Statusdaten gemäß den [Regeln zur Hintergrundbereinigung](integrations/background-cleanup.md) behandeln.
