# Food with Friends

[![PHP CI](https://github.com/apermo/food-with-friends/actions/workflows/ci.yml/badge.svg)](https://github.com/apermo/food-with-friends/actions/workflows/ci.yml)
[![Packagist Version](https://img.shields.io/packagist/v/apermo/food-with-friends)](https://packagist.org/packages/apermo/food-with-friends)
[![License: GPL v2+](https://img.shields.io/badge/License-GPLv2+-blue.svg)](LICENSE)

Plan a raclette, a barbecue or any other meal with friends in WordPress. Guests say what they would like to eat and
what they will bring. You get a shopping list with everything that is still missing.

![Event page of an organizer with items, pledges and the shopping list](.github/images/organizer.png)

## Features

- **One page per event** with date, number of people, a description and comments.
- **Requests and pledges:** guests add items, join the requests of others and pledge an amount, or simply all of it.
- **Plus one:** a guest can make requests for a second person who has no account.
- **See what is missing:** a small raclette pan next to each item fills up with the pledges.
- **Shopping lists for everyone:** the organizer sees what is left to buy, each guest sees what they promised to bring.
- **Closing time:** requests and pledges close automatically or with one click, and can be reopened.
- **Start with a list from an AI:** copy the prompt into any AI, paste its answer and check the preview. The plugin
  itself does not contact any AI service.
- **Fits your site:** fonts and colors come from your theme, and the page works on phones.

<details>
<summary>What a guest sees on a phone</summary>

<img src=".github/images/guest.png" alt="Event page of a guest on a phone, with a personal shopping list" width="390">

</details>

## Requirements

- PHP 8.1+
- WordPress 6.4+
- An account for each guest, the role *Subscriber* is enough

## Installation

### With Composer

For sites that are managed with Composer, such as [Bedrock](https://roots.io/bedrock/):

```bash
composer require apermo/food-with-friends
```

### Manually

```bash
cd wp-content/plugins
git clone https://github.com/apermo/food-with-friends.git
cd food-with-friends
composer install --no-dev
```

Then activate the plugin in WordPress. For readable links such as `/food-with-friends/raclette/`, choose any structure
except *Plain* under **Settings > Permalinks**.

## Usage

1. Create an event under **Food events** in the admin area: title, date, number of people and closing time. The
   description is shown above the list.
2. Open the event page. Fill the list yourself or use **Import a list from an AI**.
3. Send the link to your guests.
4. Guests add what they want, join requests of others and pledge what they bring. A pledge without an amount stands
   for everything that others do not bring. They can write anything else as a comment.
5. Guests who bring someone without an account open **I am coming with a plus one**. For each item, they then choose
   whether they, their plus one or both want it. Pledges are made together.
6. Requests and pledges close at the closing time or when you press **Close now**. You can still correct the list.
7. The **Shopping list** at the end of the page shows what is left to buy, including what you bring yourself. Only
   organizers see it. Guests get their own list with everything they bring.

Everyone who can edit the event is an organizer: its author, editors and administrators.

### Access

By default, every logged-in user can see and join every event.

- Set a password under **Visibility** in the event's publish box to limit an event to those who know it. Guests need the
  password in addition to their account, organizers do not.
- Under **Food events > Settings**, administrators can allow visitors to view events without logging in. Requests,
  pledges and comments always require an account. Visitors see the names of guests, but not of their plus ones.

### Import format

The import contains a ready-made prompt for any AI. It expects JSON, text around it is ignored:

```json
{
  "items": [
    { "name": "Raclette cheese", "category": "Cheese", "amount": 800, "unit": "g" },
    { "name": "Pickled onions", "category": "Sides" }
  ]
}
```

Only `name` is required. A preview shows what will be imported, items that are already on the list are skipped. If one
entry is not usable, nothing is imported.

### Translations

The plugin is written in English. WordPress loads available translations from
[translate.chrdm.de](https://translate.chrdm.de/glotpress/projects/) together with its regular update checks.

## Development

Requires Node.js 20+ and [DDEV](https://ddev.readthedocs.io/).

```bash
composer install
npm install                      # Activates the git hooks, installs Playwright
ddev start && ddev orchestrate   # Full WordPress environment

composer cs                      # PHPCS
composer analyse                 # PHPStan
composer test:unit               # Unit tests
composer test:integration        # Integration tests, need a WordPress test database
npm run test:e2e                 # Playwright end-to-end and accessibility tests
```

Changes are listed in the [changelog](CHANGELOG.md). Please report bugs and ideas as
[issues](https://github.com/apermo/food-with-friends/issues).

## License

[GPL-2.0-or-later](LICENSE)
