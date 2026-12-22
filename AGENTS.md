# Arbeitsweise

Beauftragte Änderungen prüfen, angemessen testen, committen und nach Abgleich mit GitHub pushen. Vorhandene Benutzeränderungen erhalten.

## Release-Freigabe

Der Benutzer entscheidet ausdrücklich, wann ein Release für den Updater freigegeben wird. Ohne einen konkreten Release-Auftrag keine GitHub-Releases (auch keine Entwürfe), Tags oder Versionsänderungen erstellen. Normale Entwicklungsaufträge enden nach Tests, Commit und Push; daraus folgt keine Release-Freigabe. Diese Präferenz gilt auch bei Arbeiten an den anderen Portal-Tools in dieser Zusammenarbeit.

Updater verwenden ausschließlich veröffentlichte stabile GitHub-Releases. Ein Push auf main ist keine Freigabe. Erst bei ausdrücklichem Release-Auftrag Versionsmanifest erhöhen, passenden Tag und Release erstellen und die Erkennung prüfen.

## Neue Anwendungen und SSO-Integrationen

Vor Integrationsarbeiten die [verbindlichen Hinweise für Fremdagenten](integrations/AGENT-HANDOFF.md), den [Integrationsleitfaden](integrations/README.md) und den [API-Vertrag](integrations/portal-api-v1.md) lesen. Dort stehen die Betreiberanforderungen zu Kopplung, Freigaben, Identitäten, lokaler Anmeldung, Gestaltung, mobiler Navigation, Footer, Updater und Abnahme. API-Vertrag und tatsächlichen Code prüfen; historische lokale Adapter nicht als Vorlage für neue Apps verwenden.
