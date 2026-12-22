# Food with Friends

[![PHP CI](https://github.com/apermo/food-with-friends/actions/workflows/ci.yml/badge.svg)](https://github.com/apermo/food-with-friends/actions/workflows/ci.yml)
[![License: GPL v2+](https://img.shields.io/badge/License-GPLv2+-blue.svg)](LICENSE)

WordPress plugin to plan a meal with friends, for example a raclette. Guests say what they would like to eat and what
they will bring, the organizer closes the event and gets a shopping list with everything that is still missing.

Under development, see the [MVP milestone](https://github.com/apermo/food-with-friends/milestone/1).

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
