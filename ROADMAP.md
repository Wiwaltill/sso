# Roadmap

Die folgenden Themen wurden gemeinsam zur Umsetzung beauftragt. Die Entwicklung erfolgt ohne Release-Freigabe; veröffentlichte Updater-Releases benötigen weiterhin einen ausdrücklichen Auftrag.

## Umgesetzt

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

### Profil, kompakte Dienstkacheln und aktive Sitzungen im SSO-Dashboard

- Oberhalb der Dienste eine kompakte Profilübersicht mit Profilbild, Name, Benutzername, E-Mail-Adresse, Rolle und direktem Zugang zu den Kontoeinstellungen anzeigen. Identische Angaben nur einmal zeigen.
- Auf großen Bildschirmen vier bis fünf kompakte Dienstkacheln pro Reihe anzeigen. Auf Tablets und Smartphones die Spaltenzahl an die verfügbare Breite anpassen.
- Jede Kachel vollständig anklickbar machen. Ein kleines Symbol direkt neben dem Dienstnamen und eine kurze Beschreibung darunter platzieren. Innenabstände verkleinern, Kachelhöhen je Reihe vereinheitlichen und das bestehende Portaldesign im Hell- und Dunkelmodus beibehalten.
- Unterhalb der Dienste die aktiven Portalsitzungen des eigenen Kontos mit Anmeldezeit, Gerätetyp, Browser und Betriebssystem auflisten. Die aktuelle Sitzung als „Diese Sitzung“ kennzeichnen.
- Für jede Sitzung „Sitzung abmelden“ anbieten. Nur die ausgewählte Sitzung beenden und die zugehörige dauerhafte Anmeldung („Angemeldet bleiben“) widerrufen. Alle übrigen Sitzungen bleiben aktiv.
- Mit „Alle anderen Sitzungen abmelden“ die aktuelle Sitzung erhalten und auf den anderen Geräten auch die zugehörigen „Angemeldet bleiben“-Zugänge widerrufen.
- Sitzungen pro Konto erfassen und abgelaufene oder widerrufene Einträge ausblenden. Die Wirkung der Abmeldung auf angebundene Dienste klar angeben.

### Firmenlogo und App-Logo im Header des SSO und aller angebundenen Tools

- Links das Firmenlogo mit Firmennamen anzeigen. Eine feine senkrechte Linie trennt beide vom jeweiligen App-Logo und App-Namen.
- Auf kleinen Bildschirmen den ausgeschriebenen Firmennamen ausblenden. Beide Logos, die Trennlinie und der App-Name bleiben sichtbar.
- Die bisherige Headerhöhe und die zentral festgelegten Farben beibehalten.

### Anmelde-, Abmelde- und Passwortseiten der angebundenen Tools vereinheitlichen

- Anmelde- und Abmeldeseiten einschließlich Bestätigungen sowie „Passwort vergessen“ und die Vergabe eines neuen Passworts im Stromplaner, in der Production Cloud, im vCard CMS, Tourlabel Creator und Rider Generator an den aktuellen Portal-Look angleichen.
- Dieselbe Gestaltung mit passenden Bootstrap-Icons, zentriertem Kopfbereich, Firmenfarben, Logo, Footer, Trennlinien und einheitlichen Aktionen verwenden. Mobile Darstellung und Hell-/Dunkelmodus berücksichtigen.
- Passwortanzeige, verständliche Fehlermeldungen, asynchrone Rückmeldungen und Bedienung ohne JavaScript erhalten. Nach erneuter Anmeldung zum zuvor gewählten zulässigen Ziel zurückkehren.
- SSO-Konten weiterhin zentral anmelden und ihre Passwörter im Portal verwalten; die Sperre lokaler Anmeldungen bei aktiver Kopplung erhalten. Eigenständige lokale Anmeldung und Passwortabläufe ungekoppelter Tools berücksichtigen.
- Bestehende Konten, Zuordnungen, Freigaben, Sitzungs- und Tokenprüfungen erhalten. Abmeldung aus einem Tool und zentrale Portalabmeldung weiterhin klar unterscheiden.

## Umsetzung und Veröffentlichung

Umgesetzt im Produktionsportal und den fünf angebundenen Tools. Die Zwei-Faktor-Anmeldung wird pro Konto im Portal aktiviert; die Tools übernehmen sie über ihre bestehende SAML-Anmeldung. Releases, Tags und Versionsänderungen wurden nicht erstellt und benötigen weiterhin eine ausdrückliche Freigabe.
