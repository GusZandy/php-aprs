# Releasing

Steps to publish a version to Packagist.

## Before the first release

Everything below assumes the package has never been published. Do these once.

1. **Run the suite locally.** Nothing ships until `composer check` passes on at
   least one real PHP installation:

   ```bash
   composer install
   composer check
   ```

2. **Confirm the vendor name is free.** Search Packagist for
   `guszandy/php-aprs`. Packagist vendor names are lower case, which is why the
   package is `guszandy/...` even though the GitHub account is `GusZandy`.

3. **Push to GitHub** at `https://github.com/GusZandy/php-aprs`, or update
   `homepage` and `support` in `composer.json` if the repository lives
   elsewhere.

4. **Submit to Packagist**: log in at <https://packagist.org>, choose Submit,
   and paste the repository URL.

5. **Enable the GitHub hook** so Packagist updates on every push. Packagist
   offers a one-click GitHub integration under your profile settings; without
   it, new tags will not appear until you click Update manually.

## Each release

1. Update `CHANGELOG.md`: move entries out of Unreleased into the new version
   with today's date, and update the link definitions at the bottom.

2. Verify the suite is green on all supported PHP versions. CI covers 8.1
   through 8.3.

3. Tag and push. Packagist keys releases off tags, and the leading `v` is
   conventional:

   ```bash
   git tag -a v1.0.0 -m "Release 1.0.0"
   git push origin v1.0.0
   ```

4. Check the version appears on Packagist, then confirm a clean install works:

   ```bash
   composer require guszandy/php-aprs
   ```

## Versioning

This project follows semantic versioning.

- **Patch** — bug fixes, including decoder corrections that change a parsed
  value. A packet decoding differently after a fix is a fix, not a break.
- **Minor** — new payload types, new encoder options, new filter clauses.
  Adding a parser to the built-in list is a minor change even though it alters
  what `parse()` returns for that payload, because it previously returned
  `UnknownPacket`.
- **Major** — removing or renaming public API, raising the minimum PHP version,
  or changing the meaning of an existing property.

Note that `PositionPacket` is deliberately not `final`: `MicEPacket` and
`ObjectPacket` extend it. Adding a required constructor parameter to it is a
breaking change for anyone who has done the same.

## After tagging

Consider announcing on the relevant amateur radio channels — the APRS
community is small, and a PHP library is genuinely new ground. Mention that
this is a first release and that decode reports with raw packets are welcome.
