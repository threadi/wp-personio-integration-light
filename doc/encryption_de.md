# Verschlüsselung gespeicherter Zugangsdaten

## Was verschlüsselt wird

Personio Integration Light verschlüsselt die Zugangsdaten für die Personio API v2 (Client-ID und Zugangstoken), wenn sie in den Einstellungen gespeichert werden, sowie das Zugangstoken, das es von Personio erhält. Personio Integration Pro verschlüsselt seine eigenen Werte mit einem eigenen Schlüssel (z.B. die Zugangsdaten der Recruiting API v1 und, falls aktiviert, die Daten von Bewerbungen).

Als Konstanten hinterlegte Zugangsdaten (siehe [Zugangsdaten für die Personio API v2 per Konstanten hinterlegen](api_constants_de.md)) werden nicht in der Datenbank gespeichert und brauchen keinen Schlüssel.

Die Verschlüsselung nutzt die Bibliothek [Crypt for WordPress](https://github.com/threadi/crypt-for-wordpress).

## Wo der Schlüssel liegt

Ohne Konfiguration wird der Schlüssel automatisch erzeugt und am ersten nutzbaren Ort dieser Reihenfolge gespeichert:

1. in der Datei _wp-config.php_ (als `define( 'PERSONIO_INTEGRATION_LIGHT_HASH', '…' );`)
2. in einem Must-Use-Plugin in _wp-content/mu-plugins_
3. in der Secrets API von WordPress (ab WordPress 7.2)
4. in der Datenbank (nicht empfohlen, im Website-Zustand als Problem gemeldet)

Den genutzten Ort findest du unter _Werkzeuge > Website-Zustand_: im Test „Encryption key of Personio Integration Light“ und im Reiter _Bericht_ im Abschnitt des Plugins.

## Wenn der Schlüssel verloren geht

Der Schlüssel geht verloren, wenn die _wp-config.php_ ersetzt wird - z.B. beim Umzug der Website, bei einem Deployment oder beim Wiederherstellen eines Backups. Das Plugin zeigt dann einen Hinweis. Die gespeicherten Werte werden nicht gelöscht:

* **Schlüssel wiederherstellen:** Kopiere die Zeile `define( 'PERSONIO_INTEGRATION_LIGHT_HASH', '…' );` aus einem Backup deiner bisherigen _wp-config.php_ in die aktuelle. Die gespeicherten Werte sind dann wieder lesbar.
* **Oder die Werte neu eintragen** in den Einstellungen. Stelle die alte Zeile danach nicht mehr wieder her: Die neu eingetragenen Werte wären dann nicht mehr lesbar.

Um das zu vermeiden, nimm die Zeile beim Umzug mit und bewahre eine Sicherung davon auf.

## Den Ort selbst wählen

Für Hostings, die Geheimnisse auf eigene Weise bereitstellen, kannst du den Ort des Schlüssels mit zwei Konstanten wählen. Lege sie in der _wp-config.php_ an oder stelle sie auf einem anderen Weg bereit, der vor den Plugins geladen wird.

```
define( 'PERSONIO_INTEGRATION_LIGHT_CRYPT_PLACE', 'environment_variable' );
define( 'PERSONIO_INTEGRATION_LIGHT_CRYPT_PLACE_SETTING', 'PERSONIO_KEY' );
```

| Ort (`PERSONIO_INTEGRATION_LIGHT_CRYPT_PLACE`) | Einstellung (`PERSONIO_INTEGRATION_LIGHT_CRYPT_PLACE_SETTING`) | Hinweis |
|---|---|---|
| `wpconfig` | - | die Datei wp-config.php |
| `muplugin` | - | ein Must-Use-Plugin in wp-content/mu-plugins |
| `secrets_api` | - | die Secrets API von WordPress ab 7.2 |
| `customfile` | absoluter Pfad der Datei | das Verzeichnis muss beschreibbar sein; am besten außerhalb des Webroots |
| `environment_variable` | Name der Variable (`$_ENV`) | den Wert legst du selbst im Hosting an |
| `server_variable` | Name der Variable (`$_SERVER`) | den Wert legst du selbst im Hosting an |
| `database` | - | nicht empfohlen |
| `wordpress_salts` | - | nicht empfohlen |

Details zu den einzelnen Orten: [Dokumentation von Crypt for WordPress](https://github.com/threadi/crypt-for-wordpress/blob/master/docs/Places_de.md).

### Wichtig

* **Ein neuer Ort bedeutet einen neuen Schlüssel.** Der bisherige Schlüssel wird nicht umgezogen. Solange er noch an seinem bisherigen Ort liegt (z.B. die Zeile in der _wp-config.php_), wird er von dort verwendet, und der _Website-Zustand_ meldet, dass der Schlüssel nicht am konfigurierten Ort liegt. Für den Wechsel entferne den Schlüssel an seinem bisherigen Ort und trage die Zugangsdaten für die Personio API v2 neu ein: Der konfigurierte Ort erhält einen neuen Schlüssel, mit dem bisher verschlüsselte Werte nicht lesbar sind. Mit Personio Integration Pro übertrage vor einem Wechsel des Ortes seines Schlüssels alle Bewerbungen an Personio.
* **Umgebungs- und Servervariablen schreibt das Plugin nicht.** Lege die Variable in der Konfiguration deines Hostings an, bevor du die Konstanten setzt. Mit der Methode OpenSSL (genutzt, wenn die PHP-Erweiterung vorhanden ist) nimm einen langen Zufallswert, z.B. aus `openssl rand -base64 48`. Ist nur Sodium verfügbar, muss der Wert das in der [Dokumentation der Bibliothek](https://github.com/threadi/crypt-for-wordpress/blob/master/docs/places/EnvironmentVariable_de.md) beschriebene Format haben.
* **Ein erzwungener Ort hat keinen Ausweichort.** Ist der Ort nicht nutzbar, wird nichts verschlüsselt und die Zugangsdaten können nicht gespeichert werden. Prüfe nach der Änderung den _Website-Zustand_.
* Ein unbekannter Ort oder eine fehlende Einstellung wird im _Website-Zustand_ gemeldet. Auch dann gibt es keinen Ausweichort: Bis zur Korrektur wird nichts verschlüsselt, damit nicht versehentlich ein neuer Schlüssel an einem anderen Ort entsteht.

Personio Integration Pro nutzt für seinen Schlüssel die Konstanten `PERSONIO_INTEGRATION_PRO_CRYPT_PLACE` und `PERSONIO_INTEGRATION_PRO_CRYPT_PLACE_SETTING` auf dieselbe Weise.

## Für Entwickler

Der Filter `personio_integration_light_crypt_config` (Pro: `personio_integration_pro_crypt_config`) erhält die vollständige Konfiguration der Bibliothek und kann sie ändern. Es gelten dieselben Warnungen.

Ab Version 4.3.0 der Bibliothek lässt sich der Schlüssel durch einen neuen ersetzen: `wp personio rotate_key`. Alle vom Plugin verschlüsselten Werte werden auf den neuen Schlüssel umgezogen; der bisherige Schlüssel wird nur verworfen, wenn das gelungen ist.
