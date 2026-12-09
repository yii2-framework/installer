# Installation guide

## System requirements

The binary of a release needs nothing else to create a project: it contains PHP and Composer. The clone and the PHAR
need:

- [`PHP`](https://www.php.net/downloads) 8.3 or higher.
- [`Composer`](https://getcomposer.org/download/) 2.10 or higher to install the clone or build the PHAR. Creating a
  project does not need it: the installer bundles Composer.

In every case a layer needs the tools its package declares for it, which `new` checks when you choose the layer: the
`bootstrap` layer installs npm packages and needs
[`npm`](https://docs.npmjs.com/downloading-and-installing-node-js-and-npm) on the path, and the runtime layers run the
application with [Docker Compose](https://docs.docker.com/compose/install/).

## From a release

Each release publishes a binary for Linux x86-64 (`yii-installer-linux-amd64.tar.gz`), the PHAR (`yii-installer.phar`)
and their checksums (`SHA256SUMS`). The install script downloads the binary, verifies its checksum and copies it to
`/usr/local/bin`, asking for administrator rights only when that directory is not writable:

```bash
curl -fsSL https://raw.githubusercontent.com/yii2-framework/installer/main/install.sh | sh
```

| Variable                    | Meaning                                                  |
| --------------------------- | -------------------------------------------------------- |
| `YII_INSTALLER_VERSION`     | Release to install: `latest` (default) or a tag.         |
| `YII_INSTALLER_INSTALL_DIR` | Directory to install into. Default: `/usr/local/bin`.    |
| `YII_INSTALLER_REPOSITORY`  | Repository that holds the releases, when you use a fork. |

Install a given release without administrator rights:

```bash
curl -fsSL https://raw.githubusercontent.com/yii2-framework/installer/main/install.sh \
    | YII_INSTALLER_VERSION=0.1.0 YII_INSTALLER_INSTALL_DIR="$HOME/.local/bin" sh
```

The binary runs the application's migrations itself, but it is not a PHP interpreter for your shell: you still need PHP
to serve the application the installer creates.

On another system, download `yii-installer.phar` from the release and run it with PHP.

## From a clone

To work on the installer, or to run a version that is not released, clone it and install its dependencies:

```bash
git clone https://github.com/yii2-framework/installer.git
cd installer
composer install
bin/yii-installer --version
```

## As a PHAR

Build one executable archive that needs only PHP to run:

```bash
composer phar
php dist/yii-installer.phar --version
```

The archive is written to `dist/yii-installer.phar` with the production dependencies only. Copy it to a directory on
your path to call it from anywhere:

```bash
install -m 0755 dist/yii-installer.phar ~/.local/bin/yii-installer
```

Set `YII_INSTALLER_VERSION` to a tag or a commit to stamp the version the tool prints; without it the version is `dev`.

```bash
YII_INSTALLER_VERSION=0.1.0 composer phar
```

[Back to documentation](../README.md#documentation)
