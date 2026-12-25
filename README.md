# Accessus

The source of [Accessus](https://wordpress.org/plugins/accessus/), an accessibility checker for WordPress sites and the European Accessibility Act, by [theDeveloper.pt](https://thedeveloper.pt/). This is Accessus 1.0.0.

This repository holds each release's source: the plugin as WordPress.org ships it, with the sources of its compiled JavaScript and the tools that build them. Development happens elsewhere, so pull requests aren't merged here; problems can be reported from the plugin (Accessus > Help > Report a problem) or on the [WordPress.org support forum](https://wordpress.org/support/plugin/accessus/).

## Building

With Node.js (the version in `.nvmrc`) and Composer:

```
composer install --no-dev
npm ci
npm run build
```

`build/` then holds the compiled scripts and styles, as in the release.

## Extending

Add-ons build on the plugin's extension API: [docs/dev/extending.md](docs/dev/extending.md).

## Licence

GPL-2.0-or-later. Bundled software and its licences are listed in `readme.txt`.
