# Encryption of saved credentials

## What is encrypted

Personio Integration Light encrypts the credentials for the Personio API v2 (Client-ID and access token), if they are saved in the settings, and the access token it gets from Personio. Personio Integration Pro encrypts its own values with its own key (e.g. the credentials of the Recruiting API v1 and, if enabled, the data of applications).

Credentials set as constants (see [Set Personio API v2 credentials via constants](api_constants.md)) are not saved in the database and need no key.

The encryption uses the library [Crypt for WordPress](https://github.com/threadi/crypt-for-wordpress).

## Where the key is stored

Without configuration, the key is created automatically and saved in the first usable place of this order:

1. the file _wp-config.php_ (as `define( 'PERSONIO_INTEGRATION_LIGHT_HASH', '…' );`)
2. a must-use plugin in _wp-content/mu-plugins_
3. the Secrets API of WordPress (WordPress 7.2 or newer)
4. the database (not recommended, shown as problem in Site Health)

You find the place in use under _Tools > Site Health_: in the test "Encryption key of Personio Integration Light" and on the tab _Info_ in the section of the plugin.

## If the key gets lost

The key is lost, if the _wp-config.php_ is replaced - e.g. when the website is moved, by a deployment or when a backup is restored. The plugin shows a notice then. The saved values are not deleted:

* **Restore the key:** copy the line `define( 'PERSONIO_INTEGRATION_LIGHT_HASH', '…' );` from a backup of your former _wp-config.php_ into the current one. The saved values are readable again.
* **Or enter the values again** in the settings. Do not restore the former line afterward: the newly entered values could not be read then.

To prevent this, keep the line when you move the website, and keep a backup of it.

## Choose the place yourself

For hostings, which provide secrets in their own way, you can choose the place of the key with two constants. Add them to your _wp-config.php_ or provide them in another way, which is loaded before the plugins.

```
define( 'PERSONIO_INTEGRATION_LIGHT_CRYPT_PLACE', 'environment_variable' );
define( 'PERSONIO_INTEGRATION_LIGHT_CRYPT_PLACE_SETTING', 'PERSONIO_KEY' );
```

| Place (`PERSONIO_INTEGRATION_LIGHT_CRYPT_PLACE`) | Setting (`PERSONIO_INTEGRATION_LIGHT_CRYPT_PLACE_SETTING`) | Hint |
|---|---|---|
| `wpconfig` | - | the file wp-config.php |
| `muplugin` | - | a must-use plugin in wp-content/mu-plugins |
| `secrets_api` | - | the Secrets API of WordPress 7.2 or newer |
| `customfile` | absolute path of the file | the directory must be writable; outside the web root is best |
| `environment_variable` | name of the variable (`$_ENV`) | you set the value yourself in your hosting |
| `server_variable` | name of the variable (`$_SERVER`) | you set the value yourself in your hosting |
| `database` | - | not recommended |
| `wordpress_salts` | - | not recommended |

Details about each place: [documentation of Crypt for WordPress](https://github.com/threadi/crypt-for-wordpress/blob/master/docs/Places.md).

### Important

* **A new place means a new key.** The key in use is not moved. As long as it is still stored in its former place (e.g. the line in the _wp-config.php_), it is used from there, and _Site Health_ shows that the key is not stored in the configured place. To switch, remove the key from its former place and enter the credentials for the Personio API v2 again: the configured place gets a new key, values encrypted with the former key cannot be read with it. With Personio Integration Pro, transfer all applications to Personio before you change the place of its key.
* **Environment and server variables are not written by the plugin.** Create the variable in the configuration of your hosting before you set the constants. With the method OpenSSL (used if the PHP extension is available), use a long random value, e.g. from `openssl rand -base64 48`. If only Sodium is available, the value must have the format described in the [documentation of the library](https://github.com/threadi/crypt-for-wordpress/blob/master/docs/places/EnvironmentVariable.md).
* **A forced place has no fallback.** If the place cannot be used, nothing is encrypted and the credentials cannot be saved. Check _Site Health_ after the change.
* An unknown place or a missing setting is shown in _Site Health_. There is no fallback to another place either: nothing is encrypted until it is fixed, so no new key is created in another place by mistake.

Personio Integration Pro uses the constants `PERSONIO_INTEGRATION_PRO_CRYPT_PLACE` and `PERSONIO_INTEGRATION_PRO_CRYPT_PLACE_SETTING` for its key in the same way.

## For developers

The filter `personio_integration_light_crypt_config` (Pro: `personio_integration_pro_crypt_config`) gets the complete configuration of the library and can change it. The same warnings apply.

With version 4.3.0 of the library, the key can be replaced by a new one: `wp personio rotate_key`. All values encrypted by the plugin are moved to the new key; the former key is only discarded, if this succeeded.
