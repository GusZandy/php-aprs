<?php

declare(strict_types=1);

namespace Aprs\Value;

use Aprs\Exception\ParseException;

/**
 * An ordered, immutable digipeater path such as `WIDE1-1,WIDE2-1` or
 * `YB0X-1*,qAR,T2SYDNEY`.
 *
 * @implements \IteratorAggregate<int, Digipeater>
 */
final class Path implements \Stringable, \Countable, \IteratorAggregate
{
    /** @var list<Digipeater> */
    public readonly array $hops;

    /**
     * @param list<Digipeater> $hops
     */
    public function __construct(array $hops = [])
    {
        foreach ($hops as $hop) {
            if (!$hop instanceof Digipeater) {
                throw new \InvalidArgumentException('Path hops must be Digipeater instances');
            }
        }

        $this->hops = array_values($hops);
    }

    /**
     * Parse a comma-separated path. An empty string yields an empty path.
     *
     * @throws ParseException if any element is malformed
     */
    public static function fromString(string $path): self
    {
        $path = trim($path);

        if ($path === '') {
            return new self();
        }

        $hops = [];

        foreach (explode(',', $path) as $element) {
            if (trim($element) === '') {
                throw ParseException::malformed($path, 'Path contains an empty element');
            }

            $hops[] = Digipeater::fromString($element);
        }

        return new self($hops);
    }

    /**
     * Hops that have already repeated the packet (flagged with `*`).
     *
     * @return list<Digipeater>
     */
    public function used(): array
    {
        return array_values(array_filter($this->hops, static fn (Digipeater $h): bool => $h->used));
    }

    /**
     * Hops the packet has not yet passed through.
     *
     * @return list<Digipeater>
     */
    public function unused(): array
    {
        return array_values(array_filter($this->hops, static fn (Digipeater $h): bool => !$h->used));
    }

    /**
     * The last station that repeated the packet, if any.
     */
    public function lastUsed(): ?Digipeater
    {
        $used = $this->used();

        return $used === [] ? null : $used[array_key_last($used)];
    }

    /**
     * True if the packet reached APRS-IS via an igate (has a q-construct).
     */
    public function hasQConstruct(): bool
    {
        foreach ($this->hops as $hop) {
            if ($hop->isQConstruct()) {
                return true;
            }
        }

        return false;
    }

    public function with(Digipeater $hop): self
    {
        return new self([...$this->hops, $hop]);
    }

    public function isEmpty(): bool
    {
        return $this->hops === [];
    }

    public function count(): int
    {
        return count($this->hops);
    }

    /**
     * @return \ArrayIterator<int, Digipeater>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->hops);
    }

    public function toString(): string
    {
        return implode(',', array_map(static fn (Digipeater $h): string => $h->toString(), $this->hops));
    }

    public function __toString(): string
    {
        return $this->toString();
    }
}
