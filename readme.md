# XPoster

Automatically send your posts as Bluesky or Mastodon status updates.

![Code Linting](https://github.com/joedolson/wp-to-twitter/actions/workflows/main.yml/badge.svg) [![PHP Unit Tests](https://github.com/joedolson/wp-to-twitter/actions/workflows/phpunit.yml/badge.svg)](https://github.com/joedolson/wp-to-twitter/actions/workflows/phpunit.yml) [![License](https://img.shields.io/badge/license-GPL--2.0%2B-green.svg)](https://www.gnu.org/license/gpl-2.0.html)

## XPoster Build Environment

* Donate link: https://www.joedolson.com/donate/
* Tags: accessibility, WordPress
* Requires at least: 6.4
* Tested up to: 7.1
* Stable tag: `5.1.1`
* License: GPLv2
* License URI: http://www.gnu.org/licenses/gpl-2.0.html

This is the development environment for XPoster.

Expected status update behavior is documented in [TEST_MATRIX.md](TEST_MATRIX.md).

## Site account credentials in PHP

Site account credentials may be defined in `wp-config.php` before WordPress loads:

```php
define( 'WPT_BLUESKY_USERNAME', 'example.bsky.social' );
define( 'WPT_BLUESKY_TOKEN', 'app-password' );
define( 'WPT_MASTODON_INSTANCE', 'https://mastodon.example' );
define( 'WPT_MASTODON_TOKEN', 'access-token' );
define( 'WPT_X_CONSUMER_KEY', 'consumer-key' );
define( 'WPT_X_CONSUMER_SECRET', 'consumer-secret' );
define( 'WPT_X_ACCESS_TOKEN', 'access-token' );
define( 'WPT_X_ACCESS_TOKEN_SECRET', 'access-token-secret' );
define( 'WPT_X_BEARER_TOKEN', 'bearer-token' );
```

Each defined constant takes precedence over its corresponding saved field, even if it is empty; fields without constants remain editable. Constants apply only to the site account, not individual user accounts. Connect each service in XPoster after configuring its credentials. Disconnecting stops posting but does not remove PHP constants; connecting again uses their current values. Changing X credentials requires reconnecting.

## Contact

Support questions should be sent via the Support form that appears on the Help screen within the plug-in.

Bugs or feature development contributions should be made through the [GitHub repository](https://github.com/joedolson/wp-to-twitter/issues)

## Authors

* [Joe Dolson](https://www.joedolson.com)

## Contributors

Contributors listed only since moving development to GitHub. [Github Contributors](https://github.com/joedolson/wp-to-twitter/graphs/contributors)

* [Robert Korulczyk](https://github.com/rob006)
* [mt8.biz](https://github.com/mt8)
* [Toru Miki](https://github.com/waviaei)
* [DAnn2012](https://github.com/DAnn2012)
