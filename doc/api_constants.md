# Set Personio API v2 credentials via constants

## Requirements

* installed and activated plugin _Personio Integration Light_
* enabled extension "Import via API"

Instead of entering the client ID and the access token in the settings, you can set them as constants, e.g. in your _wp-config.php_:

```
define( 'PERSONIO_INTEGRATION_LIGHT_CLIENT_ID', 'your-client-id' );
define( 'PERSONIO_INTEGRATION_LIGHT_API_SECRET', 'your-access-token' );
```

## Hints

* Both constants must be set and not empty. Otherwise, the credentials from the settings are used.
* If the constants are set, the fields for the credentials are not shown in the settings. A hint in the section "Settings for API v2" tells you that the constants are used.
* Values from constants have priority over values saved in the settings. Values saved in the settings are kept and used again if you remove the constants.
* If you add, change or remove the constants, the plugin notices this on the next request: it revokes the old access token, requests a new one and enables the daily update of the token.
* Credentials from constants are not encrypted in the database, because they are not saved there. Therefore, they are not affected by a changed encryption key, e.g. after moving the website.
* Site Health shows whether the credentials are taken from constants or from the settings. The credentials themselves are never shown.
