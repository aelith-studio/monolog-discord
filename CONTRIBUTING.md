# Contributing

Thanks for taking the time to contribute. Bug reports, documentation fixes and pull requests are
all welcome.

## Reporting a bug

Open an [issue](https://github.com/aelith-studio/monolog-discord/issues/new/choose) with the
package, PHP, Monolog and Symfony versions, the configuration (with webhook URLs and tokens
removed), what you logged, what you expected in Discord and what happened. Anything written to
PHP's error log with a `[monolog-discord]` prefix helps a lot.

For a security issue, do not open an issue: follow the [security policy](SECURITY.md).

## Setting up

```bash
git clone https://github.com/aelith-studio/monolog-discord.git
cd monolog-discord
composer install
```

## Before opening a pull request

```bash
composer qa
```

runs, in order:

| Command | Checks |
| --- | --- |
| `composer validate --strict` | `composer.json` |
| `composer cs` | Coding style: the `@Symfony` php-cs-fixer rule set. `vendor/bin/php-cs-fixer fix` applies it. |
| `composer phpstan` | PHPStan at level `max`, analysing as PHP 8.1, the lowest supported version. |
| `composer test` | PHPUnit, including checks that the docs' examples are valid and that every configuration option is documented. |

The CI runs the tests on PHP 8.1 to 8.5 against Symfony 6.4, 7.4 and 8.x, including once with
the lowest accepted versions of every dependency.

## Guidelines

- **Stay compatible.** Code must run on PHP 8.1 (no readonly classes, typed class constants or
  `#[\Override]`) and on every supported Monolog 3 and Symfony release.
- **Test what changes**, the way a user would see it: through the handler, the router or the
  bundle rather than private details.
- **Document what users see.** A new option, behaviour or extension point goes into the
  relevant page of [`docs/`](docs/) and into the `[Unreleased]` section of the
  [changelog](CHANGELOG.md).
- **Keep secrets out of output.** Webhook URLs and bot tokens must never appear in exception
  messages or logs.
- **Never break the caller.** A failure to post must not make the logging code fail, unless the
  user asked for it with `throw_on_error`.

## Releasing (maintainers)

1. Move the `[Unreleased]` entries of the changelog under the new version and date.
2. Commit, then tag: `git tag -a vX.Y.Z -m "vX.Y.Z" && git push --follow-tags`.
3. Create the GitHub release from the tag with the changelog entries. Packagist picks up the tag.
