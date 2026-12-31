# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/) and this project adheres to [Semantic Versioning](http://semver.org/). Instead of change type headers, we use module names.

## [Unreleased]

### [Beam]

- **BREAKING**: Changed `authors`, `sections` and `tags` in JSON of article and conversion data tables from a list of objects to a string with names separated by a comma.
  - If you override views with these data tables, replace column names such as `sections[, ].name` with `sections`.
  - Requires `yajra/laravel-datatables-oracle` 12.7.3 or newer, which rejects column names with `[` and `]`.
- Fixed lost query parameters of the requested URL after login through SSO. remp/wordpress#103

### [Campaign]

- **BREAKING**: The campaign form and the API reject a campaign whose URL filter or Traffic source filter is not "Everywhere" and has no values. remp/remp#1546
  - If you create or update campaigns through the API, send at least one item in `url_patterns` / `source_patterns`, or set `url_filter` / `source_filter` to `everywhere`. A request without `url_filter` / `source_filter` is validated as a filter other than `everywhere`.
  - Existing campaigns are not changed. A campaign stored with such a filter and no values fails validation on its next save.
- Fixed a security issue in validation of `showtime.php` parameters. remp/remp#1554
- Fixed a security issue in rendering of banners by `showtime.php`. remp/remp#1555
- Fixed a security issue in requests to the REMP Segments API. remp/remp#1556
- Fixed lost query parameters of the requested URL after login through SSO. remp/wordpress#103

### [Mailer]

- **BREAKING**: Removed `DataTableFactory::getOrderFromRequest()`. remp/remp#1545
  - If you call it, read DataTables request parameters with `DataTableRequest::fromQuery()` instead.
- **BREAKING**: Enabled sandbox mode for Twig in emails, layouts, snippets and generator templates. Only allowed tags, filters, functions, object methods and object properties can be used, see [README](Mailer/extensions/mailer-module/README.md#emails-and-layouts). remp/remp#1526
  - If your templates use anything else, allow it in the `setup` of the `twigEngine` service with `allowTags()`, `allowFilters()`, `allowFunctions()`, `allowTests()`, `allowMethods()` or `allowProperties()`.
  - Emails, layouts and snippets that are already stored are not checked during the update. A template that uses anything outside the allow-list fails when it is rendered.
  - Filters, functions and tests of extensions registered with `addExtension()` are allowed automatically. Tags of the extension and dynamic names (e.g. `price_*`) are not.
  - Requires `twig/twig` 3.31.1 or newer.
- **BREAKING**: Changed `POST /api/v1/mailers/send-email` to read an HTTP or HTTPS link in attachment `file` only from domains allowed in the configurable `attachmentAllowList` service. The host has to match an allowed domain exactly, subdomains are not allowed. No domain is allowed by default, redirects are not followed and a refused link returns `400`. remp/remp#1529
  - If you send attachments as links, allow their domains with `allowDomain()` (see [README](Mailer/extensions/mailer-module/README.md#attachment-allow-list)), or send the attachment in `content`.
  - Mailer checks the host name of the link, not the address it resolves to.
  - Any other stream wrapper in `file` (for example `php://`, `ftp://` or `data:`) is no longer read. Send such an attachment in `content`.
- **BREAKING**: Changed `POST /api/v1/mailers/send-email` to read a local file in attachment `file` only from directories allowed in the configurable `attachmentAllowList` service. No directory is allowed by default and a refused file returns `400`. remp/remp#1529
  - If you send attachments as local file paths, allow their directories with `allowDirectory()` (see [README](Mailer/extensions/mailer-module/README.md#attachment-allow-list)), or send the attachment in `content`.
- **IMPORTANT**: Added support for `nette/database` 3.3 (requires PHP 8.4). Version 3.2 is still supported from 3.2.11. remp/remp#1559
  - With 3.3, the row returned from `insert()` loads its columns on first access.
  - If you have custom code using the database, review the [upgrade notes](https://github.com/nette/database/blob/v3.3.0/docs/upgrading.md).
- Added audio origin (`origin`) to page meta `audio` attribute stating if the audio is `native` or `ai_generated`. remp/respekt#524
- Fixed PHP warnings when DataTables JSON endpoints are opened directly. remp/remp#1545
- Added support for the shared `nn/link` block to the EUobserver article generator, which EUobserver uses in place of `eo/link`. remp/remp#1551
- Fixed `unsubscribe` and `settings` email parameters when `UNSUBSCRIBE_URL` or `SETTINGS_URL` contains a query string (e.g. `?successUrl=...`). remp/respekt#530
- Fixed a security issue in the permission check of the Settings page. remp/remp#1558
- Fixed a security issue in sorting of data tables. remp/remp#1557

### [Sso]

- **BREAKING**: `/auth/login` and `/auth/google` reject an untrusted `successUrl` or `errorUrl` with `400` and don't issue the token.
  - If your application isn't one of the `REMP_*_ADDR` (e.g. a custom application using REMP SSO), add its origin to `SSO_ALLOWED_REDIRECT_ORIGINS`.
- **BREAKING**: `/auth/google` requires `successUrl` and `errorUrl`; it no longer falls back to `/`.
  - If you link to `/auth/google` directly, link to `/auth/login?successUrl=...&errorUrl=...` instead, or pass both parameters.
- **BREAKING**: `/auth/logout` redirects back only to a trusted previous page (the `Referer`, or the last visited SSO page if there's none); otherwise it redirects to the SSO error page.
  - If your application sets `Referrer-Policy: no-referrer`, use a policy sending at least the origin (e.g. `strict-origin-when-cross-origin`), so the user gets back to the application after logout.
- **BREAKING**: Google login routes (`/auth/google`, `/auth/google/callback`) are registered only when `google` is enabled in `auth.sso_providers`.
  - If you use Google login (including `DEFAULT_SSO_PROVIDER=google`), keep `google` in `auth.sso_providers`. If you cache routes (`php artisan route:cache`), rebuild the cache after changing `auth.sso_providers`.
- **IMPORTANT**: SSO redirects only to trusted origins, because the login success redirect carries a JWT. Trusted origins are read from the new `SSO_ALLOWED_REDIRECT_ORIGINS` (comma-separated `scheme://host[:port]`). If it's empty, `REMP_BEAM_ADDR`, `REMP_CAMPAIGN_ADDR`, `REMP_MAILER_ADDR` and `REMP_SSO_ADDR` are used. Invalid entries are ignored and logged; if none of them is valid, all redirects are rejected.
  - Before upgrading, set `SSO_ALLOWED_REDIRECT_ORIGINS` to the addresses of your REMP applications exactly as browsers see them (scheme, host and port), or make sure `REMP_*_ADDR` match them. Otherwise login to the unlisted application fails.
- Logout from SSO administration (`/auth/logout-web`) always continues to the SSO dashboard, where the JWT is invalidated, instead of going back to the `Referer`.
- Google login verifies the OAuth `state` parameter and redirects to `errorUrl` if the verification fails or Google rejects the authorization code, or to the SSO error page if the login session expired. The session ID is regenerated after login and the session is invalidated on logout (`/auth/logout`).
- Fixed lost query parameters of the requested URL after login to SSO administration. remp/wordpress#103

## Archive

- [v5.3](./changelogs/CHANGELOG-v5.3.md)
- [v5.2](./changelogs/CHANGELOG-v5.2.md)
- [v5.1](./changelogs/CHANGELOG-v5.1.md)
- [v5.0](./changelogs/CHANGELOG-v5.0.md)
- [v4.3](./changelogs/CHANGELOG-v4.3.md)
- [v4.2](./changelogs/CHANGELOG-v4.2.md)
- [v4.1](./changelogs/CHANGELOG-v4.1.md)
- [v4.0](./changelogs/CHANGELOG-v4.0.md)
- [v3.11](./changelogs/CHANGELOG-v3.11.md)
- [v3.10](./changelogs/CHANGELOG-v3.10.md)
- [v3.9](./changelogs/CHANGELOG-v3.9.md)
- [v3.8](./changelogs/CHANGELOG-v3.8.md)
- [v3.7](./changelogs/CHANGELOG-v3.7.md)
- [v3.6](./changelogs/CHANGELOG-v3.6.md)
- [v3.5](./changelogs/CHANGELOG-v3.5.md)
- [v3.4](./changelogs/CHANGELOG-v3.4.md)
- [v3.3](./changelogs/CHANGELOG-v3.3.md)
- [v3.2](./changelogs/CHANGELOG-v3.2.md)
- [v3.1](./changelogs/CHANGELOG-v3.1.md)
- [v3.0](./changelogs/CHANGELOG-v3.0.md)
- [v2.2](./changelogs/CHANGELOG-v2.2.md)
- [v2.1](./changelogs/CHANGELOG-v2.1.md)
- [v2.0](./changelogs/CHANGELOG-v2.0.md)
- [v1.2](./changelogs/CHANGELOG-v1.2.md)
- [v1.1](./changelogs/CHANGELOG-v1.1.md)
- [v1.0](./changelogs/CHANGELOG-v1.0.md)
- [v0.*](./changelogs/CHANGELOG-v0.md)

---

[Beam]: https://github.com/remp2020/remp/tree/master/Beam
[Campaign]: https://github.com/remp2020/remp/tree/master/Campaign
[Mailer]: https://github.com/remp2020/remp/tree/master/Mailer
[Sso]: https://github.com/remp2020/remp/tree/master/Sso
[Segments]: https://github.com/remp2020/remp/tree/master/Beam/go/cmd/segments
[Tracker]: https://github.com/remp2020/remp/tree/master/Beam/go/cmd/tracker

[Unreleased]: https://github.com/remp2020/remp/compare/5.3.0...master
