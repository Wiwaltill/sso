# Einheitliche Dienste-Menüs für neue Portal-Tools

Diese Vorgaben ergänzen die [Agentenübergabe](AGENT-HANDOFF.md) und den [Integrationsleitfaden](README.md). Sie betreffen die Darstellung und Bedienung des Dienste-Menüs; Felder, Freigaben und Tickets richten sich unverändert nach dem [API-Vertrag](portal-api-v1.md). Den aktuellen Code der Referenz-Tools prüfen, bevor eine bestehende Umsetzung übernommen wird.

## Inhalt und Beschriftung

- Persönliche Dienstliste und Reihenfolge aus der API übernehmen. Den aufrufenden Dienst nicht nochmals einfügen. Der zusätzliche Link zum Produktionsportal bleibt von den Dienstfreigaben getrennt.
- Namen als Text escapen, HTTPS-Ziele und Bootstrap-Symbolkennungen validieren. Links öffnen mit `target="_blank"` und `rel="noopener noreferrer"`. Tickets und Kopplungsschlüssel bleiben ausschließlich im Backend.
- Icon und Beschriftung sind getrennte Elemente desselben anklickbaren Links. Die Beschriftung erhält einen eigenen Textbereich mit `dir="auto"` und `min-width: 0`.
- Lange Namen an Wortgrenzen umbrechen. Nur wenn ein einzelnes Wort nicht in die verfügbare Breite passt, innerhalb dieses Wortes umbrechen. Keine Ellipse, abgeschnittenen Namen oder horizontalen Scrollbalken als Ersatz verwenden.
- Bootstrap-Icons bleiben ungestaucht an der ersten Textzeile ausgerichtet. Bei mehrzeiligen Namen dürfen sie nicht vertikal in die Mitte des gesamten Eintrags rutschen. Die bestehende Symbolsprache des Headers erhalten.

## Breite und Bildschirmgrenzen

- Für neue Tools die Breite am Inhalt ausrichten: **20 rem als Mindest-/Referenzbreite, höchstens 40 rem**, jeweils zusätzlich auf **Bildschirmbreite minus 2 rem** begrenzt. Auf schmalen Geräten muss auch die Mindestbreite entsprechend schrumpfen können.
- Das geöffnete Menü muss vollständig innerhalb der sichtbaren Seitenbreite liegen. Auch ein sehr breites Desktop-Menü darf links nicht aus dem Bildschirm ragen. Eine wachsende Elternbreite darf die mobile Begrenzung nicht aushebeln.
- Ein unbeschränktes `width: max-content` oder ein pauschales mobiles `max-width: 100%` reicht nicht: Prozentwerte können sich auf einen bereits durch den Inhalt verbreiterten Container beziehen. Die konkrete Begrenzung darf nicht von einer allgemeineren Dropdown-Regel überschrieben werden.
- Menüeinträge dürfen weder das Menü noch die Seite horizontal verbreitern. Die Höhe nach verfügbarer Bildschirmhöhe und Öffnungsposition begrenzen; lange Listen bleiben vertikal scrollbar. Bloßes Verbergen eines Überlaufs behebt keine abgeschnittenen Beschriftungen.

Das Portal besitzt auch ein schmaleres natives Dienste-Menü. Bestehende geprüfte Varianten müssen nicht allein wegen ihrer anderen DOM-Struktur umgebaut werden; Lesbarkeit, Bildschirmgrenzen und Bedienung gelten gleichermaßen.

## Bootstrap-Beispiel

In den vorhandenen Header integrieren, Bootstrap und Icons lokal bündeln. Die Adresse ist ausschließlich eine reservierte Beispiel-Domain; reale Kopplungswerte gehören in private Laufzeitkonfiguration. Produktive Einträge werden aus der geprüften API-Antwort erzeugt und escaped.

```html
<div class="nav-item dropdown">
  <button class="nav-link dropdown-toggle border-0 bg-transparent"
          type="button" data-bs-toggle="dropdown" aria-expanded="false"
          aria-controls="portal-services-menu">
    <i class="bi bi-grid-3x3-gap-fill" aria-hidden="true"></i> Dienste
  </button>
  <ul id="portal-services-menu" class="dropdown-menu dropdown-menu-end portal-services-menu"
      aria-label="Freigegebene Dienste">
    <li>
      <a class="dropdown-item" href="https://service.example.org/"
         target="_blank" rel="noopener noreferrer">
        <i class="bi bi-cloud-fill" aria-hidden="true"></i>
        <span dir="auto">Systemeinstellungen und Benutzerverwaltung</span>
      </a>
    </li>
  </ul>
</div>
```

Die spezifische Menüklasse schützt die Breitenregel vor allgemeinen mobilen Navbar-Regeln:

```css
.navbar .dropdown-menu.portal-services-menu {
  width: max-content;
  min-width: min(20rem, calc(100vw - 2rem));
  max-width: min(40rem, calc(100vw - 2rem));
  max-height: min(22rem, 55dvh);
  overflow-y: auto;
}
.navbar .portal-services-menu .dropdown-item {
  display: flex;
  align-items: flex-start;
  gap: .5rem;
  white-space: normal;
  overflow-wrap: anywhere;
}
.navbar .portal-services-menu .dropdown-item > :is(i, svg) {
  flex: none;
  margin-top: .2em;
}
.navbar .portal-services-menu .dropdown-item > span {
  min-width: 0;
}
```

Das Beispiel liefert das Layout. Zusätzlich muss die vorhandene Menüsteuerung Position und verbleibende Höhe berücksichtigen; eine feste Höhengrenze allein garantiert das noch nicht. Benötigte gemeinsame UI-Dateien werden im Zielprojekt gebündelt.

Referenz für die gemeinsame Menüsteuerung sind [suite-ui.js](../public/suite-ui.js) und [suite-ui.css](../public/suite-ui.css). Vor einer Übernahme den aktuellen Code und die vorhandene Steuerung der Ziel-App abgleichen; keine zusätzliche Laufzeitabhängigkeit zu einem anderen Tool einführen.

## Öffnen, Größenwechsel und Tastatur

- Bootstrap/Popper beziehungsweise die vorhandene Portal-Menüsteuerung verwenden. Keine zweite globale Dropdown-Logik ergänzen. Einträge bleiben normale Links; kein `role="menu"` ohne vollständige Umsetzung des zugehörigen Tastaturmusters.
- Bei eigener Positionsberechnung die Layoutbreite `document.documentElement.clientWidth` verwenden. `innerWidth` kann auf Mobilgeräten durch einen bereits überlaufenden Inhalt vergrößert sein. Vor einer Neuberechnung alte Verschiebungen zurücksetzen.
- Bootstrap-positionierte Menüs nicht zusätzlich mit dauerhaften eigenen `translate`- oder `transform`-Offsets verschieben. Ein beim Desktop-Öffnen gesetzter Offset darf nach dem Wechsel zur eingeklappten mobilen Navigation nicht weiterwirken.
- Öffnen und Schließen, Größenwechsel mit bereits geöffnetem Menü sowie nachgeladene Header prüfen. Eine dezente Öffnungsanimation orientiert sich am Auslöser, respektiert `prefers-reduced-motion` und blockiert die Bedienung nicht. Kein Rubber Band.
- Der Auslöser ist per Tastatur erreichbar und meldet seinen Zustand mit `aria-expanded`. Tab erreicht die Links, Escape schließt das Menü und gibt den Fokus an den Auslöser zurück. Ein nativer `summary`-Auslöser muss entsprechend mit der vorhandenen Portalsteuerung funktionieren.
- „System“ ist in mehreren bestehenden Tools ein direkter Link zur Einstellungsseite. Daraus kein zusätzliches System-Dropdown ableiten. Vorhandene System-Untermenüs und die Navigation der Einstellungsseite ebenfalls auf lange Beschriftungen prüfen.

## Verbindliche Browser-Abnahme

1. **320, 393, 768, 1024, 1200, 1280 und 1440 px** prüfen, einschließlich mobiler Viewport-Emulation. Den Wechsel über die 1200-px-Grenze mit geöffnetem Menü testen.
2. Hell, Dunkel, deutsche und englische Beschriftungen prüfen, soweit die App diese Sprachen anbietet. Eigene Firmenfarben und die tatsächliche CSP/Asset-Einbindung verwenden.
3. Mindestens einen normalen langen Namen, eine längere Wortgruppe und ein überlanges Einzelwort testen. Geeignet sind „Bildoptimierung“, „Image optimization“, „Systemeinstellungen und Benutzerverwaltung“ sowie mehrfach aneinandergereihte neutrale Testwörter ohne Leerzeichen. Ausschließlich synthetische Namen und reservierte Beispiel-Domains verwenden.
4. Bei geöffnetem Menü die tatsächlichen Abmessungen prüfen: linke Kante nicht außerhalb des Bildschirms, rechte Kante höchstens `document.documentElement.clientWidth`. Die Seite und die Menüeinträge dürfen keinen horizontalen Überlauf erhalten; `scrollWidth` und `clientWidth` vergleichen. Geringe Rundungsabweichungen berücksichtigen.
5. Zusätzlich visuell prüfen: übliche lange Wörter bleiben zusammen, Wortgruppen umbrechen lesbar, überlange Einzelwörter bleiben vollständig zugänglich und Icons stehen an der ersten Textzeile. Viele Einträge müssen vertikal erreichbar bleiben.
6. Tastatur, Escape/Fokus-Rückgabe, wiederholtes Öffnen, vergrößerte Schrift, reduzierte Bewegung und nachgeladene Header prüfen. Die bestehende System-Navigation darf durch die Dienste-Menü-Regeln nicht verändert werden.

Nur die tatsächlich geprüften Zustände als erfolgreich melden. Grenzen oder bestehende Abweichungen konkret benennen. Diese Dokumentation ist keine Release-Freigabe; dafür bleibt ein ausdrücklicher Auftrag erforderlich.

## Einheitlicher Dienststart

Beim Dienstwechsel die vom Portal gelieferte, gegen die konfigurierte Portal-Adresse geprüfte `launch_url` gemäß [API-Vertrag](portal-api-v1.md#dienstwechsel-über-die-portal-weiterleitungsseite) verwenden. So erscheint dieselbe Portal-Weiterleitungsseite wie beim Start einer Dienstkachel, mit automatischer Weiterleitung und manuellem Button „Zum Dienst“ sowie „Abbrechen“. Neue Tabs und `noopener noreferrer` erhalten; keine eigene Übergabeseite im Tool duplizieren. Ohne das optionale Feld bleibt die validierte `url` für ältere Portale verwendbar. Nur die gelieferten Freigaben anzeigen; die Portal-Seite prüft sie vor dem Start erneut.
