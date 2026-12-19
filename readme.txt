=== Rundiz OAuth ===
Contributors: okvee
Donate link: https://rundiz.com/?p=1175
Tags: oauth, google, social login, social connect
Tested up to: 7.2
Requires at least: 5.0
Requires PHP: 5.4
Stable tag: 1.7.9dev-20261219
License: MIT
License URI: https://opensource.org/licenses/MIT

Use OAuth such as Google, LINE to login and register.

== Description ==
Let users sign in and register on your WordPress site with their **Google** or **LINE** accounts.

Instead of asking users to manage yet another password or 2FA authenticator key, Rundiz OAuth lets them rely on the account security they already use with Google or LINE. It protects every OAuth flow with single-use, browser-bound `state` tokens and PKCE (`S256`).

**Key features:**
* **One-click login & registration** via Google and LINE OAuth.
* **Flexible login modes:** Use WordPress default only, WordPress + OAuth side by side, or **OAuth only** (disables standard login, registration, and password reset).
* **Custom session duration:** Adjust login expiration for remembered sessions and OAuth-only logins.
* **Verified email changes:** Users can change their email via OAuth from their profile (and WooCommerce account page).
* **Built for WordPress:** Supports Multisite, includes a Login Links widget & block, and allows custom result page templates in your theme.

Maintained by <a href="https://rundiz.com" target="author_site">Rundiz.com</a>. Feel free to leave a rating or comment, or <a href="https://rundiz.com/?p=1175" target="donate">donate</a> to support development.

Tested up to PHP 8.6.

Original source of the block(s) is on GitHub. ( https://github.com/Rundiz-WP/okv-oauth )

== Installation ==
1. Upload "okv-oauth" folder to the "/wp-content/plugins/" directory or use add from plugins management page.
2. Activate the plugin through the "Plugins" menu in WordPress.

== Frequently Asked Questions ==

= Can I force use only OAuth login or register? =
Yes, check your settings.

= Does multi-site work? =
Yes, it is.

= Does it support WooCommerce? =
Yes, it does. If you set to use OAuth only then your users cannot change to use other email than those are available via OAuth.

= Does it support hosted domain for G Suite? =
Yes, this is new feature since 1.3.3. However, please enter your settings in **Other parameters** fields in the settings page.

== Screenshots ==
1. Administrator settings
2. Admin settings/Google
3. Register use WordPress and OAuth
4. Register use OAuth only
5. Login use WordPress and OAuth
6. Login use OAuth only

== Changelog ==
= 1.7.9 =
202x-xx-xx

* Harden OAuth state validation and add PKCE support.
* Dropped support for Facebook OAuth completely.
* Enforce WordPress registration policy for OAuth.

= 1.7.8 =
2026-11-27

* Removed hook to change login header URL. There is no setting about this so it should not work by force.
* Modernize JavaScript to not depend on jQuery.

= 1.7.7 =
2026-08-21

* Fix translation bug in multi-site enabled. ( https://core.trac.wordpress.org/ticket/64249 ).

= 1.7.6 =
2026-07-28

* Fix incorrect views folder name (wrong case `a`, `A`) cause serious error in settings page.
* Fix text domain from variable can't create .pot file.
* Update Thai translation.

= 1.7.5 =
2026-07-23

* Fix Activation.php: `activateAddUpdateOption()` cause non-activated plugin on that multi-site show 404 on custom permalink.
  If Site A activated this plugin but Site B is not. When update or activate or install on one site, the other one will show 404 if their permalink was set to use custom. This is hot fix.
* Minor improve the performance.
* Fix incorrect text domain on Activation.php.

= 1.7.4 =
2026-07-20

* Minor update.

= 1.7.3 =
2026-04-08

* Fix incorrect escape URL.

= 1.7.2 =
2026-04-06

* Move assets files into folder.
* Rename asset handles to use `okv-oauth-` prefix.
* Update widget to use `okv_oauth` prefix.
* Minor update.

= 1.7.1 =
2026-04-04

* Fix activate/deactivate/uninstall process to working on all sites.

= 1.7.0 =
2026-03-23

* Rename namespace, variables, options, etc to match plugin slug.
* Update escape on display PHP.
* When you update to this version, please update permalink by go to Settings > Permalinks > and click Save Changes. This will not change anything but it will be flush the rewrite rules to let them update.

Previous version updates:  
Please read on changelog.md

== Knowledge ==

* [Multi factor authentication](https://en.wikipedia.org/wiki/Multi-factor_authentication).
* [Google 2 step authentication](https://www.google.com/landing/2step/).
* [OAuth](https://oauth.net/2/).
