# Changelog

All notable changes to this project are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

Nothing yet.

## [1.0.0] — 2026-08-11

First public release. Everything below landed before 1.0, listed by area
rather than by date.

### Parsing

- TNC2 envelope: source, destination and digipeater path, with a typed
  `ParseException` that preserves the raw line rather than dropping it.
- Uncompressed position reports (`!`, `=`, `/`, `@`), including timestamps,
  course/speed, PHG, radio range and `/A=` altitude.
- Position ambiguity, decoded as the centre of the ambiguous area while
  remembering how many digits were blanked, so packets re-encode byte-exactly.
- Compressed base91 position reports, including digit and letter symbol
  overlays, the `cs` field in all three of its meanings (course/speed, radio
  range, GGA altitude) and the compression-type byte.
- Mic-E reports: latitude and flag bits from the destination callsign,
  longitude, speed, course, symbol, altitude and message type.
- Messages, acknowledgements, rejections and bulletins.
- Status reports, with optional zulu timestamp or Maidenhead grid and symbol.
- Weather, both positionless (`_`) and carried on a position with the `_`
  symbol.
- Objects (`;`) and items (`)`), including killed state and compressed
  positions.
- Telemetry (`T#`): sequence, five analog channels and eight digital bits.
- Third-party traffic (`}`), unwrapped recursively so relayed packets decode
  in full, with `originalSource()` distinguishing the sending station from the
  gateway that relayed it.
- Unrecognised payload types return an `UnknownPacket` with the payload intact
  instead of raising an error.

### APRS-IS client

- TCP connection over core PHP streams, so no extensions are required.
- Passcode derivation, verified against the canonical `N0CALL` → `13023`.
- Login line construction, `logresp` parsing and verified/read-only detection.
- Read loop with callbacks for packets, malformed lines and idle timeouts.
- `runForever()` with exponential backoff, jitter and reset-on-success.
- Fluent server-side filter builder: range, area, budlist, prefix, object,
  digipeater, entry station, group, type, symbol, my/friend range, unproto,
  q-construct and a raw escape hatch.
- `Connection` is an interface, so the client can be driven by a test double
  or an alternative transport.

### Encoding

- Uncompressed position reports, with the data type identifier derived from
  the timestamp and messaging flags rather than chosen by hand.
- Compressed base91 position reports.
- Mic-E reports, including generation of the destination callsign.
- Messages with optional acknowledgement requests, acks, rejections and
  bulletins.
- Validation throws `EncodeException` rather than emitting a malformed packet.

### Value objects

- `Callsign`, `Coordinate`, `Digipeater`, `Path` and `WeatherData`, all
  immutable.
- `Coordinate` converts between decimal degrees and `DDMM.MM`, and offers
  great-circle distance and bearing.

### Notes for early adopters

- Base91 telemetry in comments (`|...|`) is not yet decoded; it is left in the
  comment rather than stripped.
- Mic-E ambiguous positions are centred for consistency with the other
  position formats. Some other implementations report the low corner instead.
- Mic-E carries no timestamp, and some Mic-E positions encode to bytes below
  `0x20`. Both are properties of the format, not of this library.

[Unreleased]: https://github.com/GusZandy/php-aprs/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/GusZandy/php-aprs/releases/tag/v1.0.0
