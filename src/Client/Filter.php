<?php

declare(strict_types=1);

namespace Aprs\Client;

use Aprs\Value\Callsign;
use Aprs\Value\Coordinate;

/**
 * Builds an APRS-IS server-side filter string.
 *
 * Server-side filtering is how you avoid pulling the entire world feed: the
 * server only forwards packets matching the filter, which is dramatically
 * cheaper than receiving everything and discarding it locally.
 *
 * Filters combine as a logical OR — a packet is forwarded if it matches *any*
 * clause — so adding clauses widens the feed rather than narrowing it.
 *
 * ```php
 * $filter = Filter::create()
 *     ->range(-7.8, 110.37, 100)   // within 100 km of Yogyakarta
 *     ->budlist('YC2UTC*');        // plus everything from my own station
 * // r/-7.8/110.37/100 b/YC2UTC*
 * ```
 *
 * Every method returns a new instance; a Filter is never mutated in place.
 */
final class Filter implements \Stringable
{
    /** Packet type letters accepted by the `t/` filter. */
    private const TYPE_LETTERS = 'poimqstunw';

    /**
     * @param list<string> $clauses
     */
    private function __construct(private readonly array $clauses = [])
    {
    }

    public static function create(): self
    {
        return new self();
    }

    /**
     * Everything within `$kilometres` of a point. `r/lat/lon/dist`
     */
    public function range(float $latitude, float $longitude, float $kilometres): self
    {
        $this->assertLatitude($latitude);
        $this->assertLongitude($longitude);
        $this->assertPositive($kilometres, 'range');

        return $this->with(sprintf('r/%s/%s/%s', $this->number($latitude), $this->number($longitude), $this->number($kilometres)));
    }

    /**
     * Convenience wrapper around {@see range()} taking a {@see Coordinate}.
     */
    public function within(Coordinate $centre, float $kilometres): self
    {
        return $this->range($centre->latitude, $centre->longitude, $kilometres);
    }

    /**
     * Everything inside a lat/lon box. `a/latN/lonW/latS/lonE`
     */
    public function area(float $latNorth, float $lonWest, float $latSouth, float $lonEast): self
    {
        $this->assertLatitude($latNorth);
        $this->assertLatitude($latSouth);
        $this->assertLongitude($lonWest);
        $this->assertLongitude($lonEast);

        if ($latNorth < $latSouth) {
            throw new \InvalidArgumentException('Area filter: the north edge must not be south of the south edge');
        }

        return $this->with(sprintf(
            'a/%s/%s/%s/%s',
            $this->number($latNorth),
            $this->number($lonWest),
            $this->number($latSouth),
            $this->number($lonEast),
        ));
    }

    /**
     * Specific stations, by callsign or wildcard pattern. `b/call1/call2`
     */
    public function budlist(Callsign|string ...$callsigns): self
    {
        return $this->with('b/' . implode('/', $this->patterns($callsigns, 'budlist')));
    }

    /**
     * Stations whose callsign starts with one of these prefixes. `p/aa/bb`
     */
    public function prefix(string ...$prefixes): self
    {
        return $this->with('p/' . implode('/', $this->patterns($prefixes, 'prefix')));
    }

    /**
     * Objects and items by name. `o/obj1/obj2`
     */
    public function object(string ...$names): self
    {
        return $this->with('o/' . implode('/', $this->patterns($names, 'object')));
    }

    /**
     * Packets relayed by these digipeaters. `d/call1/call2`
     */
    public function digipeater(Callsign|string ...$callsigns): self
    {
        return $this->with('d/' . implode('/', $this->patterns($callsigns, 'digipeater')));
    }

    /**
     * Packets gated into APRS-IS by these stations. `e/call1/call2`
     */
    public function entryStation(Callsign|string ...$callsigns): self
    {
        return $this->with('e/' . implode('/', $this->patterns($callsigns, 'entry station')));
    }

    /**
     * Messages addressed to these stations, plus their positions. `g/call1`
     */
    public function group(Callsign|string ...$callsigns): self
    {
        return $this->with('g/' . implode('/', $this->patterns($callsigns, 'group')));
    }

    /**
     * Packets by type. `$letters` is any combination of:
     * p(osition) o(bject) i(tem) m(essage) q(uery) s(tatus) t(elemetry)
     * u(ser-defined) n(ws) w(eather). `t/poimq`
     */
    public function type(string $letters): self
    {
        $letters = strtolower(trim($letters));

        if ($letters === '') {
            throw new \InvalidArgumentException('Type filter needs at least one letter');
        }

        foreach (str_split($letters) as $letter) {
            if (!str_contains(self::TYPE_LETTERS, $letter)) {
                throw new \InvalidArgumentException(sprintf(
                    'Unknown packet type letter "%s"; valid letters are %s',
                    $letter,
                    self::TYPE_LETTERS,
                ));
            }
        }

        return $this->with('t/' . $letters);
    }

    /**
     * Packets using particular map symbols. `s/primary/alternate/overlay`
     *
     * @param string $primary   symbol codes in the primary table, e.g. `/>` cars
     * @param string $alternate symbol codes in the alternate table
     * @param string $overlay   overlay characters
     */
    public function symbol(string $primary, string $alternate = '', string $overlay = ''): self
    {
        if ($primary === '' && $alternate === '' && $overlay === '') {
            throw new \InvalidArgumentException('Symbol filter needs at least one symbol');
        }

        $clause = 's/' . $primary;

        if ($alternate !== '' || $overlay !== '') {
            $clause .= '/' . $alternate;
        }

        if ($overlay !== '') {
            $clause .= '/' . $overlay;
        }

        return $this->with($clause);
    }

    /**
     * Everything within `$kilometres` of the logged-in station's own last
     * reported position. `m/dist`
     */
    public function myRange(float $kilometres): self
    {
        $this->assertPositive($kilometres, 'my range');

        return $this->with('m/' . $this->number($kilometres));
    }

    /**
     * Everything within `$kilometres` of another station's last reported
     * position. `f/call/dist`
     */
    public function friendRange(Callsign|string $callsign, float $kilometres): self
    {
        $this->assertPositive($kilometres, 'friend range');

        return $this->with(sprintf('f/%s/%s', $this->pattern($callsign, 'friend range'), $this->number($kilometres)));
    }

    /**
     * Packets whose destination (tocall) matches. `u/APDR16/APZPHP`
     *
     * Useful for watching a particular application or radio model, since the
     * tocall identifies the software that generated the packet.
     */
    public function unproto(string ...$tocalls): self
    {
        return $this->with('u/' . implode('/', $this->patterns($tocalls, 'unproto')));
    }

    /**
     * Packets by how they entered APRS-IS, using q-construct letters.
     *
     * @param string $constructs letters after the `q`, e.g. `AC` for `qAC`
     * @param bool   $includeAll append `I` to also pass packets with no
     *                           q-construct at all
     */
    public function qConstruct(string $constructs, bool $includeAll = false): self
    {
        $constructs = strtoupper(trim($constructs));

        if (preg_match('/^[A-Z]+$/', $constructs) !== 1) {
            throw new \InvalidArgumentException(
                sprintf('q-construct filter "%s" must be one or more letters', $constructs),
            );
        }

        return $this->with('q/' . $constructs . ($includeAll ? '/I' : ''));
    }

    /**
     * Append a clause verbatim, for filter types this builder does not model.
     */
    public function raw(string $clause): self
    {
        $clause = trim($clause);

        if ($clause === '') {
            throw new \InvalidArgumentException('Raw filter clause is empty');
        }

        return $this->with($clause);
    }

    public function isEmpty(): bool
    {
        return $this->clauses === [];
    }

    /**
     * @return list<string>
     */
    public function clauses(): array
    {
        return $this->clauses;
    }

    public function toString(): string
    {
        return implode(' ', $this->clauses);
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    private function with(string $clause): self
    {
        return new self([...$this->clauses, $clause]);
    }

    /**
     * @param array<int, Callsign|string> $values
     *
     * @return list<string>
     */
    private function patterns(array $values, string $context): array
    {
        if ($values === []) {
            throw new \InvalidArgumentException(sprintf('%s filter needs at least one callsign', ucfirst($context)));
        }

        return array_map(fn (Callsign|string $v): string => $this->pattern($v, $context), $values);
    }

    private function pattern(Callsign|string $value, string $context): string
    {
        $text = strtoupper(trim($value instanceof Callsign ? $value->toString() : $value));

        // Wildcards `*` and `?` are part of the APRS-IS filter syntax.
        if (!preg_match('/^[A-Z0-9\-*?]{1,9}$/', $text)) {
            throw new \InvalidArgumentException(sprintf('Invalid %s filter pattern "%s"', $context, $text));
        }

        return $text;
    }

    private function assertLatitude(float $value): void
    {
        if ($value < -90.0 || $value > 90.0) {
            throw new \InvalidArgumentException(sprintf('Filter latitude %s is outside -90..90', $this->number($value)));
        }
    }

    private function assertLongitude(float $value): void
    {
        if ($value < -180.0 || $value > 180.0) {
            throw new \InvalidArgumentException(sprintf('Filter longitude %s is outside -180..180', $this->number($value)));
        }
    }

    private function assertPositive(float $value, string $context): void
    {
        if ($value <= 0.0) {
            throw new \InvalidArgumentException(sprintf('Filter %s must be greater than zero', $context));
        }
    }

    /**
     * Format a number without a locale-dependent separator or trailing zeros.
     */
    private function number(float $value): string
    {
        $formatted = rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');

        return $formatted === '' || $formatted === '-' ? '0' : $formatted;
    }
}
