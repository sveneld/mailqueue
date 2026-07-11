# Contributing

Thanks for contributing to `sveneld/mailqueue`.

## Development

1. Install dependencies:
   ```bash
   composer update
   ```
2. Validate package metadata:
   ```bash
   composer validate --strict --no-check-publish
   ```
3. Lint the code:
   ```bash
   composer lint
   ```
4. Run static analysis:
   ```bash
   composer phpstan
   ```
5. Run the test suite:
   ```bash
   composer test
   ```

## Pull requests

- keep changes focused and minimal
- add or update tests when behavior changes
- update `README.md` and `CHANGELOG.md` when public behavior changes
- do not commit `vendor/`, `composer.lock`, or PHPUnit cache files

