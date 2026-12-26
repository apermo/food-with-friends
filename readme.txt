=== Food with Friends ===
Contributors: apermo
Tags: event, food, party, shopping list, potluck
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.2.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Plan a meal with friends: collect requests and pledges, then get the shopping list.

== Description ==

Plan a meal together, for example a raclette. Guests say what they would like to eat and what they will bring. The organizer closes the event and gets a shopping list with everything that is still missing.

* Events with date, number of people, closing time and comments
* Guests add items, join requests of others and pledge amounts
* Guests can make requests for a plus one who has no account
* Requests and pledges close automatically or manually
* Shopping list for the organizer, and one for each guest with everything they bring
* Import of item lists created by an AI of your choice, the plugin itself does not contact any AI service
* Optional password per event, optional read-only access without login

Guests need an account on the site, the role Subscriber is enough.

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/food-with-friends/`
2. Activate the plugin through the "Plugins" screen in WordPress
3. Create an event under "Food events"

== External services ==

The plugin loads its translations from https://translate.chrdm.de, a translation server run by the author of the plugin. WordPress requests the list of available translations when it checks for updates, and downloads the translations for the languages installed on your site from https://christoph-daum.de, which is run by the same author. As with every request WordPress sends, the servers receive the IP address of your site, its URL and the WordPress version. No data about events, items or users is sent.

== Changelog ==

= 0.2.0 =
* Guests can add a plus one without an account and request items for themselves, the plus one or both

= 0.1.0 =
* Initial release
