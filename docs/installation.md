# Installation guide

## System requirements

- [`PHP`](https://www.php.net/downloads) 8.3 or higher.
- [`Composer`](https://getcomposer.org/download/) 2.10 or higher to install the clone or build the PHAR. Creating a
  project does not need it: the installer bundles Composer.
- [`npm`](https://docs.npmjs.com/downloading-and-installing-node-js-and-npm) on the path when a layer installs npm
  packages, as the `bootstrap` layer does.

## From a clone

The installer is not released yet. Clone it and install its dependencies:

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
