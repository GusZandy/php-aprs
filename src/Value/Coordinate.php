<?php

declare(strict_types=1);

namespace Aprs\Value;

use Aprs\Exception\ParseException;

/**
 * A geographic position in decimal degrees, with conversion to and from the
 * APRS `DDMM.MM` / `DDDMM.MM` text format.
 *
 * Position ambiguity (APRS 101, chapter 6) is preserved: a packet may blank
 * out up to four of the low-order digits to deliberately reduce precision.
 * When ambiguity is present the decimal latitude/longitude is reported as the
 * *centre* of the ambiguous area, while {@see $ambiguity} records how many
 * digits were blanked so an encoder can reproduce the original text.
 */
final class Coordinate implements \Stringable
{
    /** Half-width, in minutes, of each ambiguity level (index 0 = no ambiguity). */
    private const AMBIGUITY_HALF_MINUTES = [0.0, 0.05, 0.5, 5.0, 30.0];

    /**
     * @param float $latitude  decimal degrees, positive north, -90..90
     * @param float $longitude decimal degrees, positive east, -180..180
     * @param int   $ambiguity number of blanked digits, 0-4
     */
    public function __construct(
        public readonly float $latitude,
        public readonly float $longitude,
        public readonly int $ambiguity = 0,
    ) {
        if ($latitude < -90.0 || $latitude > 90.0) {
            throw new \InvalidArgumentException(sprintf('Latitude %F is outside -90..90', $latitude));
        }

        if ($longitude < -180.0 || $longitude > 180.0) {
            throw new \InvalidArgumentException(sprintf('Longitude %F is outside -180..180', $longitude));
        }

        if ($ambiguity < 0 || $ambiguity > 4) {
            throw new \InvalidArgumentException(sprintf('Ambiguity %d is outside 0..4', $ambiguity));
        }
    }

    /**
     * Build from the APRS text pair, e.g. `4903.50N` and `07201.75W`.
     *
     * @throws ParseException on malformed input
     */
    public static function fromAprs(string $latitude, string $longitude): self
    {
        [$lat, $latAmbiguity] = self::decode($latitude, 2, 'NS');
        [$lon, $lonAmbiguity] = self::decode($longitude, 3, 'EW');

        return new self($lat, $lon, max($latAmbiguity, $lonAmbiguity));
    }

    /**
     * Decode one `DD MM.MM H` field.
     *
     * @param int    $degreeDigits 2 for latitude, 3 for longitude
     * @param string $hemispheres  the two valid hemisphere letters
     *
     * @return array{0: float, 1: int} decimal degrees and ambiguity level
     */
    private static function decode(string $field, int $degreeDigits, string $hemispheres): array
    {
        $expectedLength = $degreeDigits + 6; // DD + MM.MM + hemisphere

        if (strlen($field) !== $expectedLength) {
            throw ParseException::malformed(
                $field,
                sprintf('Coordinate field must be %d characters', $expectedLength),
            );
        }

        $degreePart = substr($field, 0, $degreeDigits);
        $minutePart = substr($field, $degreeDigits, 5);
        $hemisphere = strtoupper(substr($field, -1));

        if (!ctype_digit($degreePart)) {
            throw ParseException::malformed($field, 'Degrees must be numeric');
        }

        if ($minutePart[2] !== '.') {
            throw ParseException::malformed($field, 'Minutes must be in MM.MM form');
        }

        if (!str_contains($hemispheres, $hemisphere)) {
            throw ParseException::malformed(
                $field,
                sprintf('Hemisphere must be one of %s', implode('/', str_split($hemispheres))),
            );
        }

        // The four minute digits, most significant first.
        $minuteDigits = $minutePart[0] . $minutePart[1] . $minutePart[3] . $minutePart[4];
        $ambiguity = self::ambiguityOf($field, $minuteDigits);

        // Blanked digits read as zero, which gives the low corner of the
        // ambiguous box; the half-width below re-centres it.
        $minutes = (float) sprintf(
            '%s%s.%s%s',
            $minuteDigits[0] === ' ' ? '0' : $minuteDigits[0],
            $minuteDigits[1] === ' ' ? '0' : $minuteDigits[1],
            $minuteDigits[2] === ' ' ? '0' : $minuteDigits[2],
            $minuteDigits[3] === ' ' ? '0' : $minuteDigits[3],
        );

        if ($minutes >= 60.0) {
            throw ParseException::malformed($field, 'Minutes must be below 60');
        }

        $minutes += self::AMBIGUITY_HALF_MINUTES[$ambiguity];
        $decimal = (float) $degreePart + $minutes / 60.0;

        if ($hemisphere === 'S' || $hemisphere === 'W') {
            $decimal = -$decimal;
        }

        // Eight decimals is about a millimetre — far finer than any APRS
        // format resolves, so this only trims floating-point noise from the
        // division. It matches the precision the compressed decoder keeps, so
        // the same position decodes identically whichever format carried it.
        return [round($decimal, 8), $ambiguity];
    }

    /**
     * Count trailing blanked minute digits, rejecting non-contiguous blanks.
     */
    private static function ambiguityOf(string $field, string $minuteDigits): int
    {
        $ambiguity = 0;

        for ($i = 3; $i >= 0; --$i) {
            if ($minuteDigits[$i] !== ' ') {
                break;
            }
            ++$ambiguity;
        }

        for ($i = 3 - $ambiguity; $i >= 0; --$i) {
            if (!ctype_digit($minuteDigits[$i])) {
                throw ParseException::malformed($field, 'Position ambiguity blanks must be contiguous from the right');
            }
        }

        return $ambiguity;
    }

    /**
     * The latitude in APRS text form, e.g. `4903.50N`.
     */
    public function toAprsLatitude(): string
    {
        return $this->encode($this->latitude, 2, 'N', 'S');
    }

    /**
     * The longitude in APRS text form, e.g. `07201.75W`.
     */
    public function toAprsLongitude(): string
    {
        return $this->encode($this->longitude, 3, 'E', 'W');
    }

    private function encode(float $value, int $degreeDigits, string $positive, string $negative): string
    {
        $hemisphere = $value < 0 ? $negative : $positive;
        $value = abs($value);

        // Undo the ambiguity re-centring so the emitted digits match the
        // original low-corner representation. Rounding to the two decimal
        // places the wire format actually carries is essential: without it,
        // a value such as 49.083333 degrees becomes 2939.99998 minutes and
        // floors to 48 degrees 60.00 minutes instead of 49 degrees 00.00.
        $totalMinutes = max(0.0, round($value * 60.0 - self::AMBIGUITY_HALF_MINUTES[$this->ambiguity], 2));

        $degrees = (int) floor(round($totalMinutes / 60.0, 10));
        $minutes = round($totalMinutes - $degrees * 60.0, 2);

        $text = sprintf('%0' . $degreeDigits . 'd%05.2f', $degrees, $minutes);

        // Blank the low-order minute digits. Character offsets within the
        // formatted `MM.MM` block, least significant first.
        $offsets = [$degreeDigits + 4, $degreeDigits + 3, $degreeDigits + 1, $degreeDigits];

        for ($i = 0; $i < $this->ambiguity; ++$i) {
            $text[$offsets[$i]] = ' ';
        }

        return $text . $hemisphere;
    }

    /**
     * Great-circle distance to another coordinate, in kilometres.
     */
    public function distanceTo(self $other): float
    {
        $earthRadiusKm = 6371.0088;

        $lat1 = deg2rad($this->latitude);
        $lat2 = deg2rad($other->latitude);
        $dLat = $lat2 - $lat1;
        $dLon = deg2rad($other->longitude - $this->longitude);

        $a = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLon / 2) ** 2;

        return 2 * $earthRadiusKm * asin(min(1.0, sqrt($a)));
    }

    /**
     * Initial bearing to another coordinate, in degrees true (0-360).
     */
    public function bearingTo(self $other): float
    {
        $lat1 = deg2rad($this->latitude);
        $lat2 = deg2rad($other->latitude);
        $dLon = deg2rad($other->longitude - $this->longitude);

        $y = sin($dLon) * cos($lat2);
        $x = cos($lat1) * sin($lat2) - sin($lat1) * cos($lat2) * cos($dLon);

        return fmod(rad2deg(atan2($y, $x)) + 360.0, 360.0);
    }

    public function __toString(): string
    {
        return sprintf('%.6f,%.6f', $this->latitude, $this->longitude);
    }
}
