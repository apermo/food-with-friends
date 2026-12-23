# Food with Friends

[![PHP CI](https://github.com/apermo/food-with-friends/actions/workflows/ci.yml/badge.svg)](https://github.com/apermo/food-with-friends/actions/workflows/ci.yml)
[![License: GPL v2+](https://img.shields.io/badge/License-GPLv2+-blue.svg)](LICENSE)

WordPress plugin to plan a meal with friends, for example a raclette. Guests say what they would like to eat and what
they will bring, the organizer closes the event and gets a shopping list with everything that is still missing.

## Usage

1. Create an event under **Food events** in the admin area: title, date, number of people and closing time. The
   description is shown above the list.
2. Open the event page. Fill the list yourself or use **Import a list from an AI**.
3. Send the link to your guests. They need an account on the site, the role *Subscriber* is enough.
4. Guests add what they want, join requests of others and pledge what they bring. A pledge without an amount stands
   for everything that others do not bring. They can write anything else as a comment.
5. Requests and pledges close at the closing time or when you press **Close now**. You can still correct the list.
6. The **Shopping list** at the end of the page shows what is left to buy, including what you bring yourself. Only you
   see it. Guests get their own list with everything they bring.

Everyone who can edit the event is an organizer: its author, editors and administrators.

### Access

By default, every logged-in user can see and join every event.

- Set a password under **Visibility** in the event's publish box to limit an event to those who know it. Guests need the
  password in addition to their account, organizers do not.
- Under **Food events > Settings**, administrators can allow visitors to view events without logging in. Requests,
  pledges and comments always require an account.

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

## Requirements

- PHP 8.1+
- WordPress 6.4+
- Composer

## Installation

```bash
cd wp-content/plugins
git clone https://github.com/apermo/food-with-friends.git
cd food-with-friends
composer install --no-dev
```

Then activate the plugin in WordPress.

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

## License

[GPL-2.0-or-later](LICENSE)
