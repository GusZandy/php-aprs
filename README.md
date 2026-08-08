# php-aprs

APRS (Automatic Packet Reporting System) for PHP — a packet parser, an APRS-IS
client and a packet encoder, with no runtime dependencies beyond PHP itself.

> **Status: Phase 1.** The parser core (TNC2 envelope, uncompressed positions,
> messages) and the value objects are implemented. The APRS-IS client, the
> encoder, compressed positions and Mic-E are on the roadmap below.

## Requirements

- PHP 8.1+
- `ext-sockets` (only for the forthcoming APRS-IS client)

## Installation

```bash
composer require guszandy/php-aprs
```

## Quickstart

```php
use Aprs\Parser\PacketParser;
use Aprs\Packet\PositionPacket;
use Aprs\Packet\MessagePacket;

$parser = new PacketParser();

$packet = $parser->parse('YC2UTC-9>APDR16,WIDE1-1,WIDE2-1:!0748.00S/11022.00E>088/036/A=000123Driving home');

echo $packet->source;        // YC2UTC-9
echo $packet->destination;   // APDR16
echo $packet->path;          // WIDE1-1,WIDE2-1

if ($packet instanceof PositionPacket) {
    echo $packet->latitude();        // -7.8
    echo $packet->longitude();       // 110.366667
    echo $packet->course;            // 88
    echo $packet->speedKmh();        // 66.672
    echo $packet->altitudeMeters();  // 37.4904
    echo $packet->comment;           // Driving home
}
```

Messages, acknowledgements and bulletins come back as `MessagePacket`:

```php
$packet = $parser->parse('YC2UTC>APRS::YB0ABC-1 :Hello world{003');

if ($packet instanceof MessagePacket) {
    echo $packet->addressee;   // YB0ABC-1
    echo $packet->text;        // Hello world
    echo $packet->messageId;   // 003
    $packet->expectsAck();     // true
}
```

## Error handling

Nothing is dropped silently. There are two distinct outcomes for a packet this
library cannot fully decode:

- **Malformed packet** — a `Aprs\Exception\ParseException` is thrown. The
  exception carries the original line in `$e->raw` and a description in
  `$e->reason`, so you can log or re-queue it.
- **Unsupported payload type** — the TNC2 envelope is still returned, as an
  `Aprs\Packet\UnknownPacket` with the payload preserved verbatim.

In a receive loop, `tryParse()` returns `null` instead of throwing:

```php
foreach ($lines as $line) {
    $packet = $parser->tryParse($line);

    if ($packet === null) {
        $malformed++;
        continue;
    }

    // ...
}
```

## Value objects

| Class | Purpose |
|---|---|
| `Aprs\Value\Callsign` | Base callsign + SSID, validation, `isSameStation()` |
| `Aprs\Value\Coordinate` | Decimal degrees ⇄ `DDMM.MM`, position ambiguity, distance/bearing |
| `Aprs\Value\Digipeater` | One path hop, has-been-repeated flag, alias and q-construct detection |
| `Aprs\Value\Path` | Ordered, immutable, iterable digipeater path |

### Position ambiguity

APRS lets a station blank up to four low-order digits to deliberately reduce
precision. `Coordinate` decodes the position as the **centre** of the ambiguous
area while remembering how many digits were blanked, so the original text can be
reproduced exactly:

```php
$c = Coordinate::fromAprs('4903.5 N', '07201.75W');

$c->ambiguity;          // 1
$c->latitude;           // 49.059167  (centre of 49°03.50'–49°03.60')
$c->toAprsLatitude();   // "4903.5 N"
```

## Extending the parser

Payload decoding is pluggable. Implement `Aprs\Parser\PayloadParser` and
register it — parsers registered later win over the built-in ones:

```php
$parser = new PacketParser();
$parser->register(new MyWeatherParser());
```

## Roadmap

| Phase | Scope | Status |
|---|---|---|
| 1 | Value objects, TNC2 header, uncompressed position, messages | done |
| 2 | APRS-IS client: connect, login, passcode, read loop, filters | planned |
| 3 | Encoder: uncompressed position and message packets | planned |
| 4 | Compressed (base91) positions, Mic-E parse and encode | planned |
| 5 | Status, weather, object/item, telemetry; reconnect logic | planned |
| 6 | Packagist 1.0, documentation, examples | planned |

## Development

```bash
composer install
composer test      # PHPUnit
composer cs        # PSR-12 check
composer cs-fix    # PSR-12 autofix
```

CI runs the suite on PHP 8.1, 8.2 and 8.3.

## License

MIT — see [LICENSE](LICENSE).

Test vectors are derived from the APRS 1.0.1 protocol specification and from
packets observed on air. No code is ported from GPL-licensed reference
implementations.
