# Usage guide

## Creating a project

```bash
yii-installer new <directory> [options]
```

The directory is created when it does not exist. An existing directory is used only when it is empty; otherwise the
command stops before it writes anything.

| Option                        | Meaning                                                                                |
| ----------------------------- | -------------------------------------------------------------------------------------- |
| `--layer=<name>`, `-l <name>` | Layer to add on top of the base application. Repeat it for several.                    |
| `--name=<vendor/name>`        | Composer package name of the project. Default: `app/<directory name>`.                 |
| `--composer=<path>`           | Composer executable to run. Default: the Composer bundled with the installer.          |
| `--php=<path>`                | PHP executable that runs the migrations. Default: the PHP that runs the installer.     |
| `--ignore-platform-req=<req>` | Platform requirement Composer ignores, passed to `composer install`. Repeat as needed. |
| `--no-check`                  | Do not check the requirements of the machine before installing.                        |
| `--no-install`                | Write `composer.json` and `.gitignore` and stop.                                       |
| `--no-migrate`                | Install the project and do not apply the database migrations.                          |
| `--no-open`                   | Do not open the application in the browser when the server starts.                     |
| `--no-serve`                  | Do not start the development server when the installation ends.                        |

## Answering questions instead of passing options

In a terminal, `new` asks for what the command line does not give:

- the directory, when there is none; an empty answer is asked again;
- each available layer, when there is no `--layer`; `bootstrap` is offered already chosen, because without a layer the
  application has no styles;
- the Composer package name, when there is no `--name`; the default is the one derived from the directory.

```bash
yii-installer new
```

On Linux and macOS the questions are boxed prompts: type the directory and the name, and mark the layers with the space
bar. On Windows they are plain questions answered by typing a line, with one yes or no per layer.

Nothing is asked for a value you pass, with `--no-interaction` (`-n`), or when the command does not run in a terminal,
as in a script or a CI job. There the directory is required and the other two take their defaults.

A terminal that shows colours also gets the "Yii 22.0" banner at the top of `new` and `check`; `--no-ansi` leaves it
out.

## What the command prints

In a terminal on Linux or macOS each step is one line: an indicator and the last line the step printed while it runs,
then a mark.

```text
  ✔ Checking the requirements
Created app/shop in "shop".
  ✔ Installing the application with Composer
  ✔ Setting permissions and the cookie validation key
  ✔ Applying the database migrations
The application is ready.
```

In a terminal the command ends by starting the application with `php yii serve`, which prints its address; stop it with
Ctrl+C and start it again with the same command from the project. It also opens the application in your default browser,
unless you pass `--no-open`, the session is remote (SSH) or a Linux machine has no graphical session. Nothing is started
with `--no-serve`, `--no-migrate` or `--no-interaction`, outside a terminal, or by the binary on a machine without PHP.

What Composer, npm and the migrations print is shown only for a step that fails, in full, after its `✘`. Pass `-v` to
see everything as it happens. Outside a terminal, as in a script or a CI job, and on Windows, every step prints its own
output under its title, as with `-v`.

## Checking the machine

`new` checks the machine before it writes anything, and stops when something is missing. Run the same check on its own
with `check`, which lists every requirement:

```bash
yii-installer check [directory] [--layer=<name>] [--ignore-platform-req=<req>]
```

| Requirement                                                                                                        | Checked when               |
| ------------------------------------------------------------------------------------------------------------------ | -------------------------- |
| PHP 8.3 or higher.                                                                                                 | The bundled Composer runs. |
| The extensions `ctype`, `dom`, `filter`, `iconv`, `intl`, `mbstring`, `openssl`, `pdo`, `pdo_sqlite`, `tokenizer`. | The bundled Composer runs. |
| The `zip` extension, or `unzip` or `7z` on the path.                                                               | The bundled Composer runs. |
| The executables a layer needs, such as `npm` for `bootstrap`.                                                      | The layer is chosen.       |
| A directory that can be created or written.                                                                        | A directory is given.      |

A PHP version that some dependency does not allow yet is reported as a warning and does not stop the installation. A
requirement passed to `--ignore-platform-req` is not checked, in any form Composer accepts: `ext-intl`, `ext-*`, or
`php+` to ignore only the upper bound of the PHP version.

`check` always checks the PHP that runs the installer. Three options of `new`, which `check` does not have, change what
`new` checks: with `--composer` the PHP checks are left out, because that Composer checks its own PHP; `--no-install`
checks nothing; and `--no-check` skips the check.

## Bundled Composer

The installer carries Composer as a library and starts itself again to run it, so the machine needs no `composer`
executable. Composer reads its usual configuration: `COMPOSER_HOME`, `auth.json`, the cache and the `COMPOSER_*`
environment variables. Pass `--composer` to run another Composer, for example one a wrapper script configures.

## What the command writes

- `composer.json`: requires `yii2-framework/starter`, `php-forge/scaffold` and one package per layer; lists them as the
  allowed scaffold providers, the base first; allows the Composer plugins they need; and carries the Yii scripts that
  set permissions and generate the cookie validation key.
- `.gitignore`: ignores `vendor/`, and the content of `runtime/` and `public/assets/`.

Everything else comes from the providers when Composer installs them. Commit `scaffold-lock.json` with the project.

## Examples

A project with the Bootstrap 6 layer and its own package name:

```bash
yii-installer new shop --layer=bootstrap --name=acme/shop
```

A project you want to configure before the first migration:

```bash
yii-installer new shop --no-migrate
cd shop
# edit config/params.php and config/db.php
php yii migrate
```

Only the project files, to install later or on another machine:

```bash
yii-installer new shop --no-install
cd shop
composer install
composer run-script post-create-project-cmd
php yii migrate
```

On PHP 8.6, until every requirement of Yii 22.0 allows it:

```bash
yii-installer new shop --ignore-platform-req=php
```

## Exit codes

| Code  | Meaning                                                                                       |
| ----- | --------------------------------------------------------------------------------------------- |
| `0`   | Every requested step succeeded.                                                               |
| `1`   | The directory, a layer or the name is not valid, a requirement is not met, or a write failed. |
| `127` | A step could not be started; check `--composer` and `--php` when you pass them.               |
| other | The exit code of the step that failed. Its command is named in the output.                    |

When a step fails the files written so far are left in place, so you can fix the cause and run the remaining commands in
the project directory.

## Adding a layer later

The installer only creates projects. To add a layer to an existing one, use Composer and scaffold as the
[layer's own guide](https://github.com/yii2-framework/starter-bootstrap/blob/main/docs/installation.md) describes.

[Back to documentation](../README.md#documentation)
