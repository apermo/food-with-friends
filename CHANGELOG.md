# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.2.0] - 2026-12-26

### Added

- Guests can add a plus one without an account and request items for themselves, the plus one or both

### Changed

- README with features, screenshots and installation with Composer
- Description and keywords for Packagist

## [0.1.0] - 2026-12-23

### Added

- Initial project setup
- Food event post type with date, number of people, closing time and comments
- Storage for items, requests and pledges
- REST endpoints to add items, request them and pledge to bring them
- Requests and pledges close at the closing time, the organizer can close early and reopen
- Bulk import of items from AI-generated JSON, with a matching prompt and a preview
- Events can be protected with a WordPress password, a setting lets logged-out visitors view events
- Event page to plan the meal together, with a shopping list for the organizer
- Personal shopping list for each guest, pledges of the organizer are part of the general list
- Pledges without an amount stand for everything others do not bring
- Compact design of the event page, a pan next to each item shows how much is already covered
- Translations are delivered from `translate.chrdm.de` with the Traduttore Registry
- `composer make-pot` to generate the translation template
- `readme.txt` for the WordPress.org plugin directory

[0.2.0]: https://github.com/apermo/food-with-friends/releases/tag/v0.2.0
[0.1.0]: https://github.com/apermo/food-with-friends/releases/tag/v0.1.0
