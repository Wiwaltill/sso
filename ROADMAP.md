# Roadmap

Sammlung vorgemerkter Themen. Die folgenden Punkte werden noch nicht umgesetzt; weitere Wünsche werden zunächst ergänzt und anschließend gemeinsam zur Umsetzung beauftragt. Diese Liste ist keine Release-Freigabe.

## Vorgemerkt

### Zwei-Faktor-Authentifizierung im SSO

- Authenticator-Apps über TOTP und Passkeys beziehungsweise Sicherheitsschlüssel über WebAuthn unterstützen.
- Einrichtung und Verwaltung pro Konto im Profil vorsehen, einschließlich Wiederherstellungscodes.
- Die zusätzliche Prüfung zentral vor der Weiterleitung an angebundene Dienste durchführen.
- „Angemeldet bleiben“, bestehende Sitzungen und die Kontowiederherstellung in den Ablauf einbeziehen.

### Teamseiten der Portal-Tools vereinheitlichen

- Zuerst den tatsächlichen Stand im Produktionsportal, Stromplaner, in der Production Cloud, im vCard CMS, Tourlabel Creator und Rider Generator vergleichen.
- Darstellung, Beschriftungen und Bedienung der Teamseiten anhand einer gemeinsamen Vorlage vereinheitlichen: Kontenliste, Aktionen, Bearbeiten-Popup, Freigaben und Rollenauswahl.
- Bereiche auf der Teamseite in dieser Reihenfolge anordnen: **Konten-Karte oben, danach Rollen, zuletzt lokaler Zugang**.
- Für den Look die Teamseite des Tourlabel Creators als konkrete Referenz verwenden; die einzelnen Kontenzeilen mit weniger vertikalem Abstand und kompakterer Höhe gestalten. Vor der Umsetzung dessen aktuellen Code prüfen.
- Das Bearbeiten eigener Freigaben und Dienstrollen konsistent ermöglichen; Schutz vor Selbstlöschung, Selbstdeaktivierung und dem Entzug des letzten erforderlichen Administrators erhalten.
- Asynchrone Aktionen, Meldungen, Bestätigungsdialoge sowie mobile Darstellung und Hell-/Dunkelmodus angleichen.
- Bestehende Konten, Zuordnungen, Freigaben und fachliche Rollen erhalten. Zentrale SSO-Verwaltung und eigenständigen lokalen Betrieb der Tools berücksichtigen.

### Profilseiten der Portal-Tools vereinheitlichen

- Profilseiten im Produktionsportal und allen angebundenen Tools vergleichen und Darstellung, Beschriftungen und Bedienung vereinheitlichen.
- Name, Profilbild und Kontoeinstellungen konsistent darstellen; bei gekoppelten Konten die zentrale Profil- und Passwortverwaltung im SSO eindeutig kenntlich machen.
- Vorhandene Profildaten und den eigenständigen lokalen Betrieb erhalten; mobile Darstellung, Hell-/Dunkelmodus und asynchrone Rückmeldungen berücksichtigen.

## Umsetzung und Veröffentlichung

Erst nach dem gemeinsamen Umsetzungsauftrag die betroffenen Repositories prüfen und Änderungen durchführen. Releases, Tags und Versionsänderungen benötigen weiterhin eine ausdrückliche Freigabe.
