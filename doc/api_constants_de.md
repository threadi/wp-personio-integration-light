# Zugangsdaten für die Personio API v2 per Konstanten hinterlegen

## Voraussetzungen

* installiertes und aktiviertes Plugin _Personio Integration Light_
* aktivierte Erweiterung "Import via API"

Statt Client-ID und Zugangstoken in den Einstellungen einzutragen, kann man sie als Konstanten hinterlegen, z.B. in der _wp-config.php_:

```
define( 'PERSONIO_INTEGRATION_LIGHT_CLIENT_ID', 'deine-client-id' );
define( 'PERSONIO_INTEGRATION_LIGHT_API_SECRET', 'dein-zugangstoken' );
```

## Hinweise

* Beide Konstanten müssen gesetzt und dürfen nicht leer sein. Andernfalls werden die Zugangsdaten aus den Einstellungen verwendet.
* Sind die Konstanten gesetzt, werden die Felder für die Zugangsdaten in den Einstellungen nicht angezeigt. Ein Hinweis im Abschnitt für die API v2 weist darauf hin, dass die Konstanten verwendet werden.
* Werte aus Konstanten haben Vorrang vor den in den Einstellungen gespeicherten Werten. In den Einstellungen gespeicherte Werte bleiben erhalten und werden wieder verwendet, wenn die Konstanten entfernt werden.
* Werden die Konstanten hinzugefügt, geändert oder entfernt, bemerkt das Plugin dies beim nächsten Aufruf: Es widerruft das alte Zugangstoken, fordert ein neues an und aktiviert die tägliche Aktualisierung des Tokens.
* Zugangsdaten aus Konstanten werden nicht in der Datenbank gespeichert und daher auch nicht verschlüsselt. Ein geänderter Verschlüsselungsschlüssel, etwa nach einem Umzug der Website, betrifft sie deshalb nicht.
* Im Website-Zustand wird angezeigt, ob die Zugangsdaten aus Konstanten oder aus den Einstellungen stammen. Die Zugangsdaten selbst werden nie angezeigt.
