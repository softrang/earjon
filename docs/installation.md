# Installation

EARJON is currently unreleased. Use a source checkout or an authorized Composer VCS repository only until a stable package release is published.

## Requirements

- PHP 8.4 or newer
- Composer
- PDO SQLite, MySQL, or PostgreSQL when database features are used
- Node.js 20 or newer and npm for frontend development

## Source checkout

```bash
git clone <maintainer-approved-earjon-repository>
cd earjon
composer install --no-interaction
npm ci
```

Validate the checkout:

```bash
composer validate --no-check-publish
composer test
npm test
npm run build
```

JavaScript execution is unavailable when Node.js is not installed or is not on `PATH`.

## Composer application dependency

The intended package identifier is `earjon/earjon`, but it must be available through a confirmed hosted repository or Packagist before generated applications can install it.

```bash
composer require earjon/earjon:^1.0
```

Do not assume the package is published because Composer metadata is valid.
