# Contributing

Thanks for considering a contribution. This is a protocol library, so the bar
for correctness is high — a decoder that is subtly wrong puts wrong positions on
maps, and an encoder that is subtly wrong puts malformed packets on the air.

## Getting set up

```bash
git clone https://github.com/GusZandy/php-aprs
cd php-aprs
composer install
composer check      # lint, coding standards, static analysis, tests
```

`composer check` is what CI runs. If it passes locally it should pass there.

Individual steps:

```bash
composer lint       # syntax check every file
composer test       # PHPUnit
composer stan       # PHPStan
composer cs         # PSR-12 check
composer cs-fix     # PSR-12 autofix
```

## Test vectors

Please prefer **real packets with independently published decodes** over
fixtures you produced with this library. A test that only checks the code
agrees with itself will happily lock in a bug.

Good sources:

- The [APRS 1.0.1 protocol reference](http://www.aprs.org/doc/APRS101.PDF).
- Published decodes from other implementations, cited in the test.
- Packets captured from a live APRS-IS feed, with the expected values worked
  out by hand.

Where a test uses an external reference, say so in a comment. Several tests in
this suite do, and it is the reason a couple of genuine bugs were caught before
release. Note also that the APRS specification and its addenda disagree with
each other in places, so where a document and real-world packets conflict,
follow the packets and leave a comment explaining the choice.

Round-trip tests are valuable but not sufficient: encode-then-parse will pass
even if both sides share the same wrong constant. Pin at least one end to an
external reference.

## Adding a payload type

Payload decoding is pluggable. Implement `Aprs\Parser\PayloadParser`:

```php
final class MyParser implements PayloadParser
{
    public function supports(DataType $type): bool { /* ... */ }
    public function parse(/* ... */): Packet { /* ... */ }
}
```

Then register it, either in `PacketParser`'s built-in list or at runtime with
`$parser->register(new MyParser())`. Parsers registered at runtime take
precedence over the built-in ones.

## Conventions

- PHP 8.1 is the floor. `readonly` properties are fine; `readonly` *classes*
  are 8.2 and are not.
- Value objects and packets are immutable. Builders return new instances.
- Prefer throwing a typed exception over emitting something malformed.
- Comments should explain *why*, not restate the code. Protocol quirks and
  spec-versus-reality decisions are worth a sentence; getters are not.
- Public API gets PHPDoc.

## Reporting a decoding bug

Please include the raw packet, exactly as received. Without it there is
usually no way to reproduce the problem, and with it a fix is normally quick.
