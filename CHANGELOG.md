# Changelog

All notable changes to this package are documented in this file. Earlier releases are described in their [GitHub releases](../../releases).

## [Unreleased] - 2026-12-26

### Security

- OAuth: the authorize URL now carries a signed, shop-bound, single-use `state` nonce, and the callback is rejected unless it returns intact. New `oauth_state_ttl` setting (seconds, default `600`, `0` or `null` turns the check off). **Behaviour change:** an install started before upgrading, whose callback arrives after it, has no state and fails; the merchant just opens the app again.
- OAuth: the callback HMAC is now verified before the code is exchanged and the access token saved, instead of after.
- App proxy: `auth.proxy` now rejects requests whose signed `timestamp` is more than `proxy_timestamp_tolerance` seconds old or ahead (default `300`, `0` or `null` turns the check off), so signed proxy URLs can no longer be replayed forever.
- Iframe protection: the middleware no longer caches the shop model (including its access token) in the cache store. It caches only the shop domain, under a new key per valid shop domain (`frame-ancestors-domain_<shop>`); invalid `shop` values are not looked up. Old `frame-ancestors_*` entries expire on their own within 20 minutes.

### Fixed

- Iframe protection: an existing `Content-Security-Policy` header is now kept, with only its `frame-ancestors` directive added or replaced, instead of the whole header being overwritten.
- Iframe protection: a request without a shop no longer gets the cached `frame-ancestors` domain of whichever shop was looked up first.

### Changed

- Documented `iframe_protection_middleware_groups => []` as the way to turn off the global registration of `IframeProtection` (still added to `web` by default).
- README: supported versions now match `composer.json` (Laravel 12 and 13).
- CI: updated actions, replaced the deprecated `set-output`, and test PHP 8.3 to 8.5 against Laravel 12 and 13 (the Laravel version is now actually installed per job).
- Removed the committed `.idea/` directory.
