# Changelog

## [2.1.0](https://github.com/nlemoine/wp-symfony-local-server/compare/v2.0.2...v2.1.0) (2026-12-02)


### Features

* add router for subdirectory multisite ([#11](https://github.com/nlemoine/wp-symfony-local-server/issues/11)) ([bead245](https://github.com/nlemoine/wp-symfony-local-server/commit/bead245548e46f53ef7427cbefbe93e1daa69fb8))


### Bug Fixes

* redirect /wp-admin/ to index.php again ([#12](https://github.com/nlemoine/wp-symfony-local-server/issues/12)) ([4f58581](https://github.com/nlemoine/wp-symfony-local-server/commit/4f5858184c8f3eeeb92bf08cf950ab4d35f4d54a))


### Miscellaneous Chores

* add GitHub Sponsors to composer funding ([c4598ae](https://github.com/nlemoine/wp-symfony-local-server/commit/c4598ae7b8677df5a5d72d5c95c0ac8b1ddd1e4c))
* normalize composer.json ([b6d1947](https://github.com/nlemoine/wp-symfony-local-server/commit/b6d194710316fb372b0177798be987e97dde27a3))

## [2.0.2](https://github.com/nlemoine/wp-symfony-local-server/compare/v2.0.1...v2.0.2) (2026-09-08)


### Bug Fixes

* support renamed symfony-cli config directory ([6e56bd8](https://github.com/nlemoine/wp-symfony-local-server/commit/6e56bd80e6cb0b1e98ca72ded8fe704caf4a2396))

## [2.0.1](https://github.com/nlemoine/wp-symfony-local-server/compare/v2.0.0...v2.0.1) (2026-06-09)


### Bug Fixes

* guard verifySsl and redirectWpAdmin against missing WP functions ([a204c20](https://github.com/nlemoine/wp-symfony-local-server/commit/a204c2039e1a7b4301092721170ee5dbe3b161a6))
* rewrite network_admin_url for multisite admin pages ([fa4593d](https://github.com/nlemoine/wp-symfony-local-server/commit/fa4593db796e2ce3e1c2b798b4ecba7ffa51e1f1))
* support symfony-cli OS-specific config dirs ([77b1c7d](https://github.com/nlemoine/wp-symfony-local-server/commit/77b1c7d140687cebc1612cf8e4aede2665a76ce1))
* update rewriteAdminUrl to accommodate network_admin_url signature and add test for three-argument case ([f76001d](https://github.com/nlemoine/wp-symfony-local-server/commit/f76001d91861e28669e194d5668c0e2fff32a6c9))

## [2.0.0](https://github.com/nlemoine/wp-symfony-local-server/compare/v1.2.0...v2.0.0) (2025-12-24)


### ⚠ BREAKING CHANGES

* Minimum PHP version is now 8.2 Replaced wecodemore/wp-hook-kit with n5s/wp-hook-kit

### Features

* require PHP 8.2+, switch to n5s/wp-hook-kit ([fa1e4a5](https://github.com/nlemoine/wp-symfony-local-server/commit/fa1e4a55f268d7a45319aac659d5275fda6c05f1))


### Bug Fixes

* Do not define constants outside ([5562eca](https://github.com/nlemoine/wp-symfony-local-server/commit/5562eca1d0b2da3d3bc44f52829785a029134958))

## [1.2.0](https://github.com/nlemoine/wp-symfony-local-server/compare/v1.1.1...v1.2.0) (2025-01-03)


### Features

* Rewrite admin URLs ([00f136c](https://github.com/nlemoine/wp-symfony-local-server/commit/00f136c264f758baf3d4152fdc0be4fbeef1d931))

## [1.1.1](https://github.com/nlemoine/wp-symfony-local-server/compare/v1.1.0...v1.1.1) (2025-01-03)


### Bug Fixes

* Undefined function when WP_INSTALLING ([f392959](https://github.com/nlemoine/wp-symfony-local-server/commit/f39295961003829b32fede00267e549d944efbb9))


### Miscellaneous Chores

* Add PHPStan ([a2b2ecb](https://github.com/nlemoine/wp-symfony-local-server/commit/a2b2ecbe06c68c33b50c54777f7d9afd0df63a3a))

## [1.1.0](https://github.com/nlemoine/wp-symfony-local-server/compare/v1.0.1...v1.1.0) (2024-01-20)


### Features

* improve SSL handling ([027a7b3](https://github.com/nlemoine/wp-symfony-local-server/commit/027a7b3950f46cb569cbc420833c7516b94d129e))

## [1.0.1](https://github.com/nlemoine/n5s-wp-symfony-local-server/compare/v1.0.0...v1.0.1) (2024-01-19)


### Bug Fixes

* SSL verify ([469cd1f](https://github.com/nlemoine/n5s-wp-symfony-local-server/commit/469cd1fd2b769c126fe1134f87ff73b2060931eb))

## 1.0.0 (2024-01-19)


### Features

* release 1.0 ([0a18b37](https://github.com/nlemoine/n5s-wp-symfony-local-server/commit/0a18b3792652df418b32e06317ab6b0f2258057a))
