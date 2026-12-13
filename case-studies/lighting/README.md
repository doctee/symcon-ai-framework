# ControlLight und ActiveLights – gemeinsame Entwicklungsbasis

Diese Fallstudie trennt die wiederverwendbaren Quellen von den Dateien mit
festen Installationsbindungen. Sie ist **kein unmittelbar installierbares
Modulpaket**. Beide Bibliotheken sind gemeinsam zu prüfen, bleiben aber getrennt
versionierbar. Der Stand ist eine Quellübernahme, kein neues Release.

## Aufbau

- `shared/saef-control-light`: Kern, Dispatcher, CWWW- und Impulsadapter mit
  ihren vorhandenen Abhängigkeiten sowie Modulmetadaten. ControlLight verarbeitet
  Befehle und passive Rückmeldungen über die jeweilige feste Bindung.
- `shared/saef-active-lights`: Projektion, Darstellung und Metadaten.
  Angezeigt werden nur abschaltbare Einträge mit mindestens einem als EIN
  erkannten Mitglied. Versorgung allein ist kein Nachweis für Licht.
  Der Anzeigefilter ändert nicht den Auftragskatalog.
- `layout.json` ordnet jeden relativen Modulpfad genau einer Quelle zu.
  `overlay` bezeichnet ganze private Dateien, **keinen** nachträglichen Patch.
  Dazu gehören beide PHP-Moduleinstiege, Bindung und Ablaufsteuerung sowie
  die standortgebundenen AUS-Wege. Diese Dateien dürfen nicht ins Repository.
- Die vorhandenen Skript- und Fileset-Projekte bleiben eigenständig. Der
  Kerngenerator prüft vier abgeleitete Dateien gegen die vorhandenen SAEF-Quellen;
  er erzeugt weder die privaten Bindungen noch ein Installationspaket.

## Offline prüfen

Im Repository-Stamm, mit PHP ab 8.2 und Node.js:

```sh
php case-studies/lighting/verify.php --shared
php case-studies/control-light/build-module-core.php --check
php tools/validate-symcon-json.php case-studies/lighting/shared
php case-studies/lighting/tests/cwww-adapter.php
php case-studies/lighting/tests/cwww-target-runtime.php
node case-studies/lighting/tests/display.cjs
```

Der Schematest benötigt die Composer-Entwicklungsabhängigkeiten. Die erste
Prüfung kontrolliert nur Pfade und Zuordnung im gemeinsamen Bestand. Sie sagt
nichts über die Vollständigkeit einer konkreten Installation aus.

## Interne Prüfung

Nur im privaten Arbeitskontext: `private/lighting/overlay/` enthält die übrigen
Dateien in derselben Struktur. `private/lighting/baseline.local.json` enthält
unter `sha256` den unabhängig gesicherten Sollwert jedes Modulpfads. Einen
neuen Sollstand nicht aus dem zu prüfenden Ergebnis ableiten.

```sh
php case-studies/lighting/verify.php --assemble
php case-studies/lighting/verify.php --check
```

`--assemble` braucht ein neues Ziel `private/lighting/kernel/` und schreibt
ausschließlich dort. Für vorhandene Prüfbäume nur `--check` verwenden. Beide
Wege prüfen die Eingaben und das vollständige Ergebnis unter `kernel/modules/`
gegen den privaten Sollstand. Der Prüfbaum ist keine Entwicklungsquelle.
Die privaten Integrationstests verwenden einen simulierten Kernel. Sie ersetzen
weder eine Geräteabnahme noch eine Installations- oder Veröffentlichungsfreigabe.
